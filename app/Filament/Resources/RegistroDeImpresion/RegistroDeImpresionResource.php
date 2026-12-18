<?php

namespace App\Filament\Resources\RegistroDeImpresion;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Filament\Resources\RegistroDeImpresion\Pages\ListRegistroDeImpresion;
use App\Filament\Resources\RegistroDeImpresion\Tables\RegistroDeImpresionTable;
use App\Models\TrabajoDeImpresion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Quién usó la impresora: para el equipo. Solo se mira.
 *
 * Muestra quién, cuándo, qué (escaneo o impresión), con qué opciones, cuántas
 * hojas y cómo terminó. A propósito NO muestra el documento, ni su nombre, ni
 * deja descargar nada: el laboratorio no necesita saber qué escanea o imprime
 * cada persona, y esos archivos se borran solos (fabos:limpiar-impresion).
 *
 * Sirve para saber quién la estaba usando si aparece un daño, y cuánto se usa.
 */
class RegistroDeImpresionResource extends Resource
{
    use ControlaSuAcceso;

    protected static ?string $model = TrabajoDeImpresion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Registro de la impresora';

    protected static ?string $modelLabel = 'Uso de la impresora';

    protected static ?string $pluralModelLabel = 'Registro de la impresora';

    protected static ?string $slug = 'registro-de-la-impresora';

    /** Junto a Impresión y escaneo en el menú. */
    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Laboratorio';
    }

    public static function table(Table $table): Table
    {
        return RegistroDeImpresionTable::configure($table);
    }

    // Un registro que se pudiera tocar no serviría como registro.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRegistroDeImpresion::route('/'),
        ];
    }
}
