<?php

namespace App\Filament\Resources\RegistroDeImpresion\Tables;

use App\Models\AceptacionDeNormasDeImpresion;
use App\Models\TrabajoDeImpresion;
use App\Services\Impresora\NormasDeUso;
use App\Services\Impresora\OpcionesDeEscaneo;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las columnas del registro. Ninguna lleva el documento ni su nombre.
 */
class RegistroDeImpresionTable
{
    public static function configure(Table $table): Table
    {
        $tz = config('fabos.lab.timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user.category'))
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Cuándo')
                    ->formatStateUsing(fn ($state) => $state?->timezone($tz)->format('d/m/Y g:i a'))
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Persona')
                    ->searchable(['name', 'email'])
                    ->description(fn (TrabajoDeImpresion $r) => collect([$r->user?->category?->name, $r->user?->email])->filter()->implode(' · ')),

                TextColumn::make('tipo')
                    ->label('Qué')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === TrabajoDeImpresion::TIPO_ESCANEAR ? 'Escaneo' : 'Impresión')
                    ->color(fn (string $state) => $state === TrabajoDeImpresion::TIPO_ESCANEAR ? 'info' : 'primary'),

                TextColumn::make('opciones')
                    ->label('Cómo')
                    ->getStateUsing(fn (TrabajoDeImpresion $r) => $r->tipo === TrabajoDeImpresion::TIPO_ESCANEAR && $r->opciones
                        ? OpcionesDeEscaneo::desde($r->opciones)->resumen()
                        : '—')
                    ->wrap(),

                TextColumn::make('paginas')
                    ->label('Hojas')
                    ->placeholder('—')
                    ->alignCenter(),

                TextColumn::make('estado')
                    ->label('Resultado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => TrabajoDeImpresion::ESTADOS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        TrabajoDeImpresion::COMPLETADO => 'success',
                        TrabajoDeImpresion::ERROR => 'danger',
                        TrabajoDeImpresion::CANCELADO => 'gray',
                        default => 'warning',
                    })
                    // El mensaje es el que vio la persona («No hay hojas…»), nunca el contenido.
                    ->description(fn (TrabajoDeImpresion $r) => $r->estado === TrabajoDeImpresion::ERROR ? $r->mensaje : null),

                TextColumn::make('duracion')
                    ->label('Duró')
                    ->getStateUsing(fn (TrabajoDeImpresion $r) => $r->iniciado_at && $r->terminado_at
                        ? $r->iniciado_at->diffForHumans($r->terminado_at, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true)
                        : '—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('normas')
                    ->label('Normas')
                    ->getStateUsing(function (TrabajoDeImpresion $r) use ($tz) {
                        $fecha = AceptacionDeNormasDeImpresion::where('user_id', $r->user_id)
                            ->where('version', NormasDeUso::VERSION)
                            ->value('created_at');

                        return $fecha
                            ? 'Aceptadas ' . \Illuminate\Support\Carbon::parse($fecha)->timezone($tz)->format('d/m/Y')
                            : 'Sin aceptar';
                    })
                    ->color(fn (string $state) => str_starts_with($state, 'Aceptadas') ? 'gray' : 'danger')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tipo')->label('Qué')->options([
                    TrabajoDeImpresion::TIPO_ESCANEAR => 'Escaneo',
                    TrabajoDeImpresion::TIPO_IMPRIMIR => 'Impresión',
                ]),
                SelectFilter::make('estado')->label('Resultado')->options(TrabajoDeImpresion::ESTADOS),
                SelectFilter::make('user_id')
                    ->label('Persona')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload(false),
                Filter::make('fechas')
                    ->schema([
                        DatePicker::make('desde')->label('Desde'),
                        DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['desde'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($d, $tz)->startOfDay()->utc()))
                        ->when($data['hasta'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($d, $tz)->endOfDay()->utc()))),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
