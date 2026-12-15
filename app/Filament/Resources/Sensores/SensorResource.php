<?php

namespace App\Filament\Resources\Sensores;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Filament\Resources\Sensores\Pages\EditSensor;
use App\Filament\Resources\Sensores\Pages\ListSensores;
use App\Filament\Resources\Sensores\Pages\VerSensor;
use App\Models\Iot\Sensor;
use App\Services\Iot\Magnitudes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Sensores LoRaWAN que llegan por The Things Network (docs/IOT-TTN.md).
 *
 * No se crean aquí: cada nodo aparece solo con su primer dato. Aquí se le pone
 * nombre y lugar, y se ven sus lecturas en vivo.
 */
class SensorResource extends Resource
{
    use ControlaSuAcceso;

    protected static ?string $model = Sensor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $modelLabel = 'Sensor LoRaWAN';

    protected static ?string $pluralModelLabel = 'Sensores LoRaWAN';

    protected static ?string $navigationLabel = 'Sensores LoRaWAN';

    protected static ?string $slug = 'sensores';

    protected static ?int $navigationSort = 43;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Dispositivos IoT';
    }

    /** Llegan solos por el webhook de TTN: no hay nada que crear a mano. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('El sensor')
                ->description(fn (?Sensor $record) => $record
                    ? 'DevEUI ' . $record->dev_eui . ' · en TTN «' . ($record->ttn_device_id ?? '—') . '» de la aplicación «' . ($record->ttn_application_id ?? '—') . '»'
                    : null)
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->required()->maxLength(120)
                        ->placeholder('Ambiente · sala de impresión 3D'),
                    TextInput::make('ubicacion')
                        ->label('Dónde está')
                        ->maxLength(255)
                        ->placeholder('Fundadores, piso 3 · junto a las impresoras'),
                    Toggle::make('activo')
                        ->default(true)->inline(false)
                        ->helperText('Apagado, lo que mande se ignora (TTN recibe un 202) y no se guarda.'),
                    Toggle::make('en_portada')
                        ->label('Su temperatura, en la portada del sitio')
                        ->inline(false)
                        ->helperText('Se ve en fablabean.com mientras el dato tenga menos de dos horas. Si hay varios marcados, sale el más reciente.'),
                    Textarea::make('notas')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('10s')
            ->defaultSort('ultima_lectura_at', 'desc')
            ->recordUrl(fn (Sensor $s) => static::getUrl('ver', ['record' => $s]))
            ->columns([
                TextColumn::make('nombre')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (Sensor $s) => $s->ubicacion),
                TextColumn::make('modelo')
                    ->label('Modelo')
                    ->state(fn (Sensor $s) => trim(ucfirst((string) $s->marca) . ' ' . strtoupper((string) $s->modelo)) ?: 'Sin dato')
                    ->color('gray'),
                TextColumn::make('ahora')
                    ->label('Último dato')
                    ->state(fn (Sensor $s) => collect(Magnitudes::ordenar($s->ultimos_valores ?? []))
                        ->except(['battery', 'infrared', 'infrared_and_visible'])
                        ->take(4)
                        ->map(fn ($v, $k) => Magnitudes::formatear($k, $v))
                        ->implode(' · ') ?: '—'),
                TextColumn::make('bateria')
                    ->label('Batería')
                    ->state(fn (Sensor $s) => $s->ultimos_valores['battery'] ?? null)
                    ->formatStateUsing(fn ($state) => $state . ' %')
                    ->placeholder('—')
                    ->color(fn ($state) => $state !== null && $state < 20 ? 'danger' : null),
                TextColumn::make('senal')
                    ->label('Conexión')
                    ->badge()
                    ->state(fn (Sensor $s) => match (true) {
                        ! $s->activo => 'Apagado',
                        $s->ultima_lectura_at === null => 'Sin datos',
                        $s->sinSenal() => 'Sin señal',
                        default => 'Recibiendo',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Recibiendo' => 'success', 'Apagado' => 'gray', default => 'danger',
                    })
                    ->description(fn (Sensor $s) => $s->ultima_lectura_at
                        ? 'hace ' . $s->ultima_lectura_at->locale('es')->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE)
                        : null),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('En vivo')
                    ->icon('heroicon-o-chart-bar')
                    ->url(fn (Sensor $s) => static::getUrl('ver', ['record' => $s])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSensores::route('/'),
            'ver' => VerSensor::route('/{record}'),
            'edit' => EditSensor::route('/{record}/editar'),
        ];
    }
}
