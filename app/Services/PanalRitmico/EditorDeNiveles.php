<?php

namespace App\Services\PanalRitmico;

use App\Models\PanalCancion;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Editar los niveles de una canción: guardar rutas con nombre, ponerlas en el
 * juego y volver al nivel generado.
 *
 * Todo vive en el disco de fabOS, junto a la canción, que es de donde descargan
 * las gafas:
 *
 *   <carpeta>/nivel_<dif>.json            el que bajan las gafas (el generado o una ruta puesta en uso)
 *   <carpeta>/nivel_<dif>_generado.json   el generado, guardado la primera vez que se pone una ruta en uso
 *   <carpeta>/rutas/<nombre>.json         las rutas que se guardaron
 *
 * Normalizar un nivel editado (orden, casillas, conteos, patrones de bomba) y
 * revisar su comodidad son reglas del generador, escritas en Python: aquí no se
 * repiten, se le piden al procesador (ProcesadorDeCanciones::revisarNivel).
 * Los niveles se guardan como objetos, no como arreglos, para que un `{}` no
 * se vuelva `[]` al pasar por PHP.
 */
class EditorDeNiveles
{
    public const DIFICULTADES = ProcesadorDeCanciones::DIFICULTADES;

    public const NOMBRE = '/^[a-z0-9][a-z0-9_\-]{0,39}$/';

    public const MAX_BYTES = 3 * 1024 * 1024;

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(private ProcesadorDeCanciones $procesador)
    {
    }

    private function disco(): Filesystem
    {
        return Storage::disk(config('panal-ritmico.disco'));
    }

    private function archivoNivel(PanalCancion $c, string $dificultad, bool $generado = false): string
    {
        return $c->carpeta() . "/nivel_{$dificultad}" . ($generado ? '_generado' : '') . '.json';
    }

    private function archivoRuta(PanalCancion $c, string $nombre): string
    {
        if (preg_match(self::NOMBRE, $nombre) !== 1) {
            throw new EditorDeNivelesException('Nombre de ruta no válido: usa letras minúsculas, números, - y _ (máximo 40).');
        }

        return $c->carpeta() . "/rutas/{$nombre}.json";
    }

    private function dificultad(string $dificultad): string
    {
        if (! in_array($dificultad, self::DIFICULTADES, true)) {
            throw new EditorDeNivelesException('Dificultad no válida: usa normal o dificil.', 404);
        }

        return $dificultad;
    }

    /**
     * El nivel que bajan las gafas, tal cual está en el disco. Con `$generado`, el
     * que produjo el generador (si hay una ruta en uso; si no, es el mismo).
     */
    public function nivel(PanalCancion $c, string $dificultad, bool $generado = false): string
    {
        $dificultad = $this->dificultad($dificultad);
        $disco = $this->disco();

        $archivo = $generado && $disco->exists($this->archivoNivel($c, $dificultad, true))
            ? $this->archivoNivel($c, $dificultad, true)
            : $this->archivoNivel($c, $dificultad);

        if (! $disco->exists($archivo)) {
            throw new EditorDeNivelesException('Esta canción no tiene ese nivel.', 404);
        }

        return (string) $disco->get($archivo);
    }

