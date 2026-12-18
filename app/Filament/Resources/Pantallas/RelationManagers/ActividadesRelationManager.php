<?php

namespace App\Filament\Resources\Pantallas\RelationManagers;

use App\Models\Iot\ActividadDePantalla;
use App\Models\Iot\LlegadaDePantalla;
use App\Models\User;
use App\Services\Iot\ControlDeLlegada;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** La agenda del salón: lo que mostrará su pantalla, y quién llegó a cada actividad. */
class ActividadesRelationManager extends RelationManager
{
    protected static string $relationship = 'actividades';

    protected static ?string $title = 'Agenda';

    protected static ?string $modelLabel = 'actividad';

    public function form(Schema $schema): Schema
    {
        $tz = config('fabos.lab.timezone');

        return $schema->components([
            TextInput::make('titulo')->label('Actividad')->required()->maxLength(250)->columnSpanFull(),
            Select::make('responsable_id')
                ->label('Persona a cargo (control de llegada)')
                ->relationship('persona', 'name')
                ->searchable(['name', 'email'])
                ->getOptionLabelFromRecordUsing(fn (User $u) => $u->name . ' · ' . $u->email)
                ->helperText('Si eliges a alguien, su llegada se controla: la marca con el QR del salón, desde la red de la universidad, '
                    . 'y en el mapa se ve si llegó a tiempo. Sin nadie asignado no hay control.')
                ->live()
                ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                    if ($state && blank($get('responsable'))) {
                        $set('responsable', User::find($state)?->name);
                    }
                })
                ->columnSpanFull(),
            TextInput::make('responsable')->label('Quién la dirige (lo que dice la pantalla)')->maxLength(250),
            DateTimePicker::make('inicia_at')->label('Empieza')->seconds(false)->timezone($tz)->required(),
            TextInput::make('minutos')->label('Duración (minutos)')->numeric()->minValue(5)->maxValue(1440)->default(120)->required(),
            TextInput::make('nota')->maxLength(250),
            FileUpload::make('imagen_path')
                ->label('Imagen (opcional)')
                ->helperText('Se muestra en blanco y negro, debajo de la hora, si cabe. Mejor un logo o un dibujo simple que una foto.')
                ->image()
                ->disk('public')
                ->directory('pantallas/actividades')
                ->maxSize(4096)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        $tz = config('fabos.lab.timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('llegadas')->with(['persona', 'llegadas']))
            ->defaultSort('inicia_at')
            ->columns([
                TextColumn::make('inicia_at')->label('Cuándo')->dateTime('D d/m · H:i', $tz)->sortable()
                    ->description(fn (ActividadDePantalla $a) => $a->duracion()),
                TextColumn::make('titulo')->label('Actividad')->weight('bold')->searchable()->wrap(),
                TextColumn::make('responsable')->label('Dirige')->placeholder('—')
                    ->description(fn (ActividadDePantalla $a) => $a->persona ? 'A cargo: ' . $a->persona->name : null),
                TextColumn::make('control')
                    ->label('Llegada de quien está a cargo')
                    ->state(fn (ActividadDePantalla $a) => ControlDeLlegada::estado($a)['texto'] ?? 'Sin control')
                    ->description(fn (ActividadDePantalla $a) => ($e = ControlDeLlegada::estado($a)) && $e['llegada_at']
                        ? 'Marcó a las ' . $e['llegada_at']->timezone(config('fabos.lab.timezone'))->format('H:i') . ($e['fuera_de_red'] ? ' · desde otra red' : '') : null)
                    ->badge()
                    ->color(fn (ActividadDePantalla $a) => match (ControlDeLlegada::estado($a)['clave'] ?? null) {
                        'a_tiempo' => 'success',
                        'medio' => 'warning',
                        'tarde', 'fuera', 'no_llego' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('llegadas_count')->label('Llegadas')->badge()->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('proximas')
                    ->label('Cuáles')
                    ->placeholder('Todas')
                    ->trueLabel('De hoy en adelante')
                    ->falseLabel('Pasadas')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->where('inicia_at', '>=', now($tz)->startOfDay()->utc()),
                        false: fn (Builder $query) => $query->where('inicia_at', '<', now($tz)->startOfDay()->utc()),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->headerActions([CreateAction::make()->label('Agregar actividad')])
            ->recordActions([
                Action::make('ver')
                    ->label('Así se verá')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (ActividadDePantalla $record) => 'La pantalla durante «' . $record->titulo . '»')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (ActividadDePantalla $record) => view('filament.pantallas.vista-previa', [
                        'getRecord' => fn () => $this->getOwnerRecord(),
                        'momento' => $record->inicia_at->copy()->addMinute(),
                    ])),
                Action::make('llegadas')
                    ->label('Llegadas')
                    ->icon('heroicon-o-user-group')
                    ->color('gray')
                    ->visible(fn (ActividadDePantalla $record) => $record->llegadas_count > 0)
                    ->modalHeading(fn (ActividadDePantalla $record) => 'Quién llegó a «' . $record->titulo . '»')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (ActividadDePantalla $record) => new HtmlString(
                        '<ul style="line-height:1.9">' . $record->llegadas()->with('user')->orderBy('created_at')->get()
                            ->map(fn (LlegadaDePantalla $l) => '<li><strong>' . e($l->created_at->timezone($tz)->format('H:i')) . '</strong> · '
                                . e($l->user?->name ?? '—') . ' <span style="opacity:.6">(' . e(LlegadaDePantalla::ROLES[$l->rol] ?? $l->rol)
                                . ($l->user_id === $record->responsable_id ? ', a cargo' : '') . ($l->ip ? ' · ' . e($l->ip) : '')
                                . ($l->fuera_de_red ? ' · desde otra red' : '') . ')</span></li>')
                            ->join('') . '</ul>'
                    )),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }
}
