<?php

namespace App\Filament\Resources\Pantallas\Pages;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Filament\Resources\Pisos\PisoResource;
use App\Models\Edificio;
use App\Models\Iot\Pantalla;
use App\Models\Piso;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Las pantallas sobre el plano de cada piso, con el color de cómo están: de un
 * vistazo se ve cuál hay que ir a cargar y dónde queda.
 */
class MapaDePantallas extends Page
{
    protected static string $resource = PantallaResource::class;

    protected string $view = 'filament.pantallas.mapa';

    protected static ?string $title = 'Mapa de pantallas';

    #[Url(as: 'piso')]
    public ?int $pisoId = null;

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

    protected function getHeaderActions(): array
    {
        return [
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

        return [
            'edificios' => Edificio::with('pisos')->orderBy('nombre')->get()
                ->filter(fn (Edificio $e) => $e->pisos->isNotEmpty()),
            'piso' => $piso,
            'cuantas' => $porPiso->map->count(),
            'alertas' => $porPiso->map(fn ($ps) => $ps->filter(fn (Pantalla $p) => in_array($p->estadoEnElMapa(), ['bateria', 'sin_senal'], true))->count()),
            'puntos' => $piso ? ($porPiso[$piso->id] ?? collect())->map(fn (Pantalla $p) => PantallaResource::puntoEnElMapa($p))->values()->all() : [],
            'sinUbicar' => $pantallas->reject->estaUbicada()->sortBy('salon')->values(),
        ];
    }
}
