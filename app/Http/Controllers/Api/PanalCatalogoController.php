<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PanalCancion;
use Illuminate\Support\Facades\Storage;

/**
 * El catálogo de canciones del Panal Rítmico, para las gafas.
 *
 * Todas las canciones listas y no ocultas, de cualquier persona: las gafas ven el catálogo
 * completo y cada quien elige. Responde con la forma del servidor de canciones
 * del PC (campos `id`, `titulo`, `estado`, `bpm`, `duracion`), que es la que ya
 * entiende CatalogoCanciones.cs del juego.
 */
class PanalCatalogoController extends Controller
{
    public function salud()
    {
        return response()->json(['ok' => true, 'servicio' => 'panal']);
    }

    public function index()
    {
        return response()->json(
            PanalCancion::where(fn ($q) => $q->where('estado', PanalCancion::LISTO)->orWhere('regenerando', true))
                ->where('oculta', false)
                ->latest()
                ->get()
                ->map(fn (PanalCancion $c) => [
                    'id'       => (string) $c->id,
                    'titulo'   => $c->artista ? $c->artista . ' - ' . $c->titulo : $c->titulo,
                    'artista'  => $c->artista,
                    'estado'   => 'listo',
                    'mensaje'  => '',
                    'bpm'      => $c->bpm === null ? 0 : (float) $c->bpm,
                    'duracion' => (float) ($c->duracion_seg ?? 0),
                ])
                ->values(),
        );
    }

    public function nivel(string $cancion, string $dificultad)
    {
        $c = $this->lista($cancion);

        return $this->archivo($c->carpeta() . "/nivel_{$dificultad}.json", 'application/json');
    }

    public function audio(string $cancion)
    {
        $c = $this->lista($cancion);

        return $this->archivo($c->carpeta() . '/audio.ogg', 'audio/ogg');
    }

    /** Solo las que ya están listas: las demás, para las gafas, no existen todavía. */
    private function lista(string $id): PanalCancion
    {
        abort_unless(ctype_digit($id), 404, 'Canción no encontrada.');

        $c = PanalCancion::find($id);
        abort_if($c === null, 404, 'Canción no encontrada.');
        // Regenerándose, la canción sigue disponible con los niveles anteriores.
        abort_unless($c->estado === PanalCancion::LISTO || $c->regenerando, 409, 'La canción todavía no está lista.');
        abort_if($c->oculta, 404, 'Canción no encontrada.');

        return $c;
    }

    private function archivo(string $ruta, string $tipo)
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));

        abort_unless($disco->exists($ruta), 409, 'Ese archivo de la canción no está disponible.');

        return $disco->response($ruta, null, ['Content-Type' => $tipo]);
    }
}
