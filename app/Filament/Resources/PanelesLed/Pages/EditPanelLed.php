<?php

namespace App\Filament\Resources\PanelesLed\Pages;

use App\Filament\Resources\PanelesLed\PanelLedResource;
use App\Models\Iot\PanelLed;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/** @property PanelLed $record */
class EditPanelLed extends EditRecord
{
    protected static string $resource = PanelLedResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('clave')
                ->label($this->record->clave_hash ? 'Generar otra clave' : 'Generar la clave')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Clave del programa del panel')
                ->modalDescription($this->record->clave_hash
                    ? 'La clave actual deja de servir: el programa que la tenga deja de recibir cambios hasta que le pongas la nueva.'
                    : 'Se muestra una sola vez. Cópiala al archivo de configuración del programa en la Raspberry.')
                ->action(function (): void {
                    Notification::make()
                        ->success()
                        ->title('Clave generada: cópiala ahora')
                        ->body($this->record->generarClave())
                        ->persistent()
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
