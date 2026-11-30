<?php

namespace App\Jobs;

use App\Models\TrabajoDeImpresion;
use App\Services\Impresora\ImpresoraNoDisponible;
use App\Services\Impresora\Multifuncional;
use App\Services\Impresora\OpcionesDeEscaneo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Lleva una solicitud de impresión o escaneo hasta la multifuncional.
 *
 * Corre en la cola —un escaneo tarda de segundos a minutos y Cloudflare
 * corta a los 100 s—, y nunca dos a la vez: la impresora responde
 * «ocupado» si se le pide escanear mientras hace otra cosa. Para eso, un
 * candado; si está tomado o la impresora está ocupada, la solicitud vuelve a
 * la cola y se intenta de nuevo en unos segundos, hasta un tiempo límite.
 *
 * Lo que se registra es técnico: estados, horas, el error. Nunca el
 * contenido del documento.
 */
class ProcesarTrabajoDeImpresion implements ShouldQueue
{
    use Queueable;

    public const COLA = 'impresora';

    private const CANDADO = 'impresora:multifuncional';

    /** Reintentos ilimitados por «ocupado», pero solo hasta retryUntil(). */
    public int $tries = 0;

    /** Un error de verdad (no «ocupado») no se repite: se le cuenta a la persona. */
    public int $maxExceptions = 1;

    public int $timeout = 840;

    public bool $failOnTimeout = true;

    public function __construct(public int $trabajoId)
    {
        $this->onConnection(self::conexion());
        $this->onQueue(self::COLA);
    }

    /** En producción, su propia conexión (redis-impresora); en desarrollo y pruebas, la de siempre. */
    public static function conexion(): string
    {
        $porDefecto = (string) config('queue.default');

        return $porDefecto === 'redis' ? 'redis-impresora' : $porDefecto;
    }

    /** Si en media hora no hubo turno, algo anda mal con la impresora. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(Multifuncional $impresora): void
    {
        $trabajo = TrabajoDeImpresion::find($this->trabajoId);

        // Cancelada mientras esperaba, o ya resuelta: nada que hacer.
        if (! $trabajo || $trabajo->estaTerminado()) {
            return;
        }

        $candado = Cache::lock(self::CANDADO, $this->timeout + 60);

        if (! $candado->get()) {
            $this->release(5);

            return;
        }

        try {
            match ($trabajo->tipo) {
                TrabajoDeImpresion::TIPO_ESCANEAR => $this->escanear($trabajo, $impresora),
                default => $this->terminar($trabajo, TrabajoDeImpresion::ERROR, 'La impresión desde fabOS todavía no está disponible.'),
            };
        } catch (ImpresoraNoDisponible $e) {
            if ($e->detalle === 'ocupado') {
                // Vuelve a su estado de espera y a la cola.
                $trabajo->update(['estado' => TrabajoDeImpresion::EN_COLA]);
                $this->release(8);

                return;
            }

            $this->terminar($trabajo, TrabajoDeImpresion::ERROR, $e->getMessage(), $e->detalle);
        } finally {
            $candado->release();
        }
    }

    private function escanear(TrabajoDeImpresion $trabajo, Multifuncional $impresora): void
    {
        $opciones = OpcionesDeEscaneo::desde($trabajo->opciones ?? []);

        $trabajo->update([
            'estado' => TrabajoDeImpresion::ESCANEANDO,
            'iniciado_at' => $trabajo->iniciado_at ?? now(),
        ]);

        $paginas = $impresora->escanear($opciones);

        $disco = Storage::disk('local');
        $carpeta = 'impresion/' . $trabajo->codigo;
        $nombreBase = 'Escaneo_' . $trabajo->created_at->timezone(config('fabos.lab.timezone'))->format('Y-m-d_H-i');
        $varias = count($paginas) > 1;
        $resultados = [];

        foreach ($paginas as $i => $pagina) {
            $sufijo = $varias ? sprintf('_pag%02d', $i + 1) : '';
            // En el disco, con nombre aleatorio; el nombre bonito es solo para la descarga.
            $ruta = $carpeta . '/' . bin2hex(random_bytes(12)) . '.' . $pagina['extension'];
            $disco->put($ruta, $pagina['contenido']);

            $resultados[] = [
                'archivo' => $ruta,
                'nombre' => $nombreBase . $sufijo . '.' . $pagina['extension'],
                'mime' => $pagina['mime'],
                'tamano' => strlen($pagina['contenido']),
            ];
        }

        // Las hojas que pasaron por el escáner: es lo que ve el equipo en el registro.
        $trabajo->update(['resultados' => $resultados, 'paginas' => count($paginas)]);

        $this->terminar(
            $trabajo,
            TrabajoDeImpresion::COMPLETADO,
            count($resultados) === 1 ? 'Listo para descargar.' : count($resultados) . ' archivos listos para descargar.',
        );
    }

    private function terminar(TrabajoDeImpresion $trabajo, string $estado, string $mensaje, ?string $detalle = null): void
    {
        $trabajo->update([
            'estado' => $estado,
            'mensaje' => mb_substr($mensaje, 0, 255),
            'detalle' => $detalle,
            'terminado_at' => now(),
        ]);

        Log::info('Impresora: solicitud terminada', [
            'trabajo' => $trabajo->id,
            'tipo' => $trabajo->tipo,
            'estado' => $estado,
            'usuario' => $trabajo->user_id,
        ]);
    }

    /** Se acabó el tiempo o algo inesperado: la persona no se queda esperando para siempre. */
    public function failed(?Throwable $e): void
    {
        $trabajo = TrabajoDeImpresion::find($this->trabajoId);

        if ($trabajo && ! $trabajo->estaTerminado()) {
            $this->terminar(
                $trabajo,
                TrabajoDeImpresion::ERROR,
                'La impresora no respondió a tiempo. Intenta de nuevo o avísale al equipo del laboratorio.',
                $e ? class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 500) : null,
            );
        }
    }
}
