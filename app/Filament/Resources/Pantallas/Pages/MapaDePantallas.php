<?php

namespace App\Filament\Resources\Pantallas\Pages;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Filament\Resources\Pisos\PisoResource;
use App\Models\Edificio;
use App\Models\Iot\ActividadDePantalla;
use App\Models\Iot\Pantalla;
use App\Models\Piso;
use App\Models\Setting;
use App\Services\Iot\ControlDeLlegada;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Las pantallas sobre el plano de cada piso, con el color de cómo están: de un
 * vistazo se ve cuál hay que ir a cargar y dónde queda.
 *
 * En la vista de llegadas, en cambio, el color dice si la persona a cargo de
 * la actividad de ese salón llegó a tiempo, y debajo va la lista de todas las
 * asignaciones de ahora o de hoy, en todos los pisos.
 */
class MapaDePantallas extends Page
{
    protected static string $resource = PantallaResource::class;

    protected string $view = 'filament.pantallas.mapa';

    protected static ?string $title = 'Mapa de pantallas';

    #[Url(as: 'piso')]
    public ?int $pisoId = null;

    /** estado (de las pantallas) o llegadas (de quien está a cargo). */
    #[Url(as: 'ver')]
    public string $ver = 'estado';

    /** En la vista de llegadas: ahora u hoy. */
    #[Url(as: 'cuando')]
    public string $cuando = 'ahora';

    /** Se puede marcar desde un rato antes: lo que empieza pronto ya cuenta como asignación activa. */
    private const MINUTOS_ANTES = 30;

    public function mount(): void
    {
        abort_unless(PantallaResource::canViewAny(), 403);

        // Sin piso elegido, el primero que tenga pantallas; si no, el primero con plano.
        if (! $this->pisoId || ! Piso::whereKey($this->pisoId)->exists()) {
            $this->pisoId = Pantalla::whereNotNull('piso_id')->whereNotNull('punto_x')
                ->selectRaw('piso_id, count(*) as n')->groupBy('piso_id')->orderByDesc('n')->value('piso_id')
                ?? Piso::whereNotNull('boceto')->orderBy('id')->value('id');
        }
    }

    public function elegirPiso(int $id): void
    {
        $this->pisoId = Piso::whereKey($id)->exists() ? $id : $this->pisoId;
    }

    public function verComo(string $ver): void
    {
        $this->ver = in_array($ver, ['estado', 'llegadas'], true) ? $ver : 'estado';
    }

