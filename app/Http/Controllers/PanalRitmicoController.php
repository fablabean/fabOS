<?php

namespace App\Http\Controllers;

use App\Jobs\ProcesarCancionPanal;
use App\Models\PanalCancion;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Panal Rítmico: subir una canción y ver en qué va su nivel.
 *
 * Cada persona ve solo las suyas. El procesamiento no ocurre aquí: se encola
 * y lo hace el servicio aparte (ver ProcesarCancionPanal).
 */
class PanalRitmicoController extends Controller
{
    public function index(Request $request)
    {
        return view('panal-ritmico.index', [
            'canciones' => $this->delUsuario($request),
            // Lo que ven las gafas: todas las listas, de cualquier persona.
            'catalogo'  => PanalCancion::with('user')->where('estado', PanalCancion::LISTO)->latest()->get(),
            'formatos'  => config('panal-ritmico.formatos'),
            'maxMb'     => intdiv(config('panal-ritmico.max_kb'), 1024),
        ]);
    }

    /** Solo la lista, para refrescar los estados sin recargar la página. */
    public function estado(Request $request)
    {
        return view('panal-ritmico._lista', ['canciones' => $this->delUsuario($request)]);
    }

    public function store(Request $request)
    {
        $formatos = config('panal-ritmico.formatos');

        $datos = $request->validate([
            'archivo' => ['required', 'file', 'max:' . config('panal-ritmico.max_kb'), 'extensions:' . implode(',', $formatos)],
            'titulo'  => ['nullable', 'string', 'max:150'],
            'artista' => ['nullable', 'string', 'max:150'],
        ], [
            'archivo.required'   => 'Elige el archivo de la canción.',
            'archivo.max'        => 'La canción pesa demasiado: el máximo es ' . intdiv(config('panal-ritmico.max_kb'), 1024) . ' MB.',
            'archivo.extensions' => 'Ese formato no sirve. Usa ' . strtoupper(implode(', ', $formatos)) . '.',
        ]);

        $archivo = $request->file('archivo');
        $nombre = $archivo->getClientOriginalName();

        // Cada canción en su carpeta: el audio, las pistas y el nivel juntos.
        $ruta = $archivo->storeAs(
            config('panal-ritmico.carpeta') . '/' . $request->user()->id . '/' . Str::uuid(),
            'original.' . strtolower($archivo->getClientOriginalExtension()),
            config('panal-ritmico.disco'),
        );

        $cancion = PanalCancion::create([
            'user_id'        => $request->user()->id,
            'titulo'         => filled($datos['titulo'] ?? null)
                ? trim($datos['titulo'])
                : Str::limit(pathinfo($nombre, PATHINFO_FILENAME), 150, ''),
            'artista'        => filled($datos['artista'] ?? null) ? trim($datos['artista']) : null,
            'archivo_nombre' => Str::limit($nombre, 250, ''),
            'tamano_bytes'   => $archivo->getSize(),
            'ruta_audio'     => $ruta,
            'estado'         => PanalCancion::EN_COLA,
        ]);

        ProcesarCancionPanal::dispatch($cancion);

        return redirect()->route('panal.index')
            ->with('status', '«' . $cancion->titulo . '» entró a la cola. Cuando esté lista aparecerá aquí.');
    }

    public function reintentar(Request $request, PanalCancion $cancion)
    {
        $this->deEsteUsuario($request, $cancion);

        if ($cancion->estado === PanalCancion::ERROR) {
            $cancion->update(['estado' => PanalCancion::EN_COLA, 'motivo' => null, 'detalle' => null, 'procesador_id' => null]);
            ProcesarCancionPanal::dispatch($cancion);
        }

        return redirect()->route('panal.index');
    }

    public function destroy(Request $request, PanalCancion $cancion, ProcesadorDeCanciones $procesador)
    {
        $this->deEsteUsuario($request, $cancion);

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

    private function delUsuario(Request $request)
    {
        return PanalCancion::where('user_id', $request->user()->id)->latest()->get();
    }

    /** Las canciones de otra persona no existen: 404, no 403. */
    private function deEsteUsuario(Request $request, PanalCancion $cancion): void
    {
        abort_unless($cancion->user_id === $request->user()->id, 404);
    }
}
