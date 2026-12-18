<?php

namespace App\Filament\Resources\Pantallas;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Filament\Resources\Pantallas\Pages\CreatePantalla;
use App\Filament\Resources\Pantallas\Pages\EditPantalla;
use App\Filament\Resources\Pantallas\Pages\InstalarPantalla;
use App\Filament\Resources\Pantallas\Pages\ListPantallas;
use App\Filament\Resources\Pantallas\Pages\MapaDePantallas;
use App\Filament\Resources\Pantallas\RelationManagers\ActividadesRelationManager;
use App\Filament\Resources\Pantallas\RelationManagers\NovedadesRelationManager;
use App\Models\Iot\Pantalla;
use App\Models\Piso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/**
 * Las pantallas e-paper de los salones (IoT).
 *
 * Cada una está en un salón y muestra su agenda. Aquí se registra, se le
 * genera la clave para el ESP32, se carga la agenda (a mano o desde un CSV o
 * Excel) y se ve cómo va su batería, para saber cuál hay que cargar.
 */
class PantallaResource extends Resource
{
    use ControlaSuAcceso;

    protected static ?string $model = Pantalla::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTv;

    protected static ?string $modelLabel = 'Pantalla de salón';

    protected static ?string $pluralModelLabel = 'Pantallas de salones';

    protected static ?string $navigationLabel = 'Pantallas de salones';

