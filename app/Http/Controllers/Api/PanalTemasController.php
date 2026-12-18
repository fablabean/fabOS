<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PanalTema;
use App\Models\PanalTemaModelo;
use Illuminate\Support\Facades\Storage;

/**
 * Los temas de pista del Panal Rítmico, para las gafas.
 *
 * El juego guarda cada tema en persistentDataPath/Temas/<id>/: el tema.json (lo que
 * devuelve `tema`, con la forma de TemaPista.DatosTema) y los .glb que nombra. Con
 * `version` sabe si lo que tiene guardado sigue al día.
 */
class PanalTemasController extends Controller
{
    public function index()
    {
        return response()->json(
            PanalTema::with('objetos.modelo')->where('oculto', false)->orderBy('nombre')->get()
                ->filter(fn (PanalTema $t) => $t->visibleEnJuego())
                ->map(fn (PanalTema $t) => [
                    'id'       => 'fabos-' . $t->id,
                    'tema'     => (string) $t->id,
                    'nombre'   => $t->nombre,
                    'version'  => $t->version(),
                    'roles'    => $t->objetos->pluck('rol')->values(),
                    'bytes'    => (int) $t->objetos->unique('panal_modelo_id')->sum(fn (PanalTemaModelo $o) => $o->modelo->tamano_bytes),
                    'datos'    => route('api.panal.tema', ['tema' => $t->id]),
                    'archivos' => $t->objetos->unique('panal_modelo_id')->map(fn (PanalTemaModelo $o) => [
                        'archivo' => $o->modelo->archivoEnGafas(),
                        'url'     => route('api.panal.tema.modelo', ['tema' => $t->id, 'archivo' => $o->modelo->archivoEnGafas()]),
                        'bytes'   => $o->modelo->tamano_bytes,
                    ])->values(),
                ])
                ->values(),
        );
    }

    /** El tema.json tal cual lo guarda el juego, más la versión. */
    public function tema(string $tema)
    {
        $t = $this->visible($tema);
        $t->registrarDescarga(); // así descargan o actualizan un escenario las gafas

        return response()->json($t->datosParaJuego() + ['version' => $t->version()]);
    }

    /** Un .glb del tema, por el nombre que tiene en el tema.json. */
    public function modelo(string $tema, string $archivo)
    {
        $t = $this->visible($tema);
        $objeto = $t->objetos->first(fn (PanalTemaModelo $o) => $o->modelo->archivoEnGafas() === $archivo);
        abort_if($objeto === null, 404, 'Ese modelo no es de este tema.');

        $disco = Storage::disk(config('panal-ritmico.disco'));
        abort_unless($disco->exists($objeto->modelo->ruta), 409, 'El archivo del modelo no está disponible.');

        return $disco->response($objeto->modelo->ruta, $archivo, [
            'Content-Type'  => 'model/gltf-binary',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function visible(string $id): PanalTema
    {
        abort_unless(ctype_digit($id), 404, 'Tema no encontrado.');

        $t = PanalTema::with('objetos.modelo')->find($id);
        abort_unless($t !== null && $t->visibleEnJuego(), 404, 'Tema no encontrado.');

        return $t;
    }
}
