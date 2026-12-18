<?php

namespace App\Services\Iot;

use App\Models\Iot\ActividadDePantalla;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * El control de llegada de quien está a cargo de una actividad en un salón.
 *
 * Solo aplica si la actividad tiene una persona asignada, con su cuenta. Esa
 * persona marca su llegada desde el QR del salón y solo se le acepta desde la
 * red de la universidad: así no sirve que un estudiante le mande la foto del
 * QR mientras viene en camino. Según cuántos minutos después de empezar
 * marcó, su llegada queda a tiempo, con unos minutos, tarde o fuera de la
 * ventana; y si pasa la ventana sin marcar, no llegó. Desde otra red puede
 * marcar si lo confirma, y entonces queda anotado.
 */
class ControlDeLlegada
{
    /** Las redes de la universidad (IP o CIDR, v4 o v6), una por elemento. */
    public const REDES = 'salones.redes_del_campus';

    /** Los minutos de a tiempo, medio y tarde. */
    public const UMBRALES = 'salones.umbrales_de_llegada';

    public const UMBRALES_POR_DEFECTO = [5, 10, 15];

    /** Cada estado: cómo se dice y de qué color va en el mapa. */
    public const ESTADOS = [
        'a_tiempo' => ['A tiempo', '#22A05A'],
        'medio' => ['Unos minutos tarde', '#F2A516'],
        'tarde' => ['Tarde', '#E8772E'],
        'fuera' => ['Fuera de la ventana', '#E0483E'],
        'no_llego' => ['No ha llegado', '#E0483E'],
        'esperando' => ['Esperando', '#7C8FB0'],
        'por_empezar' => ['Por empezar', '#A7A9AE'],
    ];

    /** @return list<string> */
    public static function redes(): array
    {
        return array_values(array_filter((array) Setting::get(self::REDES, []), 'is_string'));
    }

    /** @return array{0:int,1:int,2:int} */
    public static function umbrales(): array
    {
        $u = array_map('intval', array_values((array) Setting::get(self::UMBRALES, self::UMBRALES_POR_DEFECTO)));

        return count($u) === 3 && $u[0] >= 0 && $u[0] <= $u[1] && $u[1] <= $u[2] ? $u : self::UMBRALES_POR_DEFECTO;
    }

    /**
     * La IP de quien pide. El sitio entra por el túnel de Cloudflare, que pone
     * la IP real en CF-Connecting-IP y no la deja falsear; X-Forwarded-For sí
     * la puede escribir el propio navegador.
     */
    public static function ipDe(Request $request): string
    {
        $cf = trim((string) $request->header('CF-Connecting-IP'));

        return filter_var($cf, FILTER_VALIDATE_IP) ? $cf : (string) $request->ip();
    }

    /** Sin redes definidas no se puede controlar: se acepta y el mapa lo avisa. */
    public static function desdeElCampus(string $ip): bool
    {
        $redes = self::redes();

        return $redes === [] || IpUtils::checkIp($ip, $redes);
    }

    /**
     * Normaliza lo que se escribe en el panel: una red por línea, comas o
     * espacios. Devuelve las válidas y las que no se entendieron.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function leerRedes(string $texto): array
    {
        $validas = [];
        $malas = [];

        foreach (preg_split('/[\s,;]+/', $texto) ?: [] as $red) {
            $red = trim($red);

            if ($red === '') {
                continue;
            }

            [$ip, $mascara] = array_pad(explode('/', $red, 2), 2, null);
            $v6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            $ok = filter_var($ip, FILTER_VALIDATE_IP) !== false
                && ($mascara === null || (ctype_digit($mascara) && (int) $mascara <= ($v6 ? 128 : 32)));

            $ok ? $validas[] = $red : $malas[] = $red;
        }

        return [array_values(array_unique($validas)), $malas];
    }

    /** La red de quien está conectado, para agregarla: la IP exacta en v4, su /64 en v6. */
    public static function redDe(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = inet_pton($ip);

            return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        return $ip;
    }

    /**
     * Cómo va la llegada de la persona a cargo, o null si la actividad no
     * tiene a nadie asignado (y entonces no hay control).
     *
     * @return array{clave:string, texto:string, color:string, minutos:?int, llegada_at:?Carbon, fuera_de_red:bool}|null
     */
    public static function estado(ActividadDePantalla $a, ?Carbon $ahora = null): ?array
    {
        if (! $a->responsable_id) {
            return null;
        }

        $ahora ??= now();
        [$bien, $medio, $tarde] = self::umbrales();

        $llegada = $a->relationLoaded('llegadas')
            ? $a->llegadas->where('user_id', $a->responsable_id)->sortBy('created_at')->first()
            : $a->llegadas()->where('user_id', $a->responsable_id)->oldest()->first();

        if ($llegada) {
            $min = max(0, (int) floor(($llegada->created_at->getTimestamp() - $a->inicia_at->getTimestamp()) / 60));
            $clave = match (true) {
                $min <= $bien => 'a_tiempo',
                $min <= $medio => 'medio',
                $min <= $tarde => 'tarde',
                default => 'fuera',
            };

            return self::armar($clave, $min, $llegada->created_at, (bool) $llegada->fuera_de_red);
        }

        $pasaron = (int) floor(($ahora->getTimestamp() - $a->inicia_at->getTimestamp()) / 60);

        return self::armar(match (true) {
            $pasaron < 0 => 'por_empezar',
            $pasaron <= $tarde => 'esperando',
            default => 'no_llego',
        }, null, null);
    }

    private static function armar(string $clave, ?int $minutos, ?Carbon $llegadaAt, bool $fueraDeRed = false): array
    {
        [$texto, $color] = self::ESTADOS[$clave];

        if ($minutos !== null && $clave !== 'a_tiempo') {
            $texto .= ' (+' . $minutos . ' min)';
        }

        return ['clave' => $clave, 'texto' => $texto, 'color' => $color, 'minutos' => $minutos, 'llegada_at' => $llegadaAt, 'fuera_de_red' => $fueraDeRed];
    }
}
