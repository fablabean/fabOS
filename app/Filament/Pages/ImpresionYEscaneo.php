<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Impresión y escaneo en el menú de la izquierda, junto a Activo IA.
 *
 * Es la misma pieza que ven los estudiantes en Mi cuenta
 * (App\Livewire\ImpresionYEscaneo), dentro del marco del panel.
 *
 * Quién la ve en el menú lo decide la matriz, como todas las secciones
 * (*Configuración → Roles y accesos*), y además hace falta poder usar la
 * impresora: con la cuenta desactivada no entra aunque la casilla esté
 * marcada. Quien no la tenga en el menú la sigue teniendo en Mi cuenta.
 */
class ImpresionYEscaneo extends Page
{
    use ControlaSuAcceso {
        canAccess as permitidoPorLaMatriz;
    }

    protected string $view = 'filament.pages.impresion-y-escaneo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static ?string $navigationLabel = 'Impresión y escaneo';

    protected static ?string $title = 'Impresión y escaneo';

    protected static ?string $slug = 'impresion-y-escaneo';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Laboratorio';
    }

    public static function canAccess(): bool
    {
        $persona = auth()->user();

        return $persona instanceof User
            && $persona->puedeUsarLaImpresora()
            && static::permitidoPorLaMatriz();
    }

    public function getSubheading(): ?string
    {
        return 'Escanea en la multifuncional del laboratorio y descarga el resultado. Cada persona ve solo sus solicitudes.';
    }
}
