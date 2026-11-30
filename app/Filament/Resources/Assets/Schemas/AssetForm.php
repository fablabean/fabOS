<?php

namespace App\Filament\Resources\Assets\Schemas;

use App\Models\Asset;
use App\Models\Location;
use App\Models\RiskFamily;
use Filament\Forms\Components\DatePicker;
use App\Services\Media\OptimizadorDeImagen;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

class AssetForm
{
    /** Tope de lo que se crea de una vez: mas que esto es una importacion. */
    public const MAXIMAS_UNIDADES = 50;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identificación')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        /*
                         * Siete multimetros iguales son siete fichas: cada uno
                         * tiene su placa, su historial y su hoja de vida. Se
                         * crean de una, numerados, en vez de repetir el
                         * formulario siete veces.
                         *
                         * Solo al crear: una ficha ya existente es UN aparato,
                         * y «cantidad» ahi no significaria nada.
                         */
                        TextInput::make('cantidad')
                            ->label('Cuántas unidades')
                            ->numeric()
                            ->default(1)
                            ->minValue(1)
                            ->maxValue(self::MAXIMAS_UNIDADES)
                            ->live(onBlur: true)
                            ->visibleOn('create')
                            ->helperText(fn ($get) => ((int) $get('cantidad') > 1)
                                ? 'Se crean ' . (int) $get('cantidad') . ' fichas numeradas: «' . trim((string) $get('name')) . ' 1», «'
                                    . trim((string) $get('name')) . ' 2»… La placa y el serie se anotan después en cada una, que son de cada aparato.'
                                : 'Una ficha por aparato. Si vas a anotar varios iguales, di cuántos y se crean de una.'),

                        Select::make('area_id')
                            ->label('Área')
                            ->relationship('area', 'name')
                            ->required()
                            ->live()
                            ->preload(),

                        Select::make('risk_family_id')
                            ->label('Familia de riesgo')
                            ->helperText('Es lo que se certifica: FDM y resina no son lo mismo.')
                            // Solo las familias del área elegida: evita asignar
                            // "resina" a una máquina del taller.
                            ->options(fn ($get) => $get('area_id')
                                ? RiskFamily::where('area_id', $get('area_id'))->pluck('name', 'id')
                                : [])
                            ->searchable(),

                        Select::make('kind')
                            ->label('Tipo')
                            ->options(Asset::TIPOS)
                            ->default('fijo')
                            ->required(),

                        
                        Select::make('space_id')

                            ->label('Espacio donde vive')

                            ->relationship('space', 'name')

                            ->searchable()

                            ->preload()

                            ->live()

                            /*
                             * Al cambiar de sala, la ubicacion elegida se
                             * queda vacia SI ya no vale.
                             *
                             * Guardar «Lab. Impresion 3D» con un mueble del
                             * taller deja una ficha que se contradice a si
                             * misma, y nadie lo nota hasta que va a buscar el
                             * aparato. Si el mueble sigue siendo de la sala
                             * nueva no se toca: borrarlo por borrar obliga a
                             * volver a elegir lo mismo.
                             */
                            ->afterStateUpdated(function ($state, $get, $set) {
                                $ubicacion = $get('location_id');

                                if (blank($ubicacion) || blank($state)) {
                                    return;
                                }

                                $sigueValiendo = Location::query()
                                    ->whereKey($ubicacion)
                                    ->enElEspacio((int) $state)
                                    ->exists();

                                if (! $sigueValiendo) {
                                    $set('location_id', null);
                                }
                            })

                            ->helperText('La sala o taller donde se usa. Distinto de la ubicación, que es el mueble donde se guarda.'),


                        Toggle::make('reserva_con_espacio')
                            ->label('Reservarlo ocupa también su espacio')
                            ->helperText('Para lo que no sirve fuera de su sala: unas gafas de realidad virtual sin la sala donde están no sirven de nada.')
                            ->visible(fn ($get) => filled($get('space_id'))),

                        Toggle::make('puede_salir')

                            ->label('Puede salir de su espacio')

                            ->helperText('Apagado, la herramienta solo se toma dentro de su espacio. Prestarla a otra sala deja sin ella a quien trabaja allí, y nadie se entera hasta que la busca.')

