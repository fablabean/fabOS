<?php

namespace App\Filament\Resources\Pisos\Pages;

use App\Filament\Resources\Pisos\Concerns\ProcesaElPlano;
use App\Filament\Resources\Pisos\PisoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPiso extends EditRecord
{
    use ProcesaElPlano;

    protected static string $resource = PisoResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->apartarArchivo($data);
    }

    protected function afterSave(): void
    {
        $this->procesarArchivo();
        $this->data['archivo'] = [];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Las pantallas ubicadas en este piso se quedan sin punto en el mapa (no se borran).'),
        ];
    }
}
