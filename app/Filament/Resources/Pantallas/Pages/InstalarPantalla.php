<?php

namespace App\Filament\Resources\Pantallas\Pages;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Models\Iot\Pantalla;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Grabar una pantalla nueva por USB desde el navegador: firmware, wifi y clave.
 */
class InstalarPantalla extends Page
{
    use InteractsWithRecord;

    /** El servidor al que llama el firmware (API_BASE en el .ino). */
    public const SERVIDOR_DEL_FIRMWARE = 'fablabean.com';

    protected static string $resource = PantallaResource::class;

    protected string $view = 'filament.pantallas.instalar';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(PantallaResource::canEdit($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Instalar en la pantalla del salón ' . $this->record->salon;
    }

    /** La clave nueva, que el navegador le escribe a la placa sin mostrarla. */
    public function claveNueva(): string
    {
        abort_unless(PantallaResource::canEdit($this->record), 403);

        return $this->record->generarClave();
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        return [
            'versiones' => array_values(Pantalla::firmwaresPublicados()),
            // La clave solo le sirve a la pantalla si nace en el servidor al que ella llama.
            'wifi' => [(string) config('fabos.pantallas.wifi_red'), (string) config('fabos.pantallas.wifi_clave')],
            'daClave' => request()->getHost() === self::SERVIDOR_DEL_FIRMWARE,
        ];
    }
}
