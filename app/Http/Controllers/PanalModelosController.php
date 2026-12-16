<?php

namespace App\Http\Controllers;

use App\Models\PanalModelo;
use App\Models\PanalTema;
use App\Models\PanalTemaModelo;
use App\Services\PanalRitmico\ModeloInvalidoException;
use App\Services\PanalRitmico\ValidadorGlb;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Panal Rítmico, sección «Modelos del mundo»: los .glb que reemplazan a los objetos de
 * la pista y los temas que los agrupan. Va en la misma página que las canciones
 * (PanalRitmicoController@index) y con el mismo acceso (solo administradores).
 */
class PanalModelosController extends Controller
{
    // ---------------------------------------------------------------- modelos

    /** Sube un .glb. Responde JSON (la página lo sube con fetch para mostrar el avance). */
    public function store(Request $request, ValidadorGlb $validador)
    {
        $maxKb = (int) config('panal-ritmico.modelos_max_kb');

        $request->validate([
            'archivo' => ['required', 'file', 'max:' . $maxKb],
            'nombre'  => ['nullable', 'string', 'max:120'],
        ], [
            'archivo.required' => 'Elige un archivo .glb.',
            'archivo.max'      => 'El modelo pesa demasiado (máximo ' . intdiv($maxKb, 1024) . ' MB).',
            'archivo.uploaded' => 'El modelo no se pudo subir (¿pesa más de ' . intdiv($maxKb, 1024) . ' MB?).',
        ]);

        $archivo = $request->file('archivo');
        if (strtolower($archivo->getClientOriginalExtension()) !== 'glb') {
            throw ValidationException::withMessages(['archivo' => 'Solo se aceptan modelos .glb (glTF binario).']);
        }

        $bytes = (string) file_get_contents($archivo->getRealPath());

        try {
            $resumen = $validador->revisar($bytes, (int) config('panal-ritmico.modelos_max_triangulos'));
        } catch (ModeloInvalidoException $e) {
            throw ValidationException::withMessages(['archivo' => $e->getMessage()]);
        }

        $nombre = trim((string) $request->input('nombre'));
        if ($nombre === '') {
            $nombre = Str::limit(trim(str_replace(['_', '-'], ' ', pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME))), 120, '') ?: 'Modelo';
        }

        $ruta = config('panal-ritmico.carpeta') . '/modelos/' . Str::uuid() . '.glb';
        Storage::disk(config('panal-ritmico.disco'))->put($ruta, $bytes);

        $modelo = PanalModelo::create([
            'user_id'        => $request->user()->id,
            'nombre'         => $nombre,
            'archivo_nombre' => Str::limit($archivo->getClientOriginalName(), 250, ''),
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

    /** El .glb, para la vista previa de la página. */
    public function archivo(PanalModelo $modelo)
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        abort_unless($disco->exists($modelo->ruta), 404, 'El archivo del modelo no está.');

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

    public function destroy(PanalModelo $modelo)
    {
        $temas = PanalTema::whereHas('objetos', fn ($q) => $q->where('panal_modelo_id', $modelo->id))->pluck('nombre');
        if ($temas->isNotEmpty()) {
            return redirect()->to(route('panal.index') . '#modelos')->withErrors([
                'modelo' => '«' . $modelo->nombre . '» se usa en ' . $temas->map(fn ($n) => '«' . $n . '»')->join(', ', ' y ') . '. Quítalo de ' . ($temas->count() > 1 ? 'esos temas' : 'ese tema') . ' antes de borrarlo.',
            ]);
        }

        Storage::disk(config('panal-ritmico.disco'))->delete($modelo->ruta);
        $nombre = $modelo->nombre;
        $modelo->delete();

        return redirect()->to(route('panal.index') . '#modelos')->with('status', '«' . $nombre . '» se borró.');
    }

    // ------------------------------------------------------------------ temas

    public function crearTema(Request $request)
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:80']], ['nombre.required' => 'Ponle un nombre al tema.']);
        $tema = PanalTema::create(['user_id' => $request->user()->id, 'nombre' => trim($datos['nombre'])]);

        return redirect()->to(route('panal.index') . '#tema-' . $tema->id)
            ->with('status', 'Tema «' . $tema->nombre . '» creado. Elige qué modelo reemplaza a cada objeto y guarda.');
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
            $reglas["objetos.$rol.modelo"] = ['nullable', 'integer', Rule::exists('panal_modelos', 'id')];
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

        return redirect()->to(route('panal.index') . '#tema-' . $tema->id)->with('status', 'Tema «' . $tema->nombre . '» guardado.');
    }

    public function visibilidadTema(Request $request, PanalTema $tema)
    {
        $tema->update(['oculto' => ! $tema->oculto]);

        return redirect()->to(route('panal.index') . '#tema-' . $tema->id)
            ->with('status', $tema->oculto ? '«' . $tema->nombre . '» ya no aparece en el juego.' : '«' . $tema->nombre . '» vuelve a aparecer en el juego.');
    }

    public function borrarTema(PanalTema $tema)
    {
        $nombre = $tema->nombre;
        $tema->delete(); // sus objetos se van con él; los modelos se quedan

        return redirect()->to(route('panal.index') . '#temas')->with('status', 'Tema «' . $nombre . '» borrado.');
    }
}
