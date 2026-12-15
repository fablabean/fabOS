<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * La geometría de una gráfica de línea en SVG: una sola serie en el tiempo,
 * con su eje de valores, sus horas y los puntos para el tooltip.
 *
 * Se calcula aquí y no en JavaScript para que la vista se vuelva a dibujar
 * entera con cada refresco de Livewire, sin librerías de gráficas.
 */
class GraficaDeLinea
{
    public const ANCHO = 480;

    public const ALTO = 170;

    public const IZQUIERDA = 44;

    private const DERECHA = 12;

    private const ARRIBA = 10;

    private const ABAJO = 24;

    /**
     * @param  list<array{0:Carbon,1:float|int}>  $puntos  en orden de tiempo
     * @param  callable(float|int):string  $formato  cómo se escribe un valor
     * @param  int  $corte  segundos sin datos a partir de los cuales la línea se corta
     * @return array{
     *     trazo:string,
     *     marcas:list<array{y:float,etiqueta:string}>,
     *     horas:list<array{x:float,etiqueta:string}>,
     *     puntos:list<array{x:float,y:float,valor:string,hora:string,solo:bool}>,
     *     minimo:string,
     *     maximo:string,
     *     ancho:int,
     *     alto:int,
     *     base:float
     * }
     */
    public static function calcular(array $puntos, Carbon $desde, Carbon $hasta, callable $formato, int $corte, string $zona): array
    {
        $valores = array_map(fn ($p) => (float) $p[1], $puntos);
        [$bajo, $alto, $paso] = self::escala(min($valores), max($valores));

        $t0 = $desde->getTimestamp();
        $t1 = max($t0 + 1, $hasta->getTimestamp());
        $anchoUtil = self::ANCHO - self::IZQUIERDA - self::DERECHA;
        $altoUtil = self::ALTO - self::ARRIBA - self::ABAJO;

        $x = fn (Carbon $t) => round(self::IZQUIERDA + ($t->getTimestamp() - $t0) / ($t1 - $t0) * $anchoUtil, 1);
        $y = fn (float $v) => round(self::ARRIBA + ($alto - $v) / ($alto - $bajo) * $altoUtil, 1);

        $trazo = '';
        $anterior = null;
        $salida = [];
        $conDia = $t1 - $t0 > 36 * 3600;

        foreach ($puntos as $n => [$t, $v]) {
            // Un hueco largo es que no hubo datos: no se inventa una línea recta encima.
            $empieza = $anterior === null || $t->getTimestamp() - $anterior > $corte;
            $trazo .= ($empieza ? 'M' : 'L') . $x($t) . ' ' . $y((float) $v) . ' ';
            $anterior = $t->getTimestamp();

            if (! $empieza) {
                $salida[$n - 1]['solo'] = false;
            }

            $salida[] = [
                'x' => $x($t),
                'y' => $y((float) $v),
                'valor' => $formato($v),
                'hora' => $t->copy()->timezone($zona)->locale('es')->isoFormat($conDia ? 'D MMM, HH:mm' : 'HH:mm'),
                // Sin vecinos no hay línea que lo muestre: va como un punto.
                'solo' => $empieza,
            ];
        }

        // El eje lleva solo el número (la unidad va en el título), con los decimales que pida el paso.
        for ($decimales = 0; $decimales < 4 && abs(round($paso, $decimales) - $paso) > 1e-9; $decimales++);
        $marcas = [];
        for ($v = $bajo; $v <= $alto + $paso / 2; $v += $paso) {
            $marcas[] = ['y' => $y($v), 'etiqueta' => number_format($v, $decimales, ',', '.')];
        }

        $horas = [];
        foreach ([0, 1 / 3, 2 / 3, 1] as $f) {
            $t = Carbon::createFromTimestamp((int) round($t0 + $f * ($t1 - $t0)));
            $horas[] = [
                'x' => $x($t),
                'etiqueta' => $t->timezone($zona)->locale('es')->isoFormat($conDia ? 'D MMM' : 'HH:mm'),
            ];
        }

        return [
            'trazo' => trim($trazo),
            'marcas' => $marcas,
            'horas' => $horas,
            'puntos' => $salida,
            'minimo' => $formato(min($valores)),
            'maximo' => $formato(max($valores)),
            'ancho' => self::ANCHO,
            'alto' => self::ALTO,
            'base' => (float) (self::ALTO - self::ABAJO),
        ];
    }

    /**
     * Un eje con números redondos que contiene los datos, en unas 4 divisiones.
     *
     * @return array{0:float,1:float,2:float} mínimo, máximo y paso
     */
    public static function escala(float $min, float $max): array
    {
        if ($max - $min < 1e-9) {
            $holgura = max(abs($max) * 0.05, 1);
            [$min, $max] = [$min - $holgura, $max + $holgura];
        }

        $bruto = ($max - $min) / 4;
        $potencia = 10 ** floor(log10($bruto));
        $paso = $potencia * collect([1, 2, 2.5, 5, 10])->first(fn ($f) => $f * $potencia >= $bruto);

        return [floor($min / $paso) * $paso, ceil($max / $paso) * $paso, $paso];
    }
}
