<?php

namespace App\Filament\Acciones;

use App\Models\Asset;
use App\Models\Supply;
use App\Services\Ia\Inventario\FotoParaLaIa;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Encontrar en la lista lo que no tiene foto, y ponérsela ahí mismo.
 *
 * La foto va al disco privado, como las de Activo IA: se ve en el panel y no
 * se publica. No lleva huella, así que no sirve para reconocer; para eso está
 * «Es este» en Activo IA.
 */
class FotoDeInventarioEnLista
{
    public static function filtro(): SelectFilter
    {
        return SelectFilter::make('foto_de_inventario')
            ->label('Foto')
            ->options([
                'sin' => 'Sin ninguna foto',
                'respaldo' => 'Solo foto de repisa o tapada',
            ])
            ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                'sin' => $query->whereNull('photo_path')->whereDoesntHave('fotosDeInventario'),
                'respaldo' => $query->whereNull('photo_path')
                    ->whereHas('fotosDeInventario')
                    ->whereDoesntHave('fotosDeInventario', fn (Builder $q) => $q->where('respaldo', false)),
                default => $query,
            });
    }

    public static function poner(): Action
    {
        return Action::make('ponerFoto')
            ->label('Poner foto')
            ->icon('heroicon-o-camera')
            ->color('gray')
            ->visible(fn (Asset|Supply $record) => ! $record->tieneFotoClara() && (auth()->user()?->can('update', $record) ?? false))
            ->modalHeading(fn (Asset|Supply $record) => 'Foto de «' . $record->name . '»')
            ->modalDescription('Se ve aquí en el panel; no se publica en el sitio.')
            ->modalSubmitActionLabel('Guardar foto')
            ->schema([
                FileUpload::make('foto')
                    ->label('Foto')
                    ->image()
                    ->maxSize(15360)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (Asset|Supply $record, array $data): void {
                try {
                    $foto = app(FotoParaLaIa::class)->preparar($data['foto']->getRealPath());
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                $record->fotosDeInventario()->create([
                    'ruta' => $foto['ruta'], 'huella' => [], 'respaldo' => true, 'user_id' => auth()->id(),
                ]);

                Notification::make()->title('Foto guardada')->success()->send();
            });
    }
}
