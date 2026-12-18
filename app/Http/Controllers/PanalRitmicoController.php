<?php

namespace App\Http\Controllers;

use App\Jobs\ProcesarCancionPanal;
use App\Models\PanalCancion;
use App\Models\PanalModelo;
use App\Models\PanalTema;
use App\Services\PanalRitmico\BuscadorSpotify;
use App\Services\PanalRitmico\PortadaPropia;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use App\Services\PanalRitmico\ProcesadorException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Panal Rítmico: subir una canción y ver en qué va su nivel.
 *
 * Solo para Administrador y Superadmin (ver SoloAdministradoresPanal): todas
 * las personas del equipo ven y administran todas las canciones. El
 * procesamiento no ocurre aquí: se encola y lo hace el servicio aparte
 * (ver ProcesarCancionPanal).
 */
class PanalRitmicoController extends Controller
{
    public function index(Request $request)
    {
        $modelos = PanalModelo::with(['user', 'usos.tema'])->withCount('usos')->latest()->get();

        return view('panal-ritmico.index', [
            'canciones' => $this->todas(),
            'formatos'  => config('panal-ritmico.formatos'),
            'maxMb'     => intdiv(config('panal-ritmico.max_kb'), 1024),
            // Sección «Escenarios personalizados» (ver PanalModelosController).
            'modelos'   => $modelos,
            // Solo los que ya tienen su .glb pueden ponerse en un tema.
            'modelosListos' => $modelos->filter(fn (PanalModelo $m) => $m->listo())->values(),
            'temas'     => PanalTema::with('objetos.modelo')->orderBy('nombre')->get(),
            'roles'     => PanalTema::ROLES,
            'modelosMaxMb'  => intdiv((int) config('panal-ritmico.modelos_max_kb'), 1024),
            'modelosMaxTri' => (int) config('panal-ritmico.modelos_max_triangulos'),
            'modelosOrigenMaxMb' => intdiv((int) config('panal-ritmico.modelos_origen_max_kb'), 1024),
            'modelosFormatos' => (array) config('panal-ritmico.modelos_formatos_conversion'),
        ]);
    }

    /**
     * Las dos listas del usuario ya dibujadas, para refrescar los estados sin
     * recargar la página: las últimas 5 (pestaña «Subir») y todas («Mis canciones»).
     */
    public function estado(Request $request)
    {
        $todas = $this->todas();
        $pendientes = $todas->contains(fn (PanalCancion $c) => $c->pendiente());

        return response()->json([
            'total'      => $todas->count(),
            'pendientes' => $pendientes,
            'recientes'  => view('panal-ritmico._lista', ['canciones' => $todas->take(5), 'pendientes' => $pendientes])->render(),
            'todas'      => view('panal-ritmico._lista', ['canciones' => $todas, 'pendientes' => $pendientes])->render(),
        ]);
    }

    /**
     * Buscar una canción en Spotify solo para rellenar el título y el artista.
     *
     * Usa una app de Spotify (identificador y secreto del .env); nada explícito.
     * No baja ni guarda audio: Spotify no lo entrega, así que el archivo de la
     * canción se sigue subiendo aparte.
     */
    public function buscar(Request $request, BuscadorSpotify $spotify)
    {
        try {
            $resultados = $spotify->buscar((string) $request->query('q', ''));
        } catch (ProcesadorException $e) {
            return response()->json(['mensaje' => $e->getMessage()], 503);
        }

        return response()->json(['resultados' => $resultados]);
    }

