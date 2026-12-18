<?php

namespace App\Http\Controllers;

use App\Jobs\ConvertirModeloPanal;
use App\Models\PanalModelo;
use App\Models\PanalTema;
use App\Models\PanalTemaModelo;
use App\Services\PanalRitmico\ModeloInvalidoException;
use App\Services\PanalRitmico\ValidadorGlb;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Panal Rítmico, sección «Escenarios personalizados» (en el código, «temas»): los modelos 3D (.glb, o FBX/OBJ/.blend… que se
 * convierten a .glb) que reemplazan a los objetos de
 * la pista y los temas que los agrupan. Va en la misma página que las canciones
 * (PanalRitmicoController@index) y con el mismo acceso (solo administradores).
 */
class PanalModelosController extends Controller
{
    // ---------------------------------------------------------------- modelos

    /**
     * Sube un modelo. Responde JSON (la página lo sube con fetch para mostrar el avance).
     *
     * Un .glb se revisa y queda listo al instante. Cualquier otro formato (FBX, OBJ, .blend, .zip…)
     * se guarda tal cual y un trabajo lo convierte a .glb con el convertidor (ConvertirModeloPanal).
     */
    public function store(Request $request, ValidadorGlb $validador)
    {
        $maxKb = (int) config('panal-ritmico.modelos_max_kb');
        $maxOrigenKb = (int) config('panal-ritmico.modelos_origen_max_kb');

        $request->validate([
            'archivo' => ['required', 'file', 'max:' . $maxOrigenKb],
            'nombre'  => ['nullable', 'string', 'max:120'],
        ], [
            'archivo.required' => 'Elige un archivo de modelo (.glb, .fbx, .obj, .blend…).',
            'archivo.max'      => 'El archivo pesa demasiado (máximo ' . intdiv($maxOrigenKb, 1024) . ' MB).',
            'archivo.uploaded' => 'El archivo no se pudo subir (¿pesa más de ' . intdiv($maxOrigenKb, 1024) . ' MB?).',
        ]);

        $archivo = $request->file('archivo');
        $ext = strtolower($archivo->getClientOriginalExtension());
        $convertibles = (array) config('panal-ritmico.modelos_formatos_conversion');

        if ($ext !== 'glb' && ! in_array($ext, $convertibles, true)) {
            throw ValidationException::withMessages(['archivo' => 'Formato no admitido (' . ($ext !== '' ? '.' . $ext : 'sin extensión') . '). Sube un .glb o uno de estos: ' . collect($convertibles)->map(fn ($e) => '.' . $e)->join(', ') . '.']);
        }

        if ($ext !== 'glb') {
            return $this->subirParaConvertir($request, $archivo, $ext);
        }

        if ($archivo->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages(['archivo' => 'El modelo pesa demasiado (máximo ' . intdiv($maxKb, 1024) . ' MB).']);
        }

        $bytes = (string) file_get_contents($archivo->getRealPath());

        try {
            $resumen = $validador->revisar($bytes, (int) config('panal-ritmico.modelos_max_triangulos'));
        } catch (ModeloInvalidoException $e) {
            throw ValidationException::withMessages(['archivo' => $e->getMessage()]);
        }

        $nombre = $this->nombreDe($request, $archivo);

        $ruta = config('panal-ritmico.carpeta') . '/modelos/' . Str::uuid() . '.glb';
        Storage::disk(config('panal-ritmico.disco'))->put($ruta, $bytes);

        $modelo = PanalModelo::create([
            'user_id'        => $request->user()->id,
            'nombre'         => $nombre,
            'estado'         => PanalModelo::LISTO,
            'archivo_nombre' => Str::limit($archivo->getClientOriginalName(), 250, ''),
            'formato_origen' => 'glb',
            'ruta'           => $ruta,
            'tamano_bytes'   => strlen($bytes),
            'triangulos'     => $resumen['triangulos'],
            'huella'         => sha1($bytes),
        ]);

        return response()->json([
            'mensaje' => '«' . $modelo->nombre . '» se subió (' . number_format($resumen['triangulos'], 0, ',', '.') . ' triángulos).',
            'modelo'  => ['id' => $modelo->id, 'nombre' => $modelo->nombre],
        ], 201);
    }

