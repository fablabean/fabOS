<?php

namespace App\Filament\Resources\PanelesLed\Pages;

use App\Filament\Resources\PanelesLed\PanelLedResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePanelLed extends CreateRecord
{
    protected static string $resource = PanelLedResource::class;

    /** Recién creado sigue en la ficha: ahí se genera la clave y se arma la lista. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
