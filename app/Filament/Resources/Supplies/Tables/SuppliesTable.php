<?php

namespace App\Filament\Resources\Supplies\Tables;

use App\Filament\Acciones\FotoDeInventarioEnLista;
use App\Models\Supply;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use App\Services\Money\PricingService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SuppliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Las fotos de Activo IA, sin la huella: son mil números por foto.
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'fotosDeInventario' => fn ($q) => $q->select(['id', 'registro_type', 'registro_id', 'ruta', 'respaldo', 'created_at']),
            ]))
            ->defaultSort('name')
            ->columns([
                /*
                 * La miniatura, cuadrada y recortada.
                 *
                 * Una lista de sesenta filas de texto se lee palabra por
                 * palabra; con la imagen delante, el insumo se reconoce de un
                 * vistazo —que es como se busca de verdad en un mostrador—.
                 *
                 * Cuadrada con `object-fit:cover` y no encajada entera: las
                 * fotos vienen en cualquier proporcion, y ajustarlas «a lo
                 * ancho» deja franjas blancas de distinto grosor en cada fila
                 * y la columna parece rota. Recortar pierde los bordes y a
                 * cambio todas las filas miden lo mismo.
                 *
                 * Enseña la foto más nueva, la de la ficha o la que se confirmó
                 * en Activo IA; y si no hay ninguna, la ilustracion. La de
                 * Activo IA solo se ve aqui en el panel: la tienda sigue con la
                 * foto de la ficha o la ilustracion.
                 */
                ImageColumn::make('imagen')
                    ->label('')
                    ->square()
                    ->height(44)
                    ->extraImgAttributes(['style' => 'border-radius:.35rem;object-fit:cover'])
                    ->state(fn (Supply $r) => $r->fotoDelPanel()['url'] ?? $r->imagen()['url'] ?? null)
                    ->tooltip(fn (Supply $r) => match (true) {
                        $r->fotoDelPanel()['deActivoIa'] ?? false => 'Foto tomada en Activo IA; no se ve en la tienda',
                        $r->tieneIlustracion() => 'Imagen de referencia generada; todavía sin foto real',
                        default => null,
                    })
                    ->placeholder('—'),

                TextColumn::make('name')
                    ->label('Insumo')
                    ->searchable()
                    ->weight('medium')
                    // Con el formato, si viene en lamina: es lo que dice si se
                    // puede declarar un trozo o hay que anotar hojas enteras.
                    ->description(fn (Supply $r) => collect([$r->area?->name, $r->location?->name, $r->formato()])
                        ->filter()->implode(' · ') ?: null),

                /*
                 * Que es y si se ve en la tienda, en la misma celda.
                 *
                 * En la pestaña «Todos» conviven el alcohol isopropilico y la
                 * Alcancia Dona, y sin esto no habia manera de distinguirlos
                 * sin abrir la ficha. «Producto» y «publicado» son dos cosas
                 * distintas —un producto sin publicar no lo ve nadie— y por eso
                 * se dicen por separado.
                 */
                TextColumn::make('kind')
                    ->label('Qué es')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => Supply::TIPOS[$state] ?? $state)
                    ->color(fn (Supply $r) => $r->esProducto() ? 'success' : 'gray')
                    ->description(fn (Supply $r) => match (true) {
                        ! $r->is_public => 'no se publica',
                        $r->seFabricaPorEncargo() => 'en la tienda · por encargo',
                        default => 'en la tienda',
                    })
                    ->toggleable(),

                TextColumn::make('stock')
                    ->label('Existencia')
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3, ',', '.'), '0'), ','))
                    ->description(fn (Supply $r) => $r->unit)
                    ->color(fn (Supply $r) => $r->bajoMinimos() ? 'danger' : null),

                TextColumn::make('reorder_point')
                    ->label('Mínimo')
                    ->alignEnd()
                    ->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state === null
                        ? '—'
                        : rtrim(rtrim(number_format((float) $state, 3, ',', '.'), '0'), ',')),

                TextColumn::make('last_cost')
                    ->label('Último costo')
                    ->alignEnd()
                    ->placeholder('—')
                    ->formatStateUsing(fn (?int $state) => $state
                        ? config('fabos.money.symbol').number_format($state, 0, ',', '.')
                        : '—'),

                /*
                 * El precio, al lado del costo.
                 *
                 * Ver uno sin el otro es lo que hace que se venda al costo sin
                 * darse cuenta. Cuando nadie lo decidio, se dice que es un
                 * estimado en vez de enseñar una raya: una raya se lee como
                 * "no se vende".
                 */
                TextColumn::make('precio_venta')
                    ->label('Venta al público')
                    ->alignEnd()
                    // Lo que se cobraria hoy, venga de una decision o del
                    // calculo: enseñar una raya donde si hay cobro es peor que
                    // enseñar la cifra y decir de donde sale.
                    ->state(function (Supply $r) {
                        $precios = app(PricingService::class);

                        return $precios->precioEnPesosDe($r)
                            ?: ($precios->aPesos($precios->precioDe($r)) ?: null);
                    })
                    ->formatStateUsing(fn (?int $state) => $state
                        ? config('fabos.money.symbol').number_format($state, 0, ',', '.')
                        : '—')
                    ->description(fn (Supply $r) => app(PricingService::class)->esDerivado($r)
                        ? 'estimado del costo'
                        : null)
                    ->color(fn (Supply $r) => app(PricingService::class)->esDerivado($r) ? 'gray' : null),

                TextColumn::make('movimientos')
                    ->label('Movimientos')
                    ->alignEnd()
                    ->state(fn (Supply $r) => $r->movements()->count()),
            ])
            ->filters([
                Filter::make('bajo_minimos')
                    ->label('Bajo mínimos')
                    // El tipo no es adorno: Filament resuelve los argumentos de
                    // estos cierres por nombre o por tipo, y un `$q` a secas no
                    // es ninguno de los dos —llegaba nulo y la pantalla
                    // reventaba al aplicar el filtro—.
                    ->query(fn (Builder $query) => $query
                        ->whereNotNull('reorder_point')
                        ->whereColumn('stock', '<=', 'reorder_point')),

                TernaryFilter::make('is_active')->label('Activo')->default(true),

                FotoDeInventarioEnLista::filtro(),
            ])
            ->recordActions([
                FotoDeInventarioEnLista::poner(),
                self::mover(),
                EditAction::make(),
            ]);
    }

    /**
     * Un solo botón para las tres formas de mover existencia. Separarlas en tres
     * acciones haría creer que el ajuste es una más, cuando es la excepción.
     */
    private static function mover(): Action
    {
        return Action::make('mover')
            ->label('Mover existencia')
            ->icon('heroicon-o-arrows-up-down')
            ->schema([
                Select::make('tipo')
                    ->label('Qué pasó')
                    ->options([
                        'entrada' => 'Entró (compra fuera del sistema, devolución)',
                        'salida' => 'Salió (consumo, préstamo, pérdida)',
                        'ajuste' => 'Conteo físico: corregir a la cantidad real',
                    ])
                    ->default('salida')
                    ->required()
                    ->live(),

                TextInput::make('cantidad')
                    ->label(fn (callable $get) => $get('tipo') === 'ajuste'
                        ? 'Cantidad contada'
                        : 'Cantidad')
                    ->numeric()
                    ->required(),

                TextInput::make('motivo')
                    ->label('Motivo')
                    ->required(fn (callable $get) => $get('tipo') === 'ajuste')
                    ->helperText('Obligatorio en los ajustes: uno sin explicación es indistinguible de una pérdida que nadie reportó.'),
            ])
            ->action(function (Supply $record, array $data) {
                $stock = app(StockService::class);
                $quien = auth()->user();

                try {
                    match ($data['tipo']) {
                        'entrada' => $stock->entrada($record, (float) $data['cantidad'], $data['motivo'] ?? null, null, $quien),
                        'salida' => $stock->salida($record, (float) $data['cantidad'], $data['motivo'] ?? null, null, $quien),
                        'ajuste' => $stock->ajustar($record, (float) $data['cantidad'], $data['motivo'], $quien),
                    };
                } catch (StockException $e) {
                    Notification::make()->title('No se pudo mover')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Existencia actualizada')
                    ->body($record->fresh()->name.': '.rtrim(rtrim(number_format((float) $record->fresh()->stock, 3, ',', '.'), '0'), ',').' '.$record->unit)
                    ->success()
                    ->send();
            });
    }
}
