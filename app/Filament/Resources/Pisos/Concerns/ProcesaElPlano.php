<?php

namespace App\Filament\Resources\Pisos\Concerns;

use App\Services\Planos\ProcesadorDePlano;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** El archivo subido no es una columna: se procesa (foto y boceto) y se borra. */
trait ProcesaElPlano
{
    protected ?string $archivoSubido = null;

    /** @param array<string,mixed> $data */
    protected function apartarArchivo(array $data): array
    {
        $archivo = $data['archivo'] ?? null;
        $this->archivoSubido = is_array($archivo) ? (array_values($archivo)[0] ?? null) : $archivo;
        unset($data['archivo']);

        return $data;
    }

    protected function procesarArchivo(): void
    {
        if (! $this->archivoSubido) {
            return;
        }

        $disco = Storage::disk('local');

        try {
            app(ProcesadorDePlano::class)->procesar($disco->path($this->archivoSubido), $this->record);
        } catch (RuntimeException $e) {
            Notification::make()->title('No se pudo usar la imagen')->body($e->getMessage())->danger()->persistent()->send();
        } finally {
            $disco->delete($this->archivoSubido);
            $this->archivoSubido = null;
        }
    }
}
