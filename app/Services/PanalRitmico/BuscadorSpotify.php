<?php

namespace App\Services\PanalRitmico;

use App\Support\SpotifyDelParlante;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Panal Rítmico: buscar una canción en Spotify solo para conocer sus datos
 * (título, artista, portada, duración). No toca audio.
 *
 * Usa el acceso «de aplicación» de Spotify: basta el identificador y el secreto
 * de una app de developer.spotify.com, sin cuenta Premium ni iniciar sesión
 * (a diferencia de la rocola del Parlante). Las credenciales salen del .env
 * (PANAL_SPOTIFY_CLIENT_ID y PANAL_SPOTIFY_CLIENT_SECRET) o, si no están, de
 * las que ya tenga configuradas el Parlante. Lo explícito no se muestra.
 */
class BuscadorSpotify
{
    private const ACCESO_EN_CACHE = 'panal.spotify.acceso';

    /**
     * @return array<int, array{titulo:string, artista:string, portada:?string, duracion:int, explicita:bool}>
     *
     * @throws ProcesadorException  si falta configurar Spotify o no responde
     */
    public function buscar(string $texto): array
    {
        $texto = trim($texto);

        if (mb_strlen($texto) < 2) {
            return [];
        }

        $r = Http::withToken($this->acceso())->timeout(15)->get('https://api.spotify.com/v1/search', [
            'q'      => mb_substr($texto, 0, 100),
            'type'   => 'track',
            'limit'  => 10,
            'market' => config('panal-ritmico.spotify_mercado'),
        ]);

        if ($r->status() === 401) {
            Cache::forget(self::ACCESO_EN_CACHE); // el acceso venció: la próxima vez se pide otro
        }

        if (! $r->successful()) {
            throw new ProcesadorException('Spotify no respondió (' . $r->status() . '). Intenta en un momento.');
        }

        return collect($r->json('tracks.items') ?? [])
            ->map(fn (array $t) => [
                'titulo'   => (string) ($t['name'] ?? ''),
                'artista'  => collect($t['artists'] ?? [])->pluck('name')->implode(', '),
                'portada'  => $this->portada($t['album']['images'] ?? []),
                'duracion' => intdiv((int) ($t['duration_ms'] ?? 0), 1000),
                'explicita' => ! empty($t['explicit']),
            ])
            ->take(10)
            ->values()
            ->all();
    }

    private function acceso(): string
    {
        $cliente = config('panal-ritmico.spotify_cliente') ?: SpotifyDelParlante::cliente();
        $secreto = config('panal-ritmico.spotify_secreto') ?: SpotifyDelParlante::secreto();

        if (blank($cliente) || blank($secreto)) {
            throw new ProcesadorException(
                'Falta configurar Spotify: pon PANAL_SPOTIFY_CLIENT_ID y PANAL_SPOTIFY_CLIENT_SECRET en el .env.'
            );
        }

        return Cache::remember(self::ACCESO_EN_CACHE, now()->addMinutes(50), function () use ($cliente, $secreto) {
            $r = Http::asForm()->withBasicAuth($cliente, $secreto)->timeout(15)
                ->post('https://accounts.spotify.com/api/token', ['grant_type' => 'client_credentials']);

            if (! $r->successful() || blank($r->json('access_token'))) {
                throw new ProcesadorException('Spotify no aceptó el identificador y el secreto. Revísalos en el .env.');
            }

            return (string) $r->json('access_token');
        });
    }

    /** La más pequeña que no sea diminuta: 300 px va bien en la lista. */
    private function portada(array $imagenes): ?string
    {
        return collect($imagenes)->sortBy('width')->first(fn ($i) => ($i['width'] ?? 0) >= 64)['url']
            ?? ($imagenes[0]['url'] ?? null);
    }
}