    protected static ?int $navigationSort = 42;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Dispositivos IoT';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('La pantalla')
                ->columns(2)
                ->schema([
                    TextInput::make('salon')
                        ->label('Número del salón')
                        ->required()->maxLength(40)
                        ->placeholder('305')
                        ->helperText('Es lo que va arriba en la pantalla, y con lo que se reconoce en el CSV de la agenda.'),
                    TextInput::make('nombre')
                        ->label('Nombre interno')
                        ->required()->maxLength(120)
                        ->placeholder('Pantalla 305 · puerta'),
                    TextInput::make('ubicacion')
                        ->label('Dónde está')
                        ->maxLength(255)
                        ->placeholder('Junto a la puerta, a la derecha'),
                    Toggle::make('activa')
                        ->default(true)->inline(false)
                        ->helperText('Apagada, la pantalla no recibe nada y su QR deja de abrir la página del salón.'),
                    TextInput::make('correos_novedades')
                        ->label('Correos para las novedades')
                        ->helperText('Separados por coma. Les llega lo que se reporte desde el QR. Vacío: el correo general (PANTALLAS_CORREO_NOVEDADES).')
                        ->maxLength(255)
                        ->columnSpanFull(),
                ]),
            Section::make('En el mapa')
                ->description('El piso donde está y su punto sobre el plano, para encontrarla fácil.')
                ->schema([
                    Select::make('piso_id')
                        ->label('Edificio y piso')
                        ->options(fn () => Piso::opcionesPorEdificio())
                        ->searchable()
                        ->placeholder('Sin ubicar')
                        ->helperText(fn () => Piso::query()->exists() ? null : 'Aún no hay planos: se suben en «Planos de los pisos».')
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('punto_x', null);
                            $set('punto_y', null);
                        }),
                    Hidden::make('punto_x'),
                    Hidden::make('punto_y'),
                    ViewField::make('mapa')
                        ->hiddenLabel()
                        ->dehydrated(false)
                        ->view('filament.pantallas.ubicar')
                        ->viewData(fn (Get $get, ?Pantalla $record) => [
                            'piso' => filled($get('piso_id')) ? Piso::with('edificio')->find($get('piso_id')) : null,
                            'otras' => filled($get('piso_id'))
                                ? Pantalla::where('piso_id', $get('piso_id'))->whereNotNull('punto_x')->whereNotNull('punto_y')
                                    ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->get()
                                    ->map(fn (Pantalla $p) => static::puntoEnElMapa($p, conEnlace: false))->all()
                                : [],
                            'etiqueta' => $get('salon'),
                        ])
                        ->visible(fn (Get $get) => filled($get('piso_id'))),
                ]),
            Section::make('Así se ve ahora')
                ->description('Lo mismo que muestra la pantalla del salón la próxima vez que se actualice.')
                ->visibleOn('edit')
                ->schema([View::make('filament.pantallas.vista-previa')]),
        ]);
    }

    /**
     * El punto de una pantalla en el plano de su piso, con su estado para el color.
     *
     * @return array{x: float, y: float, etiqueta: string, estado: string, detalle: string, url: ?string}
     */
    public static function puntoEnElMapa(Pantalla $p, bool $conEnlace = true): array
    {
        $estado = $p->estadoEnElMapa();

        return [
            'x' => (float) $p->punto_x,
            'y' => (float) $p->punto_y,
            'etiqueta' => (string) $p->salon,
            'estado' => $estado,
            'detalle' => implode("\n", array_filter([
                $p->nombre,
                match ($estado) {
                    'nunca' => 'Nunca se conectó',
                    'sin_senal' => 'Sin señal desde ' . $p->visto_at->locale('es')->diffForHumans(),
                    'bateria' => 'Cargar: batería al ' . $p->bateria_pct . ' %',
                    default => 'Al día' . ($p->bateria_pct !== null ? ' · batería ' . $p->bateria_pct . ' %' : ''),
                },
                $p->ubicacion,
            ])),
            'url' => $conEnlace && static::canEdit($p) ? static::getUrl('edit', ['record' => $p]) : null,
        ];
    }

    /** Las versiones, cada una con su fecha y lo que cambia a la vista, para compararlas. */
    public static function selectorDeVersion(): Radio
    {
        return Radio::make('version')
            ->label('Versión')
            ->options(fn () => Pantalla::opcionesDeFirmware())
            ->descriptions(fn () => collect(Pantalla::firmwaresPublicados())
                ->map(function (array $m, string $version): HtmlString {
                    $cambios = $m['cambios'];

                    if (version_compare($version, Pantalla::FIRMWARE_CON_OTA, '<')) {
                        $cambios[] = 'Ojo: después de ponerla, para volver a cambiar de versión hará falta el cable USB.';
                    }

                    return new HtmlString(implode('<br>', array_map(fn ($c) => '• ' . e($c), $cambios)));
                })
                ->all())
            ->required();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('piso.edificio')->withCount(['novedades as novedades_abiertas' => fn ($n) => $n->whereNull('resuelta_at')]))
            ->defaultSort('salon')
            ->columns([
                TextColumn::make('salon')->label('Salón')->weight('bold')->searchable()->sortable()
                    ->description(fn (Pantalla $p) => collect([$p->piso?->nombreCompleto(), $p->ubicacion])->filter()->implode(' · ') ?: null),
                TextColumn::make('bateria')
                    ->label('Batería')
                    ->badge()
                    ->state(fn (Pantalla $p) => match (true) {
                        $p->bateria_pct === null => 'Sin dato',
                        (bool) $p->cargando => $p->bateria_pct . ' % · cargando',
                        $p->bateriaBaja() => $p->bateria_pct . ' % · cargar',
                        default => $p->bateria_pct . ' %',
                    })
                    ->color(fn (Pantalla $p) => match (true) {
                        $p->bateria_pct === null => 'gray',
                        (bool) $p->cargando => 'info',
                        $p->bateriaBaja() => 'danger',
                        $p->bateria_pct < 40 => 'warning',
                        default => 'success',
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('bateria_pct', $direction)),
                TextColumn::make('senal')
                    ->label('Última señal')
                    ->badge()
                    ->state(fn (Pantalla $p) => match (true) {
                        ! $p->visto_at => 'Nunca se conectó',
                        $p->sinSenal() => 'Sin señal',
                        default => 'Al día',
                    })
                    ->color(fn (string $state) => $state === 'Al día' ? 'success' : 'danger')
                    ->description(fn (Pantalla $p) => $p->visto_at
                        ? $p->visto_at->locale('es')->diffForHumans() . ($p->motivo === 'boton' ? ' · con el botón' : '')
                        : null),
                TextColumn::make('ahora')
                    ->label('Ahora')
                    ->state(fn (Pantalla $p) => $p->actividadEn(now())?->titulo ?? 'Libre')
                    ->limit(40),
                TextColumn::make('novedades_abiertas')
                    ->label('Novedades')
                    ->badge()
                    ->color(fn ($state) => $state ? 'warning' : 'gray'),
                TextColumn::make('firmware')
                    ->placeholder('Sin dato')
                    ->formatStateUsing(fn (string $state) => Pantalla::nombreDeFirmware($state))
                    ->description(fn (Pantalla $p) => match (true) {
                        $p->firmware_objetivo === null || $p->firmware === $p->firmware_objetivo => null,
                        $p->actualizacionFallo() => 'Falló al pasar a ' . Pantalla::nombreDeFirmware($p->firmware_objetivo),
                        default => 'Pendiente: ' . Pantalla::nombreDeFirmware($p->firmware_objetivo),
                    }),
                TextColumn::make('rssi')->label('Wifi (dBm)')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('piso_id')
                    ->label('Edificio y piso')
                    ->options(fn () => Piso::opcionesPorEdificio()),
            ])
            ->recordActions([
                Action::make('instalar')
                    ->label('Instalar por USB')
                    ->icon('heroicon-o-arrow-down-on-square')
                    ->visible(fn (Pantalla $p) => static::canEdit($p))
                    ->url(fn (Pantalla $p) => static::getUrl('instalar', ['record' => $p])),
                Action::make('actualizar')
                    ->label('Actualizar por wifi')
                    ->icon('heroicon-o-wifi')
                    ->visible(fn (Pantalla $p) => static::canEdit($p) && $p->puedeRecibirFirmware())
                    ->modalDescription('Se instala la próxima vez que se conecte: la Versión 3, a las 6:00 o al pulsar «salir»; la 2, al cambiar la agenda o cada 6 horas. Prueba primero con una sola pantalla.')
                    ->schema([static::selectorDeVersion()])
                    ->action(fn (array $data, Pantalla $p) => $p->pedirFirmware($data['version'])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('actualizarVarias')
                    ->label('Actualizar por wifi')
                    ->icon('heroicon-o-wifi')
                    ->modalDescription('Cada una se actualiza cuando despierte. Hazlo después de comprobar que en una quedó bien.')
                    ->schema([static::selectorDeVersion()])
                    ->action(fn (array $data, Collection $records) => $records
                        ->filter(fn (Pantalla $p) => static::canEdit($p) && $p->puedeRecibirFirmware($data['version']))
                        ->each->pedirFirmware($data['version']))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getRelations(): array
    {
        return [ActividadesRelationManager::class, NovedadesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPantallas::route('/'),
            'mapa' => MapaDePantallas::route('/mapa'),
            'create' => CreatePantalla::route('/crear'),
            'edit' => EditPantalla::route('/{record}/editar'),
            'instalar' => InstalarPantalla::route('/{record}/instalar'),
        ];
    }
}