    public function verCuando(string $cuando): void
    {
        $this->cuando = in_array($cuando, ['ahora', 'hoy'], true) ? $cuando : 'ahora';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('control')
                ->label('Control de llegada')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->visible(fn () => PantallaResource::canCreate())
                ->modalHeading('Control de llegada de quien está a cargo')
                ->modalDescription('Aplica a las actividades de la agenda que tienen una persona a cargo. Esa persona marca su llegada '
                    . 'con el QR del salón y solo se le acepta desde estas redes; la ventana dice cómo quedó según los minutos después de empezar.')
                ->fillForm(fn () => [
                    'redes' => implode("\n", ControlDeLlegada::redes()),
                    'bien' => ControlDeLlegada::umbrales()[0],
                    'medio' => ControlDeLlegada::umbrales()[1],
                    'tarde' => ControlDeLlegada::umbrales()[2],
                ])
                ->schema(fn () => [
                    Textarea::make('redes')
                        ->label('Redes de la universidad')
                        ->rows(4)
                        ->placeholder("200.69.100.0/24\n2800:e2:1234::/48")
                        ->helperText(function () {
                            $ip = ControlDeLlegada::ipDe(request());

                            return 'Una por línea: una IP o un rango (CIDR). Tu conexión de ahora sale por ' . $ip
                                . (ControlDeLlegada::redes() === [] ? '.' : (ControlDeLlegada::desdeElCampus($ip) ? ', que está dentro.' : ', que está fuera.'))
                                . ' Sin ninguna red, la llegada se acepta desde cualquier lado.';
                        })
                        ->hintAction(Action::make('miRed')
                            ->label('Agregar mi red actual')
                            ->icon('heroicon-o-wifi')
                            ->action(function (Get $get, Set $set) {
                                $red = ControlDeLlegada::redDe(ControlDeLlegada::ipDe(request()));
                                $set('redes', trim(trim((string) $get('redes')) . "\n" . $red));
                            })),
                    Grid::make(3)->schema([
                        TextInput::make('bien')->label('A tiempo hasta (min)')->numeric()->integer()->minValue(0)->maxValue(120)->required(),
                        TextInput::make('medio')->label('Unos minutos hasta (min)')->numeric()->integer()->minValue(0)->maxValue(120)->required(),
                        TextInput::make('tarde')->label('Tarde hasta (min)')->numeric()->integer()->minValue(0)->maxValue(240)->required()
                            ->helperText('Pasado esto, sin marcar es «no ha llegado».'),
                    ]),
                ])
                ->action(function (array $data, Action $action) {
                    [$redes, $malas] = ControlDeLlegada::leerRedes((string) ($data['redes'] ?? ''));
                    $u = [(int) $data['bien'], (int) $data['medio'], (int) $data['tarde']];

                    if ($malas !== []) {
                        Notification::make()->danger()->title('No entendí estas redes')->body(implode(', ', $malas))->send();
                        $action->halt();
                    }

                    if (! ($u[0] <= $u[1] && $u[1] <= $u[2])) {
                        Notification::make()->danger()->title('Los minutos van de menor a mayor')->send();
                        $action->halt();
                    }

                    Setting::put(ControlDeLlegada::REDES, $redes, 'salones');
                    Setting::put(ControlDeLlegada::UMBRALES, $u, 'salones');

                    Notification::make()->success()->title('Control de llegada guardado')
                        ->body(($redes === [] ? 'Sin redes: se acepta desde cualquier lado.' : count($redes) . ' ' . (count($redes) === 1 ? 'red' : 'redes') . ' de la universidad.')
                            . " A tiempo hasta {$u[0]} min, unos minutos hasta {$u[1]}, tarde hasta {$u[2]}.")
                        ->send();
                }),
            Action::make('planos')
                ->label('Planos de los pisos')
                ->icon('heroicon-o-map')
                ->color('gray')
                ->visible(fn () => PisoResource::canViewAny())
                ->url(fn () => PisoResource::getUrl()),
            Action::make('lista')
                ->label('Lista de pantallas')
                ->icon('heroicon-o-list-bullet')
                ->color('gray')
                ->url(fn () => PantallaResource::getUrl()),
        ];
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $pantallas = Pantalla::query()->get();
        $ubicadas = $pantallas->filter->estaUbicada();
        $porPiso = $ubicadas->groupBy('piso_id');

        $piso = $this->pisoId ? Piso::with('edificio')->find($this->pisoId) : null;
        $llegadas = $this->ver === 'llegadas';

        $datos = [
            'edificios' => Edificio::with('pisos')->orderBy('nombre')->get()
                ->filter(fn (Edificio $e) => $e->pisos->isNotEmpty()),
            'piso' => $piso,
            'cuantas' => $porPiso->map->count(),
            'alertas' => $porPiso->map(fn ($ps) => $ps->filter(fn (Pantalla $p) => in_array($p->estadoEnElMapa(), ['bateria', 'sin_senal'], true))->count()),
            'puntos' => $piso ? ($porPiso[$piso->id] ?? collect())->map(fn (Pantalla $p) => PantallaResource::puntoEnElMapa($p))->values()->all() : [],
            'sinUbicar' => $pantallas->reject->estaUbicada()->sortBy('salon')->values(),
            'leyenda' => null,
            'asignaciones' => collect(),
            'sinRedes' => false,
        ];

        if (! $llegadas) {
            return $datos;
        }

