<?php

namespace App\Filament\Resources\Pisos\Pages;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Filament\Resources\Pisos\PisoResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPisos extends ListRecords
{
    protected static string $resource = PisoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('mapa')
                ->label('Mapa de pantallas')
                ->icon('heroicon-o-map-pin')
                ->color('gray')
                ->visible(fn () => PantallaResource::canViewAny())
                ->url(fn () => PantallaResource::getUrl('mapa')),
            CreateAction::make(),
        ];
    }
}