    /**
     * Sube una o varias canciones. Cada una puede traer su título, su artista y
     * la portada elegida en Spotify; si no, el título sale del nombre del archivo.
     * (Se acepta también el formato de antes: un solo campo `archivo`.)
     */
    public function store(Request $request)
    {
        $formatos = config('panal-ritmico.formatos');
        $max = config('panal-ritmico.max_kb');
        $mensajeDe = fn (string $campo) => [
            "$campo.archivo.required"   => 'Elige el archivo de la canción.',
            "$campo.archivo.max"        => 'La canción pesa demasiado: el máximo es ' . intdiv($max, 1024) . ' MB.',
            "$campo.archivo.extensions" => 'Ese formato no sirve. Usa ' . strtoupper(implode(', ', $formatos)) . '.',
            "$campo.portada.regex"      => 'Esa portada no es de Spotify.',
            "$campo.imagen.image"       => 'La portada propia tiene que ser una imagen.',
            "$campo.imagen.mimes"       => 'La portada propia debe ser JPG, PNG o WebP.',
            "$campo.imagen.max"         => 'La portada propia pesa demasiado (máximo 2 MB).',
        ];
        $archivo = ['required', 'file', 'max:' . $max, 'extensions:' . implode(',', $formatos)];
        // La portada solo puede ser una imagen de Spotify: no se acepta cualquier dirección.
        $portada = ['nullable', 'string', 'max:500', 'regex:#^https://i\.scdn\.co/image/[A-Za-z0-9]+$#'];
        $imagen = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];

        if ($request->hasFile('archivo')) {
            $datos = $request->validate([
                'archivo' => $archivo,
                'titulo'  => ['nullable', 'string', 'max:150'],
                'artista' => ['nullable', 'string', 'max:150'],
                'portada' => $portada,
                'imagen'  => $imagen,
            ], [
                'archivo.required'   => 'Elige el archivo de la canción.',
                'archivo.max'        => 'La canción pesa demasiado: el máximo es ' . intdiv($max, 1024) . ' MB.',
                'archivo.extensions' => 'Ese formato no sirve. Usa ' . strtoupper(implode(', ', $formatos)) . '.',
                'portada.regex'      => 'Esa portada no es de Spotify.',
                'imagen.image'       => 'La portada propia tiene que ser una imagen.',
                'imagen.mimes'       => 'La portada propia debe ser JPG, PNG o WebP.',
                'imagen.max'         => 'La portada propia pesa demasiado (máximo 2 MB).',
            ]);
            $items = [['archivo' => $request->file('archivo'), 'imagen' => $request->file('imagen')] + $datos];
        } else {
            $datos = $request->validate([
                'canciones'            => ['required', 'array', 'min:1', 'max:10'],
                'canciones.*.archivo'  => $archivo,
                'canciones.*.titulo'   => ['nullable', 'string', 'max:150'],
                'canciones.*.artista'  => ['nullable', 'string', 'max:150'],
                'canciones.*.portada'  => $portada,
                'canciones.*.imagen'   => $imagen,
            ], $mensajeDe('canciones.*') + ['canciones.required' => 'Elige el archivo de la canción.']);
            $items = array_map(
                fn ($i) => ['archivo' => $request->file("canciones.$i.archivo"), 'imagen' => $request->file("canciones.$i.imagen")] + $datos['canciones'][$i],
                array_keys($datos['canciones']),
            );
        }

        // El mismo archivo exacto no se acepta dos veces (para volver a procesar una canción está «Regenerar»).
        $vistas = [];
        foreach ($items as &$item) {
            $nombre = $item['archivo']->getClientOriginalName();
            $item['huella'] = sha1_file($item['archivo']->getRealPath());

            if (isset($vistas[$item['huella']])) {
                throw ValidationException::withMessages(['archivo' => '«' . $nombre . '» está repetida en esta subida: es el mismo archivo.']);
            }
            $vistas[$item['huella']] = true;

            if ($ya = PanalCancion::where('huella', $item['huella'])->first()) {
                throw ValidationException::withMessages(['archivo' => '«' . $nombre . '» ya está subida como «' . $ya->titulo . '». Si quieres volver a procesarla, usa «Regenerar».']);
            }
        }
        unset($item);

        $creadas = array_map(fn (array $item) => $this->guardar($request, $item), $items);

        $mensaje = count($creadas) === 1
            ? '«' . $creadas[0]->titulo . '» entró a la cola. Cuando esté lista aparecerá aquí.'
            : count($creadas) . ' canciones entraron a la cola. Cuando estén listas aparecerán aquí.';

