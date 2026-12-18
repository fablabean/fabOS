<?php

namespace App\Filament\Resources\PanelesLed;

use App\Filament\Concerns\ControlaSuAcceso;
use App\Filament\Resources\PanelesLed\Pages\CreatePanelLed;
use App\Filament\Resources\PanelesLed\Pages\EditPanelLed;
use App\Filament\Resources\PanelesLed\Pages\ListPanelesLed;
use App\Filament\Resources\PanelesLed\RelationManagers\ElementosRelationManager;
use App\Models\Iot\PanelLed;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Paneles de LEDs: lo que se muestra en ellos se decide aquí y un programa en
 * su Raspberry lo aplica (docs/PANEL-LED.md).
 */
class PanelLedResource extends Resource
{
    use ControlaSuAcceso;

    protected static ?string $model = PanelLed::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static ?string $modelLabel = 'Panel de LEDs';

    protected static ?string $pluralModelLabel = 'Paneles de LEDs';

    protected static ?string $navigationLabel = 'Paneles de LEDs';

    protected static ?int $navigationSort = 45;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Dispositivos IoT';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')->required()->maxLength(120)->placeholder('Panel de la entrada'),
            Toggle::make('activo')
                ->default(true)->inline(false)
                ->helperText('Apagado, su programa no recibe nada y el panel se queda como está.'),
            Section::make('Vista en vivo')
                ->description('Lo que cuenta el programa de la Raspberry cada 30 segundos.')
                ->schema([View::make('filament.paneles-led.vista')->viewData(fn (?PanelLed $record) => ['panel' => $record])])
                ->columnSpanFull()
                ->visible(fn (string $operation) => $operation === 'edit'),
            Section::make('Orden de la lista')
                ->description('Arrastra para ordenar todo lo que muestra el panel, también lo que ya tenía; con la papelera lo quitas de la lista. Se aplica al guardar.')
                ->schema([
                    Repeater::make('orden_lista')->hiddenLabel()
                        ->schema([Hidden::make('id'), Hidden::make('tipo'), Hidden::make('nombre')])
                        ->itemLabel(fn (array $state): string => (['text' => 'Texto', 'image' => 'Imagen', 'clock' => 'Reloj'][$state['tipo'] ?? ''] ?? '') . ' · ' . ($state['nombre'] ?? ''))
                        ->reorderableWithDragAndDrop()->addable(false)->collapsed()
                        ->deleteAction(fn ($action) => $action->requiresConfirmation()->modalDescription('Se quita de la lista del panel al guardar. Si es un archivo de la biblioteca, el archivo no se borra.'))
                        ->helperText('Si el panel no ha contado su lista, aquí no hay nada que ordenar.'),
                ])->columnSpanFull()
                ->visible(fn (string $operation) => $operation === 'edit'),
            Section::make('Biblioteca del panel')
                ->description('Las imágenes que tiene el panel. «+ A la lista» las agrega a lo que muestra fabOS.')
                ->schema([View::make('filament.paneles-led.biblioteca')->viewData(fn (?PanelLed $record) => ['panel' => $record])])
                ->columnSpanFull()->collapsible()
                ->visible(fn (string $operation) => $operation === 'edit'),
            Section::make('Pantalla')
                ->description('Se aplica al guardar, en menos de un minuto. Sin tocar = se deja lo que tenga el panel.')
                ->schema([
                    ToggleButtons::make('solo_panel')->label('Paneles en uso')->inline()
                        ->options([0 => 'Los 4', 1 => 'Solo 1', 2 => 'Solo 2', 3 => 'Solo 3', 4 => 'Solo 4'])
                        ->helperText('Con «Solo N», los demás paneles quedan apagados.')
                        ->columnSpanFull(),
                    self::deslizador('brillo', 'Brillo general')->columnSpanFull(),
                    self::deslizador('brillos.0', 'Panel 1'),
                    self::deslizador('brillos.1', 'Panel 2'),
                    self::deslizador('brillos.2', 'Panel 3'),
                    self::deslizador('brillos.3', 'Panel 4')
                        ->helperText('El brillo por panel solo se aplica si mueves los 4.'),
                ])->columns(2)->columnSpanFull()
                ->visible(fn (string $operation) => $operation === 'edit'),
        ])->columns(2);
    }

    /** Una barra de 0 a 100, como la del panel; el número se ve al lado. */
    private static function deslizador(string $campo, string $etiqueta): TextInput
    {
        return TextInput::make($campo)->label($etiqueta)->type('range')
            ->extraInputAttributes(['min' => 0, 'max' => 100, 'step' => 1])
            ->hint(fn ($state) => ($state === null || $state === '') ? 'sin tocar' : $state . '%')
            ->live(onBlur: true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->columns([
                TextColumn::make('nombre')->weight('bold')->searchable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (PanelLed $p) => match (true) {
                        ! $p->activo => 'Apagado',
                        $p->visto_at === null => 'Nunca se conectó',
                        $p->sinSenal() => 'Sin señal',
                        $p->error !== null => 'Con error',
                        $p->alDia() => 'Al día',
                        default => 'Actualizándose',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Al día' => 'success', 'Actualizándose' => 'warning', 'Apagado' => 'gray', default => 'danger',
                    })
                    ->description(fn (PanelLed $p) => $p->error ?: ($p->visto_at ? 'visto ' . $p->visto_at->locale('es')->diffForHumans() : null)),
                TextColumn::make('ahora')
                    ->label('Se muestra')
                    ->state(fn (PanelLed $p) => count($p->lista()) . ' elemento(s)'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ElementosRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPanelesLed::route('/'),
            'create' => CreatePanelLed::route('/crear'),
            'edit' => EditPanelLed::route('/{record}/editar'),
        ];
    }
}
