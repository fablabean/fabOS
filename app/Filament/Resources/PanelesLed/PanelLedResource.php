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
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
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
        ])->columns(2);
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
