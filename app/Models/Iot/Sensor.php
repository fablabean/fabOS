<?php

namespace App\Models\Iot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un nodo LoRaWAN que manda sus datos por The Things Network (TTN), como el
 * Milesight AM107 (temperatura, humedad, CO₂, TVOC, presión, luz, movimiento).
 *
 * No se da de alta a mano: aparece solo con su primer dato, identificado por
 * su DevEUI. Aquí se le pone nombre y lugar, y se ven sus lecturas.
 */
class Sensor extends Model
{
    protected $table = 'iot_sensores';

    /** Sin datos en este rato (o en tres intervalos suyos, si es más), se da por callado. */
    public const MINUTOS_SIN_SENAL = 30;

    protected $attributes = ['activo' => true];

    protected $fillable = ['nombre', 'ubicacion', 'notas', 'activo'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'ultimos_valores' => 'array',
            'ultima_lectura_at' => 'datetime',
            'snr' => 'float',
        ];
    }

    public function lecturas(): HasMany
    {
        return $this->hasMany(LecturaDeSensor::class);
    }

    /**
     * Cada cuánto suele reportar, en segundos (la mediana de los últimos
     * intervalos). El AM107 viene de fábrica cada 10 minutos.
     */
    public function intervaloTipico(): ?int
    {
        $horas = $this->lecturas()->latest('recibida_at')->limit(11)->pluck('recibida_at');

        if ($horas->count() < 2) {
            return null;
        }

        $saltos = $horas->sliding(2)
            ->map(fn ($par) => abs(Carbon::parse($par->first())->diffInSeconds(Carbon::parse($par->last()))))
            ->filter()
            ->sort()
            ->values();

        return $saltos->isEmpty() ? null : (int) $saltos[intdiv($saltos->count(), 2)];
    }

    public function sinSenal(): bool
    {
        if (! $this->ultima_lectura_at) {
            return true;
        }

        $limite = max(self::MINUTOS_SIN_SENAL * 60, 3 * ($this->intervaloTipico() ?? 0));

        return $this->ultima_lectura_at->lt(now()->subSeconds($limite));
    }
}