                            ->visible(fn ($get) => in_array($get('kind'), Asset::DE_PRESTAMO, true)),

/*
                         * «En mantenimiento» no se elige a mano: se llega
                         * abriendo una orden de trabajo, que es la que dice
                         * qué pasó y la que lo devuelve a operativo al
                         * cerrarse. Elegido aquí, el equipo quedaba detenido
                         * sin orden —la fuente de voltaje del 10/09—, y en
                         * Órdenes de trabajo no había nada que atender.
                         */
                        Select::make('status')
                            ->label('Estado')
                            ->options(Asset::ESTADOS)
                            // A mantenimiento no se llega a mano, pero el que ya
                            // está ahí lo conserva: bloquear su propio valor
                            // dejaba la ficha sin poder guardarse por nada.
                            ->disableOptionWhen(fn (string $value, ?Asset $record) => $value === 'mantenimiento'
                                && $record?->getOriginal('status') !== 'mantenimiento')
                            ->default('operativo')
                            ->required()
                            // Mientras una orden lo tenga detenido, lo devuelve la orden.
                            ->disabled(fn (?Asset $record) => $record?->status === 'mantenimiento'
                                && $record->workOrders()->where('stops_equipment', true)
                                    ->whereIn('status', \App\Models\WorkOrder::ABIERTAS)->exists())
                            ->dehydrated(fn (?Asset $record) => $record?->status !== 'mantenimiento'
                                || ! $record->workOrders()->where('stops_equipment', true)
                                    ->whereIn('status', \App\Models\WorkOrder::ABIERTAS)->exists())
                            ->helperText(fn (?Asset $record) => $record?->status === 'mantenimiento'
                                ? 'En mantenimiento por una orden de trabajo: vuelve a operativo al cerrarla.'
                                : 'Un estado distinto de operativo bloquea la agenda. Para mandarlo a mantenimiento, crea una orden de trabajo (botón arriba).'),

                        /*
                         * Solo los muebles de la sala elegida.
                         *
                         * Ofrecer los ochenta de todo el laboratorio invita a
                         * poner uno de otra sala, y entonces la ficha dice que
                         * el aparato vive en un sitio y se guarda en otro.
                         */
                        Select::make('location_id')
                            ->label('Ubicación')
                            ->options(fn ($get, $record) => self::ubicacionesDe(
                                $get('space_id') ? (int) $get('space_id') : null,
                                $record?->location_id,
                            ))
                            ->searchable()
                            ->preload()
                            ->helperText(fn ($get) => blank($get('space_id'))
                                ? 'Elige primero el espacio y aquí saldrán solo sus muebles.'
                                : 'Los muebles de esa sala, con lo que cuelga de ellos.'),

                        /*
                         * La placa, la marca, el modelo y la serie, juntos y a
                         * la vista: son lo que pide el acta de movimiento, y
                         * plegados en «procedencia» parecía que no estaban.
                         */
                        TextInput::make('asset_tag')
                            ->label('Placa')
                            ->maxLength(255),

