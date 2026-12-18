<?php

namespace App\Filament\Resources\Pisos\Pages;

use App\Filament\Resources\Pisos\Concerns\ProcesaElPlano;
use App\Filament\Resources\Pisos\PisoResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePiso extends CreateRecord
{
    use ProcesaElPlano;

    protected static string $resource = PisoResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->apartarArchivo($data);
    }

    protected function afterCreate(): void
    {
        $this->procesarArchivo();
    }

    protected function getRedirectUrl(): string
    {
        return PisoResource::getUrl('edit', ['record' => $this->record]);
    }
}
