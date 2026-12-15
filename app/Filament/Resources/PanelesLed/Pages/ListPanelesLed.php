<?php

namespace App\Filament\Resources\PanelesLed\Pages;

use App\Filament\Resources\PanelesLed\PanelLedResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPanelesLed extends ListRecords
{
    protected static string $resource = PanelLedResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
