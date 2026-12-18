<?php

namespace App\Filament\Resources\RegistroDeImpresion\Pages;

use App\Filament\Resources\RegistroDeImpresion\RegistroDeImpresionResource;
use App\Services\Impresora\ConfiguracionDeLaImpresora;
use App\Services\Impresora\Multifuncional;
use App\Support\Secciones;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRegistroDeImpresion extends ListRecords
{
    protected static string $resource = RegistroDeImpresionResource::class;

    public function getSubheading(): ?string
    {
        $ip = ConfiguracionDeLaImpresora::ip();
        $donde = ConfiguracionDeLaImpresora::activa() && $ip
            ? 'La impresora está prendida en fabOS, en la IP ' . $ip . '. '
            : 'La impresora está apagada en fabOS: nadie puede escanear hasta que se configure. ';

        return $donde . 'Quién usó la impresora, cuándo y cuántas hojas. Los documentos no se guardan aquí: '
            . 'cada persona descarga lo suyo y se borra a las '
            . config('fabos.impresora.horas_archivos') . ' horas.';
    }

    /** Quien edita esta sección en Roles y accesos es quien configura la impresora. */
    public static function puedeConfigurar(): bool
    {
        return auth()->user()?->puedeEnLaSeccion('editar', Secciones::claveDe(RegistroDeImpresionResource::class)) ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('probar')
                ->label('Probar conexión')
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->visible(fn () => static::puedeConfigurar())
                ->action(function (Multifuncional $impresora): void {
                    if (! $impresora->configurada()) {
                        Notification::make()->title('La impresora está apagada en fabOS')
                            ->body('Configúrala primero: prendida y con su IP.')->warning()->send();

                        return;
                    }

                    $estado = $impresora->estado(fresco: true);
                    $ip = ConfiguracionDeLaImpresora::ip();

                    $estado->conectada
                        ? Notification::make()->title('La impresora responde en ' . $ip)
                            ->body('Estado: ' . $estado->titulo())->success()->send()
                        : Notification::make()->title('No responde en ' . $ip)
                            ->body('Revisa que esté prendida y en el Wi-Fi del laboratorio. Si cambió de IP, la ves en la pantalla de la impresora (ícono de Wi-Fi) o en el router.')
                            ->danger()->persistent()->send();
                }),

            Action::make('configurar')
                ->label('Configurar impresora')
                ->icon('heroicon-o-cog-6-tooth')
                ->visible(fn () => static::puedeConfigurar())
                ->modalHeading('La impresora del laboratorio')
                ->modalDescription('Si la impresora cambia de IP, se corrige aquí. Para que no cambie, lo mejor es reservarle la IP en el router.')
                ->modalSubmitActionLabel('Guardar')
                ->fillForm(fn () => [
                    'activa' => ConfiguracionDeLaImpresora::activa(),
                    'ip' => ConfiguracionDeLaImpresora::ip(),
                ])
                ->schema([
                    Toggle::make('activa')
                        ->label('Prendida en fabOS')
                        ->helperText('Apagada, nadie puede escanear; la página lo dice.'),
                    TextInput::make('ip')
                        ->label('IP de la impresora')
                        ->placeholder('192.168.50.20')
                        ->helperText('La de la red del laboratorio. Se ve en la pantalla de la impresora, en el ícono de Wi-Fi.')
                        ->requiredIf('activa', true)
                        ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if (filled($value) && ! ConfiguracionDeLaImpresora::ipValida($value)) {
                                $fail('Escribe una IP de la red del laboratorio, como 192.168.50.20.');
                            }
                        }),
                ])
                ->action(function (array $data, Multifuncional $impresora): void {
                    ConfiguracionDeLaImpresora::guardar((bool) $data['activa'], $data['ip'] ?? null);

                    if (! $impresora->configurada()) {
                        Notification::make()->title('Guardado: la impresora quedó apagada en fabOS')->success()->send();

                        return;
                    }

                    // Se prueba de una vez: así se sabe si la IP es la buena.
                    $estado = $impresora->estado(fresco: true);
                    $estado->conectada
                        ? Notification::make()->title('Guardado. La impresora responde en ' . ConfiguracionDeLaImpresora::ip())
                            ->body('Estado: ' . $estado->titulo())->success()->send()
                        : Notification::make()->title('Guardado, pero no responde en ' . ConfiguracionDeLaImpresora::ip())
                            ->body('Revisa la IP y que la impresora esté prendida y en el Wi-Fi del laboratorio.')
                            ->warning()->persistent()->send();
                }),
        ];
    }
}