                        TextInput::make('brand')->label('Marca')->maxLength(255),
                        TextInput::make('model')->label('Modelo')->maxLength(255),
                        TextInput::make('serial')->label('Serie')->maxLength(255),
                    ]),

                /*
                 * Lo que pide el procedimiento INV-118 (mantenimiento) y su
                 * formato INV-113-f1 (hoja de vida). Es lo que se audita.
                 */
                Section::make('Mantenimiento y hoja de vida')
                    ->description('Según el procedimiento INV-118: el color dice qué se revisa en cada revisión rutinaria; la frecuencia se fija en Mantenimiento → Pauta preventiva.')
                    ->columns(2)
                    ->collapsed(fn (?Asset $record) => $record !== null && filled($record->esquema_color))
                    ->schema([
                        Select::make('esquema_color')
                            ->label('Esquema de color')
                            // No nativo: el desplegable del navegador no pinta el semáforo.
                            ->options(Asset::esquemasConColor())
                            ->native(false)
                            ->allowHtml()
                            ->placeholder('Sin asignar')
                            ->live()
                            ->helperText(fn ($get) => filled($get('esquema_color'))
                                ? 'Se revisa: ' . mb_strtolower(implode(' · ', Asset::ESQUEMAS[$get('esquema_color')]['puntos'] ?? [])) . '.'
                                : 'Verde: herramientas y equipos básicos. Amarillo: impresoras y láser. Rojo: CNC, plotter, bordadora y equipos críticos.'),

                        Toggle::make('es_de_apoyo')
                            ->label('Equipo de apoyo (Anexo 2)')
                            ->live()
                            ->helperText('Fuentes, multímetros, osciloscopios, estaciones de soldadura, gafas de RV: hay unidades de sobra y no llevan hoja de vida.'),

                        Repeater::make('accesorios')
                            ->label('Accesorios o piezas adicionales')
                            ->schema([
                                TextInput::make('concepto')->label('Concepto')->required()->maxLength(160)->columnSpan(3),
                                TextInput::make('cantidad')->label('Cant.')->numeric()->minValue(0)->default(1),
                            ])
                            ->columns(['default' => 4])
                            ->addActionLabel('Añadir accesorio')
                            ->defaultItems(0)
                            ->collapsible()
                            ->visible(fn ($get) => ! $get('es_de_apoyo'))
                            ->columnSpanFull(),

                        Textarea::make('observaciones')
                            ->label('Observaciones de la hoja de vida')
                            ->rows(3)
                            ->visible(fn ($get) => ! $get('es_de_apoyo'))
                            ->columnSpanFull(),
                    ]),

                Section::make('Compra y garantía')
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        TextInput::make('purchase_cost')->label('Costo')->numeric()->prefix('$'),
                        DatePicker::make('purchased_at')->label('Fecha de compra'),
                        DatePicker::make('warranty_until')->label('Garantía hasta'),
                    ]),

                Section::make('Cómo se reserva')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_reservable')
                            ->label('Se puede reservar')
                            ->helperText('Apágalo en accesorios: secadores, compresores, aspiradora.')
                            ->default(true)
                            ->live(),

                        Toggle::make('unattended_use')
                            ->label('Admite uso desatendido')
                            ->helperText('Impresión 3D: el trabajo corre sin la persona presente.')
                            ->visible(fn ($get) => $get('is_reservable')),

                        Toggle::make('ocupa_a_quien_la_usa')
                            ->label('Ocupa a quien la opera')
                            ->helperText('Termofijadora, láser: alguien la opera de principio a fin. Si la reserva alguien del equipo, en esa franja no se le asignan asesorías, acompañamientos ni revisiones.')
                            ->visible(fn ($get) => $get('is_reservable')),

                        /*
                         * La excepcion a «lo que se presta no exige certifab».
                         *
                         * Vacio es lo corriente: manda la regla. Se toca para
                         * el equipo que se presta pero no se le entrega a
                         * cualquiera -el robot-, y no por familia de riesgo,
                         * que estan mezcladas: «Maquina mayor» tiene seis
                         * maquinas fijas y una pulidora.
                         */
                        Select::make('exige_certifab')
                            ->label('Exige certifab')
                            ->options([
                                1 => 'Sí, siempre',
                                0 => 'No, nunca',
                            ])
                            ->placeholder('Lo que diga la regla')
                            ->live()
                            ->visible(fn ($get) => $get('is_reservable'))
                            ->helperText(fn ($get) => in_array($get('kind'), Asset::DE_PRESTAMO, true)
                                ? 'Por la regla, una herramienta no lo exige (se cambia en Finanzas → Cobros). Ponlo en «sí» para lo que se presta pero no se le entrega a cualquiera.'
                                : 'Por la regla, una máquina lo exige siempre.'),

                        Toggle::make('sin_certifab_con_aprobacion')
                            ->label('Sin certifab, se puede pedir con aprobación')
                            ->helperText('Quien no tiene el certifab no queda bloqueado: su reserva entra como solicitud a la bandeja, y al aprobarla se elige quién lo acompaña. Quien sí lo tiene reserva como siempre.')
                            ->visible(fn ($get) => $get('is_reservable') && (string) $get('exige_certifab') !== '0'),

                        Select::make('pool_key')
                            ->label('Grupo de unidades equivalentes')
                            ->helperText('Si hay varias idénticas, se reserva "una" y el sistema asigna la libre.')
                            ->options(fn () => DB::table('assets')
                                ->whereNotNull('pool_key')
                                ->distinct()
                                ->pluck('pool_key', 'pool_key'))
                            ->searchable()
                            ->allowHtml()
                            ->createOptionForm([
                                TextInput::make('pool_key')->label('Nombre del grupo')->required(),
                            ])
                            ->visible(fn ($get) => $get('is_reservable'))
                            ->columnSpanFull(),

                        TextInput::make('min_minutes')
                            ->label('Reserva mínima (min)')
                            ->numeric()
                            ->default(30)
                            ->visible(fn ($get) => $get('is_reservable')),

                        TextInput::make('autonomous_minutes')
                            ->label('Minutos sin visto bueno')
                            ->helperText(
                                'Cuánto puede reservar seguido quien tiene el certifab, sin que nadie '
                                . 'lo apruebe. Por encima de este tiempo, la reserva pide visto bueno. '
                                . 'Súbelo en equipos donde un trabajo largo es normal —una impresión 3D '
                                . 'de ocho horas— y déjalo corto donde ocupar la máquina de más estorba.'
                            )
                            ->numeric()
                            ->default(60)
                            ->visible(fn ($get) => $get('is_reservable')),

                        TextInput::make('max_minutes')
                            ->label('Tope con certifab tera (min)')
                            ->numeric()
                            ->default(720)
                            ->visible(fn ($get) => $get('is_reservable')),

                        Select::make('booking_mode')
                            ->label('Cómo se toma')
                            ->options(Asset::MODOS_RESERVA)
                            ->default('directa')
                            ->required()
                            ->columnSpanFull()
                            ->visible(fn ($get) => $get('is_reservable'))
                            ->helperText('El modo puede exigir más que la autonomía de la persona, nunca menos: un equipo de solo solicitud no se reserva aunque quien pida sea autónomo.'),

                        Toggle::make('allows_off_hours_requests')
                            ->label('Admite pedidos fuera de la franja atendida')
                            ->columnSpanFull()
                            ->visible(fn ($get) => $get('is_reservable'))
                            ->helperText('Un pedido de sábado queda anotado sin bloquear el equipo y llega a la bandeja de solicitudes. Es lo que pasa con el humanoide.'),
                    ]),

                Section::make('Vitrina pública')
                    ->description('Lo que verá quien entre al sitio del laboratorio. Una máquina sin foto no comunica nada.')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('photo_path')
                            ->label('Foto')
                            // Disco publico EXPLICITO. El disco por defecto es
                            // `local`, cuya raiz en Laravel 11+ es
                            // storage/app/private: el archivo se guardaba ahi,
                            // la base apuntaba a el, y la pagina lo buscaba en
                            // storage/app/public. Resultado: la foto se subia
                            // «bien» y salia rota, sin ningun error.
                            //
                            // Aqui va explicito porque esta foto SE PUBLICA. Lo
                            // que no se publica —contratos de proyecto,
                            // evidencia de mantenimiento— se queda en el disco
                            // privado a proposito.
                            ->disk('public')
                            ->visibility('public')
                            ->image()
                            ->imageEditor()
                            ->directory('activos')
                            // Generoso a proposito: lo pesado se encoge, no se
                            // rechaza. El tope solo evita subidas absurdas.
                            ->maxSize(20480)
                            // El navegador la encoge ANTES de subirla.
                            //
                            // Una foto de telefono son tres o cuatro megas, y el
                            // servidor de la aplicacion tarda entre cinco y nueve
                            // segundos en recibirlos: por el tunel, esa lentitud se
                            // convierte a veces en un 502 y la subida falla sin
                            // explicar por que.
                            //
                            // Reducida en el propio telefono viaja en unos cientos
                            // de kilobytes. El optimizador del servidor sigue
                            // ahi como red de seguridad para lo que llegue grande.
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth(2000)
                            ->imageResizeTargetHeight(2000)
                            ->imageResizeUpscale(false)
                            ->saveUploadedFileUsing(
                                fn ($file) => app(OptimizadorDeImagen::class)
                                    ->guardar($file, 'activos')
                            )
                            ->helperText('Horizontal se ve mejor. Sube la foto tal cual: el sistema la endereza y la comprime.')
                            ->columnSpanFull(),

                        TextInput::make('video_url')
                            ->label('Video')
                            ->url()
                            ->prefixIcon('heroicon-o-play')
                            ->helperText('Enlace a YouTube o Vimeo, opcional. Es el que se ve en el sitio; los de mantenimiento van en su sección.')
                            ->columnSpanFull(),

                        Textarea::make('public_description')
                            ->label('Descripción pública')
                            ->helperText('Para qué sirve, en lenguaje de quien no la conoce.')
                            ->rows(3)
                            ->columnSpanFull(),

                        Toggle::make('is_public')
                            ->label('Mostrar en el sitio público')
                            ->default(true),
                    ]),

                // Lo que se consulta para repararlo: no es la vitrina.
                Section::make('Manuales y videos de mantenimiento')
                    ->description('Lo que se consulta para hacerle mantenimiento: manuales en PDF y videos. Se ve desde cada orden de trabajo y desde el QR del equipo, no en el sitio público.')
                    ->collapsed()
                    ->schema([
                        \App\Filament\Componentes\RecursosDeMantenimiento::campo(),
                    ]),

                Section::make('Dependencias')
                    ->description('Equipos que deben estar operativos para poder usar este. Si uno falla, este deja de ser reservable.')
                    ->collapsed()
                    ->schema([
                        // Tres relaciones distintas, y tratarlas igual obliga a
                        // mentir en dos: el compresor tiene que estar sano pero
                        // no se reserva; la sala de las gafas se ocupa siempre;
                        // el computador de esas gafas lo decide quien reserva.
                        Repeater::make('dependenciasConModo')
                            ->label('Cómo se relaciona cada uno')
                            ->relationship('dependenciasConModo')
                            ->schema([
                                Select::make('depends_on_asset_id')
                                    ->label('Equipo')
                                    ->options(fn () => Asset::orderBy('name')->pluck('name', 'id'))
                                    ->searchable()
                                    ->required()
                                    ->distinct(),

                                Select::make('modo')
                                    ->label('Relación')
                                    ->options(Asset::MODOS_DEPENDENCIA)
                                    ->default('operativo')
                                    ->required()
                                    ->helperText('«Operativo»: hace falta que funcione. «Junto»: se reserva con este. «Opcional»: se pregunta al reservar.'),

                                TextInput::make('note')
                                    ->label('Nota')
                                    ->maxLength(255),
                            ])
                            ->columns(3)
                            ->addActionLabel('Añadir relación')
                            /*
                             * Empieza vacio.
                             *
                             * Casi ningun equipo depende de otro, y la fila que
                             * Filament añade por cortesia trae un campo
                             * OBLIGATORIO. Dentro de una seccion plegada, eso
                             * significa que crear un equipo fallaba con un
                             * error que no se veia: quien lo intentaba solo
                             * sabia que «daba error».
                             */
                            ->defaultItems(0)
                            ->collapsed()
                            ->itemLabel(fn (array $state) => Asset::find($state['depends_on_asset_id'] ?? null)?->name),
                    ]),
            ]);
    }

    /**
     * Los muebles que se pueden elegir para un activo de esa sala.
     *
     * Sin sala elegida se ofrecen todos: un activo puede no tener espacio, y
     * dejar el desplegable vacio seria impedir asignarle sitio.
     *
     * **La que ya tenia se conserva aunque no sea de esa sala.** Si
     * desapareciera del desplegable, guardar el formulario la borraria sin
     * decir nada y el aparato se quedaria sin ubicacion por haber abierto su
     * ficha. Sale marcada, para que quien la vea sepa que hay algo que
     * cuadrar.
     *
     * @return array<int,string>
     */
    public static function ubicacionesDe(?int $espacioId, ?int $actual = null): array
    {
        $opciones = $espacioId
            ? Location::query()->enElEspacio($espacioId)->orderBy('name')->pluck('name', 'id')
            : Location::query()->orderBy('name')->pluck('name', 'id');

        if ($actual && ! $opciones->has($actual)) {
            $mueble = Location::find($actual);

            if ($mueble) {
                $opciones = $opciones->put($mueble->id, $mueble->name . ' — en otra sala');
            }
        }

        return $opciones->all();
    }
}
