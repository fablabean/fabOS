<?php

namespace App\Jobs;

use App\Models\PanalCancion;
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
 * Procesa una canción del Panal Rítmico: pide su nivel y lo guarda.
 *
 * En la cola porque tarda minutos (Demucs más el generador). Va por la
 * conexión «panal», con su `retry_after` de 1800 s: tiene que ser mayor que
 * `timeout`, si no la cola lo daría por perdido y lo lanzaría otra vez.
 */
class ProcesarCancionPanal implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Un poco más que lo que se espera al servicio (1500 s). */
    public int $timeout = 1650;

    public int $tries = 3;

    /** Si el servicio estaba apagado, se le da un rato. */
    public array $backoff = [120, 600];

    /** Si la canción se borró mientras esperaba, no hay nada que hacer. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public PanalCancion $cancion)
    {
        $this->onConnection(config('panal-ritmico.conexion'));
        $this->onQueue(config('panal-ritmico.cola'));
    }

    /** Una a la vez por canción: reintentar dos veces seguidas no debe duplicar el trabajo. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->cancion->id))->releaseAfter(30)->expireAfter($this->timeout)];
    }

    public function handle(ProcesadorDeCanciones $procesador): void
    {
        $cancion = $this->cancion->fresh();

        // Se borró, o ya se procesó mientras esperaba su turno.
        if ($cancion === null || $cancion->estado === PanalCancion::LISTO) {
            return;
        }

        $cancion->update(['estado' => PanalCancion::PROCESANDO, 'motivo' => null]);

        try {
            $nivel = $procesador->procesar($cancion);
        } catch (ProcesadorException $e) {
            // Repetirlo no lo arregla: se le dice a la persona y no se reintenta.
            $cancion->update(['estado' => PanalCancion::ERROR, 'motivo' => $e->getMessage()]);

            return;
        }

        $ruta = $cancion->carpeta() . '/nivel.json';
        Storage::disk(config('panal-ritmico.disco'))
            ->put($ruta, json_encode($nivel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $cancion->update([
            'estado'       => PanalCancion::LISTO,
            'ruta_nivel'   => $ruta,
            'motivo'       => null,
            'procesada_at' => now(),
        ]);
    }

    /** Se agotaron los intentos: la persona ve que falló y puede reintentar. */
    public function failed(Throwable $e): void
    {
        Log::warning('Panal Rítmico: no se pudo procesar la canción ' . $this->cancion->id, [
            'error' => $e->getMessage(),
        ]);

        $this->cancion->fresh()?->update([
            'estado' => PanalCancion::ERROR,
            'motivo' => 'El servicio de procesamiento no respondió. Intenta de nuevo en un rato.',
        ]);
    }
}
