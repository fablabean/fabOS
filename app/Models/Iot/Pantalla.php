<?php

namespace App\Models\Iot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Una pantalla e-paper de un salón (ESP32, tinta electrónica de 400×300).
 *
 * Duerme casi todo el tiempo: despierta cuando alguien pulsa su botón o a la
 * hora que el servidor le dijo (el próximo cambio de actividad), pregunta, se
 * redibuja si algo cambió y vuelve a dormir. Cada vez que pregunta cuenta su
 * batería: así se sabe cuál hay que cargar.
 */
class Pantalla extends Model
{
    protected $table = 'pantallas';

    /** Por debajo de esto, hay que cargarla. */
    public const BATERIA_BAJA = 20;

    /** Lo más que se le pide dormir de un tirón: así igual da señales de vida. */
    public const MAX_SUENO = 6 * 3600;

    /** El primer firmware que sabe actualizarse solo por wifi. */
    public const FIRMWARE_CON_OTA = '2.1.0';

    /** Veces que se le ofrece una versión antes de darla por fallida. */
    public const MAX_INTENTOS_FIRMWARE = 3;

    protected $attributes = ['activa' => true, 'firmware_intentos' => 0];

    protected $fillable = ['nombre', 'salon', 'ubicacion', 'correos_novedades', 'activa'];

    protected $hidden = ['clave_hash'];

    protected function casts(): array
    {
        return ['activa' => 'boolean', 'cargando' => 'boolean', 'visto_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Pantalla $p) {
            // Sin letras que se confunden: lo puede escribir alguien sin cámara.
            do {
                $p->codigo = collect(range(1, 8))
                    ->map(fn () => 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)])
                    ->implode('');
            } while (static::where('codigo', $p->codigo)->exists());
        });
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(ActividadDePantalla::class)->orderBy('inicia_at');
    }

    public function novedades(): HasMany
    {
        return $this->hasMany(NovedadDePantalla::class)->latest('id');
    }

    /** La clave nueva, que se ve una sola vez; la anterior deja de servir. */
    public function generarClave(): string
    {
        $clave = 'pan_' . Str::random(44);
        $this->forceFill(['clave_hash' => hash('sha256', $clave)])->save();

        return $clave;
    }

    public static function porClave(?string $clave): ?self
    {
        return filled($clave) ? static::where('clave_hash', hash('sha256', $clave))->first() : null;
    }

    /** La dirección del QR: la página pública del salón. */
    public function urlPublica(): string
    {
        return route('salon.show', $this->codigo);
    }

    /** La actividad en curso en ese momento, si la hay. */
    public function actividadEn(Carbon $momento): ?ActividadDePantalla
    {
        // En UTC antes de comparar: la base guarda los instantes en UTC.
        $momento = $momento->copy()->utc();

        return $this->actividades()
            ->where('inicia_at', '<=', $momento)
            ->get()
            ->first(fn (ActividadDePantalla $a) => $a->terminaAt()->gt($momento));
    }

    /** La siguiente que empieza después de ese momento. */
    public function siguienteDespuesDe(Carbon $momento): ?ActividadDePantalla
    {
        return $this->actividades()->where('inicia_at', '>', $momento->copy()->utc())->first();
    }

    public function bateriaBaja(): bool
    {
        return $this->bateria_pct !== null && $this->bateria_pct < self::BATERIA_BAJA && ! $this->cargando;
    }

    /**
     * Si no se ha sabido de ella cuando debía: despertó y no preguntó. Se da
     * un margen de media hora sobre la hora a la que se le pidió despertar.
     */
    public function sinSenal(): bool
    {
        if (! $this->visto_at) {
            return true;
        }

        $esperada = $this->visto_at->copy()->addSeconds(($this->despertar_en ?? self::MAX_SUENO) + 1800);

        return $esperada->isPast();
    }

    /**
     * El firmware compilado y publicado (lo escribe compilar.sh).
     *
     * @return ?array<string,mixed>
     */
    public static function firmwarePublicado(): ?array
    {
        $ruta = config('fabos.pantallas.manifiesto') ?: public_path('firmware/pantalla/manifiesto.json');

        return is_file($ruta) ? json_decode(file_get_contents($ruta), true) : null;
    }

    /** Si hay una versión distinta y la suya ya sabe actualizarse sola. */
    public function puedeRecibirFirmware(): bool
    {
        $publicado = static::firmwarePublicado()['version'] ?? null;

        return $publicado !== null
            && $this->firmware !== null
            && $this->firmware !== $publicado
            && version_compare($this->firmware, self::FIRMWARE_CON_OTA, '>=');
    }

    public function pedirFirmware(): void
    {
        $this->forceFill([
            'firmware_objetivo' => static::firmwarePublicado()['version'] ?? null,
            'firmware_intentos' => 0,
        ])->save();
    }

    public function actualizacionFallo(): bool
    {
        return $this->firmware_objetivo !== null && $this->firmware_intentos >= self::MAX_INTENTOS_FIRMWARE;
    }

    /**
     * Lo que se le manda en `/estado` para que se actualice, contando el
     * intento. Vacío si no toca: no se pidió, ya la tiene, falló demasiadas
     * veces (una versión mala no puede dejarla en bucle) o le falta batería.
     *
     * @return array<string,mixed>
     */
    public function ofrecerFirmware(): array
    {
        if ($this->firmware_objetivo === null) {
            return [];
        }

        if ($this->firmware === $this->firmware_objetivo) {
            $this->forceFill(['firmware_objetivo' => null, 'firmware_intentos' => 0])->saveQuietly();

            return [];
        }

        $publicado = static::firmwarePublicado();

        if (($publicado['version'] ?? null) !== $this->firmware_objetivo
            || ! $this->puedeRecibirFirmware() || $this->actualizacionFallo() || $this->bateriaBaja()) {
            return [];
        }

        $this->forceFill(['firmware_intentos' => $this->firmware_intentos + 1])->saveQuietly();

        return [
            'ota_version' => $publicado['version'],
            'ota_md5' => $publicado['md5'],
            'ota_bytes' => $publicado['bytes'],
        ];
    }

    /** @return list<string> */
    public function correosDeNovedades(): array
    {
        $propios = collect(preg_split('/[\s,;]+/', (string) $this->correos_novedades))
            ->filter(fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();

        if ($propios !== []) {
            return $propios;
        }

        $general = config('fabos.pantallas.correo_novedades');

        return filled($general) ? [$general] : [];
    }
}