    /** ¿Alguno de los dos niveles que bajan las gafas es una ruta editada, no el generado? */
    public function hayNivelEditado(PanalCancion $c): bool
    {
        $disco = $this->disco();

        foreach (self::DIFICULTADES as $dificultad) {
            if ($disco->exists($this->archivoNivel($c, $dificultad, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Las rutas guardadas, las más nuevas primero.
     *
     * @return list<array{nombre:string,dificultad:?string,guardada:float,objetos:int,editada:bool,nota:string}>
     */
    public function rutas(PanalCancion $c): array
    {
        $disco = $this->disco();
        $salida = [];

        foreach ($disco->files($c->carpeta() . '/rutas') as $archivo) {
            if (! str_ends_with($archivo, '.json')) {
                continue;
            }

            $nivel = json_decode((string) $disco->get($archivo), true);

            if (! is_array($nivel)) {
                continue;
            }

            $salida[] = [
                'nombre'     => basename($archivo, '.json'),
                'dificultad' => $nivel['dificultad'] ?? null,
                'guardada'   => (float) ($nivel['rutaGuardada'] ?? 0),
                'objetos'    => count($nivel['notas'] ?? []) + count($nivel['esquives'] ?? []),
                'editada'    => (bool) ($nivel['rutaEditada'] ?? false),
                'nota'       => (string) ($nivel['rutaNota'] ?? ''),
            ];
        }

        usort($salida, fn (array $a, array $b) => $b['guardada'] <=> $a['guardada']);

        return $salida;
    }

    public function ruta(PanalCancion $c, string $nombre): string
    {
        $archivo = $this->archivoRuta($c, $nombre);

        if (! $this->disco()->exists($archivo)) {
            throw new EditorDeNivelesException('Ruta no encontrada.', 404);
        }

        return (string) $this->disco()->get($archivo);
    }

    /**
     * Guarda una ruta. `$json` es el cuerpo que mandó el editor, sin tocar: el
     * procesador lo deja coherente y de ahí sale lo que se guarda.
     *
     * @return array{guardada:string,problemas:array<int,mixed>}
     */
    public function guardar(PanalCancion $c, string $nombre, string $json): array
    {
        $archivo = $this->archivoRuta($c, $nombre);

        if (strlen($json) > self::MAX_BYTES) {
            throw new EditorDeNivelesException('La ruta es demasiado grande.', 413);
        }

        $revisado = $this->procesador->revisarNivel($json);
        $nivel = $revisado->nivel;
        $nivel->rutaNombre = $nombre;
        $nivel->rutaGuardada = microtime(true);

        $this->disco()->put($archivo, json_encode($nivel, self::JSON));

        return ['guardada' => $nombre, 'problemas' => $revisado->problemas];
    }

    public function borrar(PanalCancion $c, string $nombre): void
    {
        $archivo = $this->archivoRuta($c, $nombre);

        if (! $this->disco()->exists($archivo)) {
            throw new EditorDeNivelesException('Ruta no encontrada.', 404);
        }

        $this->disco()->delete($archivo);
    }

    /**
     * Esta ruta pasa a ser el nivel que descargan las gafas. El generado queda
     * guardado aparte (la primera vez) para poder volver a él.
     *
     * @return array{enUso:string,dificultad:string,problemas:array<int,mixed>}
     */
    public function usar(PanalCancion $c, string $nombre): array
    {
        if ($c->estado !== PanalCancion::LISTO || $c->regenerando) {
            throw new EditorDeNivelesException('La canción se está procesando: espera a que termine para poner una ruta en el juego.', 409);
        }

        $revisado = $this->procesador->revisarNivel($this->ruta($c, $nombre));
        $nivel = $revisado->nivel;
        $dificultad = $this->dificultad((string) ($nivel->dificultad ?? ''));
        $disco = $this->disco();
        $actual = $this->archivoNivel($c, $dificultad);

        if (! $disco->exists($actual)) {
            throw new EditorDeNivelesException('La canción todavía no está lista.', 409);
        }

        $respaldo = $this->archivoNivel($c, $dificultad, true);

        if (! $disco->exists($respaldo)) {
            $disco->put($respaldo, (string) $disco->get($actual));
        }

        $nivel->rutaEnUso = $nombre;
        $disco->put($actual, json_encode($nivel, self::JSON));

        return ['enUso' => $nombre, 'dificultad' => $dificultad, 'problemas' => $revisado->problemas];
    }

    /**
     * Las gafas vuelven a bajar el nivel que hizo el generador.
     *
     * @return array{restaurado:bool,mensaje:string}
     */
    public function restaurar(PanalCancion $c, string $dificultad): array
    {
        $dificultad = $this->dificultad($dificultad);

        if ($c->estado !== PanalCancion::LISTO || $c->regenerando) {
            throw new EditorDeNivelesException('La canción se está procesando: espera a que termine.', 409);
        }

        $disco = $this->disco();
        $respaldo = $this->archivoNivel($c, $dificultad, true);

        if (! $disco->exists($respaldo)) {
            return ['restaurado' => false, 'mensaje' => 'El nivel en uso ya es el generado.'];
        }

        $disco->put($this->archivoNivel($c, $dificultad), (string) $disco->get($respaldo));
        $disco->delete($respaldo);

        return ['restaurado' => true, 'mensaje' => ''];
    }
}
