<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Filament\Resources\Projects\Actions\PaginaDelProyecto;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Media\OptimizadorDeImagen;
use App\Services\Projects\EliminarProyecto;
use App\Services\Projects\ProjectException;
use App\Services\Projects\ProjectService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['ultimoComentario.user:id,name', 'revision']))
            // El semaforo de la entrega: la fila se tiñe segun cuanto falta,
            // y en rojo si ya paso sin cerrarse. Los estilos van en el panel.
            //
            // Y las alianzas llevan franja azul: en una lista de cincuenta
            // encargos, los cuatro proyectos que no son encargo se pierden, y
            // son justo los que se cuentan de otra manera.
            //
            // Y lo que lleva más de un día hábil esperando una respuesta
            // nuestra, late: es lo único de la lista que se mueve, a propósito.
            // Lo pausado, en gris: sigue en la lista porque no está muerto,
            // pero no compite con lo que sí hay que mover hoy.
            ->recordClasses(fn (Project $r) => trim(
                ($r->esAlianza() ? 'es-alianza ' : '')
                . ($r->status === 'pausado' ? 'en-pausa ' : '')
                . ($r->sinRespuesta() ? 'sin-respuesta ' : '')
                . ($r->semaforo() ?? '')
            ) ?: null)
            ->columns([
                TextColumn::make('code')->sortable()
                    ->label('Código')
                    ->searchable()
                    ->weight('bold')
                    /*
                     * Encogida a su contenido.
                     *
                     * En una pantalla estrecha el navegador reparte el ancho
                     * segun el texto mas largo de cada columna, y la linea de
                     * abajo —«Formulario del sitio · Area o facultad de la
                     * Universidad»— pedia mas sitio que el nombre del proyecto.
                     * Resultado: el codigo ancho y vacio, y el nombre partido
                     * palabra por palabra en vertical.
                     *
                     * `1px` es la forma de decirle a una tabla «lo justo»: el
                     * resto del ancho se lo quedan las demas.
                     */
                    ->width('1px')
                    ->extraCellAttributes(['style' => 'white-space:nowrap'])
                    ->description(fn (Project $r) => (Project::ORIGENES[$r->source] ?? $r->source)
                        // Aceptada es el momento en que deja de ser una
                        // conversacion y pasa a ser un compromiso.
                        . ($r->accepted_at
                            ? ($r->contract_sent_at ? ' · contrato enviado' : ' · aceptada')
                            : ($r->proposal_sent_at
                                ? ' · propuesta ' . ($r->propuestaVigente()?->etiqueta() ?? 'enviada')
                                : ''))
                        // Su turno en la cola de revisión, mientras no se le haya respondido.
                        . (($rev = $r->revision) && $r->stage === 'idea' && ! $r->proposal_sent_at
                            ? ' · revisión ' . $rev->starts_at->timezone(config('fabos.lab.timezone'))->locale('es')->isoFormat('ddd D/MM H:mm')
                            : '')
                        // El pago que espera algo, a la vista sin abrir la ficha.
                        . (($pago = $r->pagoPendiente())
                            ? ' · pago ' . mb_strtolower(\App\Models\ProjectPayment::ESTADOS[$pago->status] ?? $pago->status)
                            : '')),

                ImageColumn::make('reference_image_path')
                    ->label('')
                    ->square()
                    ->height(38)
                    ->extraImgAttributes(['style' => 'border-radius:.35rem;object-fit:cover'])
                    // Por la ruta con permiso, no por /storage.
                    ->getStateUsing(fn (Project $r) => $r->imagenDeReferencia()),

                TextColumn::make('name')->sortable()
                    ->label('Proyecto')
                    // También por la nota interna: es como le decimos al
                    // proyecto entre nosotros.
                    ->searchable(['name', 'notes'])
                    ->weight('medium')
                    ->wrap()
                    // Se queda con el ancho que sobra: es lo que se viene a
                    // leer, y el resto de columnas caben en lo suyo.
                    ->width('100%')
                    // Debajo, quién pide; y si lleva más de un día hábil
                    // esperándonos, desde cuándo: el latido de la fila dice
                    // que algo pasa, y esto dice qué.
                    //
                    // Y la nota interna, que es como le decimos al proyecto
                    // entre nosotros, y lo último que se dijo con quien lo
                    // pidió: se reconoce la conversación sin abrir la ficha.
                    ->description(fn (Project $r) => new HtmlString(e($r->quienPide())
                        . ($r->sinRespuesta()
                            ? '<span class="aviso-sin-respuesta">Sin respuesta '
                                . e($r->esperaRespuestaDesde()->locale('es')->diffForHumans()) . '</span>'
                            : '')
                        . (filled($r->notes)
                            ? '<span class="proyecto-nota">' . e(\Illuminate\Support\Str::limit($r->notes, 120)) . '</span>'
                            : '')
                        . (($c = $r->ultimoComentario)
                            ? '<span class="proyecto-mensaje" title="' . e($c->body) . '"><b>' . e($c->quien()) . ', '
                                . e($c->created_at->locale('es')->diffForHumans()) . ':</b> '
                                . e(\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($c->body)), 160)) . '</span>'
                            : ''))),

                // De quien es el encargo: estaba pegado al codigo, donde
                // ensanchaba una columna que solo tiene que decir «PRY-2026-33».
                TextColumn::make('client_kind')->sortable()
                    ->label('Cliente')
                    ->formatStateUsing(fn (?string $state) => Project::CLIENTES[$state] ?? $state)
                    ->color('gray')
                    // «Empresa u organizacion de fuera» en una sola linea
                    // ensancha la columna y estruja las demas. Que baje.
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('stage')->sortable()
                    ->width('1px')
                    ->label('Etapa')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Project::ETAPAS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'idea'      => 'gray',
                        'propuesta' => 'info',
                        'contrato',
                        'brief'     => 'warning',
                        'ejecucion' => 'primary',
                        'pago'      => 'danger',
                        default     => 'success',
                    }),

                /*
                 * El responsable, en dos lineas: nombres arriba, apellidos
                 * debajo. «MICHAEL SEBASTIAN TORRES GARZON» de corrido se
                 * llevaba media tabla.
                 *
                 * Cuando no se puede saber donde acaba el nombre -y muchas
                 * veces no se puede: en `users` solo hay un campo- se deja
                 * entero y se deja que baje solo. Inventarle el corte al
                 * nombre de alguien es peor que una linea larga.
                 */
                TextColumn::make('lead.name')->sortable()
                    ->label('Responsable')
                    ->placeholder('sin asignar')
                    ->wrap()
                    ->state(function (Project $r) {
                        if (! $r->lead) {
                            return null;
                        }

                        return $r->lead->nombreYApellidos()[0] ?? $r->lead->name;
                    })
                    ->description(fn (Project $r) => $r->lead?->nombreYApellidos()[1] ?? null)
                    ->color(fn (Project $r) => $r->lead_id ? null : 'danger'),

                TextColumn::make('avance')
                    ->label('Avance')
                    ->alignEnd()
                    ->state(fn (Project $r) => $r->avance() . '%')
                    ->description(fn (Project $r) => $r->avanceEsManual() ? 'fijado a mano' : $r->tasks()->count() . ' tareas')
                    ->tooltip(fn (Project $r) => $r->avanceEsManual() ? 'Por las tareas: ' . $r->avanceDeTareas() . '%' : null),

                /*
                 * Cuando entro, y cuanto lleva.
                 *
                 * La lista se ordena por codigo, que es el orden de llegada
                 * pero no dice nada del tiempo: una solicitud de la web de
                 * hace tres meses todavia en «idea» se lee igual que la de
                 * ayer. Con la antiguedad debajo se ve de un vistazo, y la
                 * columna se puede ordenar para revisar lo mas viejo primero.
                 */
                TextColumn::make('created_at')->sortable()
                    ->label('Creado')
                    ->date('d/m/Y')
                    ->timezone(config('fabos.lab.timezone'))
                    ->width('1px')
                    ->extraCellAttributes(['style' => 'white-space:nowrap'])
                    ->color('gray')
                    ->description(fn (Project $r) => $r->created_at?->locale('es')->diffForHumans())
                    ->toggleable(),

                TextColumn::make('due_on')->sortable()
                    ->label('Entrega')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (Project $r) => $r->due_on && $r->due_on->isPast() && ! $r->estaCerrado()
                        ? 'danger'
                        : null),

                TextColumn::make('status')->sortable()
                    ->width('1px')
                    ->label('Estado')
                    ->badge()
                    // Lo que quien lo lleva todavía no ha abierto, distinto de
                    // lo activo: así se ve qué nadie ha mirado. Abrir la ficha
                    // lo pasa a «Activo».
                    ->formatStateUsing(fn (string $state, Project $record) => $record->sinAbrir() ? 'Sin abrir' : (Project::ESTADOS[$state] ?? $state))
                    ->color(fn (string $state, Project $record) => $record->sinAbrir() ? 'info' : match ($state) {
                        'activo'  => 'success',
                        'pausado' => 'warning',
                        'ganado'  => 'success',
                        'cerrado' => 'gray',
                        default   => 'danger',
                    })
                    // Un clic en el estado lo cambia ahí mismo, sin abrir la
                    // ficha ni buscar el icono de pausar entre los demás.
                    ->action(self::cambiarEstado())
                    ->tooltip(fn (Project $r) => self::puedeManejar($r) ? 'Cambiar el estado' : null)
                    ->toggleable(),
            ])
            // Varios a la vez: limpiar la lista después de un semestre es
            // pausar o archivar veinte, y de uno en uno no se hace.
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    self::estadoEnBloque(),
                    self::etapaEnBloque(),
                ]),
            ])
            ->filters([
                /*
                 * Lo mío y lo que nadie ha tomado, de entrada.
                 *
                 * Es lo que cada quien tiene que mover: lo que lidera, y lo que
                 * está sin dueño esperando que alguien lo recoja. El resto lo
                 * lleva otra persona. Viene puesto y se quita con un clic,
                 * para cuando hay que mirar el laboratorio entero.
                 */
                Filter::make('mios')
                    ->label('Míos y sin responsable')
                    ->default()
                    ->query(fn ($query) => $query->where(fn ($q) => $q
                        ->where('lead_id', auth()->id())
                        ->orWhereNull('lead_id'))),

                Filter::make('sin_abrir')
                    ->label('Sin abrir por quien lo lleva')
                    ->query(fn ($query) => $query->where('status', 'activo')->whereNull('opened_at')),

                Filter::make('sin_respuesta')
                    ->label('Sin respuesta hace más de un día hábil')
                    ->query(fn ($query) => $query->conRespuestaVencida()),

                Filter::make('sin_responder')
                    ->label('Solicitudes de la web sin responder')
                    ->query(fn ($query) => $query
                        ->where('source', 'formulario')
                        ->whereNull('proposal_sent_at')
                        ->where('stage', 'idea')),

                // Para mirar solo lo que no es un encargo, que se cuenta de
                // otra manera. Es a donde llevan las tarjetas de alianzas.
                SelectFilter::make('modality')->label('Modalidad')->options(Project::MODALIDADES),

                // Los de clientes de fuera: a donde lleva la caracterización (INV-113/114).
                SelectFilter::make('client_kind')->label('Cliente')->options(Project::CLIENTES),

                SelectFilter::make('stage')->label('Etapa')->options(Project::ETAPAS),
                SelectFilter::make('status')->label('Estado')->options(Project::ESTADOS)->default('activo'),
                SelectFilter::make('lead_id')->label('Responsable')->relationship('lead', 'name'),
            ])
            ->recordActions([
                // Responder la solicitud con una propuesta.
                //
                // El enlace del correo va firmado y caduca: sirve de inmediato,
                // sin obligar a entrar, que es lo que hace que un correo se
                // lea. La misma pagina queda accesible con la sesion de quien
                // pidio el proyecto, para cuando el correo se pierda.
                Action::make('propuesta')
                    ->label('Enviar propuesta')
                    // Solo el icono: cinco acciones con texto en cada fila
                    // empujan fuera de pantalla lo que se vino a leer. El
                    // tooltip conserva el nombre para quien lo necesite, y el
                    // label sigue ahi para los lectores de pantalla.
                    ->iconButton()
                    ->tooltip('Enviar propuesta')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('gray')
                    // Con que haya a quién mandársela. El laboratorio anota
                    // proyectos de quien no tiene cuenta -una empresa que
                    // escribió por WhatsApp- y responderle es igual de
                    // necesario.
                    ->visible(fn (Project $record) => self::puedeManejar($record)
                        && filled($record->requestedBy?->email ?: $record->contact_email))
                    ->modalHeading('La propuesta')
                    ->modalDescription(fn (Project $record) => 'Esto es lo que va a ver '
                        . ($record->requestedBy?->name ?: $record->contact_name ?: $record->contact_email)
                        . '. Lo que escribas aquí queda guardado en el proyecto: la propuesta es el proyecto, no un documento aparte que se separaría a la primera corrección.')
                    ->modalSubmitActionLabel('Guardar y enviar')
                    ->modalWidth('3xl')
                    ->fillForm(fn (Project $record) => [
                        'estimated_value' => $record->estimated_value ?: null,
                        'starts_on'       => $record->starts_on?->toDateString(),
                        'due_on'          => $record->due_on?->toDateString(),
                        'entregables'     => $record->deliverables
                            ->map(fn ($e) => [
                                'id'     => $e->id,
                                'title'  => $e->title,
                                'due_on' => $e->due_on?->toDateString(),
                            ])
                            ->all(),
                    ])
                    ->schema([
                        Repeater::make('entregables')
                            ->label('Qué entregaríamos')
                            // Vivos para que la vista previa siga lo que se
                            // escribe: mandar a ciegas es como se cuelan las
                            // listas a medias y los valores en cero.
                            ->live(onBlur: true)
                            ->addActionLabel('Añadir un entregable')
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state) => $state['title'] ?? null)
                            ->helperText('Es el corazón de la propuesta: lo que la otra parte va a aceptar o rechazar. Se guarda en el proyecto, y al cerrarlo es lo que dice si se entregó lo prometido.')
                            ->columns(3)
                            ->schema([
                                Hidden::make('id'),

                                TextInput::make('title')
                                    ->label('Entregable')
                                    ->required()
                                    ->columnSpan(2),

                                DatePicker::make('due_on')->label('Para cuándo'),
                            ]),

                        TextInput::make('estimated_value')
                            ->label('Valor estimado')
                            ->numeric()
                            ->live(onBlur: true)
                            ->minValue(0)
                            ->prefix(config('fabos.money.symbol'))
                            ->helperText('En pesos. Si queda en cero, la propuesta dirá «por definir».'),

                        DatePicker::make('starts_on')->label('Arranca')->live(onBlur: true),
                        DatePicker::make('due_on')->label('Se entrega')->live(onBlur: true),

                        \App\Filament\Componentes\ArchivoPrivado::previsualizar(FileUpload::make('imagenes'))
                            ->label('Imágenes de la propuesta')
                            ->multiple()
                            ->reorderable()
                            ->image()
                            ->maxFiles(6)
                            ->maxSize(20480)
                            ->columnSpanFull()
                            ->live()
                            // Disco privado, como todo lo del trabajo de un
                            // cliente: se sirven por la ruta que comprueba
                            // quien pide, nunca por una URL adivinable.
                            ->directory('proyectos/propuestas')
                            // El navegador la encoge antes de subirla: una foto
                            // de telefono son cuatro megas y por el tunel esa
                            // lentitud se vuelve un 502 sin explicacion.
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth(2000)
                            ->imageResizeTargetHeight(2000)
                            ->imageResizeUpscale(false)
                            ->saveUploadedFileUsing(
                                fn ($file) => app(OptimizadorDeImagen::class)
                                    ->guardar($file, 'proyectos/propuestas', 'local')
                            )
                            ->helperText('Un render, una referencia, un boceto. Enseñan de qué se habla antes de que nadie lea una línea. Se quedan con esta versión de la propuesta.'),

                        Toggle::make('usar_como_referencia')
                            ->label('Usar la primera como imagen del proyecto')
                            ->default(fn (Project $record) => blank($record->reference_image_path))
                            ->columnSpanFull()
                            ->helperText('Es la que sale en el listado y en la ficha. Casi siempre es la misma, y volver a subirla sería trabajo doble.'),

                        Textarea::make('mensaje')
                            ->label('Algo que quieras añadir')
                            ->rows(3)
                            ->live(onBlur: true)
                            ->columnSpanFull()
                            ->helperText('Va dentro del correo, antes del cierre. Opcional.'),

                        ViewField::make('vista_previa')
                            ->label('Así se va a ver')
                            ->columnSpanFull()
                            ->view('filament.proyectos.vista-previa-propuesta')
                            ->viewData(fn (Project $record) => [
                                'proyecto'     => $record,
                                'destinatario' => $record->requestedBy?->name
                                    ?: $record->contact_name
                                    ?: $record->contact_email,
                            ]),
                    ])
                    ->action(function (Project $record, array $data) {
                        try {
                            app(ProjectService::class)->enviarPropuesta($record, $data);
                        } catch (ProjectException $e) {
                            Notification::make()->danger()->title('No se pudo enviar')->body($e->getMessage())->send();

                            return;
                        }

                        $a = $record->requestedBy?->email ?: $record->contact_email;

                        Notification::make()
                            ->success()
                            ->title('Propuesta enviada')
                            ->body('A ' . $a . '. El enlace vale 60 días.')
                            ->send();
                    }),

                /*
                 * Enviar el contrato, cuando la propuesta esta aceptada. Se
                 * elige uno ya cargado en Documentos o se sube aqui mismo; va
                 * con enlace firmado, queda en la conversacion y con fecha.
                 */
                Action::make('contrato')
                    ->label('Enviar contrato')
                    ->iconButton()
                    ->tooltip('Enviar el contrato al cliente')
                    ->icon('heroicon-o-document-check')
                    ->color(fn (Project $r) => $r->contract_sent_at ? 'gray' : 'success')
                    ->visible(fn (Project $r) => $r->estaAceptado() && self::puedeManejar($r))
                    ->modalHeading(fn (Project $r) => 'Enviar el contrato de ' . $r->code)
                    ->modalDescription(fn (Project $r) => 'A ' . ($r->correoDeLaPropuesta() ?? 'sin correo')
                        . ($r->quienFirma() ? ' · a nombre de ' . $r->quienFirma() : ' · sin datos de quién firma: complétalos en la ficha antes, o el contrato saldrá sin ellos.'))
                    ->modalWidth('3xl')
                    /*
                     * Tres caminos: el acuerdo que redacta el sistema con la
                     * base del laboratorio y lo que el proyecto ya sabe; un
                     * archivo propio, para quien trae su formato; o uno ya
                     * cargado en Documentos. El primero es el corriente, y por
                     * eso va por defecto salvo que ya haya contrato cargado.
                     */
                    ->schema([
                        Select::make('origen')
                            ->label('Qué contrato')
                            ->options([
                                'generar' => 'Generar el acuerdo de servicio con la base del laboratorio',
                                'subir'   => 'Subir un archivo propio',
                                'cargado' => 'Uno ya cargado en Documentos',
                            ])
                            ->default(fn (Project $record) => $record->documents()->where('kind', 'contrato')->exists() ? 'cargado' : 'generar')
                            ->required()
                            ->live()
                            ->columnSpanFull(),

                        Select::make('document_id')
                            ->label('Cuál')
                            ->options(fn (Project $record) => $record->documents()->where('kind', 'contrato')->latest('id')->pluck('title', 'id'))
                            ->visible(fn ($get) => $get('origen') === 'cargado')
                            ->required(fn ($get) => $get('origen') === 'cargado')
                            ->columnSpanFull(),

                        FileUpload::make('archivo')
                            ->label('El archivo del contrato')
                            ->directory('proyectos')
                            ->maxSize(10240)
                            ->acceptedFileTypes(['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])
                            ->visible(fn ($get) => $get('origen') === 'subir')
                            ->required(fn ($get) => $get('origen') === 'subir')
                            ->columnSpanFull(),

                        TextInput::make('titulo')
                            ->label('Cómo se llama')
                            ->default(fn (Project $record) => 'Acuerdo de servicio ' . $record->code)
                            ->visible(fn ($get) => $get('origen') !== 'cargado')
                            ->maxLength(160)
                            ->columnSpanFull(),

                        // Lo que el proyecto ya sabe, para corregirlo si hace falta.
                        Textarea::make('objeto')
                            ->label('Objeto: qué se hace')
                            ->rows(3)
                            ->default(fn (Project $record) => app(\App\Services\Projects\AcuerdoDeServicio::class)->datosSugeridos($record)['objeto'])
                            ->visible(fn ($get) => $get('origen') === 'generar')
                            ->columnSpanFull(),

                        Textarea::make('entregables')
                            ->label('Entregables')
                            ->rows(4)
                            ->default(fn (Project $record) => app(\App\Services\Projects\AcuerdoDeServicio::class)->datosSugeridos($record)['entregables'])
                            ->visible(fn ($get) => $get('origen') === 'generar')
                            ->helperText('Uno por línea. Salen de la ficha del proyecto; corrígelos aquí si hace falta.')
                            ->columnSpanFull(),

                        TextInput::make('valor')
                            ->label('Valor del servicio (pesos)')
                            ->numeric()
                            ->minValue(0)
                            ->default(fn (Project $record) => app(\App\Services\Projects\AcuerdoDeServicio::class)->datosSugeridos($record)['valor'])
                            ->visible(fn ($get) => $get('origen') === 'generar'),

                        DatePicker::make('inicio')
                            ->label('Empieza')
                            ->default(fn (Project $record) => app(\App\Services\Projects\AcuerdoDeServicio::class)->datosSugeridos($record)['inicio'])
                            ->visible(fn ($get) => $get('origen') === 'generar'),

                        DatePicker::make('entrega')
                            ->label('Se entrega')
                            ->default(fn (Project $record) => app(\App\Services\Projects\AcuerdoDeServicio::class)->datosSugeridos($record)['entrega'])
                            ->visible(fn ($get) => $get('origen') === 'generar'),

                        Textarea::make('forma_pago')
                            ->label('Forma de pago')
                            ->rows(2)
                            ->default(fn () => \App\Services\Projects\AcuerdoDeServicio::formaDePagoBase())
                            ->visible(fn ($get) => $get('origen') === 'generar')
                            ->columnSpanFull(),

                        Textarea::make('clausulas')
                            ->label('Las cláusulas')
                            ->rows(14)
                            ->default(fn () => \App\Services\Projects\AcuerdoDeServicio::clausulasBase())
                            ->visible(fn ($get) => $get('origen') === 'generar')
                            ->helperText('La base del laboratorio (se cambia en Proyectos → Acuerdo de servicio). Lo que va entre llaves '
                                . '—{cliente}, {objeto}, {entregables}, {valor}, {inicio}, {entrega}, {forma_pago}— se rellena con lo de arriba. '
                                . 'Escribe encima lo que haga falta para este proyecto. Pulsa «Vista previa» para verlo entero antes de enviar.')
                            ->columnSpanFull(),

                        Textarea::make('mensaje')
                            ->label('Algo que quieras añadir')
                            ->rows(3)
                            ->columnSpanFull()
                            ->helperText('Va dentro del correo. Opcional.'),
                    ])
                    // Verlo entero antes de generarlo: deja lo escrito en la
                    // caché y lo abre en otra pestaña, con el formulario intacto.
                    ->extraModalFooterActions(fn (Action $action) => [
                        $action->makeModalSubmitAction('vistaPrevia', arguments: ['vista' => true])
                            ->label('Vista previa')
                            ->color('gray'),
                    ])
                    ->action(function (Project $record, array $data, array $arguments, Action $action, $livewire) {
                        if ($arguments['vista'] ?? false) {
                            if (($data['origen'] ?? null) !== 'generar') {
                                Notification::make()->warning()->title('La vista previa es del acuerdo generado')
                                    ->body('Elige «Generar el acuerdo de servicio» para verlo.')->send();
                                $action->halt();
                            }

                            $token = \Illuminate\Support\Str::random(40);
                            \Illuminate\Support\Facades\Cache::put('acuerdo:' . $token, $data + ['project_id' => $record->id], now()->addHour());

                            $livewire->js('window.open(' . json_encode(route('panel.acuerdo', ['project' => $record, 'token' => $token])) . ', "_blank")');
                            $action->halt();
                        }

                        $documento = match ($data['origen'] ?? 'subir') {
                            'cargado' => $record->documents()->find($data['document_id']),
                            'generar' => app(\App\Services\Projects\AcuerdoDeServicio::class)->generar($record, $data, auth()->user(), $data['titulo'] ?? null),
                            default   => $record->documents()->create([
                                'kind'        => 'contrato',
                                'title'       => $data['titulo'] ?: 'Contrato ' . $record->code,
                                'file_path'   => $data['archivo'],
                                'uploaded_by' => auth()->id(),
                            ]),
                        };

                        try {
                            app(ProjectService::class)->enviarContrato($record, $documento, $data['mensaje'] ?? null, auth()->user());
                        } catch (ProjectException $e) {
                            Notification::make()->danger()->title('No se pudo enviar')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()
                            ->title('Contrato enviado')
                            ->body('A ' . $record->correoDeLaPropuesta() . '. Queda en la conversación del proyecto.')
                            ->send();
                    }),

                // Pedir un pago desde la fila: el valor con el QR del banco.
                \App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager::pedir()
                    ->iconButton()
                    ->tooltip('Pedir un pago')
                    ->color(fn (Project $r) => $r->pagoPendiente() ? 'warning' : 'gray')
                    ->visible(fn (Project $r) => self::puedeManejar($r) && filled($r->correoDeLaPropuesta())),

                self::tablero(),
                self::alianza(),

                // Contarlo en el sitio publico: crea el borrador de una pagina
                // con lo que ya esta registrado (§3). Lo que se socializa sale
                // de aqui porque aqui es donde ya esta escrito.
                PaginaDelProyecto::make()->iconButton(),

                self::avanzar(),
                self::mover(),
                self::pausar(),
                self::reanudar(),
                self::descartar(),
                self::borrar(),
                EditAction::make()->iconButton()->tooltip('Editar'),

                // Para quien ve y no edita: del equipo, sin la seccion. Sin
                // esto veia la fila y ninguna puerta para entrar.
                ViewAction::make()
                    ->iconButton()
                    ->tooltip('Abrir')
                    ->visible(fn (Project $r) => ! ProjectResource::canEdit($r)),
            ]);
    }

    /**
     * Si esta persona puede mover este proyecto.
     *
     * Del equipo se ve; para cambiarlo hay que responder por el. Sin esto, un
     * miembro cualquiera podria avanzar de etapa o descartar un proyecto que
     * solo vino a consultar.
     */
    private static function puedeManejar(Project $proyecto): bool
    {
        return ProjectResource::canEdit($proyecto);
    }

    /**
     * Convertir un servicio en alianza (§11).
     *
     * Alguien pide ayuda para un dron y, en vez de cobrarle, el laboratorio
     * se alía. No se borra nada: quien trajo la idea pasa a ser el primer
     * aliado, el laboratorio el segundo, y el embudo sigue donde estaba.
     */
    private static function alianza(): Action
    {
        return Action::make('alianza')
            ->label('Convertir en alianza')
            ->iconButton()
            ->tooltip('Convertir en alianza: varias partes aportan')
            ->icon('heroicon-o-users')
            ->color('info')
            ->visible(fn (Project $r) => ! $r->esAlianza() && ! $r->estaCerrado() && self::puedeManejar($r))
            ->requiresConfirmation()
            ->modalHeading(fn (Project $r) => 'Convertir ' . $r->code . ' en alianza')
            ->modalDescription(fn (Project $r) => 'Deja de ser un encargo con un cliente y pasa a ser un proyecto con partes que aportan. '
                . $r->quienPide() . ' queda como quien trajo la idea, y ' . config('fabos.lab.name') . ' como parte. '
                . 'Los aportes y la participación se anotan en la pestaña «Aliados». No se puede deshacer desde aquí.')
            ->modalSubmitActionLabel('Convertir')
            ->action(function (Project $record) {
                try {
                    app(\App\Services\Projects\Alianzas::class)->convertir($record, auth()->user());
                } catch (ProjectException $e) {
                    Notification::make()->title('No se pudo')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Ahora es una alianza')->body('Suma las partes en la pestaña «Aliados» de la ficha.')->success()->send();
            });
    }

    private static function tablero(): Action
    {
        return Action::make('tablero')
            ->label('Tablero')
            ->iconButton()
            ->tooltip('Abrir el tablero')
            ->icon('heroicon-o-view-columns')
            ->color('gray')
            ->url(fn (Project $r) => route('proyectos.tablero', $r))
            ->openUrlInNewTab();
    }

    /**
     * Avanzar dice exactamente qué falta cuando no se puede.
     *
     * Un «no se puede» sin explicación obliga a preguntar; con la explicación,
     * quien coordina sabe qué documento conseguir.
     */
    private static function avanzar(): Action
    {
        return Action::make('avanzar')
            ->label(fn (Project $r) => 'Pasar a ' . mb_strtolower(
                Project::ETAPAS[app(ProjectService::class)->siguienteEtapa($r) ?? ''] ?? 'la siguiente etapa'
            ))
            ->iconButton()
            ->tooltip(fn (Project $r) => 'Pasar a ' . mb_strtolower(
                Project::ETAPAS[app(ProjectService::class)->siguienteEtapa($r) ?? ''] ?? 'la siguiente etapa'
            ))
            ->icon('heroicon-o-arrow-right-circle')
            ->color('success')
            ->visible(fn (Project $r) => self::puedeManejar($r)
                && app(ProjectService::class)->siguienteEtapa($r) !== null
                && ! in_array($r->status, ['perdido', 'descartado'], true))
            ->requiresConfirmation()
            // Con un pago sin validar se dice, no se impide: la regla es que
            // la produccion empieza con el pago validado, pero quien coordina
            // decide cuando arranca.
            ->modalDescription(fn (Project $r) => (($pago = $r->pagoPendiente())
                    ? 'Ojo: hay un pago de ' . $pago->titulo() . ' ' . mb_strtolower(\App\Models\ProjectPayment::ESTADOS[$pago->status]) . '. '
                    : '')
                . (app(ProjectService::class)->queFalta($r) ?? 'Todo lo que exige la siguiente etapa está en su sitio.'))
            // Al cerrar, el aviso al cliente va en el mismo paso: el
            // proyecto listo que nadie recoge es el que se olvidó avisar.
            ->schema(fn (Project $r) => app(ProjectService::class)->siguienteEtapa($r) === 'cierre'
                ? self::camposDelAvisoDeCierre()
                : [])
            ->action(function (Project $record, array $data) {
                try {
                    // El aviso lo manda el servicio, en el mismo acto de mover
                    // la etapa: aqui solo se le pasa si sale y con que texto.
                    $proyecto = app(ProjectService::class)->avanzar(
                        $record,
                        quien: auth()->user(),
                        avisar: (bool) ($data['avisar'] ?? true),
                        mensajeDeCierre: $data['mensaje'] ?? null,
                    );
                } catch (ProjectException $e) {
                    Notification::make()
                        ->title('Todavía no se puede avanzar')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Ahora está en ' . mb_strtolower(Project::ETAPAS[$proyecto->stage]))
                    ->body(self::comoQuedoElAviso($proyecto, $data))
                    ->success()
                    ->send();
            });
    }

    /** El interruptor y el texto del aviso al cliente cuando se cierra. */
    private static function camposDelAvisoDeCierre(): array
    {
        return [
            Toggle::make('avisar')
                ->label('Avisarle al cliente que puede pasar por lo suyo')
                ->default(true)
                ->live(),

            Textarea::make('mensaje')
                ->label('Qué le decimos')
                ->rows(5)
                ->default(fn (Project $record) => app(ProjectService::class)->mensajeDeCierreSugerido($record))
                ->visible(fn ($get) => (bool) $get('avisar'))
                ->helperText('Va dentro del correo, con el enlace al proyecto. Cámbialo a tu gusto.')
                ->columnSpanFull(),
        ];
    }

    /**
     * Cómo quedó el aviso que mandó el servicio, para decirlo en la notificación.
     *
     * Ya no lo manda esta pantalla: sale dentro del mismo acto que cambia la
     * etapa, de modo que también salga cuando el proyecto se cierra por los
     * otros caminos —el informe que lo cierra solo, la ficha editada a mano—.
     * Aquí solo se lee la bitácora para contar qué pasó.
     */
    private static function comoQuedoElAviso(Project $proyecto, array $data): ?string
    {
        if ($proyecto->stage !== 'cierre' || ! ($data['avisar'] ?? true)) {
            return null;
        }

        $aviso = \App\Models\NotificationLog::query()
            ->where('key', 'proyecto.cerrado')
            ->where('reference_type', Project::class)
            ->where('reference_id', $proyecto->id)
            ->latest('id')
            ->first();

        if (! $aviso) {
            return null;
        }

        return $aviso->status === 'enviado'
            ? 'Le avisamos a ' . $aviso->to . ' que puede pasar por lo suyo.'
            : 'Ojo: el aviso no salió' . ($aviso->reason ? ' (' . mb_strtolower($aviso->reason) . ')' : '') . '.';
    }

    /**
     * Lo que pide un cambio de estado: a cuál, y por qué si lo para o lo
     * cierra. El porqué es el mismo de pausar y descartar: dentro de dos
     * meses nadie recuerda qué se estaba esperando.
     */
    private static function camposDeEstado(bool $avisarDeEntrada): array
    {
        $conMotivo = fn ($get) => in_array($get('estado'), ['pausado', 'perdido', 'descartado'], true);

        return [
            Select::make('estado')
                ->label('Estado')
                ->options(Project::ESTADOS)
                ->required()
                ->live(),

            Textarea::make('motivo')
                ->label('Por qué')
                ->visible($conMotivo)
                ->required($conMotivo)
                ->helperText('Queda en las notas de cierre, y va en el correo si se avisa.'),

            Toggle::make('espera')
                ->label('Espera una respuesta de quien lo pidió')
                ->visible(fn ($get) => $get('estado') === 'pausado')
                ->helperText(fn () => 'Si no responde en ' . config('fabos.proyectos.dias_sin_respuesta') . ' días, se cierra y se archiva solo.')
                ->default(false),

            Toggle::make('avisar')
                ->label('Avisarle por correo a quien lo pidió')
                ->visible($conMotivo)
                ->default($avisarDeEntrada),
        ];
    }

    /** Aplica el estado por el mismo camino que pausar, reanudar o descartar. */
    private static function aplicarEstado(Project $proyecto, array $datos): void
    {
        $servicio = app(ProjectService::class);
        $estado = $datos['estado'];

        if ($proyecto->status === $estado) {
            return;
        }

        $avisar = (bool) ($datos['avisar'] ?? false);

        match ($estado) {
            'activo'  => $proyecto->status === 'pausado' ? $servicio->reanudar($proyecto) : $servicio->reabrir($proyecto),
            'pausado' => $servicio->pausar($proyecto, $datos['motivo'], quien: auth()->user(), avisar: $avisar,
                esperaAlCliente: (bool) ($datos['espera'] ?? false)),
            'perdido', 'descartado' => $servicio->descartar($proyecto, $datos['motivo'], $estado, quien: auth()->user(), avisar: $avisar),
            default   => $proyecto->update(['status' => $estado]),
        };
    }

    private static function cambiarEstado(): Action
    {
        return Action::make('cambiar_estado')
            ->visible(fn (Project $r) => self::puedeManejar($r))
            ->modalHeading(fn (Project $r) => 'Estado de ' . $r->code)
            ->modalDescription(fn (Project $r) => $r->name . (filled($r->notes) ? ' · ' . $r->notes : ''))
            ->modalWidth('lg')
            ->fillForm(fn (Project $r) => ['estado' => $r->status, 'avisar' => true])
            ->schema(self::camposDeEstado(true))
            ->modalSubmitActionLabel('Cambiar')
            ->action(function (Project $record, array $data) {
                self::aplicarEstado($record, $data);

                Notification::make()->title($record->code . ': ' . (Project::ESTADOS[$data['estado']] ?? $data['estado']))->success()->send();
            });
    }

    /** Lo que no se puede tocar se salta y se dice, en vez de frenar a los demás. */
    private static function enBloque(iterable $proyectos, \Closure $paso, string $hecho): void
    {
        $bien = 0;
        $fallas = [];

        foreach ($proyectos as $proyecto) {
            if (! self::puedeManejar($proyecto)) {
                $fallas[] = $proyecto->code . ': no lo puedes editar';

                continue;
            }

            try {
                $paso($proyecto);
                $bien++;
            } catch (ProjectException $e) {
                $fallas[] = $proyecto->code . ': ' . $e->getMessage();
            }
        }

        $aviso = Notification::make()
            ->title($bien . ' ' . ($bien === 1 ? 'proyecto' : 'proyectos') . ' ' . $hecho)
            ->body($fallas ? 'No se pudo con: ' . implode(' · ', $fallas) : null);

        ($fallas ? $aviso->warning()->persistent() : $aviso->success())->send();
    }

    private static function estadoEnBloque(): \Filament\Actions\BulkAction
    {
        return \Filament\Actions\BulkAction::make('estado_en_bloque')
            ->label('Cambiar el estado')
            ->icon('heroicon-o-pause-circle')
            ->modalHeading(fn ($records) => 'Cambiar el estado de ' . count($records) . ' proyectos')
            ->modalWidth('lg')
            // Sin avisar de entrada: veinte correos por un clic se mandan
            // solo si se decide.
            ->schema(self::camposDeEstado(false))
            ->modalSubmitActionLabel('Cambiar')
            ->deselectRecordsAfterCompletion()
            ->action(fn ($records, array $data) => self::enBloque(
                $records,
                fn (Project $p) => self::aplicarEstado($p, $data),
                'en «' . (Project::ESTADOS[$data['estado']] ?? $data['estado']) . '»',
            ));
    }

    private static function etapaEnBloque(): \Filament\Actions\BulkAction
    {
        return \Filament\Actions\BulkAction::make('etapa_en_bloque')
            ->label('Mover de etapa')
            ->icon('heroicon-o-arrows-right-left')
            ->modalHeading(fn ($records) => 'Mover ' . count($records) . ' proyectos de etapa')
            ->modalWidth('lg')
            ->schema([
                Select::make('etapa')
                    ->label('A qué etapa')
                    ->options(Project::ETAPAS)
                    ->required()
                    ->helperText('Avanzar comprueba las compuertas de cada uno: el que no las cumple se queda donde está y se dice por qué.'),

                Toggle::make('avisar')
                    ->label('Avisarle por correo a quien pidió cada uno')
                    ->default(false),
            ])
            ->modalSubmitActionLabel('Mover')
            ->deselectRecordsAfterCompletion()
            ->action(fn ($records, array $data) => self::enBloque(
                $records,
                fn (Project $p) => app(ProjectService::class)->moverA($p, $data['etapa'], quien: auth()->user(), avisar: (bool) $data['avisar']),
                'en «' . (Project::ETAPAS[$data['etapa']] ?? $data['etapa']) . '»',
            ));
    }

    private static function mover(): Action
    {
        return Action::make('mover')
            ->label('Mover de etapa')
            ->iconButton()
            ->tooltip('Mover de etapa')
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->visible(fn (Project $r) => self::puedeManejar($r))
            ->schema([
                Select::make('etapa')
                    ->label('A qué etapa')
                    ->options(Project::ETAPAS)
                    ->required()
                    ->live()
                    ->helperText('Retroceder no pide nada; avanzar comprueba las compuertas de cada etapa intermedia.'),

                ...array_map(
                    fn ($campo) => $campo->visible(fn ($get) => $get('etapa') === 'cierre' && ($campo->getName() === 'avisar' || (bool) $get('avisar'))),
                    self::camposDelAvisoDeCierre(),
                ),
            ])
            ->action(function (Project $record, array $data) {
                try {
                    $proyecto = app(ProjectService::class)->moverA(
                        $record,
                        $data['etapa'],
                        quien: auth()->user(),
                        avisar: (bool) ($data['avisar'] ?? true),
                        mensajeDeCierre: $data['mensaje'] ?? null,
                    );
                } catch (ProjectException $e) {
                    Notification::make()->title('No se pudo mover')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()->title('Etapa actualizada')->body(self::comoQuedoElAviso($proyecto, $data))->success()->send();
            });
    }

    /**
     * Pausar, sin darlo por muerto.
     *
     * Antes, un proyecto que esperaba una firma o el semestre siguiente solo
     * podia descartarse para que dejara de contarse como activo. Y lo que se
     * descarta no se vuelve a mirar.
     */
    private static function pausar(): Action
    {
        return Action::make('pausar')
            ->label('Pausar')
            ->iconButton()
            ->tooltip('Pausar')
            ->icon('heroicon-o-pause-circle')
            ->color('warning')
            ->visible(fn (Project $r) => self::puedeManejar($r) && $r->status === 'activo')
            ->modalDescription('Sigue vivo: deja de contarse como trabajo en curso, pero no se cierra ni se descarta.')
            ->schema([
                Textarea::make('motivo')
                    ->label('Por qué se pausa')
                    ->required()
                    ->helperText('Lo que hace falta para volver a arrancarlo. Sin esto, dentro de dos meses nadie sabe qué se estaba esperando.'),

                /*
                 * Dos pausas distintas. Si lo que falta es de quien lo pidió
                 * —que responda, que mande el archivo—, tiene plazo: se le
                 * recuerda y, sin respuesta, se cierra solo. Si lo que falta es
                 * nuestro —una pieza, una firma—, no: cerrarlo por eso sería
                 * castigarlo por algo que no depende de él.
                 */
                \Filament\Forms\Components\Toggle::make('espera')
                    ->label('Espera una respuesta de quien lo pidió')
                    ->helperText(fn () => 'Si no responde en ' . config('fabos.proyectos.dias_sin_respuesta')
                        . ' días, el proyecto se cierra y se archiva solo. Se le recuerda '
                        . config('fabos.proyectos.dias_de_aviso_previo') . ' días antes, y si responde vuelve a estar activo. '
                        . 'Déjalo apagado si lo que falta depende del laboratorio.')
                    ->default(false),
            ])
            ->action(function (Project $record, array $data) {
                app(ProjectService::class)->pausar(
                    $record, $data['motivo'], quien: auth()->user(), esperaAlCliente: (bool) ($data['espera'] ?? false),
                );

                Notification::make()
                    ->title('En pausa')
                    ->body($record->fresh()->venceLaPausaEl()
                        ? 'Se cerrará solo el ' . $record->fresh()->venceLaPausaEl()->timezone(config('fabos.lab.timezone'))->format('d/m/Y') . ' si no hay respuesta.'
                        : null)
                    ->success()
                    ->send();
            });
    }

    private static function reanudar(): Action
    {
        return Action::make('reanudar')
            ->label('Reanudar')
            ->iconButton()
            ->tooltip('Reanudar')
            ->icon('heroicon-o-play-circle')
            ->color('success')
            ->visible(fn (Project $r) => self::puedeManejar($r) && $r->status === 'pausado')
            ->requiresConfirmation()
            ->modalDescription(fn (Project $r) => ($r->closing_notes
                ? 'Se pausó por: ' . $r->closing_notes
                : 'Vuelve a contarse como trabajo en curso.')
                . ($r->venceLaPausaEl()
                    ? ' Esperaba respuesta de quien lo pidió hasta el ' . $r->venceLaPausaEl()->timezone(config('fabos.lab.timezone'))->format('d/m/Y') . '.'
                    : ''))
            ->action(function (Project $record) {
                app(ProjectService::class)->reanudar($record);

                Notification::make()->title('Reanudado')->success()->send();
            });
    }

    private static function descartar(): Action
    {
        return Action::make('descartar')
            ->label('Descartar')
            ->iconButton()
            ->tooltip('Descartar')
            ->icon('heroicon-o-archive-box-x-mark')
            ->color('danger')
            // Tambien desde pausa: lo que se paro hace medio año a veces no
            // vuelve, y obligar a reanudarlo para poder descartarlo es un paso
            // que solo sirve para ensuciar el historico.
            ->visible(fn (Project $r) => self::puedeManejar($r)
                && in_array($r->status, ['activo', 'pausado'], true))
            ->schema([
                Select::make('estado')
                    ->label('Qué pasó')
                    ->options(['perdido' => 'Se perdió', 'descartado' => 'Se descartó'])
                    ->default('descartado')
                    ->required(),

                Textarea::make('motivo')
                    ->label('Por qué')
                    ->required()
                    ->helperText('No se borra: el histórico de lo que no salió enseña tanto como el de lo que sí.'),
            ])
            ->action(function (Project $record, array $data) {
                app(ProjectService::class)->descartar($record, $data['motivo'], $data['estado'], quien: auth()->user());

                Notification::make()->title('Registrado')->success()->send();
            });
    }

    /**
     * Borrar de verdad un proyecto descartado.
     *
     * El histórico enseña, pero después de unas cuantas pruebas la lista se
     * llena de ruido que nadie va a volver a mirar —y una lista con ruido se
     * deja de mirar entera—.
     *
     * Solo superadmin, y hay que **escribir el código** para confirmarlo. No es
     * ceremonia: un borrado irreversible detrás de un botón junto a «Editar» se
     * pulsa por error tarde o temprano.
     */
    private static function borrar(): Action
    {
        return Action::make('borrar')
            ->label('Borrar definitivamente')
            ->iconButton()
            ->tooltip('Borrar definitivamente')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (Project $r) => in_array($r->status, ['descartado', 'perdido'], true)
                && (auth()->user()?->hasRole(User::ROL_SUPERADMIN) ?? false))
            ->modalHeading(fn (Project $r) => 'Borrar ' . $r->code)
            ->modalDescription('Esto no se deshace.')
            ->modalSubmitActionLabel('Borrar para siempre')
            ->schema([
                Placeholder::make('que_pasa')
                    ->label('')
                    ->content(fn (Project $r) => new HtmlString(self::loQueSeVa($r))),

                TextInput::make('confirmacion')
                    ->label('Escribe el código del proyecto para confirmar')
                    ->required()
                    ->placeholder(fn (Project $r) => $r->code)
                    ->rule(fn (Project $r) => function (string $atributo, $valor, $falla) use ($r) {
                        if (trim((string) $valor) !== $r->code) {
                            $falla('Ese no es el código. Es ' . $r->code . '.');
                        }
                    }),
            ])
            ->action(function (Project $record) {
                try {
                    $resumen = app(EliminarProyecto::class)($record);
                } catch (ProjectException $e) {
                    Notification::make()->danger()->title('No se puede borrar')->body($e->getMessage())->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Proyecto borrado')
                    ->body(sprintf(
                        'Se fueron %d archivos. %d reservas quedaron en el histórico, sin proyecto.',
                        $resumen['archivos'],
                        $resumen['desligadas'],
                    ))
                    ->send();
            });
    }

    /** Qué se lleva por delante y qué sobrevive, antes de pulsar. */
    private static function loQueSeVa(Project $proyecto): string
    {
        $se_va = array_filter([
            $proyecto->deliverables()->count() . ' entregables',
            $proyecto->tasks()->count() . ' tareas',
            $proyecto->documents()->count() . ' documentos',
            $proyecto->proposals()->count() . ' versiones de la propuesta',
            $proyecto->comments()->count() . ' comentarios',
            $proyecto->costs()->count() . ' costos anotados',
            $proyecto->timeLogs()->count() . ' registros de horas',
        ], fn (string $linea) => ! str_starts_with($linea, '0 '));

        $reservas = Reservation::where('project_id', $proyecto->id)->count();
        $material = $proyecto->contenido()->count();

        $sobrevive = array_filter([
            $reservas ? "{$reservas} reservas de máquina, que quedan en el histórico sin proyecto" : null,
            $material ? "{$material} piezas de material grabado, que se quedan en el banco" : null,
        ]);

        $html = '<p><strong>Se borra:</strong> '
            . ($se_va ? e(implode(', ', $se_va)) : 'nada más que la ficha')
            . ', y sus archivos del disco.</p>';

        if ($sobrevive) {
            $html .= '<p style="margin-top:.6rem"><strong>Se queda:</strong> '
                . e(implode('; ', $sobrevive))
                . '. Ocurrió de verdad, y borrarlo dejaría el inventario y el libro contable '
                . 'diciendo cosas que no cuadran.</p>';
        }

        return $html;
    }
}
