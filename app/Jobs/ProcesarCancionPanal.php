<?php

namespace App\Jobs;

use App\Models\PanalCancion;
use App\Services\PanalRitmico\ErroresAmigables;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use App\Services\PanalRitmico\ProcesadorException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Lleva una canción del Panal Rítmico por el procesador hasta tener su nivel.
 *
 * No se queda esperando: Demucs tarda minutos y un trabajo parado ocuparía el
 * trabajador entero. Cada pasada hace una cosa corta —entregar la canción,
 * o preguntar en qué va, o traer el resultado— y se devuelve a la cola para
 * volver a mirar en unos segundos (`release`).
 */
class ProcesarCancionPanal implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Cada pasada es corta: subir la canción o bajar el audio, cinco minutos como mucho. */
    public int $timeout = 330;

    /**
     * Sin tope de intentos: devolverse a la cola para mirar de nuevo cuenta como
     * intento. Lo que limita es el tiempo total y los fallos de verdad.
     */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** Si el procesador estaba apagado, se le da un rato. */
    public array $backoff = [30, 120];

    /** Si la canción se borró mientras esperaba, no hay nada que hacer. */
    public bool $deleteWhenMissingModels = true;

    /** Cada cuántos segundos se pregunta en qué va. */
    private const REVISAR_CADA = 10;

    public function __construct(public PanalCancion $cancion)
    {
        $this->onConnection(config('panal-ritmico.conexion'));
        $this->onQueue(config('panal-ritmico.cola'));
    }

    /** Hasta dónde se espera al procesador: una canción larga con CPU puede tardar. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(3);
    }

    /** Una pasada a la vez por canción. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->cancion->id))->releaseAfter(30)->expireAfter($this->timeout)];
    }

    public function handle(ProcesadorDeCanciones $procesador): void
    {
        $cancion = $this->cancion->fresh();

        // Se borró, o ya terminó mientras esperaba su turno.
        if ($cancion === null || $cancion->estado === PanalCancion::LISTO) {
            return;
        }

        try {
            $procesador->simulado()
                ? $this->simular($cancion, $procesador)
                : $this->avanzar($cancion, $procesador);
        } catch (ProcesadorException $e) {
            // Repetirlo no lo arregla: se le dice a la persona y no se reintenta.
            $this->fallar($cancion, $e->getMessage(), $e->tecnico);
        }
    }

    /**
     * Si era una regeneración, la canción vuelve a «Listo» con sus niveles anteriores
     * (nunca dejó de estar en el juego) y se avisa; si no, queda con error.
     */
    private function fallar(PanalCancion $cancion, string $motivo, ?string $tecnico = null): void
    {
        $tecnico = $tecnico !== null ? mb_substr($tecnico, 0, 250) : null;

        if ($cancion->regenerando) {
            $cancion->update([
                'estado'        => PanalCancion::LISTO,
                'regenerando'   => false,
                'motivo'        => 'No se pudo regenerar. El juego sigue usando la versión anterior. ' . $motivo,
                'detalle'       => $tecnico,
                'fase'          => null,
                'procesador_id' => null,
            ]);

            return;
        }

        $cancion->update(['estado' => PanalCancion::ERROR, 'motivo' => $motivo, 'detalle' => $tecnico, 'fase' => null]);
    }

    private function avanzar(PanalCancion $cancion, ProcesadorDeCanciones $procesador): void
    {
        // 1. Entregársela al procesador.
        if (blank($cancion->procesador_id)) {
            $id = $procesador->enviar($cancion);
            $cancion->update([
                'procesador_id' => $id,
                'estado'        => PanalCancion::PROCESANDO,
                'detalle'       => 'Enviada al procesador',
                'fase'          => 'enviada',
                'motivo'        => null,
            ]);
            $this->release(self::REVISAR_CADA);

            return;
        }

        // 2. Preguntar en qué va.
        $remoto = $procesador->estado($cancion->procesador_id);

        match ($remoto['estado'] ?? '') {
            'error' => throw new ProcesadorException(
                ErroresAmigables::deTexto((string) ($remoto['mensaje'] ?? '')),
                (string) ($remoto['mensaje'] ?? ''),
            ),
            'listo' => $this->terminar($cancion, $procesador, $remoto),
            default => $this->seguirEsperando($cancion, $remoto),
        };
    }

    private function seguirEsperando(PanalCancion $cancion, array $remoto): void
    {
        $cancion->update([
            'estado'  => PanalCancion::PROCESANDO,
            'fase'    => match ($remoto['estado'] ?? '') {
                'separando' => 'separando',
                'generando' => 'generando',
                default     => 'espera',
            },
            'detalle' => filled($remoto['mensaje'] ?? null)
                ? (string) $remoto['mensaje']
                : match ($remoto['estado'] ?? '') {
                    'separando' => 'Separando las pistas',
                    'generando' => 'Generando los niveles',
                    default     => 'Esperando turno en el procesador',
                },
        ]);
        $this->release(self::REVISAR_CADA);
    }

    /** 3. Traer el resultado a fabOS y dar la canción por lista. */
    private function terminar(PanalCancion $cancion, ProcesadorDeCanciones $procesador, array $remoto): void
    {
        $procesador->traer($cancion, $cancion->procesador_id);

        $cancion->update([
            'estado'       => PanalCancion::LISTO,
            'ruta_nivel'   => $cancion->carpeta() . '/nivel_normal.json',
            'bpm'          => $remoto['bpm'] ?? null,
            'duracion_seg' => isset($remoto['duracion']) ? (int) round($remoto['duracion']) : null,
            'detalle'      => null,
            'fase'         => null,
            'motivo'       => null,
            'regenerando'  => false,
            'procesada_at' => now(),
        ]);

        // Ya está todo en fabOS: la copia del procesador sobra.
        $procesador->borrar($cancion->procesador_id);
    }

    /** Sin procesador: un nivel vacío de prueba, para ver el recorrido completo. */
    private function simular(PanalCancion $cancion, ProcesadorDeCanciones $procesador): void
    {
        $cancion->update(['estado' => PanalCancion::PROCESANDO, 'detalle' => 'Simulando (sin procesador)', 'fase' => 'generando', 'motivo' => null]);
        sleep(3);

        $disco = Storage::disk(config('panal-ritmico.disco'));
        $json = json_encode($procesador->nivelDePrueba($cancion), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach (ProcesadorDeCanciones::DIFICULTADES as $dificultad) {
            $disco->put($cancion->carpeta() . "/nivel_{$dificultad}.json", $json);
        }

        $cancion->update([
            'estado'       => PanalCancion::LISTO,
            'ruta_nivel'   => $cancion->carpeta() . '/nivel_normal.json',
            'detalle'      => null,
            'fase'         => null,
            'regenerando'  => false,
            'procesada_at' => now(),
        ]);
    }

    /** Se acabó el tiempo o los intentos: la persona ve que falló y puede reintentar. */
    public function failed(Throwable $e): void
    {
        Log::warning('Panal Rítmico: no se pudo procesar la canción ' . $this->cancion->id, [
            'error' => $e->getMessage(),
        ]);

        if ($cancion = $this->cancion->fresh()) {
            $this->fallar($cancion, ErroresAmigables::deExcepcion($e), $e->getMessage());
        }
    }
}
