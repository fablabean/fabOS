<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PanalCancion;
use Illuminate\Support\Facades\Http;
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
                    // Para quien muestra el título y el artista por separado (el juego, con su lista con portadas).
                    'cancion'  => $c->titulo,
                    'artista'  => $c->artista,
                    'portada'  => $this->urlPortada($c),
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

    /**
     * La portada de la canción: la propia del equipo o, si no hay, la de Spotify. Se sirve desde
     * aquí (con el token del visor) para que las gafas no hablen con ningún sitio externo; la de
     * Spotify se baja una vez y se guarda junto a la canción.
     */
    public function portada(string $cancion)
    {
        $c = $this->lista($cancion);
        $disco = Storage::disk(config('panal-ritmico.disco'));
        $cabeceras = ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff'];

        if (filled($c->portada_ruta) && $disco->exists($c->portada_ruta)) {
            return $disco->response($c->portada_ruta, null, $cabeceras);
        }

        abort_unless($this->esDeSpotify($c->portada_url), 404, 'Esta canción no tiene portada.');

        $copia = $c->carpeta() . '/portada_spotify_' . substr(sha1((string) $c->portada_url), 0, 8) . '.jpg';

        if (! $disco->exists($copia)) {
            $r = Http::timeout(10)->get($c->portada_url);
            abort_unless($r->successful() && str_starts_with((string) $r->header('Content-Type'), 'image/') && strlen($r->body()) < 2_000_000, 404, 'No se pudo traer la portada.');
            $disco->put($copia, $r->body());
        }

        return $disco->response($copia, null, $cabeceras);
    }

    public function audio(string $cancion)
    {
        $c = $this->lista($cancion);

        return $this->archivo($c->carpeta() . '/audio.ogg', 'audio/ogg');
    }

    private function esDeSpotify(?string $url): bool
    {
        return filled($url) && preg_match('#^https://i\.scdn\.co/image/[A-Za-z0-9]+$#', $url) === 1;
    }

    /** Dirección de la portada para las gafas ('' si la canción no tiene). */
    private function urlPortada(PanalCancion $c): string
    {
        if (blank($c->portada_ruta) && ! $this->esDeSpotify($c->portada_url)) {
            return '';
        }

        return route('api.panal.portada', ['cancion' => $c->id, 'v' => dechex(crc32($c->portada_ruta . '|' . $c->portada_url))]);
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
