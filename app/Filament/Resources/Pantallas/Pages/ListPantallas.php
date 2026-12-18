<?php

namespace App\Filament\Resources\Pantallas\Pages;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Models\Iot\Pantalla;
use App\Models\User;
use App\Services\Iot\PublicadorDeFirmware;
use App\Services\Iot\ImportadorDeAgenda;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use RuntimeException;

class ListPantallas extends ListRecords
{
    protected static string $resource = PantallaResource::class;

    /** Las pantallas activas que pueden pasar a esa versión. */
    private function porActualizar(string $version): \Illuminate\Support\Collection
    {
        return Pantalla::where('activa', true)->get()
            ->filter(fn (Pantalla $p) => PantallaResource::canEdit($p) && $p->puedeRecibirFirmware($version));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importar')
                ->label('Cargar agenda (CSV o Excel)')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn () => PantallaResource::canCreate())
                ->modalHeading('Cargar la agenda de los salones')
                ->modalDescription(new HtmlString(
                    'Una fila por actividad con las columnas <strong>salon, fecha, hora_inicio, duracion_min, actividad, responsable</strong> '
                    . '(en vez de duracion_min sirve <em>hora_fin</em>). El salón tiene que tener su pantalla registrada. '
                    . 'Si una fila tiene un error no se carga nada y se dice cuál; si una actividad ya existe (mismo salón, hora y nombre), se actualiza.'
                ))
                ->modalSubmitActionLabel('Cargar')
                ->schema([
                    FileUpload::make('archivo')
                        ->label('Archivo')
                        ->disk('local')
                        ->directory('pantallas/importaciones')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.csv', '.xlsx'])
                        ->maxSize(5120)
                        ->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    $ruta = Storage::disk('local')->path($data['archivo']);

                    try {
                        $r = app(ImportadorDeAgenda::class)->importar($ruta, (string) $data['archivo']);
                    } catch (RuntimeException $e) {
                        Notification::make()->title('No se cargó')->body($e->getMessage())->danger()->persistent()->send();
                        $action->halt();
                    } finally {
                        Storage::disk('local')->delete($data['archivo']);
                    }

                    if ($r['errores'] !== []) {
                        Notification::make()
                            ->title('No se cargó nada: hay ' . count($r['errores']) . ' ' . (count($r['errores']) === 1 ? 'fila con error' : 'filas con error'))
                            ->body(new HtmlString(implode('<br>', array_map('e', array_slice($r['errores'], 0, 12))) . (count($r['errores']) > 12 ? '<br>…' : '') . '<br><br>Corrige el archivo y vuelve a cargarlo.'))
                            ->danger()
                            ->persistent()
                            ->send();
                        $action->halt();
                    }

                    Notification::make()
                        ->title('Agenda cargada')
                        ->body($r['creadas'] . ' actividades nuevas' . ($r['actualizadas'] ? ' y ' . $r['actualizadas'] . ' actualizadas' : '') . '. Las pantallas con Versión 3 la toman a las 6:00 o al pulsar «salir»; las demás, la próxima vez que se actualicen.')
                        ->success()
                        ->send();
                }),
            Action::make('plantilla')
                ->label('Plantilla')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => response()->streamDownload(
                    fn () => print(ImportadorDeAgenda::plantillaCsv()),
                    'agenda-de-salones.csv',
                    ['Content-Type' => 'text/csv; charset=UTF-8'],
                )),
            Action::make('actualizarTodas')
                ->label('Actualizar todas por wifi')
                ->icon('heroicon-o-wifi')
                ->color('gray')
                ->visible(fn () => PantallaResource::canCreate())
                ->modalHeading('Actualizar el programa de todas las pantallas')
                ->modalDescription('Cada una la instala cuando despierte. Las que ya la tienen, nunca se han conectado '
                    . 'o necesitan instalación por USB no cambian. Si es una versión nueva, pruébala antes en una sola.')
                ->schema([PantallaResource::selectorDeVersion()])
                ->action(function (array $data): void {
                    $pantallas = $this->porActualizar($data['version'])->each->pedirFirmware($data['version']);
                    Notification::make()->success()->title('Actualización pedida a ' . $pantallas->count() . ' pantalla(s)')->send();
                }),
            Action::make('subirVersion')
                ->label('Subir versión nueva')
                ->icon('heroicon-o-cloud-arrow-up')
                ->color('gray')
                // Es código que corre en las pantallas: solo superadmin.
                ->visible(fn () => auth()->user()?->hasRole(User::ROL_SUPERADMIN) ?? false)
                ->modalHeading('Subir una versión nueva del programa')
                ->modalDescription(new HtmlString(
                    'Se sube el archivo ya compilado, no el .ino. En Arduino IDE: <strong>Sketch → Export compiled binary</strong> con '
                    . 'ESP32S3 Dev Module, 8 MB de flash, partición «8M with spiffs», PSRAM «OPI» y USB CDC On Boot «Disabled». '
                    . 'Antes, sube el número FW_API. Publicar no actualiza ninguna pantalla: eso se pide después.'
                ))
                ->modalSubmitActionLabel('Publicar')
                ->schema([
                    FileUpload::make('programa')
                        ->label('Archivo «.ino.bin»')
                        ->disk('local')
                        ->directory('pantallas/firmware-subido')
                        ->maxSize(3300)
                        ->required(),
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->default(fn () => 'Versión ' . (count(Pantalla::firmwaresPublicados()) + 1))
                        ->required()->maxLength(60),
                    Textarea::make('cambios')
                        ->label('Qué cambia (una línea por cambio)')
                        ->required()->maxLength(1000)->rows(4),
                ])
                ->action(function (array $data, Action $action): void {
                    $disco = Storage::disk('local');

                    try {
                        $version = app(PublicadorDeFirmware::class)->publicar(
                            (string) $disco->get($data['programa']), $data['nombre'], $data['cambios'], auth()->user(),
                        );
                    } catch (RuntimeException $e) {
                        Notification::make()->title('No se publicó')->body($e->getMessage())->danger()->persistent()->send();
                        $action->halt();
                    } finally {
                        $disco->delete($data['programa']);
                    }

                    Notification::make()->success()->title('Publicada la ' . Pantalla::nombreDeFirmware($version))
                        ->body('Ya se puede elegir al instalar o actualizar. Pruébala primero en una sola pantalla.')->send();
                }),
            Action::make('borrarVersion')
                ->label('Borrar versión')
                ->icon('heroicon-o-trash')
                ->color('gray')
                ->visible(fn () => (auth()->user()?->hasRole(User::ROL_SUPERADMIN) ?? false)
                    && app(PublicadorDeFirmware::class)->subidas() !== [])
                ->modalHeading('Borrar una versión subida')
                ->modalDescription('Deja de ofrecerse y se anulan las actualizaciones pendientes. Las pantallas que ya la tengan siguen con ella hasta que les pidas otra.')
                ->modalSubmitActionLabel('Borrar')
                ->schema([
                    Select::make('version')->label('Versión')->required()
                        ->options(fn () => app(PublicadorDeFirmware::class)->subidas()),
                ])
                ->action(function (array $data): void {
                    app(PublicadorDeFirmware::class)->borrar($data['version']);
                    Notification::make()->success()->title('Versión borrada')->send();
                }),
            Action::make('mapa')
                ->label('Mapa')
                ->icon('heroicon-o-map-pin')
                ->color('gray')
                ->url(fn () => PantallaResource::getUrl('mapa')),
            CreateAction::make(),
        ];
    }
}
