<?php

namespace App\Filament\Resources\Sensores\Pages;

use App\Filament\Resources\Sensores\SensorResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSensor extends EditRecord
{
    protected static string $resource = SensorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ver')
                ->label('En vivo')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->url(fn () => SensorResource::getUrl('ver', ['record' => $this->record])),
            DeleteAction::make()
                ->modalDescription('Se borran también todas sus lecturas. Si el nodo sigue mandando datos, vuelve a aparecer solo; para que no, apágalo.'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return SensorResource::getUrl('ver', ['record' => $this->record]);
    }
}
