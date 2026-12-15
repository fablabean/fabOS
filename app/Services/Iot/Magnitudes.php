<?php

namespace App\Services\Iot;

/**
 * Cómo se llama y en qué unidad va cada medida que manda un sensor.
 *
 * Las claves son las del decodificador de Milesight (el mismo que usa TTN para
 * el AM107). Lo que llegue con otra clave se muestra igual, con su nombre tal
 * cual y sin gráfica: así un sensor nuevo se ve desde el primer dato.
 */
class Magnitudes
{
    /** @var array<string, array{nombre:string, unidad:string, decimales:int, grafica:bool}> */
    public const CONOCIDAS = [
        'temperature' => ['nombre' => 'Temperatura', 'unidad' => '°C', 'decimales' => 1, 'grafica' => true],
        'humidity' => ['nombre' => 'Humedad', 'unidad' => '%', 'decimales' => 1, 'grafica' => true],
        'co2' => ['nombre' => 'CO₂', 'unidad' => 'ppm', 'decimales' => 0, 'grafica' => true],
        'tvoc' => ['nombre' => 'TVOC', 'unidad' => 'ppb', 'decimales' => 0, 'grafica' => true],
        'pressure' => ['nombre' => 'Presión', 'unidad' => 'hPa', 'decimales' => 1, 'grafica' => true],
        'illumination' => ['nombre' => 'Iluminación', 'unidad' => 'lux', 'decimales' => 0, 'grafica' => true],
        'activity' => ['nombre' => 'Movimiento (PIR)', 'unidad' => '', 'decimales' => 0, 'grafica' => true],
        'battery' => ['nombre' => 'Batería', 'unidad' => '%', 'decimales' => 0, 'grafica' => true],
        'infrared_and_visible' => ['nombre' => 'Luz visible + infrarroja', 'unidad' => '', 'decimales' => 0, 'grafica' => false],
        'infrared' => ['nombre' => 'Infrarrojo', 'unidad' => '', 'decimales' => 0, 'grafica' => false],
    ];

    /** @return array{nombre:string, unidad:string, decimales:int, grafica:bool} */
    public static function de(string $clave): array
    {
        return self::CONOCIDAS[$clave] ?? ['nombre' => $clave, 'unidad' => '', 'decimales' => 2, 'grafica' => false];
    }

    /**
     * Solo los números, con las conocidas primero y en su orden.
     *
     * @param  array<string,mixed>  $valores
     * @return array<string,float|int>
     */
    public static function ordenar(array $valores): array
    {
        $numeros = array_filter($valores, fn ($v) => is_int($v) || is_float($v));

        return array_intersect_key(array_merge(array_fill_keys(array_keys(self::CONOCIDAS), null), $numeros), $numeros);
    }

    /** «21,4 °C» */
    public static function formatear(string $clave, float|int $valor): string
    {
        $m = self::de($clave);

        return trim(number_format($valor, $m['decimales'], ',', '.') . ' ' . $m['unidad']);
    }
}
