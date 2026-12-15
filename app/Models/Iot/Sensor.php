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

    protected $fillable = ['nombre', 'ubicacion', 'notas', 'activo', 'en_portada'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'en_portada' => 'boolean',
            'ultimos_valores' => 'array',
            'ultima_lectura_at' => 'datetime',
            'snr' => 'float',
        ];
    }

    /** Más viejo que esto, la portada no muestra el dato: mejor nada que una temperatura de ayer. */
    public const HORAS_EN_PORTADA = 2;

    /**
     * La temperatura de la portada: la del sensor marcado «en la portada», si
     * está encendido y su dato es reciente. `null` si no hay qué mostrar.
     *
     * @return ?array{temperatura:float,humedad:?float,cuando:Carbon,lugar:?string}
     */
    public static function paraLaPortada(): ?array
    {
        $s = static::query()
            ->where('activo', true)->where('en_portada', true)
            ->where('ultima_lectura_at', '>=', now()->subHours(self::HORAS_EN_PORTADA))
            ->latest('ultima_lectura_at')
            ->get()
            ->first(fn (self $s) => is_numeric($s->ultimos_valores['temperature'] ?? null));

        if (! $s) {
            return null;
        }

        $humedad = $s->ultimos_valores['humidity'] ?? null;

        return [
            'temperatura' => (float) $s->ultimos_valores['temperature'],
            'humedad' => is_numeric($humedad) ? (float) $humedad : null,
            'cuando' => $s->ultima_lectura_at,
            'lugar' => $s->ubicacion,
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
