<?php

namespace App\Filament\Resources\Pisos;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Filament\Resources\Pisos\Pages\CreatePiso;
use App\Filament\Resources\Pisos\Pages\EditPiso;
use App\Filament\Resources\Pisos\Pages\ListPisos;
use App\Models\Piso;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los planos isométricos de cada piso de la Universidad, sobre los que se
 * ubica con un punto cada pantalla de salón.
 */
class PisoResource extends Resource
{
    use ControlaSuAcceso;

    protected static ?string $model = Piso::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $modelLabel = 'plano de piso';

    protected static ?string $pluralModelLabel = 'Planos de los pisos';

    protected static ?string $navigationLabel = 'Planos de los pisos';

    protected static ?int $navigationSort = 43;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Dispositivos IoT';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('El piso')
                ->columns(3)
                ->schema([
                    Select::make('edificio_id')
                        ->label('Edificio')
                        ->relationship('edificio', 'nombre')
                        ->createOptionForm([TextInput::make('nombre')->label('Nombre del edificio')->required()->maxLength(80)->unique('edificios', 'nombre')])
                        ->searchable()->preload()->required(),
                    TextInput::make('nombre')
                        ->label('Piso')
                        ->required()->maxLength(80)
                        ->placeholder('Piso 3'),
                    TextInput::make('nivel')
                        ->label('Nivel')
                        ->numeric()->integer()->default(0)->required()
                        ->helperText('Para ordenarlos: 3 el piso 3, −1 el sótano.'),
                    FileUpload::make('archivo')
                        ->label(fn (?Piso $record) => $record?->tienePlano() ? 'Cambiar el plano' : 'Plano isométrico')
                        ->helperText('PNG con fondo transparente, idealmente el render isométrico del piso. Se guarda a ' . \App\Services\Planos\ProcesadorDePlano::ANCHO . ' px de ancho y se le hace su versión en boceto.')
                        ->disk('local')
                        ->directory('pisos/subidas')
                        ->image()
                        ->maxSize(20480)
                        ->required(fn (?Piso $record) => ! $record?->tienePlano())
                        ->columnSpanFull(),
                ]),
            Section::make('El plano')
                ->visible(fn (?Piso $record) => $record?->tienePlano() ?? false)
                ->schema([View::make('filament.planos.vista-del-piso')]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderBy(
                \App\Models\Edificio::select('nombre')->whereColumn('edificios.id', 'pisos.edificio_id')
            )->orderBy('nivel')->orderBy('nombre'))
            ->defaultGroup('edificio.nombre')
            ->columns([
                ImageColumn::make('miniatura')
                    ->label('')
                    ->state(fn (Piso $p) => $p->urlDelPlano())
                    ->imageHeight(56),
                TextColumn::make('nombre')->label('Piso')->weight('bold')->searchable(),
                TextColumn::make('edificio.nombre')->label('Edificio')->searchable(),
                TextColumn::make('pantallas_count')->counts('pantallas')->label('Pantallas')->badge()->color(fn ($state) => $state ? 'info' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('edificio_id')->label('Edificio')->relationship('edificio', 'nombre'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPisos::route('/'),
            'create' => CreatePiso::route('/crear'),
            'edit' => EditPiso::route('/{record}/editar'),
        ];
    }
}
