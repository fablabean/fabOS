<?php

namespace App\Models\Iot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Un panel de LEDs del laboratorio (docs/PANEL-LED.md).
 *
 * Vive en la red local: fabOS no puede hablarle. Un programa en su Raspberry
 * pregunta aquí qué debe mostrarse y lo aplica; fabOS solo decide qué toca
 * ahora y se entera de si quedó puesto.
 */
class PanelLed extends Model
{
    protected $table = 'paneles_led';

    protected $fillable = ['nombre', 'activo'];

    protected $hidden = ['clave_hash'];

    /** Sin noticias del puente en tanto tiempo, el panel se da por sin señal. */
    public const SIN_SENAL_MIN = 5;

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'visto_at' => 'datetime'];
    }

    public function elementos(): HasMany
    {
        return $this->hasMany(ElementoDePanelLed::class)->orderBy('orden')->orderBy('id');
    }

    /** La clave nueva, que se ve una sola vez; la anterior deja de servir. */
    public function generarClave(): string
    {
        $clave = 'led_' . Str::random(44);
        $this->forceFill(['clave_hash' => hash('sha256', $clave)])->save();

        return $clave;
    }

    public static function porClave(?string $clave): ?self
    {
        return filled($clave) ? static::where('clave_hash', hash('sha256', $clave))->first() : null;
    }

    /**
     * Lo que debe mostrar el panel en ese momento, ya decidido: el puente no
     * sabe de horarios.
     *
     * @return list<array<string,mixed>>
     */
    public function lista(?Carbon $ahora = null): array
    {
        $ahora ??= now();

        return $this->elementos->filter(fn (ElementoDePanelLed $e) => $e->estaActivo($ahora))
            ->map(fn (ElementoDePanelLed $e) => $e->paraElPanel())
            ->values()
            ->all();
    }

    /** La huella de la lista: si no cambia, el panel no hay que tocarlo. */
    public static function huellaDe(array $lista): string
    {
        return md5(json_encode($lista, JSON_UNESCAPED_UNICODE));
    }

    public function sinSenal(): bool
    {
        return $this->visto_at === null || $this->visto_at->lt(now()->subMinutes(self::SIN_SENAL_MIN));
    }

    public function alDia(?Carbon $ahora = null): bool
    {
        return ! $this->sinSenal() && $this->huella_aplicada === static::huellaDe($this->lista($ahora));
    }
}