        // La asignación activa de cada pantalla: la que está en curso, o si no la que empieza pronto.
        $activas = $this->asignaciones('ahora')->groupBy('actividad.pantalla_id')->map->first();
        $malos = ['tarde', 'fuera', 'no_llego'];

        $datos['leyenda'] = collect(ControlDeLlegada::ESTADOS)->except('por_empezar')->all() + ['sin_control' => ['Sin asignación activa', '#E4E2DC']];
        $datos['asignaciones'] = $this->asignaciones($this->cuando);
        $datos['sinRedes'] = ControlDeLlegada::redes() === [];
        $datos['alertas'] = $porPiso->map(fn ($ps) => $ps->filter(fn (Pantalla $p) => in_array($activas[$p->id]['estado']['clave'] ?? null, $malos, true)
            || ($activas[$p->id]['estado']['fuera_de_red'] ?? false))->count());
        $datos['puntos'] = $piso ? ($porPiso[$piso->id] ?? collect())->map(function (Pantalla $p) use ($activas, $malos) {
            $fila = $activas[$p->id] ?? null;
            $estado = $fila['estado'] ?? null;

            return [
                'x' => (float) $p->punto_x,
                'y' => (float) $p->punto_y,
                'etiqueta' => (string) $p->salon,
                'estado' => $estado['clave'] ?? 'sin_control',
                'color' => $estado['color'] ?? '#E4E2DC',
                'alerta' => in_array($estado['clave'] ?? null, $malos, true) || ($estado['fuera_de_red'] ?? false),
                'detalle' => $fila
                    ? implode("\n", array_filter([
                        $fila['actividad']->titulo . ' · ' . $fila['actividad']->horario(),
                        'A cargo: ' . ($fila['actividad']->persona?->name ?? '—'),
                        $estado['texto'] . ($estado['llegada_at'] ? ' · marcó ' . $estado['llegada_at']->timezone(config('fabos.lab.timezone'))->format('H:i') : ''),
                        $estado['fuera_de_red'] ? 'Marcó desde otra red, no la de la U' : null,
                    ]))
                    : 'Sin asignación activa',
                'url' => PantallaResource::canEdit($p) ? PantallaResource::getUrl('edit', ['record' => $p]) : null,
            ];
        })->values()->all() : [];

        return $datos;
    }

    /**
     * Las actividades con persona a cargo, con cómo va su llegada: las de
     * ahora (en curso o por empezar) o todas las de hoy.
     *
     * @return Collection<int, array{actividad: ActividadDePantalla, estado: array}>
     */
    private function asignaciones(string $cuando): Collection
    {
        $ahora = now();
        $tz = config('fabos.lab.timezone');

        $consulta = ActividadDePantalla::query()
            ->whereNotNull('responsable_id')
            ->with(['pantalla.piso.edificio', 'persona', 'llegadas'])
            ->orderBy('inicia_at');

        $actividades = $cuando === 'hoy'
            ? $consulta->whereBetween('inicia_at', [$ahora->copy()->timezone($tz)->startOfDay()->utc(), $ahora->copy()->timezone($tz)->endOfDay()->utc()])->get()
            : $consulta->whereBetween('inicia_at', [$ahora->copy()->utc()->subDay(), $ahora->copy()->utc()->addMinutes(self::MINUTOS_ANTES)])->get()
                ->filter(fn (ActividadDePantalla $a) => $a->terminaAt()->greaterThan($ahora))
                // En curso primero: es la que manda en el salón.
                ->sortBy(fn (ActividadDePantalla $a) => [$a->inicia_at->greaterThan($ahora) ? 1 : 0, $a->inicia_at->getTimestamp()]);

        return $actividades
            ->filter(fn (ActividadDePantalla $a) => $a->pantalla !== null)
            ->map(fn (ActividadDePantalla $a) => ['actividad' => $a, 'estado' => ControlDeLlegada::estado($a, $ahora)])
            ->values();
    }
}
