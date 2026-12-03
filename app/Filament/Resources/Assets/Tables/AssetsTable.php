<?php

namespace App\Filament\Resources\Assets\Tables;

use App\Filament\Acciones\FotoDeInventarioEnLista;
use App\Models\Asset;
use App\Services\Assets\DuplicarActivo;
use App\Services\Qr\QrRenderer;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AssetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Las fotos de Activo IA, sin la huella: son mil números por foto.
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'fotosDeInventario' => fn ($q) => $q->select(['id', 'registro_type', 'registro_id', 'ruta', 'respaldo', 'created_at']),
            ]))
            /*
             * Agrupada por area y PLEGADA de entrada: ochenta y dos filas
             * seguidas no se leen, y casi siempre se viene a por las de un
             * area concreta. Se despliega la que interese.
             *
             * Y por eso se cargan TODAS de una: la rejilla agrupa lo que hay
             * en la pagina, asi que con veinticinco fichas la lista plegada
             * ensenaba tres areas y las demas aparecian al pasar pagina. Una
             * lista que parece completa y no lo esta es peor que una larga.
             *
             * Se puede porque son ciento y pico fichas y van plegadas. Si el
             * catalogo llegara a miles, aqui es donde hay que volver.
             */
            ->defaultGroup(Group::make('area.name')->label('Área')->collapsible())
            /*
             * Plegadas, SALVO cuando ya se filtro a un area sola.
             *
             * Quien pulsa la tarjeta de «Impresion 3D» ya dijo lo que quiere:
             * dejarle un unico grupo cerrado le cobra un clic por algo que
             * acaba de pedir.
             *
             * Se mira la peticion y no un parametro inyectado: al llegar por
             * la tarjeta es una carga de pagina entera, asi que el filtro
             * viene en la URL. Y `filters`, que es como `ListRecords` publica
             * esa propiedad.
             */
            ->collapsedGroupsByDefault(
                fn (): bool => count((array) request()->input('filters.area.values', [])) !== 1,
            )
            ->paginated([50, 100, 'all'])
            ->defaultPaginationPageOption('all')
            ->defaultSort('name')
            ->columns([
                // El número del activo, a tres cifras. Se busca también
                // escribiéndolo con los ceros: «007» encuentra el 7.
                TextColumn::make('id')
                    ->label('#')
                    ->formatStateUsing(fn (Asset $record) => $record->numero())
                    ->fontFamily('mono')
                    ->color('gray')
                    ->sortable()
                    ->searchable(query: fn ($query, string $search) => ctype_digit(ltrim($search, '#'))
                        ? $query->orWhere('id', (int) ltrim($search, '#'))
                        : $query),

                /*
                 * La foto de la maquina, pequena y a la izquierda.
                 *
                 * «Anycubic PHOTON M3 MAX» y «Anycubic Lavado y Curado 2» se
                 * distinguen de un vistazo por la foto y no por el nombre, que
                 * hay que leer entero.
                 */
                ImageColumn::make('foto')
                    ->label('')
                    /*
                     * Cuadradas y recortadas, no encajadas.
                     *
                     * Con solo la altura fijada cada foto conservaba su
                     * proporcion: las apaisadas salian anchas y las verticales
                     * como una tira, y la columna quedaba en zigzag. `square`
                     * fija los dos lados y `cover` recorta lo que sobra por el
                     * lado largo, que es lo que hace que se lean como una
                     * cuadricula.
                     */
                    ->square()
                    ->height(38)
                    ->extraImgAttributes(['style' => 'border-radius:.35rem;object-fit:cover'])
                    ->getStateUsing(fn (Asset $record) => $record->fotoDelPanel()['url'] ?? null)
                    ->tooltip(fn (Asset $record) => ($record->fotoDelPanel()['deActivoIa'] ?? false)
                        ? 'Foto tomada en Activo IA; no se ve en la vitrina'
                        : null),

                TextColumn::make('name')
                    ->label('Equipo')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    // El QR se imprime y se pega en la máquina: identificarla
                    // en el listado es más útil que ver el token completo.
                    ->description(fn (Asset $record) => $record->asset_tag ?: ($record->pool_key ? "grupo: {$record->pool_key}" : null)),

                TextColumn::make('riskFamily.name')
                    ->label('Familia de riesgo')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('kind')
                    ->label('Tipo')
                    ->formatStateUsing(fn ($state) => Asset::TIPOS[$state] ?? $state)
                    ->toggleable(isToggledHiddenByDefault: true),

                // El color del INV-118: qué se revisa en la revisión rutinaria.
                TextColumn::make('esquema_color')
                    ->label('Color')
                    ->alignCenter()
                    ->state(fn (Asset $r) => $r->es_de_apoyo ? 'apoyo' : $r->esquema_color)
                    // Solo el círculo del color; el nombre va en el tooltip.
                    // El equipo de apoyo, un círculo gris vacío.
                    ->formatStateUsing(fn ($state) => new \Illuminate\Support\HtmlString(
                        $state === 'apoyo'
                            ? '<span style="display:inline-block;width:.85rem;height:.85rem;border-radius:50%;border:2px solid #9ca3af"></span>'
                            : '<span style="display:inline-block;width:.85rem;height:.85rem;border-radius:50%;background:' . e(Asset::ESQUEMAS[$state]['color'] ?? '#9ca3af') . ';box-shadow:0 0 0 2px ' . e(Asset::ESQUEMAS[$state]['color'] ?? '#9ca3af') . '33"></span>'
                    ))
                    ->placeholder('—')
                    ->tooltip(fn ($state) => $state === 'apoyo' ? 'Equipo de apoyo (Anexo 2)' : (isset(Asset::ESQUEMAS[$state]) ? 'Esquema ' . Asset::ESQUEMAS[$state]['nombre'] . ' (INV-118)' : 'Sin esquema de color'))
                    ->toggleable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Asset::ESTADOS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'operativo'         => 'success',
                        'mantenimiento'     => 'warning',
                        'fuera_de_servicio' => 'danger',
                        default             => 'gray',
                    })
                    ->sortable(),

                IconColumn::make('is_reservable')
                    ->label('Reservable')
                    ->boolean()
                    ->sortable(),

                IconColumn::make('unattended_use')
                    ->label('Desatendido')
                    ->boolean()
                    ->tooltip('El trabajo corre sin la persona presente')
                    ->toggleable(),

                TextColumn::make('autonomous_minutes')
                    ->label('Autonomía')
                    ->formatStateUsing(fn ($state) => $state ? self::duracion($state) : 'requiere check')
                    ->tooltip('Hasta cuánto puede reservar quien tiene certifab, sin visto bueno del responsable')
                    ->toggleable(),

                // Lo del acta de movimiento, a mano sin abrir la ficha.
                TextColumn::make('brand')
                    ->label('Marca')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('model')
                    ->label('Modelo')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('serial')
                    ->label('Serie')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('location.name')
                    ->label('Ubicación')
                    ->placeholder('sin asignar')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('dependencies_count')
                    ->label('Depende de')
                    ->counts('dependencies')
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn ($state) => $state ?: '—')
                    ->tooltip('Equipos que deben estar operativos para poder usarlo')
                    ->toggleable(),
            ])
            ->filters([
                FotoDeInventarioEnLista::filtro(),

                SelectFilter::make('area')
                    ->label('Área')
                    ->relationship('area', 'name')
                    ->preload()
                    ->multiple(),

                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(Asset::ESTADOS),

                SelectFilter::make('kind')
                    ->label('Tipo')
                    ->options(Asset::TIPOS),

                SelectFilter::make('esquema_color')
                    ->label('Esquema de color (INV-118)')
                    ->options(Asset::nombresDeEsquema() + ['sin' => 'Sin asignar'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        null, ''  => $query,
                        'sin'     => $query->whereNull('esquema_color')->where('es_de_apoyo', false),
                        default   => $query->where('esquema_color', $data['value']),
                    }),

                TernaryFilter::make('es_de_apoyo')
                    ->label('Equipo de apoyo (Anexo 2)')
                    ->placeholder('Todos')
                    ->trueLabel('Solo de apoyo')
                    ->falseLabel('Sin los de apoyo'),

                TernaryFilter::make('is_reservable')
                    ->label('Reservable')
                    ->placeholder('Todos')
                    ->trueLabel('Solo reservables')
                    ->falseLabel('Solo accesorios'),

                TernaryFilter::make('unattended_use')
                    ->label('Uso desatendido')
                    ->placeholder('Todos')
                    ->trueLabel('Solo desatendidos')
                    ->falseLabel('Solo presenciales'),

                TrashedFilter::make(),
            ])
            ->headerActions([
                Action::make('etiquetas')
                    ->label('Hoja de etiquetas QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('gray')
                    ->url(fn () => route('etiquetas'))
                    ->openUrlInNewTab()
                    ->tooltip('Los QR para pegar en cada máquina, listos para imprimir'),
            ])
            /*
             * Solo iconos, con su globo al pasar por encima.
             *
             * Con el texto al lado, tres acciones se comen el ancho de la
             * ultima columna y empujan fuera de pantalla lo que se vino a
             * leer. Es lo mismo que ya se hizo en la tabla de reservas.
             */
            ->recordActions([
                FotoDeInventarioEnLista::poner()->iconButton()->tooltip('Poner foto'),
                self::duplicar(),
                self::verQr(),
                Action::make('hojaDeVida')
                    ->iconButton()
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->tooltip('Hoja de vida (INV-113-f1)')
                    ->url(fn (Asset $r) => route('activos.hoja-de-vida', $r))
                    ->openUrlInNewTab()
                    ->visible(fn (Asset $r) => $r->llevaHojaDeVida()),
                EditAction::make()->iconButton()->tooltip('Editar'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Para dejar el Anexo 1 y el Anexo 2 del INV-118 en el
                    // inventario de una vez, sin abrir ficha por ficha.
                    \Filament\Actions\BulkAction::make('esquema')
                        ->label('Asignar esquema de color')
                        ->icon('heroicon-o-swatch')
                        ->schema([
                            \Filament\Forms\Components\Select::make('esquema_color')
                                ->label('Esquema de color (INV-118)')
                                ->options(Asset::esquemasConColor())
                                ->native(false)
                                ->allowHtml()
                                ->required(),
                        ])
                        ->action(function (\Illuminate\Support\Collection $records, array $data) {
                            $records->each->update(['esquema_color' => $data['esquema_color'], 'es_de_apoyo' => false]);
                            Notification::make()->success()
                                ->title($records->count() . ' activos en ' . mb_strtolower(Asset::ESQUEMAS[$data['esquema_color']]['nombre']))
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn () => auth()->user()?->puedeEnLaSeccion('editar', \App\Support\Secciones::claveDe(\App\Filament\Resources\Assets\AssetResource::class)) ?? false),

                    \Filament\Actions\BulkAction::make('apoyo')
                        ->label('Marcar como equipo de apoyo')
                        ->icon('heroicon-o-lifebuoy')
                        ->requiresConfirmation()
                        ->modalDescription('Anexo 2 del INV-118: no llevan hoja de vida porque hay unidades de sobra y su falla no detiene el laboratorio.')
                        ->action(function (\Illuminate\Support\Collection $records) {
                            $records->each->update(['es_de_apoyo' => true]);
                            Notification::make()->success()->title($records->count() . ' equipos de apoyo')->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn () => auth()->user()?->puedeEnLaSeccion('editar', \App\Support\Secciones::claveDe(\App\Filament\Resources\Assets\AssetResource::class)) ?? false),

                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    private static function duracion(int $minutos): string
    {
        if ($minutos < 60) {
            return "{$minutos} min";
        }

        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return $resto ? "{$horas} h {$resto} min" : "{$horas} h";
    }

    /**
     * El QR de una maquina concreta, sin pasar por la hoja completa.
     *
     * La hoja de etiquetas sirve para etiquetar el laboratorio entero de una
     * vez. Pero lo que se necesita a diario es otra cosa: una maquina nueva,
     * una etiqueta que se despego, un QR que alguien rayo. Para eso, imprimir
     * 82 etiquetas para usar una es absurdo.
     */
    private static function verQr(): Action
    {
        return Action::make('qr')
            ->label('QR')
            ->iconButton()
            ->tooltip('Ver el QR de esta maquina')
            ->icon('heroicon-o-qr-code')
            ->color('gray')
            ->modalHeading(fn (Asset $record) => 'QR de ' . $record->name)
            ->modalDescription('Escanearlo abre la ficha del equipo: registrar llegada, salida o reportar una falla.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->modalContent(function (Asset $record) {
                // El token se crea al pedirlo por primera vez: un activo sin
                // token no tendria QR que enseñar.
                if (! $record->qr_token) {
                    $record->forceFill(['qr_token' => (string) Str::uuid()])->save();
                }

                $url = route('escaneo.equipo', $record->qr_token);

                return new HtmlString(
                    '<div style="text-align:center;padding:1rem">'
                    . app(QrRenderer::class)->svg($url, 220)
                    . '<p style="margin-top:1rem;font-weight:700">' . e($record->name) . '</p>'
                    . '<p style="font-size:.8rem;opacity:.6;word-break:break-all">' . e($url) . '</p>'
                    . '<p style="font-size:.8rem;opacity:.75;margin-top:.75rem">'
                    . 'Imprime esta ventana, o usa la hoja completa para etiquetar varias máquinas.'
                    . '</p></div>'
                );
            });
    }

    /**
     * Copiar una ficha que ya existe, una o varias veces (§7).
     *
     * Llega una tanda de multimetros iguales al que ya esta fichado. Volver a
     * llenar el formulario entero -familia de riesgo, modo de reserva,
     * autonomia, dependencias- es la clase de tarea que se hace mal a la
     * cuarta, y una ficha mal copiada es una maquina que se reserva con las
     * reglas de otra.
     *
     * El alta por cantidad ya existia para lo que se ficha de cero; esto es lo
     * mismo cuando la primera ya esta puesta.
     */
    private static function duplicar(): Action
    {
        return Action::make('duplicar')
            ->label('Duplicar')
            ->iconButton()
            ->tooltip('Crear copias de esta maquina')
            ->icon('heroicon-o-square-2-stack')
            ->color('gray')
            ->modalHeading(fn (Asset $record) => 'Duplicar ' . $record->name)
            ->modalDescription(
                'Cada copia es una ficha aparte, numerada, con su hoja de vida y su '
                . 'mantenimiento. Se copian las condiciones de uso, las dependencias y quienes '
                . 'pueden asesorar. La placa, el serie y el QR no: son de cada aparato y se '
                . 'anotan con el aparato delante.'
            )
            ->modalSubmitActionLabel('Crear las copias')
            ->schema([
                TextInput::make('cuantas')
                    ->label('Cuantas copias')
                    ->numeric()
                    ->default(1)
                    ->minValue(1)
                    ->maxValue(DuplicarActivo::MAXIMAS)
                    ->required()
                    ->helperText('Hasta ' . DuplicarActivo::MAXIMAS . '. Se numeran siguiendo a las que ya hay.'),
            ])
            ->action(function (Asset $record, array $data) {
                $copias = app(DuplicarActivo::class)->copiar($record, (int) $data['cuantas']);

                Notification::make()
                    ->success()
                    ->title($copias->count() === 1
                        ? 'Copia creada: ' . $copias->first()->name
                        : 'Se crearon ' . $copias->count() . ' fichas')
                    ->body('De ' . $copias->first()->name . ' a ' . $copias->last()->name
                        . '. Falta anotarles la placa y el serie.')
                    ->send();
            });
    }
}
