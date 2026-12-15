<?php

namespace App\Filament\Resources\PanelesLed\RelationManagers;

use App\Models\Iot\ElementoDePanelLed;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Lo que mostrará el panel: textos e imágenes, cada uno con su horario. */
class ElementosRelationManager extends RelationManager
{
    protected static string $relationship = 'elementos';

    protected static ?string $title = 'Qué se muestra';

    protected static ?string $modelLabel = 'elemento';

    public function form(Schema $schema): Schema
    {
        $tz = config('fabos.lab.timezone');

        return $schema->components([
            Select::make('tipo')->options(ElementoDePanelLed::TIPOS)->default('texto')->required()->live(),
            Toggle::make('activo')->default(true)->inline(false),
            TextInput::make('texto')
                ->maxLength(250)->columnSpanFull()
                ->visible(fn ($get) => $get('tipo') === 'texto')
                ->required(fn ($get) => $get('tipo') === 'texto'),
            ColorPicker::make('color')->label('Color del texto')->default('#ffcc00')
                ->visible(fn ($get) => $get('tipo') === 'texto'),
            ColorPicker::make('fondo')->label('Fondo')->default('#000000')
                ->visible(fn ($get) => $get('tipo') === 'texto'),
            FileUpload::make('imagen_path')
                ->label('Imagen')
                ->helperText('PNG, JPG o GIF. El panel es cuadrado: lo mejor es una imagen cuadrada.')
                ->disk('public')
                ->directory('paneles-led')
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif'])
                ->maxSize(4096)
                ->columnSpanFull()
                ->visible(fn ($get) => $get('tipo') === 'imagen')
                ->required(fn ($get) => $get('tipo') === 'imagen'),
            TextInput::make('duracion')->label('Segundos en pantalla')->numeric()->minValue(3)->maxValue(600)->default(15)->required(),
            TextInput::make('orden')->numeric()->default(0)->helperText('Los de número menor salen primero.'),
            DateTimePicker::make('desde_at')->label('Desde')->seconds(false)->timezone($tz)
                ->helperText('Vacío: desde ya.'),
            DateTimePicker::make('hasta_at')->label('Hasta')->seconds(false)->timezone($tz)->after('desde_at')
                ->helperText('Vacío: sin fin.'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        $tz = config('fabos.lab.timezone');

        return $table
            ->defaultSort('orden')
            ->columns([
                TextColumn::make('tipo')->badge()->formatStateUsing(fn ($state) => ElementoDePanelLed::TIPOS[$state] ?? $state),
                TextColumn::make('texto')->label('Contenido')->wrap()
                    ->state(fn (ElementoDePanelLed $e) => $e->tipo === 'texto' ? $e->texto : basename((string) $e->imagen_path)),
                TextColumn::make('duracion')->label('Segundos'),
                TextColumn::make('desde_at')->label('Cuándo')
                    ->state(fn (ElementoDePanelLed $e) => match (true) {
                        $e->desde_at && $e->hasta_at => $e->desde_at->timezone($tz)->format('d/m H:i') . ' → ' . $e->hasta_at->timezone($tz)->format('d/m H:i'),
                        (bool) $e->desde_at => 'desde ' . $e->desde_at->timezone($tz)->format('d/m H:i'),
                        (bool) $e->hasta_at => 'hasta ' . $e->hasta_at->timezone($tz)->format('d/m H:i'),
                        default => 'siempre',
                    }),
                IconColumn::make('ahora')->label('Ahora')->boolean()
                    ->state(fn (ElementoDePanelLed $e) => $e->estaActivo(now())),
            ])
            ->headerActions([CreateAction::make()->label('Agregar')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }
}
