<?php

namespace App\Services\Impresora;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Si la impresora está prendida en fabOS y en qué IP está.
 *
 * Se cambia desde el panel (Registro de la impresora → Configurar), sin tocar
 * el servidor: la impresora va por Wi-Fi y su IP puede cambiar si el router
 * no se la reserva. Lo que no se ha guardado en el panel sale del .env
 * (IMPRESORA_ACTIVA, IMPRESORA_IP), como antes.
 */
class ConfiguracionDeLaImpresora
{
    public const ACTIVA = 'impresora.activa';

    public const IP = 'impresora.ip';

    public static function activa(): bool
    {
        return (bool) Setting::get(self::ACTIVA, config('fabos.impresora.activa'));
    }

    public static function ip(): ?string
    {
        $ip = Setting::get(self::IP, config('fabos.impresora.ip'));

        return filled($ip) ? trim((string) $ip) : null;
    }

    public static function guardar(bool $activa, ?string $ip): void
    {
        Setting::put(self::ACTIVA, $activa, 'impresora');
        Setting::put(self::IP, filled($ip) ? trim($ip) : null, 'impresora');
        // El estado guardado era de la IP anterior.
        Cache::forget(Multifuncional::CACHE_ESTADO);
    }

    /**
     * Una IP que se puede guardar: IPv4 de una red privada (la del
     * laboratorio). Así el servidor nunca termina hablándole a una dirección
     * de internet por un error de tecleo.
     */
    public static function ipValida(?string $ip): bool
    {
        $ip = trim((string) $ip);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) === false;
    }
}
