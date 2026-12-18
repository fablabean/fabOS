<?php

namespace App\Filament\Resources\Sensores\Pages;

use App\Filament\Resources\Sensores\SensorResource;
use App\Models\Iot\Sensor;
use App\Services\Iot\Magnitudes;
use App\Support\GraficaDeLinea;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/**
 * Un sensor en vivo: lo último de cada medida y cómo ha ido, refrescado cada
 * 10 segundos (el dato nuevo aparece sin recargar la página).
 */
class VerSensor extends Page
{
    use InteractsWithRecord;

    /** Ventanas de tiempo que se pueden elegir, en horas. */
    public const RANGOS = ['6h' => 6, '24h' => 24, '7d' => 168];

    protected static string $resource = SensorResource::class;

    protected string $view = 'filament.sensores.ver';

    public string $rango = '24h';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(SensorResource::canView($this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->nombre;
    }

    public function getSubheading(): ?string
    {
        return $this->record->ubicacion;
    }

    protected function getHeaderActions(): array
    {
        return [EditAction::make()->url(fn () => SensorResource::getUrl('edit', ['record' => $this->record]))];
    }

    public function elegirRango(string $rango): void
    {
        $this->rango = array_key_exists($rango, self::RANGOS) ? $rango : '24h';
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        /** @var Sensor $sensor */
        $sensor = $this->record->refresh();
        $zona = config('fabos.lab.timezone');
        $hasta = now();
        $desde = $hasta->copy()->subHours(self::RANGOS[$this->rango] ?? 24);
        $intervalo = $sensor->intervaloTipico();

        $lecturas = $sensor->lecturas()
            ->where('recibida_at', '>=', $desde)
            ->orderBy('recibida_at')
            ->get(['recibida_at', 'valores']);

        $series = [];
        foreach ($lecturas as $l) {
            foreach (Magnitudes::ordenar($l->valores ?? []) as $clave => $valor) {
                if (Magnitudes::de($clave)['grafica']) {
                    $series[$clave][] = [$l->recibida_at, $valor];
                }
            }
        }

        // Las conocidas en su orden.
        $series = array_intersect_key(array_merge(array_fill_keys(array_keys(Magnitudes::CONOCIDAS), null), $series), $series);
        $corte = max(30 * 60, 3 * ($intervalo ?? 0));

        $graficas = collect($series)->map(fn (array $puntos, string $clave) => [
            'clave' => $clave,
            'nombre' => Magnitudes::de($clave)['nombre'],
            'unidad' => Magnitudes::de($clave)['unidad'],
            'g' => GraficaDeLinea::calcular($puntos, $desde, $hasta, fn ($v) => Magnitudes::formatear($clave, $v), $corte, $zona),
        ])->values();

        return [
            'sensor' => $sensor,
            'zona' => $zona,
            'sinSenal' => $sensor->sinSenal(),
            'intervalo' => $intervalo,
            'ultimos' => collect(Magnitudes::ordenar($sensor->ultimos_valores ?? []))
                ->map(fn ($v, $k) => ['nombre' => Magnitudes::de($k)['nombre'], 'valor' => Magnitudes::formatear($k, $v)]),
            'graficas' => $graficas,
            'recientes' => $sensor->lecturas()->latest('recibida_at')->limit(12)->get(),
            'rangos' => array_keys(self::RANGOS),
            'actualizado' => Carbon::now($zona)->format('H:i:s'),
        ];
    }
}