        // La página sube con JavaScript (para mostrar el avance): responde en JSON.
        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $mensaje], 201);
        }

        return redirect()->route('panal.index')->with('status', $mensaje);
    }

    /** @param array{archivo: \Illuminate\Http\UploadedFile, titulo?: ?string, artista?: ?string, portada?: ?string} $item */
    private function guardar(Request $request, array $item): PanalCancion
    {
        $archivo = $item['archivo'];
        $nombre = $archivo->getClientOriginalName();

        // Cada canción en su carpeta: el audio, las pistas y el nivel juntos.
        $ruta = $archivo->storeAs(
            config('panal-ritmico.carpeta') . '/' . $request->user()->id . '/' . Str::uuid(),
            'original.' . strtolower($archivo->getClientOriginalExtension()),
            config('panal-ritmico.disco'),
        );

        $cancion = PanalCancion::create([
            'user_id'        => $request->user()->id,
            'titulo'         => filled($item['titulo'] ?? null)
                ? trim($item['titulo'])
                : Str::limit(pathinfo($nombre, PATHINFO_FILENAME), 150, ''),
            'artista'        => filled($item['artista'] ?? null) ? trim($item['artista']) : null,
            'portada_url'    => filled($item['portada'] ?? null) ? $item['portada'] : null,
            'huella'         => $item['huella'] ?? null,
            'archivo_nombre' => Str::limit($nombre, 250, ''),
            'tamano_bytes'   => $archivo->getSize(),
            'ruta_audio'     => $ruta,
            'estado'         => PanalCancion::EN_COLA,
        ]);

        if (($item['imagen'] ?? null) instanceof UploadedFile) {
            $cancion->update(['portada_ruta' => PortadaPropia::guardar($item['imagen'], $cancion->carpeta())]);
        }

        ProcesarCancionPanal::dispatch($cancion);

        return $cancion;
    }

    /**
     * El audio de una canción, para escucharla antes de elegirla.
     *
     * Cualquier administrador la oye, esté lista o no. Se sirve con soporte de
     * rangos para poder adelantar la canción en el reproductor.
     */
    public function audio(Request $request, PanalCancion $cancion)
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        abort_unless($disco->exists($cancion->ruta_audio), 404);

        return response()->file($disco->path($cancion->ruta_audio));
    }

    /** Oculta una canción del juego (sigue en la página) o la vuelve a mostrar. */
    public function visibilidad(Request $request, PanalCancion $cancion)
    {
        $cancion->update(['oculta' => $request->boolean('oculta')]);

        return redirect()->to(route('panal.index') . '#canciones');
    }

    /** Corrige el título, el artista o la portada de una canción ya cargada (no toca su nivel). */
    public function actualizar(Request $request, PanalCancion $cancion)
    {
        $datos = $request->validate([
            'titulo'  => ['required', 'string', 'max:150'],
            'artista' => ['nullable', 'string', 'max:150'],
            'portada' => ['nullable', 'string', 'max:500', 'regex:#^https://i\.scdn\.co/image/[A-Za-z0-9]+$#'],
            'quitar_propia' => ['nullable', 'boolean'],
        ], [
            'titulo.required' => 'Escribe el título de la canción.',
            'titulo.max'      => 'El título es demasiado largo (máximo 150 letras).',
            'artista.max'     => 'El artista es demasiado largo (máximo 150 letras).',
            'portada.regex'   => 'Esa portada no es de Spotify.',
        ]);

        $cambios = [
            'titulo'  => trim($datos['titulo']),
            'artista' => filled($datos['artista'] ?? null) ? trim($datos['artista']) : null,
        ];

        // La portada solo cambia si viene en la petición (vacía = quitarla).
        if ($request->has('portada')) {
            $cambios['portada_url'] = filled($datos['portada'] ?? null) ? $datos['portada'] : null;
        }

        // Quitar la portada propia: vuelve la de Spotify (si hay).
        if ($request->boolean('quitar_propia') && filled($cancion->portada_ruta)) {
            PortadaPropia::borrar($cancion->portada_ruta);
            $cambios['portada_ruta'] = null;
        }

        $cancion->update($cambios);

        return response()->json(['mensaje' => '«' . $cancion->titulo . '» se actualizó.']);
    }

    /** Sube (o reemplaza) la portada propia de una canción. */
    public function subirPortada(Request $request, PanalCancion $cancion)
    {
        $request->validate(['imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']], [
            'imagen.required' => 'Elige una imagen.',
            'imagen.image'    => 'La portada propia tiene que ser una imagen.',
            'imagen.mimes'    => 'La portada propia debe ser JPG, PNG o WebP.',
            'imagen.max'      => 'La portada propia pesa demasiado (máximo 2 MB).',
        ]);

        $cancion->update(['portada_ruta' => PortadaPropia::guardar($request->file('imagen'), $cancion->carpeta(), $cancion->portada_ruta)]);

        return response()->json(['mensaje' => 'La portada de «' . $cancion->titulo . '» se actualizó.']);
    }

    /** La portada propia, para mostrarla en la página (solo administradores). */
    public function portada(PanalCancion $cancion)
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));

        abort_unless(filled($cancion->portada_ruta) && $disco->exists($cancion->portada_ruta), 404);

        return $disco->response($cancion->portada_ruta, null, [
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Vuelve a generar el nivel de una canción que ya estaba lista, con la versión
     * actual del generador. Mientras tanto no se ofrece en el juego; si algo falla
     * queda con error y se puede reintentar (los niveles anteriores siguen en disco
     * hasta que lleguen los nuevos).
     */
    public function regenerar(Request $request, PanalCancion $cancion)
    {
        $this->volverAProcesar($cancion);

        return redirect()->to(route('panal.index') . '#canciones');
    }

    /** Lo mismo para todas las que están listas: para cuando cambia el generador. */
    public function regenerarTodas(Request $request)
    {
        PanalCancion::where('estado', PanalCancion::LISTO)->get()->each(fn (PanalCancion $c) => $this->volverAProcesar($c));

        return redirect()->to(route('panal.index') . '#canciones');
    }

    private function volverAProcesar(PanalCancion $cancion): void
    {
        if ($cancion->estado !== PanalCancion::LISTO) {
            return;
        }

        // `regenerando`: el juego sigue ofreciendo la canción con sus niveles de ahora hasta que lleguen los nuevos.
        $cancion->update(['estado' => PanalCancion::EN_COLA, 'regenerando' => true, 'motivo' => null, 'detalle' => null, 'fase' => null, 'procesador_id' => null]);
        ProcesarCancionPanal::dispatch($cancion);
    }

    public function reintentar(Request $request, PanalCancion $cancion)
    {
        if ($cancion->estado === PanalCancion::ERROR) {
            $cancion->update(['estado' => PanalCancion::EN_COLA, 'motivo' => null, 'detalle' => null, 'fase' => null, 'procesador_id' => null]);
            ProcesarCancionPanal::dispatch($cancion);
        }

        return redirect()->route('panal.index');
    }

    public function destroy(Request $request, PanalCancion $cancion, ProcesadorDeCanciones $procesador)
    {
        // Si el procesador todavía la guardaba, también se le pide que la borre.
        if (filled($cancion->procesador_id) && ! $procesador->simulado()) {
            $procesador->borrar($cancion->procesador_id);
        }

        // Borra la carpeta entera: audio, pistas y nivel.
        Storage::disk(config('panal-ritmico.disco'))->deleteDirectory($cancion->carpeta());
        $titulo = $cancion->titulo;
        $cancion->delete();

        return redirect()->route('panal.index')->with('status', '«' . $titulo . '» se borró.');
    }

    /** Todas las canciones del equipo, de la más nueva a la más vieja, con quién la subió. */
    private function todas()
    {
        return PanalCancion::with('user')->latest()->get();
    }
}
