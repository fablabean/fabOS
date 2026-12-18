<?php

namespace App\Services\PanalRitmico;

use App\Models\PanalCancion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Habla con el procesador de canciones (el contenedor `panal-procesador`).
 *
 * El procesador separa las pistas con Demucs y genera los niveles Normal y
 * Difícil con el generador v9. Tarda minutos, así que el trato es en tres
 * tiempos: `enviar` la canción, preguntar su `estado` cada tanto, y cuando está
 * lista `traer` el resultado a fabOS. Las gafas descargarán de fabOS, no del
 * procesador: así funcionan aunque el procesador esté apagado.
 *
 * Mientras no haya procesador, `PANAL_PROCESADOR_SIMULADO=true` deja la canción
 * lista con un nivel vacío de prueba, para ver los estados de la página.
 */
class ProcesadorDeCanciones
{
    /** Los niveles que genera el procesador. */
    public const DIFICULTADES = ['normal', 'dificil'];

    public function simulado(): bool
    {
        return (bool) config('panal-ritmico.simulado');
    }

    /**
     * Le entrega la canción al procesador. Devuelve el número con que la conoce.
     *
     * @throws ProcesadorException si no la acepta y repetirlo no ayuda
     */
    public function enviar(PanalCancion $cancion): string
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));

        if (! $disco->exists($cancion->ruta_audio)) {
            throw new ProcesadorException('El archivo de audio ya no está en el servidor.');
        }

        // Si el procesador está apagado, la excepción de conexión sube tal cual:
        // el trabajo se reintenta más tarde.
        $respuesta = $this->cliente(180)
            ->attach('archivo', $disco->readStream($cancion->ruta_audio), $cancion->archivo_nombre)
            ->post('/canciones', [
                'titulo'  => $cancion->titulo,
                'usuario' => (string) $cancion->user_id,
            ]);

        $this->rechazarSiNoSirve($respuesta, 'El procesador no aceptó la canción');
        $respuesta->throw();

        $id = $respuesta->json('id');

        if (! is_string($id) || $id === '') {
            throw new ProcesadorException('El procesador respondió algo que no esperaba.');
        }

        return $id;
    }

    /**
     * En qué va la canción: `estado` (en_cola, separando, generando, listo,
     * error), `mensaje` y, al terminar, `bpm` y `duracion`.
     *
     * @return array<string, mixed>
     */
    public function estado(string $id): array
    {
        $respuesta = $this->cliente(30)->get('/canciones/' . $id);

        if ($respuesta->status() === 404) {
            throw new ProcesadorException('El procesador perdió la canción. Súbela de nuevo.');
        }

        $respuesta->throw();

        return (array) $respuesta->json();
    }

    /** Guarda en fabOS los niveles y el audio que dejó el procesador. */
    public function traer(PanalCancion $cancion, string $id): void
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        $carpeta = $cancion->carpeta();

        foreach (self::DIFICULTADES as $dificultad) {
            $respuesta = $this->cliente(60)->get("/canciones/{$id}/nivel/{$dificultad}");
            $respuesta->throw();

            $nivel = $respuesta->json();

            if (! is_array($nivel) || ! isset($nivel['notas']) || ! is_array($nivel['notas'])) {
                throw new ProcesadorException('El procesador devolvió algo que no es un nivel.');
            }

            $disco->put("{$carpeta}/nivel_{$dificultad}.json", $respuesta->body());
            // El nivel que acaba de llegar es el generado de ahora: si había una ruta editada en uso, ya no lo está
            // (las rutas guardadas se conservan) y el respaldo del generado anterior sobra.
            $disco->delete("{$carpeta}/nivel_{$dificultad}_generado.json");
        }

        $audio = $this->cliente(300)->get("/canciones/{$id}/audio");
        $audio->throw();
        $disco->put("{$carpeta}/audio.ogg", $audio->body());
    }

    /** Borra la copia del procesador. Si no se puede, no importa: ya no hace falta. */
    public function borrar(string $id): void
    {
        try {
            $this->cliente(15)->delete('/canciones/' . $id);
        } catch (\Throwable) {
            // El procesador apagado o la canción ya borrada: nada que hacer.
        }
    }

    /**
     * Le pide al procesador que deje coherente un nivel editado a mano (orden,
     * casillas, conteos, patrones de bomba) y diga qué avisos de comodidad tiene.
     * `$json` va tal cual lo mandó el editor; la respuesta vuelve como objetos
     * (no arreglos) para guardarla sin que un `{}` se vuelva `[]`.
     *
     * @return object{nivel: object, problemas: array<int,mixed>}
     *
     * @throws ProcesadorException si no hay procesador, o si no acepta el nivel
     */
    public function revisarNivel(string $json): object
    {
        if ($this->simulado()) {
            throw new ProcesadorException('El procesador está en modo simulado (PANAL_PROCESADOR_SIMULADO): no hay quien revise la ruta.');
        }

        $respuesta = $this->cliente(30)->withBody($json, 'application/json')->post('/rutas/revisar');

        $this->rechazarSiNoSirve($respuesta, 'El procesador no aceptó la ruta');
        $respuesta->throw();

        $cuerpo = $respuesta->object();

        if (! is_object($cuerpo) || ! isset($cuerpo->nivel) || ! is_object($cuerpo->nivel)) {
            throw new ProcesadorException('El procesador respondió algo que no esperaba al revisar la ruta.');
        }

        return (object) [
            'nivel'     => $cuerpo->nivel,
            'problemas' => is_array($cuerpo->problemas ?? null) ? $cuerpo->problemas : [],
        ];
    }

    /** Un nivel vacío, solo para ver el recorrido completo sin el procesador. */
    public function nivelDePrueba(PanalCancion $cancion): array
    {
        return [
            'version'   => 0,
            'simulado'  => true,
            'titulo'    => $cancion->titulo,
            'artista'   => $cancion->artista,
            'notas'     => [],
            'esquives'  => [],
            'secciones' => [],
            'frases'    => [],
            'silencios' => [],
            'reglas'    => (object) [],
        ];
    }

    private function cliente(int $segundos): PendingRequest
    {
        $url = rtrim((string) config('panal-ritmico.procesador_url'), '/');

        if ($url === '') {
            throw new ProcesadorException('El procesador todavía no está configurado (PANAL_PROCESADOR_URL).');
        }

        return Http::baseUrl($url)
            ->withToken((string) config('panal-ritmico.procesador_token'))
            ->acceptJson()
            ->timeout($segundos);
    }

    private function rechazarSiNoSirve(Response $respuesta, string $texto): void
    {
        if ($respuesta->status() === 401) {
            throw new ProcesadorException('fabOS no tiene el token correcto para el procesador (PANAL_PROCESADOR_TOKEN).');
        }

        if ($respuesta->clientError()) {
            $detalle = $respuesta->json('detail');

            throw new ProcesadorException($texto . ': ' . (is_string($detalle) ? $detalle : $respuesta->status()));
        }
    }
}