    /** FBX, OBJ, .blend, .zip…: se guarda el original y se encola su conversión a .glb. */
    private function subirParaConvertir(Request $request, UploadedFile $archivo, string $ext)
    {
        $nombre = $this->nombreDe($request, $archivo);
        $carpeta = config('panal-ritmico.carpeta') . '/modelos/originales';
        $guardado = Storage::disk(config('panal-ritmico.disco'))
            ->putFileAs($carpeta, $archivo, Str::uuid() . '.' . $ext);

        $modelo = PanalModelo::create([
            'user_id'        => $request->user()->id,
            'nombre'         => $nombre,
            'estado'         => PanalModelo::EN_COLA,
            'archivo_nombre' => Str::limit($archivo->getClientOriginalName(), 250, ''),
            'formato_origen' => $ext,
            'ruta_original'  => $guardado,
        ]);

        ConvertirModeloPanal::dispatch($modelo);

        return response()->json([
            'mensaje'     => '«' . $modelo->nombre . '» se subió y se está convirtiendo a .glb (puede tardar un minuto).',
            'modelo'      => ['id' => $modelo->id, 'nombre' => $modelo->nombre],
            'convirtiendo' => true,
        ], 202);
    }

    private function nombreDe(Request $request, UploadedFile $archivo): string
    {
        $nombre = trim((string) $request->input('nombre'));
        if ($nombre !== '') {
            return $nombre;
        }

        return Str::limit(trim(str_replace(['_', '-'], ' ', pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME))), 120, '') ?: 'Modelo';
    }

    /** Qué modelos siguen convirtiéndose: la página pregunta cada pocos segundos y se recarga al cambiar alguno. */
    public function estado()
    {
        $modelos = PanalModelo::select('id', 'nombre', 'estado', 'reconvirtiendo', 'motivo')->get();

        return response()->json([
            'pendientes' => $modelos->contains(fn (PanalModelo $m) => $m->pendiente()),
            'modelos'    => $modelos->mapWithKeys(fn (PanalModelo $m) => [$m->id => $m->estadoVisible()]),
            'nombres'    => $modelos->mapWithKeys(fn (PanalModelo $m) => [$m->id => $m->nombre]),
            // «listo» pero con el motivo de unos archivos nuevos que no se pudieron aplicar
            'fallos'     => $modelos->filter(fn (PanalModelo $m) => $m->estado === PanalModelo::LISTO && filled($m->motivo))->pluck('id')->values(),
        ]);
    }

    /** Vuelve a convertir un modelo que falló (el original sigue guardado). */
    public function reintentar(PanalModelo $modelo)
    {
        abort_unless($modelo->estado === PanalModelo::ERROR, 404);

        if (blank($modelo->ruta_original) || ! Storage::disk(config('panal-ritmico.disco'))->exists($modelo->ruta_original)) {
            return redirect()->to(route('panal.index') . '#modelos')->withErrors([
                'modelo' => 'El archivo original de «' . $modelo->nombre . '» ya no está en el servidor. Bórralo y súbelo de nuevo.',
            ]);
        }

        $modelo->update(['estado' => PanalModelo::EN_COLA, 'motivo' => null, 'detalle' => null]);
        ConvertirModeloPanal::dispatch($modelo);

        return redirect()->to(route('panal.index') . '#modelos')->with('status', '«' . $modelo->nombre . '» vuelve a convertirse.');
    }

    /**
     * Añade texturas (u otros archivos que faltaban) a un modelo ya convertido y lo convierte de nuevo.
     *
     * Llega un .zip con lo nuevo (la página lo arma con los archivos o la carpeta elegidos). Se mezcla
     * con el original guardado —si el original ya era un .zip, se le agregan; si era un .fbx suelto, se
     * empaqueta junto a lo nuevo— y se vuelve a convertir. Mientras tanto el modelo sigue «listo» con su
     * .glb de antes, así que los escenarios que lo usan no se ven afectados; solo cambia cuando termina bien.
     */
    public function texturas(Request $request, PanalModelo $modelo)
    {
        abort_unless($modelo->listo() && $modelo->convertido(), 404);

        $volver = redirect()->to(route('panal.index') . '#modelos');
        $disco = Storage::disk(config('panal-ritmico.disco'));

        if ($modelo->reconvirtiendo) {
            return $volver->withErrors(['modelo' => '«' . $modelo->nombre . '» ya se está convirtiendo de nuevo. Espera a que termine.']);
        }
        if (blank($modelo->ruta_original) || ! $disco->exists($modelo->ruta_original)) {
            return $volver->withErrors(['modelo' => 'El archivo original de «' . $modelo->nombre . '» ya no está en el servidor, así que no se le pueden añadir texturas. Bórralo y súbelo de nuevo completo.']);
        }

        $request->validate([
            'archivo' => ['required', 'file', 'extensions:zip', 'max:' . (int) config('panal-ritmico.modelos_origen_max_kb')],
        ], [
            'archivo.required'   => 'Elige los archivos que faltan.',
            'archivo.extensions' => 'Los archivos que faltan deben llegar en un .zip.',
            'archivo.max'        => 'Los archivos pesan demasiado (máximo ' . intdiv((int) config('panal-ritmico.modelos_origen_max_kb'), 1024) . ' MB).',
        ]);

        // Los temporales se borran al final de todo: el paquete armado tiene que seguir ahí mientras se guarda.
        $temporales = [];
        try {
            $paquete = $this->mezclarTexturas($modelo, $request->file('archivo')->getRealPath(), $temporales);

            $ruta = config('panal-ritmico.carpeta') . '/modelos/originales/' . Str::uuid() . '.zip';
            $flujo = fopen($paquete, 'rb');
            $disco->put($ruta, $flujo);
            fclose($flujo);
        } catch (ModeloInvalidoException $e) {
            return $volver->withErrors(['modelo' => $e->getMessage()]);
        } finally {
            foreach ($temporales as $t) {
                @unlink($t);
            }
        }

        $anterior = $modelo->ruta_original;
        $modelo->update(['ruta_original' => $ruta, 'reconvirtiendo' => true, 'motivo' => null, 'detalle' => null]);
        if (filled($anterior)) {
            $disco->delete($anterior);
        }

        ConvertirModeloPanal::dispatch($modelo);

        return $volver->with('status', 'Se añadieron los archivos a «' . $modelo->nombre . '» y se está convirtiendo de nuevo (puede tardar un minuto). Mientras tanto sigue disponible la versión anterior.');
    }

    /**
     * Junta el original guardado con el .zip nuevo en un solo .zip (ruta al archivo temporal).
     *
     * @param  array<int, string>  $temporales  se llena con los archivos de apoyo que hay que borrar al final
     *
     * @throws ModeloInvalidoException
     */
    private function mezclarTexturas(PanalModelo $modelo, string $zipNuevo, array &$temporales): string
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        $maxArchivos = 500;
        $maxBytes = 400 * 1048576;

        $destino = tempnam(sys_get_temp_dir(), 'panal-mezcla-');
        $temporales[] = $destino;

        // 1) La base: una copia del original (si ya es un .zip) o un .zip nuevo que lo contiene.
        $origen = fopen($destino, 'wb');
        stream_copy_to_stream($disco->readStream($modelo->ruta_original), $origen);
        fclose($origen);

        $base = new \ZipArchive();
        if (str_ends_with(strtolower($modelo->ruta_original), '.zip')) {
            if ($base->open($destino) !== true) {
                throw new ModeloInvalidoException('El archivo original guardado no se pudo abrir. Bórralo y súbelo de nuevo completo.');
            }
        } else {
            $suelto = $destino . '.modelo';
            $temporales[] = $suelto;
            rename($destino, $suelto);
            $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) $modelo->archivo_nombre)) ?: ('modelo.' . $modelo->formato_origen);
            if ($base->open($destino, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new ModeloInvalidoException('No se pudo preparar el paquete del modelo.');
            }
            $base->addFile($suelto, $nombre);
        }

        // 2) Lo nuevo, con las mismas protecciones que el convertidor (rutas seguras, límites).
        $nuevo = new \ZipArchive();
        if ($nuevo->open($zipNuevo) !== true) {
            throw new ModeloInvalidoException('El .zip con los archivos nuevos no se pudo abrir.');
        }
        if ($nuevo->numFiles > $maxArchivos) {
            throw new ModeloInvalidoException('Son demasiados archivos (máximo ' . $maxArchivos . '). Elige solo los que faltan.');
        }

        $total = 0;
        $añadidos = 0;
        for ($i = 0; $i < $nuevo->numFiles; $i++) {
            $info = $nuevo->statIndex($i);
            $ruta = str_replace('\\', '/', (string) $info['name']);

            if ($ruta === '' || str_ends_with($ruta, '/') || str_contains($ruta, '__MACOSX/') || str_starts_with(basename($ruta), '.')) {
                continue;
            }
            if (str_starts_with($ruta, '/') || preg_match('#(^|/)\.\.(/|$)#', $ruta) || preg_match('#^[A-Za-z]:#', $ruta)) {
                throw new ModeloInvalidoException('Uno de los archivos tiene una ruta no permitida («' . $ruta . '»).');
            }
            $total += (int) $info['size'];
            if ($total > $maxBytes) {
                throw new ModeloInvalidoException('Los archivos nuevos pesan demasiado.');
            }

            $apoyo = tempnam(sys_get_temp_dir(), 'panal-apoyo-');
            $temporales[] = $apoyo;
            $entrada = $nuevo->getStream((string) $info['name']);
            $salida = fopen($apoyo, 'wb');
            if (! $entrada || ! $salida) {
                throw new ModeloInvalidoException('No se pudo leer «' . $ruta . '».');
            }
            stream_copy_to_stream($entrada, $salida);
            fclose($entrada);
            fclose($salida);

            $base->addFile($apoyo, $ruta); // si ya existe ese nombre, se reemplaza
            $añadidos++;
        }
        $nuevo->close();

        if ($añadidos === 0) {
            $base->close();
            throw new ModeloInvalidoException('No había ningún archivo que añadir.');
        }
        if (! $base->close()) {
            throw new ModeloInvalidoException('No se pudo armar el paquete con los archivos nuevos.');
        }

        return $destino;
    }

    /** El .glb, para la vista previa de la página. */
    public function archivo(PanalModelo $modelo)
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        abort_unless($modelo->listo() && filled($modelo->ruta) && $disco->exists($modelo->ruta), 404, 'El archivo del modelo no está.');

        return $disco->response($modelo->ruta, $modelo->archivoEnGafas(), [
            'Content-Type'  => 'model/gltf-binary',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function renombrar(Request $request, PanalModelo $modelo)
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:120']]);
        $modelo->update(['nombre' => trim($datos['nombre'])]);

        return redirect()->to(route('panal.index') . '#modelos')->with('status', 'Modelo renombrado.');
    }

    /**
     * Borra un modelo. Si algún escenario lo usa, en esos objetos vuelve el modelo de siempre
     * (la página ya pidió confirmación avisando en cuáles escenarios estaba).
     */
    public function destroy(PanalModelo $modelo)
    {
        $temas = PanalTema::whereHas('objetos', fn ($q) => $q->where('panal_modelo_id', $modelo->id))->pluck('nombre');

        $disco = Storage::disk(config('panal-ritmico.disco'));
        $archivos = array_filter([$modelo->ruta, $modelo->ruta_original]);
        $nombre = $modelo->nombre;

        DB::transaction(function () use ($modelo) {
            PanalTemaModelo::where('panal_modelo_id', $modelo->id)->delete();
            $modelo->delete();
        });

        foreach ($archivos as $archivo) {
            $disco->delete($archivo);
        }

        $mensaje = '«' . $nombre . '» se borró.';
        if ($temas->isNotEmpty()) {
            $mensaje .= ' En ' . ($temas->count() > 1 ? 'los escenarios ' : 'el escenario ')
                . $temas->map(fn ($n) => '«' . $n . '»')->join(', ', ' y ')
                . ' esos objetos volvieron a su modelo de siempre.';
        }

        return redirect()->to(route('panal.index') . '#modelos')->with('status', $mensaje);
    }

    // ------------------------------------------------------------------ temas

    public function crearTema(Request $request)
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:80']], ['nombre.required' => 'Ponle un nombre al escenario.']);
        $tema = PanalTema::create(['user_id' => $request->user()->id, 'nombre' => trim($datos['nombre'])]);

        return redirect()->to(route('panal.index') . '#tema-' . $tema->id)
            ->with('status', 'Escenario «' . $tema->nombre . '» creado. Elige qué modelo reemplaza a cada objeto y guarda.');
    }

    /**
     * Guarda el tema completo: nombre y, por cada objeto de la pista, el modelo (o ninguno:
     * se queda el de siempre) y sus ajustes.
     */
    public function guardarTema(Request $request, PanalTema $tema)
    {
        $roles = array_keys(PanalTema::ROLES);
        $reglas = ['nombre' => ['required', 'string', 'max:80'], 'objetos' => ['array']];
        foreach ($roles as $rol) {
            // solo modelos con su .glb listo (uno que aún se convierte no se puede poner en un tema)
            $reglas["objetos.$rol.modelo"] = ['nullable', 'integer', Rule::exists('panal_modelos', 'id')->where('estado', PanalModelo::LISTO)];
            $reglas["objetos.$rol.escala"] = ['nullable', 'numeric', 'between:0.05,10'];
            foreach (['rot_x', 'rot_y', 'rot_z'] as $eje) {
                $reglas["objetos.$rol.$eje"] = ['nullable', 'numeric', 'between:-360,360'];
            }
            $reglas["objetos.$rol.altura"] = ['nullable', 'numeric', 'between:-2,2'];
            $reglas["objetos.$rol.girar"] = ['nullable', 'numeric', 'between:-720,720'];
            $reglas["objetos.$rol.tenir"] = ['nullable', 'boolean'];
        }
        $datos = $request->validate($reglas, [
            '*.between' => 'Un ajuste está fuera de rango (escala 0,05–10; giros −360–360; altura −2–2 m; giro continuo −720–720 °/s).',
        ]);

        DB::transaction(function () use ($tema, $datos, $roles) {
            $tema->update(['nombre' => trim($datos['nombre'])]);

            foreach ($roles as $rol) {
                $o = $datos['objetos'][$rol] ?? [];
                if (empty($o['modelo'])) {
                    $tema->objetos()->where('rol', $rol)->delete();
                    continue;
                }
                PanalTemaModelo::updateOrCreate(
                    ['panal_tema_id' => $tema->id, 'rol' => $rol],
                    [
                        'panal_modelo_id' => (int) $o['modelo'],
                        'escala' => (float) ($o['escala'] ?? 1) ?: 1,
                        'rot_x'  => (float) ($o['rot_x'] ?? 0),
                        'rot_y'  => (float) ($o['rot_y'] ?? 0),
                        'rot_z'  => (float) ($o['rot_z'] ?? 0),
                        'altura' => (float) ($o['altura'] ?? 0),
                        'girar'  => (float) ($o['girar'] ?? 0),
                        'tenir'  => (bool) ($o['tenir'] ?? false),
                    ],
                );
            }
            $tema->touch();
        });

        return redirect()->to(route('panal.index') . '#tema-' . $tema->id)->with('status', 'Escenario «' . $tema->nombre . '» guardado.');
    }

    public function visibilidadTema(Request $request, PanalTema $tema)
    {
        $tema->update(['oculto' => ! $tema->oculto]);

        // Desde la lista se queda en la lista; desde el editor, en el editor.
        $destino = $request->input('desde') === 'lista' ? '#temas' : '#tema-' . $tema->id;

        return redirect()->to(route('panal.index') . $destino)
            ->with('status', $tema->oculto ? '«' . $tema->nombre . '» ya no aparece en el juego.' : '«' . $tema->nombre . '» vuelve a aparecer en el juego.');
    }

    /** Una copia del escenario para variarlo. Queda oculta en el juego hasta que se muestre. */
    public function duplicarTema(Request $request, PanalTema $tema)
    {
        $base = Str::limit($tema->nombre, 80 - 10, '');
        $nombre = $base . ' (copia)';
        for ($n = 2; PanalTema::where('nombre', $nombre)->exists() && $n < 100; $n++) {
            $nombre = $base . ' (copia ' . $n . ')';
        }

        $copia = DB::transaction(function () use ($request, $tema, $nombre) {
            $copia = PanalTema::create(['user_id' => $request->user()->id, 'nombre' => $nombre, 'oculto' => true]);
            foreach ($tema->objetos as $objeto) {
                $objeto->replicate()->fill(['panal_tema_id' => $copia->id])->save();
            }

            return $copia;
        });

        return redirect()->to(route('panal.index') . '#tema-' . $copia->id)
            ->with('status', 'Copia «' . $copia->nombre . '» creada. Queda oculta en el juego hasta que la muestres.');
    }

    /** Ocultar, mostrar o borrar varios escenarios de una vez (los que se marcan en la lista). */
    public function loteTemas(Request $request)
    {
        $datos = $request->validate([
            'accion' => ['required', 'in:ocultar,mostrar,borrar'],
            'ids'    => ['required', 'array', 'min:1', 'max:200'],
            'ids.*'  => ['integer'],
        ], ['ids.required' => 'Marca al menos un escenario.', 'ids.min' => 'Marca al menos un escenario.']);

        $temas = PanalTema::whereIn('id', $datos['ids'])->get();
        $n = $temas->count();
        $texto = $n === 1 ? 'escenario' : 'escenarios';

        match ($datos['accion']) {
            'ocultar' => PanalTema::whereIn('id', $temas->pluck('id'))->update(['oculto' => true]),
            'mostrar' => PanalTema::whereIn('id', $temas->pluck('id'))->update(['oculto' => false]),
            'borrar'  => PanalTema::whereIn('id', $temas->pluck('id'))->delete(), // sus objetos se van con ellos
        };

        $mensaje = match ($datos['accion']) {
            'ocultar' => "$n $texto ya no " . ($n === 1 ? 'aparece' : 'aparecen') . ' en el juego.',
            'mostrar' => "$n $texto " . ($n === 1 ? 'vuelve' : 'vuelven') . ' a aparecer en el juego.',
            'borrar'  => "$n $texto " . ($n === 1 ? 'borrado' : 'borrados') . '. Los modelos se quedan.',
        };

        return redirect()->to(route('panal.index') . '#temas')->with('status', $mensaje);
    }

    public function borrarTema(PanalTema $tema)
    {
        $nombre = $tema->nombre;
        $tema->delete(); // sus objetos se van con él; los modelos se quedan

        return redirect()->to(route('panal.index') . '#temas')->with('status', 'Escenario «' . $nombre . '» borrado.');
    }
}
