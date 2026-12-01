<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Services\Sistema\Capacidad;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;

/**
 * fabOS de un vistazo: cómo está armado, cuánto ocupa, cuánto se usa y cuánto
 * aguanta (§20).
 *
 * Es la página que se le muestra a la Universidad cuando pregunta si el
 * sistema debería irse a la nube. Lo redactado explica; las cifras se leen al
 * abrirla, para que no se queden atrás del sistema.
 */
class ArquitecturaYCapacidad extends Page
{
    use ControlaSuAcceso;

    protected string $view = 'filament.pages.arquitectura-y-capacidad';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): string | \UnitEnum | null
    {
        return 'Documentación';
    }

    public static function getNavigationLabel(): string
    {
        return 'Arquitectura y capacidad';
    }

    public function getTitle(): string
    {
        return 'fabOS: arquitectura, uso y capacidad';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('medir')
                ->label('Volver a medir')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function () {
                    Cache::forget('capacidad:uso');
                    app(Capacidad::class)->archivos(refrescar: true);
                    Notification::make()->title('Medido de nuevo')->success()->send();
                }),

            Action::make('imprimir')
                ->label('Imprimir o guardar PDF')
                ->icon('heroicon-o-printer')
                ->alpineClickHandler('window.print()'),
        ];
    }

    public function getViewData(): array
    {
        $c = app(Capacidad::class);
        $base = $c->baseDeDatos();
        $archivos = $c->archivos();
        $uso = $c->uso();

        return [
            'servidor'   => $c->servidor(),
            'base'       => $base,
            'archivos'   => $archivos,
            'uso'        => $uso,
            'codigo'     => $c->codigo(),
            'proyeccion' => $c->proyeccion($uso, $archivos, $base),
            'prueba'     => Capacidad::PRUEBA_DE_CARGA,
            'aws'        => Capacidad::escenariosAws(),
            'preciosAws' => Capacidad::PRECIOS_AWS,
        ];
    }
}
