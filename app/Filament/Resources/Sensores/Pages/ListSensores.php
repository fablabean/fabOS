<?php

namespace App\Filament\Resources\Sensores\Pages;

use App\Filament\Resources\Sensores\SensorResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListSensores extends ListRecords
{
    protected static string $resource = SensorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('conectar')
                ->label('Conectar con TTN')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->modalHeading('Conectar una aplicación de The Things Network')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Cerrar')
                ->modalContent(fn () => view('filament.sensores.conectar', [
                    'url' => route('api.iot.ttn'),
                    'configurada' => filled(config('fabos.iot.ttn_clave')),
                    // La clave deja escribir lecturas: solo la ve quien administra todo.
                    'clave' => auth()->user()?->hasRole(User::ROL_SUPERADMIN) ? config('fabos.iot.ttn_clave') : null,
                ])),
        ];
    }
}
