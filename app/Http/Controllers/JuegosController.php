<?php

namespace App\Http\Controllers;

use App\Services\Qr\QrRenderer;
use Illuminate\Support\Str;

/**
 * La sección de juegos del sitio (/juegos).
 *
 * No confundir con JuegoController, que son los recorridos gamificados de
 * /juego: aquí van juegos para jugar en el laboratorio o en cualquier parte,
 * cada uno con su propio servidor (ver docs/JUEGOS.md).
 */
class JuegosController extends Controller
{
    public function index(QrRenderer $qr)
    {
        $juegos = collect(config('juegos'))->map(function (array $juego, string $slug) use ($qr) {
            $url = $this->direccion($juego['url']);

            return $juego + [
                'slug'    => $slug,
                'enlace'  => $url,
                'qr'      => $qr->svg($url, 132),
            ];
        });

        return view('publico.juegos', ['juegos' => $juegos]);
    }

    /**
     * El QR para unirse a una sala: lo pide el lobby del juego.
     *
     * Solo para juegos de la lista y códigos con la forma de los suyos, para
     * que la dirección no sirva para fabricar un QR de cualquier cosa con el
     * dominio del laboratorio.
     */
    public function qrDeSala(QrRenderer $qr, string $juego, string $sala)
    {
        $ficha = config("juegos.{$juego}");
        abort_unless(is_array($ficha) && preg_match('/^' . $ficha['sala'] . '$/', $sala), 404);

        $svg = $qr->svg($this->direccion($ficha['url']) . '?sala=' . $sala, 240);

        return response($svg, 200, [
            'Content-Type'  => 'image/svg+xml',
            // La sala dura lo que dure la partida; el dibujo de un código no
            // cambia nunca, así que se puede guardar sin miedo.
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** La dirección completa: un QR con una ruta relativa no abre nada. */
    private function direccion(string $url): string
    {
        if (Str::startsWith($url, ['http://', 'https://'])) {
            return $url;
        }

        // url() quita la barra final, y sin ella el juego tiene que redirigir
        // antes de abrir: un salto más para cada celular que escanea.
        return url($url) . (Str::endsWith($url, '/') ? '/' : '');
    }
}
