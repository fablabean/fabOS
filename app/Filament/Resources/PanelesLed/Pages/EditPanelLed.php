<?php

namespace App\Filament\Resources\PanelesLed\Pages;

use App\Filament\Resources\PanelesLed\PanelLedResource;
use App\Models\Iot\PanelLed;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

/** @property PanelLed $record */
class EditPanelLed extends EditRecord
{
    protected static string $resource = PanelLedResource::class;

    /** El orden guardado, al día con lo que el panel contó: lo nuevo al final, lo que ya no está, fuera. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $actual = collect($this->record->listaDelPanel())->keyBy('id');
        $orden = collect($data['orden_lista'] ?? [])->pluck('id')->filter(fn ($id) => $actual->has($id))
            ->merge($actual->keys())->unique()->values();

        $data['orden_lista'] = $orden->map(fn ($id) => Arr::only($actual[$id], ['id', 'tipo', 'nombre']))->all();

        return $data;
    }

    /** Solo se manda un orden si es distinto del que el panel ya tiene: así guardar el brillo no lo pisa. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $pedido = array_map('strval', array_column($data['orden_lista'] ?? [], 'id'));

        // Con la lista ya contada, lo que falta en el orden es lo que se quitó con la papelera.
        $actuales = array_map('strval', array_column($this->record->listaDelPanel(), 'id'));

        if ($actuales !== [] && array_diff($actuales, $pedido) !== []) {
            $n = $this->record->quitarDeLaLista($pedido);
            Notification::make()->warning()->title("Se quitan {$n} elemento(s) de la lista")->body('El panel los quita en menos de un minuto.')->send();
            $actuales = array_values(array_intersect($actuales, $pedido));
        }

        if ($pedido === $actuales) {
            $data['orden_lista'] = null;
        }

        return $data;
    }

    public function agregarMedio(string $nombre): void
    {
        $this->record->elementos()->create(['tipo' => 'imagen', 'medio' => $nombre, 'duracion' => 10, 'orden' => 0]);
        Notification::make()->success()->title('Agregada a la lista')->body($nombre)->send();
        $this->dispatch('$refresh');
    }

    /** La página avisa que alguien está mirando la vista en vivo; no repinta nada. */
    #[\Livewire\Attributes\Renderless]
    public function mirando(): void
    {
        $this->record->forceFill(['vista_pedida_at' => now()])->saveQuietly();
    }

    public function borrarMedio(string $nombre): void
    {
        $ok = $this->record->pedirBorrarMedio($nombre);
        Notification::make()->{$ok ? 'success' : 'warning'}()
            ->title($ok ? 'Pedido enviado: el panel lo borra en menos de un minuto' : 'No se puede borrar: está en la lista del panel')
            ->body($nombre)->send();
        $this->dispatch('$refresh');
    }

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
            Action::make('subir')
                ->label('Subir imágenes o GIFs')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->schema([
                    FileUpload::make('archivos')->label('Archivos')->multiple()->required()
                        ->disk('public')->directory('paneles-led/subidas')->preserveFilenames()
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'])
                        ->maxSize(10240)->maxFiles(10)
                        ->helperText('PNG, JPG, GIF, WEBP o BMP, hasta 10 MB cada uno. Llegan a la biblioteca del panel en menos de un minuto.'),
                    Toggle::make('agregar')->label('Agregarlas también a la lista')->default(true),
                ])
                ->action(function (array $data): void {
                    foreach ($data['archivos'] as $path) {
                        $nombre = $this->record->pedirSubirMedio($path);

                        if ($data['agregar'] ?? false) {
                            $this->record->elementos()->create(['tipo' => 'imagen', 'medio' => $nombre, 'duracion' => 10, 'orden' => 0]);
                        }
                    }

                    Notification::make()->success()->title('Subiendo al panel')->body('Aparecerán en la biblioteca en menos de un minuto.')->send();
                }),
            Action::make('reproducir')
                ->label('Reproducir ahora')
                ->icon('heroicon-o-play')
                ->color('gray')
                ->schema([
                    Select::make('id')->label('Qué')->required()
                        ->options(fn () => collect($this->record->reportado['lista'] ?? [])
                            ->mapWithKeys(fn ($i) => [$i['id'] => ($i['nombre'] ?? $i['id']) . ' (' . $i['tipo'] . ')'])->all())
                        ->helperText('La lista es la que el panel contó la última vez.'),
                ])
                ->action(function (array $data): void {
                    $this->record->ordenarReproducir($data['id']);
                    Notification::make()->success()->title('Pedido enviado')->body('El panel lo muestra en menos de un minuto.')->send();
                }),
            DeleteAction::make(),
        ];
    }
}
