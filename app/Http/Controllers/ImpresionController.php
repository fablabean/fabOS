<?php

namespace App\Http\Controllers;

use App\Models\TrabajoDeImpresion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Impresión y escaneo desde Mi cuenta, y la descarga de lo escaneado.
 *
 * La página es la misma pieza que en el panel (App\Livewire\ImpresionYEscaneo);
 * aquí solo se le pone el marco del sitio.
 */
class ImpresionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->puedeUsarLaImpresora(), 403);

        return view('impresion.index');
    }

    /**
     * Un archivo escaneado, solo para su dueño.
     *
     * Lo ajeno responde 404 y no 403: decir «existe pero no es tuyo» ya es
     * contar algo. Se descarga siempre como adjunto, con el nombre bonito,
     * aunque en el disco tenga uno aleatorio.
     */
    public function descargar(Request $request, TrabajoDeImpresion $trabajo, int $indice)
    {
        abort_unless($trabajo->laPuedeVer($request->user()), 404);
        abort_if($trabajo->archivos_borrados_at !== null, 410, 'Este archivo ya se borró del laboratorio.');

        $resultado = ($trabajo->resultados ?? [])[$indice] ?? null;
        abort_unless(is_array($resultado) && isset($resultado['archivo']), 404);

        $disco = Storage::disk('local');
        // Solo de la carpeta de esta solicitud: la ruta viene de la base, pero no se confía a ciegas.
        abort_unless(str_starts_with($resultado['archivo'], 'impresion/' . $trabajo->codigo . '/'), 404);
        abort_unless($disco->exists($resultado['archivo']), 404);

        $nombre = str_replace(['/', '\\', '"'], '', (string) ($resultado['nombre'] ?? basename($resultado['archivo'])));

        return $disco->download($resultado['archivo'], $nombre, [
            'Content-Type' => $resultado['mime'] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
