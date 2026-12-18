<?php

namespace App\Http\Controllers;

use App\Models\PanalCancion;
use App\Services\PanalRitmico\EditorDeNiveles;
use App\Services\PanalRitmico\EditorDeNivelesException;
use App\Services\PanalRitmico\ProcesadorException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Panal Rítmico, «Editar niveles»: la pantalla donde se ve la ruta de una
 * canción (qué abeja aparece, cuándo y por qué sonido), se modifica a mano, se
 * guarda con nombre y se pone en el juego.
 *
 * La pantalla (`/panal-ritmico/editor`) habla con la API de abajo
 * (`/panal-ritmico/editor/api/...`), que lee y escribe los niveles en el disco
 * de fabOS —de donde descargan las gafas— y no en el procesador. Mismo acceso
 * que la página de las canciones: Administrador y Superadmin.
 *
 * Los errores salen como `{"detail": "..."}`, que es lo que lee la pantalla.
 */
class PanalEditorNivelesController extends Controller
{
    public function __construct(private EditorDeNiveles $editor)
    {
    }

    public function pagina(Request $request)
    {
        $inicial = (string) $request->query('cancion', '');

        return view('panal-ritmico.editor', [
            'inicial' => ctype_digit($inicial) ? $inicial : '',
            'base'    => url('/panal-ritmico/editor/api') . '/',
            'audio'   => url('/panal-ritmico/__ID__/audio'),
        ]);
    }

    /** Las canciones listas, también las ocultas del juego: editar un nivel no debería exigir mostrarla. */
    public function canciones(): JsonResponse
    {
        return response()->json(
            PanalCancion::where('estado', PanalCancion::LISTO)
                ->orderBy('titulo')
                ->get()
                ->map(fn (PanalCancion $c) => [
                    'id'       => (string) $c->id,
                    'titulo'   => $c->artista ? $c->artista . ' - ' . $c->titulo : $c->titulo,
                    'estado'   => 'listo',
                    'duracion' => (float) ($c->duracion_seg ?? 0),
                ])
                ->values(),
        );
    }

    /** El nivel que bajan las gafas; con `?generado=1`, el que hizo el generador. */
    public function nivel(Request $request, PanalCancion $cancion, string $dificultad)
    {
        return $this->atender(fn () => $this->json(
            $this->editor->nivel($this->lista($cancion), $dificultad, $request->boolean('generado')),
        ));
    }

    public function rutas(PanalCancion $cancion)
    {
        return $this->atender(fn () => response()->json($this->editor->rutas($this->lista($cancion))));
    }

    public function ruta(PanalCancion $cancion, string $nombre)
    {
        return $this->atender(fn () => $this->json($this->editor->ruta($this->lista($cancion), $nombre)));
    }

    public function guardar(Request $request, PanalCancion $cancion, string $nombre)
    {
        return $this->atender(fn () => response()->json(
            $this->editor->guardar($this->lista($cancion), $nombre, (string) $request->getContent()),
        ));
    }

    public function borrar(PanalCancion $cancion, string $nombre)
    {
        return $this->atender(function () use ($cancion, $nombre) {
            $this->editor->borrar($this->lista($cancion), $nombre);

            return response()->json(['borrada' => $nombre]);
        });
    }

    public function usar(PanalCancion $cancion, string $nombre)
    {
        return $this->atender(fn () => response()->json($this->editor->usar($this->lista($cancion), $nombre)));
    }

    public function restaurar(PanalCancion $cancion, string $dificultad)
    {
        return $this->atender(fn () => response()->json($this->editor->restaurar($this->lista($cancion), $dificultad)));
    }

    /** Solo las canciones terminadas tienen niveles que editar. */
    private function lista(PanalCancion $cancion): PanalCancion
    {
        if ($cancion->estado !== PanalCancion::LISTO) {
            throw new EditorDeNivelesException('La canción todavía no está lista.', 409);
        }

        return $cancion;
    }

    private function json(string $contenido): Response
    {
        return response($contenido, 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    private function atender(callable $accion)
    {
        try {
            return $accion();
        } catch (EditorDeNivelesException $e) {
            return $this->detalle($e->getMessage(), $e->codigo);
        } catch (ProcesadorException $e) {
            return $this->detalle($e->getMessage(), 503);
        } catch (ConnectionException) {
            return $this->detalle('No se pudo hablar con el procesador: sin él no se puede revisar la ruta.', 503);
        } catch (RequestException $e) {
            return $this->detalle('El procesador falló al revisar la ruta (' . $e->response->status() . ').', 502);
        }
    }

    private function detalle(string $texto, int $codigo): JsonResponse
    {
        return response()->json(['detail' => $texto], $codigo);
    }
}
