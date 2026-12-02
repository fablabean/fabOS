<?php

namespace App\Filament\Resources\InternshipCalls\RelationManagers;

use App\Filament\Componentes\ArchivoPrivado;
use App\Filament\Componentes\CampoDeTelefono;
use App\Filament\Componentes\NuevaPersona;
use App\Models\InternshipApplication;
use App\Models\User;
use App\Services\Personas\AvisoDeConvocatoria;
use App\Services\Personas\ConvocatoriaDePractica;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use App\Services\Personas\PracticaException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use App\Models\UserCategory;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Las postulaciones de una convocatoria.
 *
 * Se evalúa **aquí, con la tanda entera delante**, que es como se compara de
 * verdad: evaluar de uno en uno abriendo fichas sueltas hace que la tercera se
 * juzgue con otro criterio que la primera. Es lo mismo que ya se hace con los
 * candidatos de proyectos (§11), y por la misma razón.
 */
class ApplicationsRelationManager extends RelationManager
{
    protected static string $relationship = 'applications';

    protected static ?string $title = 'Postulaciones';

    protected static ?string $modelLabel = 'postulación';

    protected static ?string $pluralModelLabel = 'postulaciones';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Quién es')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nombre')->required()->maxLength(160),

                        TextInput::make('email')
                            ->label('Correo')
                            ->email()
                            ->required()
                            ->maxLength(160)
                            ->helperText('Si es de la Universidad, el sistema lo reconoce como interno por el dominio.'),

                        CampoDeTelefono::make('phone'),

                        TextInput::make('document_number')->label('Documento')->maxLength(40),
                    ]),

                Section::make('Qué estudia')
                    ->columns(2)
                    ->schema([
                        TextInput::make('program')->label('Programa')->maxLength(160),

                        TextInput::make('institution')
                            ->label('Universidad')
                            ->maxLength(160)
                            ->helperText('Solo si viene de fuera.'),

                        TextInput::make('semester')->label('Semestre')->maxLength(20),

                        TextInput::make('required_hours')
                            ->label('Horas que le exigen')
                            ->numeric()
                            ->helperText('Dato del convenio. Aquí no se registran horas trabajadas.'),

                        TextInput::make('availability')
                            ->label('Cuándo puede')
                            ->maxLength(160)
                            ->columnSpanFull()
                            ->placeholder('Mañanas, de lunes a jueves'),
                    ]),

                Section::make('Por qué y con qué')
                    ->schema([
                        Textarea::make('motivation')->label('Por qué quiere entrar')->rows(3),

                        ArchivoPrivado::previsualizar(FileUpload::make('cv_path'))
                            ->label('Hoja de vida')
                            ->directory('practicas')
                            ->maxSize(10240)
                            ->helperText('Al disco privado: una hoja de vida lleva la cédula y la dirección de alguien.'),

                        TextInput::make('cv_url')->label('O el enlace a su hoja de vida')->url(),

                        TextInput::make('portfolio_url')->label('Portafolio')->url(),

                        Textarea::make('notes')->label('Notas internas')->rows(2),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('position')
            ->columns([
                TextColumn::make('name')
                    ->label('Quién')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (InternshipApplication $r) => $r->queEstudia())
                    ->extraCellAttributes(['style' => 'min-width:15rem']),

                TextColumn::make('origen')
                    ->label('De dónde')
                    ->badge()
                    ->state(fn (InternshipApplication $r) => $r->esInterno() ? 'Interno' : 'Externo')
                    ->color(fn (InternshipApplication $r) => $r->esInterno() ? 'info' : 'gray')
                    ->description(fn (InternshipApplication $r) => $r->source === 'web' ? 'se postuló' : 'lo cargó el equipo'),

                TextColumn::make('motivation')
                    ->label('Por qué quiere entrar')
                    ->wrap()
                    ->limit(220)
                    ->extraCellAttributes(['style' => 'min-width:20rem']),

                TextColumn::make('hoja')
                    ->label('Hoja de vida')
                    ->state(fn (InternshipApplication $r) => $r->tieneHojaDeVida() ? 'Ver' : null)
                    ->placeholder('no adjuntó')
                    ->url(fn (InternshipApplication $r) => $r->hojaDeVida())
                    ->openUrlInNewTab(),

                TextColumn::make('score')
                    ->label('Nota')
                    ->alignCenter()
                    ->state(fn (InternshipApplication $r) => $r->score ? $r->score . '/5' : null)
                    ->placeholder('—'),

                TextColumn::make('estado')
                    ->label('En qué va')
                    ->badge()
                    ->state(fn (InternshipApplication $r) => $r->enQueVa())
                    ->color(fn (InternshipApplication $r) => match ($r->status) {
                        'aceptado'   => 'success',
                        'descartado' => 'danger',
                        'espera'     => 'warning',
                        default      => 'gray',
                    })
                    ->description(fn (InternshipApplication $r) => \Illuminate\Support\Str::limit($r->evaluation_note, 140))
                    ->extraCellAttributes(['style' => 'min-width:14rem']),

                TextColumn::make('evaluatedBy.name')->label('Decidió')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('En qué va')->options(InternshipApplication::ESTADOS),

                TernaryFilter::make('con_cuenta')
                    ->label('Ya tiene cuenta')
                    ->nullable()
                    ->attribute('user_id'),
            ])
            ->headerActions([
                self::avisar(),

                CreateAction::make()
                    ->label('Añadir a mano')
                    ->modalHeading('Añadir una postulación')
                    ->modalDescription('Para quien la mandó por correo o llegó por el pasillo. Lo que entra por el sitio aparece aquí solo.')
                    ->mutateDataUsing(function (array $data) {
                        $data['source'] = 'equipo';

                        return $data;
                    }),
            ])
            ->recordActions([
                self::evaluar(),
                self::crearleCuenta(),

                Action::make('persona')
                    ->label('Ver su ficha')
                    ->iconButton()
                    ->tooltip('Ver la ficha de la persona')
                    ->icon('heroicon-o-user')
                    ->color('gray')
                    ->visible(fn (InternshipApplication $r) => $r->yaTieneCuenta())
                    ->url(fn (InternshipApplication $r) => '/admin/users/' . $r->user_id . '/edit'),

                EditAction::make()->iconButton()->tooltip('Editar'),

                DeleteAction::make()
                    ->iconButton()
                    ->tooltip('Quitar de la convocatoria')
                    ->modalDescription('Se va con su hoja de vida, que se borra del servidor. Si ya tiene cuenta, la cuenta se queda.'),
            ])
            ->toolbarActions([]);
    }

    /**
     * Contarle a un grupo cómo le fue, con el correo a la vista.
     *
     * Se elige el grupo, se carga su plantilla, se corrige lo que haga falta
     * para esta tanda y se ve cómo llega antes de mandarlo. Quien ya lo
     * recibió no lo vuelve a recibir, salvo que se pida.
     */
    private static function avisar(): Action
    {
        $servicio = fn () => app(AvisoDeConvocatoria::class);

        $cargar = function (?string $estado, $set) use ($servicio) {
            $plantilla = $estado ? $servicio()->plantilla($estado) : null;
            $set('asunto', $plantilla?->subject);
            $set('cuerpo', $plantilla?->body);
            $set('repetir', false);
        };

        $grupos = function (RelationManager $livewire) use ($servicio): array {
            $c = $livewire->getOwnerRecord();

            return collect(AvisoDeConvocatoria::PLANTILLAS)
                ->map(function ($clave, string $estado) use ($c, $servicio) {
                    $n = $servicio()->delGrupo($c, $estado)->count();
                    $ya = count($servicio()->yaAvisados($c, $estado));

                    return InternshipApplication::ESTADOS[$estado] . ' (' . $n . ')' . ($ya ? ' · ya avisados ' . $ya : '');
                })
                ->all();
        };

        return Action::make('avisar')
            ->label('Avisar a los postulados')
            ->icon('heroicon-o-envelope')
            ->color('primary')
            ->visible(fn (RelationManager $livewire) => $livewire->getOwnerRecord()->applications()->exists())
            ->modalHeading(fn (RelationManager $livewire) => 'Avisar a los postulados · ' . $livewire->getOwnerRecord()->name)
            ->modalDescription('Un correo por grupo: elige a quiénes, revisa el texto y míralo como les llega. A cada persona le sale con su nombre.')
            ->modalWidth('7xl')
            ->modalSubmitActionLabel('Enviar')
            ->fillForm(function (RelationManager $livewire) use ($servicio) {
                $c = $livewire->getOwnerRecord();
                $estado = collect(['aceptado', 'espera', 'descartado', 'pendiente'])
                    ->first(fn ($e) => $servicio()->destinatarios($c, $e)->isNotEmpty()) ?? 'aceptado';
                $plantilla = $servicio()->plantilla($estado);

                return ['grupo' => $estado, 'asunto' => $plantilla?->subject, 'cuerpo' => $plantilla?->body, 'repetir' => false, 'guardar' => false];
            })
            ->schema([
                Grid::make(['default' => 1, 'lg' => 2])->schema([
                    Group::make([
                        Select::make('grupo')
                            ->label('A quiénes')
                            ->options($grupos)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, $set) => $cargar($state, $set)),

                        Placeholder::make('quienes')
                            ->label('Le llega a')
                            ->content(function ($get, RelationManager $livewire) use ($servicio) {
                                $c = $livewire->getOwnerRecord();
                                $estado = (string) $get('grupo');
                                $para = $servicio()->destinatarios($c, $estado, (bool) $get('repetir'));
                                $ya = count($servicio()->yaAvisados($c, $estado));

                                if ($para->isEmpty()) {
                                    return $ya ? 'Nadie: todos los de este grupo ya lo recibieron. Marca «Enviar otra vez» si quieres repetirlo.' : 'Nadie: este grupo está vacío.';
                                }

                                return new HtmlString(
                                    '<strong>' . $para->count() . ($para->count() === 1 ? ' persona' : ' personas') . ':</strong> '
                                    . e($para->pluck('name')->implode(', '))
                                    . ($ya && ! $get('repetir') ? '<br><span style="opacity:.7">' . $ya . ' ya lo recibieron y no se les repite.</span>' : '')
                                );
                            }),

                        Toggle::make('repetir')
                            ->label('Enviar otra vez a quienes ya lo recibieron')
                            ->live()
                            ->visible(fn ($get, RelationManager $livewire) => count($servicio()->yaAvisados($livewire->getOwnerRecord(), (string) $get('grupo'))) > 0),

                        TextInput::make('asunto')
                            ->label('Asunto')
                            ->required()
                            ->maxLength(200)
                            ->live(onBlur: true),

                        Textarea::make('cuerpo')
                            ->label('Texto del correo')
                            ->required()
                            ->rows(18)
                            ->live(onBlur: true)
                            ->helperText('Se reemplazan solas: {nombre_pila}, {nombre}, {convocatoria}, {periodo}, {sitio}, {quien} (tú) y {laboratorio}. La última línea con raya («— …») va como firma.'),

                        Toggle::make('guardar')
                            ->label('Guardar este texto como plantilla del grupo')
                            ->helperText('Para la próxima convocatoria. Si no, el cambio vale solo para este envío.'),
                    ]),

                    Placeholder::make('vista')
                        ->label('Así le llega')
                        ->content(function ($get, RelationManager $livewire) use ($servicio) {
                            $c = $livewire->getOwnerRecord();
                            $primero = $servicio()->delGrupo($c, (string) $get('grupo'))->first();
                            $v = $servicio()->vistaPrevia($c, $primero?->name ?? 'Ana María Pérez', (string) $get('asunto'), (string) $get('cuerpo'), auth()->user());

                            return new HtmlString(
                                '<div style="font-size:.8rem;opacity:.7;margin-bottom:.25rem">Para ' . e($primero?->name ?? 'una persona de ejemplo') . '</div>'
                                . '<div style="font-weight:600;margin-bottom:.5rem">' . e($v['asunto']) . '</div>'
                                . '<iframe sandbox="" srcdoc="' . e($v['html']) . '" style="width:100%;height:42rem;border:1px solid rgba(127,127,127,.3);border-radius:.5rem;background:#fff"></iframe>'
                            );
                        }),
                ]),
            ])
            ->extraModalFooterActions(fn (Action $action) => [
                $action->makeModalSubmitAction('prueba', arguments: ['prueba' => true])
                    ->label('Enviarme una prueba')
                    ->color('gray'),
            ])
            ->action(function (array $data, array $arguments, Action $action, RelationManager $livewire) use ($servicio) {
                $c = $livewire->getOwnerRecord();
                $yo = auth()->user();

                if ($arguments['prueba'] ?? false) {
                    $servicio()->prueba($c, $data['asunto'], $data['cuerpo'], $yo);
                    Notification::make()->title('Prueba enviada a ' . $yo->email)->body('Nadie más la recibió.')->success()->send();
                    $action->halt();
                }

                try {
                    $r = $servicio()->enviar($c, $data['grupo'], $data['asunto'], $data['cuerpo'], $yo, (bool) ($data['repetir'] ?? false), (bool) ($data['guardar'] ?? false));
                } catch (PracticaException $e) {
                    Notification::make()->title('No se pudo')->body($e->getMessage())->danger()->persistent()->send();
                    $action->halt();
                }

                $n = $r['enviados'];
                Notification::make()
                    ->title($n === 0 ? 'No se envió a nadie' : ($n === 1 ? 'Aviso enviado a una persona' : 'Aviso enviado a ' . $n . ' personas'))
                    ->body(collect([
                        $r['fallidos'] ? $r['fallidos'] . ' fallaron: vuelve a pulsar «Avisar» y se reintenta solo con ellos.' : null,
                        $r['omitidos'] ? $r['omitidos'] . ' tienen un correo inválido.' : null,
                        ($data['guardar'] ?? false) ? 'El texto quedó como plantilla del grupo.' : null,
                    ])->filter()->implode(' ') ?: null)
                    ->color($r['fallidos'] ? 'warning' : 'success')
                    ->send();
            });
    }

    /** La decisión, con lo que la persona trae delante. */
    private static function evaluar(): Action
    {
        return Action::make('evaluar')
            ->label('Evaluar')
            ->iconButton()
            ->tooltip('Evaluar')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('primary')
            ->fillForm(fn (InternshipApplication $record) => [
                'decision' => $record->status === 'pendiente' ? 'aceptado' : $record->status,
                'score'    => $record->score,
                'nota'     => $record->evaluation_note,
                'fablab'   => $record->fablab_note,
            ])
            ->modalHeading(fn (InternshipApplication $record) => 'Evaluar a ' . $record->name)
            ->schema([
                // Lo que trae, delante: decidir sin releer la ficha es como se
                // acaba juzgando a la tercera con otro criterio que a la primera.
                Placeholder::make('lo_que_trae')
                    ->label('Lo que cuenta')
                    ->content(fn (InternshipApplication $record) => new HtmlString(
                        collect([
                            'Estudia'  => $record->queEstudia(),
                            'Puede'    => $record->availability,
                            'Le exigen' => $record->required_hours ? $record->required_hours . ' horas' : null,
                            'Por qué'  => $record->motivation,
                        ])
                            ->filter()
                            ->map(fn (string $valor, string $clave) => '<strong>' . e($clave) . ':</strong> ' . e($valor))
                            ->implode('<br>')
                    )),

                Select::make('decision')
                    ->label('Decisión')
                    ->options(InternshipApplication::ESTADOS)
                    ->default('aceptado')
                    ->required(),

                Select::make('score')
                    ->label('Nota')
                    ->options(InternshipApplication::NOTAS)
                    ->helperText('Una nota, no un algoritmo: sirve para ordenar la tanda.'),

                Textarea::make('nota')
                    ->label('Por qué')
                    ->rows(2)
                    ->helperText('Una decisión sin motivo se vuelve a discutir dentro de un mes.'),

                Textarea::make('fablab')
                    ->label('Qué podría hacer aquí')
                    ->rows(2),
            ])
            ->action(function (InternshipApplication $record, array $data) {
                try {
                    app(ConvocatoriaDePractica::class)->evaluar(
                        $record,
                        $data['decision'],
                        $data['score'] ? (int) $data['score'] : null,
                        $data['nota'] ?? null,
                        $data['fablab'] ?? null,
                        auth()->user(),
                    );
                } catch (PracticaException $e) {
                    Notification::make()->title('No se pudo')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()->title('Evaluado')->success()->send();
            });
    }

    /** El aceptado pasa a ser practicante. */
    private static function crearleCuenta(): Action
    {
        return Action::make('cuenta')
            ->label('Crearle cuenta')
            ->iconButton()
            ->tooltip('Crearle cuenta de practicante')
            ->icon('heroicon-o-user-plus')
            ->color('success')
            ->visible(fn (InternshipApplication $r) => $r->status === 'aceptado' && ! $r->yaTieneCuenta())
            ->modalHeading(fn (InternshipApplication $record) => 'Darle cuenta a ' . $record->name)
            ->modalDescription('Nace activa y validada, con el rol de practicante: entra al panel a lo que se le abra en Roles y accesos. La categoría sale de si es de la Universidad o de fuera.')
            ->modalSubmitActionLabel('Crear la cuenta')
            // La categoría sugerida sale del correo, no de una casilla:
            // estudiante si es de la Universidad, externo si viene de fuera. Es
            // lo que decide su tarifa y su bienvenida, y se puede cambiar aquí.
            ->fillForm(fn (InternshipApplication $record) => [
                'roles' => [User::ROL_PRACTICANTE],
                'user_category_id' => UserCategory::where('slug', $record->esInterno() ? 'estudiante' : 'externo')->value('id'),
            ])
            ->schema(fn () => array_slice(NuevaPersona::formulario(), 3))
            ->action(function (InternshipApplication $record, array $data) {
                try {
                    $persona = app(ConvocatoriaDePractica::class)->aceptarComoPracticante($record, $data);
                } catch (PracticaException $e) {
                    Notification::make()->title('No se pudo')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()
                    ->title('Cuenta de ' . $persona->name)
                    ->body('Ya puede entrar con su correo.')
                    ->success()
                    ->send();
            });
    }
}
