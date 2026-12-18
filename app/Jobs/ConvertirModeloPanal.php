<?php

namespace App\Jobs;

use App\Models\PanalModelo;
use App\Services\PanalRitmico\ConvertidorDeModelos;
use App\Services\PanalRitmico\ModeloInvalidoException;
use App\Services\PanalRitmico\ValidadorGlb;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Convierte a .glb un modelo 3D que se subió en otro formato (FBX, OBJ, .blend…).
 *
 * El convertidor (Blender) responde con el .glb en la misma petición. fabOS lo pasa por el
 * mismo ValidadorGlb que un .glb subido a mano: si el juego no podría cargarlo, el modelo
 * queda con error y la persona ve por qué. Solo cuando todo está bien el modelo pasa a «listo».
 */
class ConvertirModeloPanal implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** El convertidor tarda hasta ~2,5 min por modelo; la petición espera menos que esto. */
    public int $timeout = 330;

    /** Un convertidor apagado o reiniciándose se reintenta; un archivo malo no (falla en el acto). */
    public int $tries = 3;

    public array $backoff = [30, 120];

    /** Si el modelo se borró mientras esperaba, no hay nada que hacer. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public PanalModelo $modelo)
    {
        $this->onConnection(config('panal-ritmico.conexion'));
        $this->onQueue(config('panal-ritmico.cola_modelos'));
    }

    /** Un modelo a la vez por registro, y que no se pisen dos pasadas del mismo. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('modelo-' . $this->modelo->id))->releaseAfter(30)->expireAfter($this->timeout)];
    }

    public function handle(ConvertidorDeModelos $convertidor, ValidadorGlb $validador): void
    {
        $modelo = $this->modelo->fresh();

        // Se borró, o ya terminó mientras esperaba su turno.
        if ($modelo === null || ($modelo->estado === PanalModelo::LISTO && ! $modelo->reconvirtiendo)) {
            return;
        }

        // Al añadir texturas el modelo sigue «listo» con su .glb de antes; solo se marca el trabajo en curso.
        if (! $modelo->reconvirtiendo) {
            $modelo->update(['estado' => PanalModelo::CONVIRTIENDO, 'motivo' => null, 'detalle' => null]);
        }

        try {
            $resultado = $convertidor->convertir($modelo);
            $bytes = $resultado['bytes'];

            $maxKb = (int) config('panal-ritmico.modelos_max_kb');
            if (strlen($bytes) > $maxKb * 1024) {
                throw new ModeloInvalidoException(sprintf(
                    'Una vez convertido, el modelo pesa %.1f MB y el máximo es %d MB. Reduce sus texturas (o simplifícalo) y vuelve a subirlo.',
                    strlen($bytes) / 1048576,
                    intdiv($maxKb, 1024),
                ));
            }

            // Lo mismo que se exige a un .glb subido a mano.
            $resumen = $validador->revisar($bytes, (int) config('panal-ritmico.modelos_max_triangulos'));
        } catch (ModeloInvalidoException $e) {
            $this->fallar($modelo, $e->getMessage());

            return;
        }

        // Se borró mientras se convertía: no dejar un .glb huérfano.
        if (! PanalModelo::whereKey($modelo->id)->exists()) {
            return;
        }

        $disco = Storage::disk(config('panal-ritmico.disco'));
        $ruta = config('panal-ritmico.carpeta') . '/modelos/' . Str::uuid() . '.glb';
        $disco->put($ruta, $bytes);

        // Al reconvertir, el .glb de antes se reemplaza por el nuevo.
        $anterior = $modelo->reconvirtiendo ? $modelo->ruta : null;
        $modelo->update([
            'estado'         => PanalModelo::LISTO,
            'ruta'           => $ruta,
            'tamano_bytes'   => strlen($bytes),
            'triangulos'     => $resumen['triangulos'],
            'huella'         => sha1($bytes),
            'avisos'         => $resultado['avisos'] === [] ? null : implode("\n", $resultado['avisos']),
            'motivo'         => null,
            'detalle'        => null,
            'reconvirtiendo' => false,
        ]);

        if (filled($anterior) && $anterior !== $ruta) {
            $disco->delete($anterior);
        }
        // El original se queda guardado: permite «Añadir texturas» más adelante.
    }

    /** Sin más intentos: la persona ve el error y puede reintentar o borrar. */
    private function fallar(PanalModelo $modelo, string $motivo, ?string $tecnico = null): void
    {
        // Una reconversión que falla deja el modelo como estaba (con su .glb de antes) y dice por qué.
        if ($modelo->reconvirtiendo) {
            $modelo->update(['reconvirtiendo' => false, 'motivo' => $motivo, 'detalle' => $tecnico !== null ? mb_substr($tecnico, 0, 250) : null]);

            return;
        }

        $modelo->update([
            'estado'  => PanalModelo::ERROR,
            'motivo'  => $motivo,
            'detalle' => $tecnico !== null ? mb_substr($tecnico, 0, 250) : null,
        ]);
    }

    /** Se acabaron los intentos (convertidor apagado, caído o sin memoria). */
    public function failed(Throwable $e): void
    {
        Log::warning('Panal Rítmico: no se pudo convertir el modelo ' . $this->modelo->id, ['error' => $e->getMessage()]);

        if ($modelo = $this->modelo->fresh()) {
            $this->fallar($modelo, self::mensajeDe($e), $e->getMessage());
        }
    }

    public static function mensajeDe(Throwable $e): string
    {
        return match (true) {
            $e instanceof ConnectionException
                => 'No se pudo conectar con el convertidor de modelos: puede estar apagado o reiniciándose. Intenta de nuevo en unos minutos o avisa al equipo técnico.',
            $e instanceof RequestException && $e->response->status() === 429
                => 'El convertidor estaba ocupado con otros modelos. Intenta de nuevo en un momento.',
            $e instanceof RequestException
                => 'El convertidor tuvo un problema con este modelo (¿es muy complejo o se quedó sin memoria?). Prueba con una versión más simple.',
            default => 'El convertidor no respondió a tiempo. Intenta de nuevo en un rato.',
        };
    }
}
