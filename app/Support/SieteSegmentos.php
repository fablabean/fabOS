<?php

namespace App\Support;

/**
 * Números como en un display de siete segmentos, en SVG, para el «termómetro»
 * de la portada.
 *
 * Se dibujan los siete segmentos de cada dígito siempre: los que no están
 * encendidos quedan tenues, como el «8» fantasma de una pantalla LCD de verdad.
 * Es SVG plano, sin fuentes que descargar.
 */
class SieteSegmentos
{
    private const ANCHO = 26;

    private const ALTO = 46;

    private const GROSOR = 5;

    private const SEPARACION = 8;

    /** Qué segmentos se encienden para cada carácter. */
    private const MAPA = [
        '0' => 'abcdef', '1' => 'bc', '2' => 'abdeg', '3' => 'abcdg', '4' => 'bcfg',
        '5' => 'acdfg', '6' => 'acdefg', '7' => 'abc', '8' => 'abcdefg', '9' => 'abcdfg',
        '-' => 'g', ' ' => '',
    ];

    /**
     * La temperatura con un decimal, en tres dígitos y su punto: « 23.4»,
     * «-05.0» no: «-5.0». Fuera de -9,9 a 99,9 se ven guiones.
     *
     * @return array{svg:string,ancho:int,alto:int}
     */
    public static function temperatura(float $grados): array
    {
        $grados = round($grados, 1);

        if ($grados <= -10 || $grados >= 100) {
            $texto = '---';
            $punto = null;
        } else {
            $entero = (int) floor(abs($grados));
            $decimal = (int) round((abs($grados) - $entero) * 10) % 10;
            $decenas = $grados < 0 ? '-' : ($entero >= 10 ? (string) intdiv($entero, 10) : ' ');
            $texto = $decenas . ($entero % 10) . $decimal;
            $punto = 1; // después del segundo dígito
        }

        return self::svg($texto, $punto);
    }

    /** @return array{svg:string,ancho:int,alto:int} */
    public static function svg(string $texto, ?int $puntoDespuesDe = null): array
    {
        $partes = [];
        $x = 4;

        foreach (str_split($texto) as $i => $c) {
            $encendidos = self::MAPA[$c] ?? '';
            foreach (self::segmentos($x) as $nombre => $puntos) {
                $clase = str_contains($encendidos, $nombre) ? 'on' : 'off';
                $partes[] = '<polygon class="' . $clase . '" points="' . $puntos . '"/>';
            }
            $x += self::ANCHO;

            if ($puntoDespuesDe === $i) {
                $partes[] = '<rect class="on" x="' . ($x + 1) . '" y="' . (self::ALTO - self::GROSOR) . '" width="' . self::GROSOR . '" height="' . self::GROSOR . '"/>';
                $x += self::GROSOR + 3;
            }
            $x += self::SEPARACION;
        }

        $ancho = $x - self::SEPARACION + 8;
        $alto = self::ALTO + 4;

        return [
            // Inclinados como en los displays de verdad.
            'svg' => '<g transform="skewX(-7) translate(5 2)">' . implode('', $partes) . '</g>',
            'ancho' => $ancho,
            'alto' => $alto,
        ];
    }

    /** Los siete polígonos de un dígito que empieza en $x. */
    private static function segmentos(int $x): array
    {
        $w = self::ANCHO;
        $h = self::ALTO;
        $m = self::GROSOR / 2;

        return [
            'a' => self::horizontal($x + $m, $x + $w - $m, $m),
            'b' => self::vertical($x + $w - $m, $m, $h / 2),
            'c' => self::vertical($x + $w - $m, $h / 2, $h - $m),
            'd' => self::horizontal($x + $m, $x + $w - $m, $h - $m),
            'e' => self::vertical($x + $m, $h / 2, $h - $m),
            'f' => self::vertical($x + $m, $m, $h / 2),
            'g' => self::horizontal($x + $m, $x + $w - $m, $h / 2),
        ];
    }

    private static function horizontal(float $x1, float $x2, float $y): string
    {
        $t = self::GROSOR / 2;
        $x1 += 1;
        $x2 -= 1;

        return self::puntos([[$x1, $y], [$x1 + $t, $y - $t], [$x2 - $t, $y - $t], [$x2, $y], [$x2 - $t, $y + $t], [$x1 + $t, $y + $t]]);
    }

    private static function vertical(float $x, float $y1, float $y2): string
    {
        $t = self::GROSOR / 2;
        $y1 += 1;
        $y2 -= 1;

        return self::puntos([[$x, $y1], [$x + $t, $y1 + $t], [$x + $t, $y2 - $t], [$x, $y2], [$x - $t, $y2 - $t], [$x - $t, $y1 + $t]]);
    }

    private static function puntos(array $pares): string
    {
        return implode(' ', array_map(fn ($p) => round($p[0], 1) . ',' . round($p[1], 1), $pares));
    }

    /**
     * Un termómetro en pixel art, de 8 × 16, con el mercurio a la altura de la
     * temperatura (de 10 a 32 °C llena el tubo).
     *
     * @return string los <rect> del dibujo, cada píxel de 1 × 1
     */
    public static function termometro(float $grados): string
    {
        $dibujo = [
            '...##...',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '..#..#..',
            '.#....#.',
            '#......#',
            '#......#',
            '.#....#.',
            '..####..',
        ];

        // Filas del tubo que se llenan: de la 10 (abajo) a la 1 (arriba).
        $nivel = (int) round(max(0, min(1, ($grados - 10) / 22)) * 10);

        $rects = [];
        foreach ($dibujo as $y => $fila) {
            foreach (str_split($fila) as $x => $c) {
                if ($c === '#') {
                    $rects[] = '<rect class="borde" x="' . $x . '" y="' . $y . '" width="1" height="1"/>';
                    continue;
                }
                $enElBulbo = $y >= 11 && $y <= 14 && $x >= 1 && $x <= 6 && ! ($y === 11 && ($x === 1 || $x === 6)) && ! ($y === 14 && ($x === 1 || $x === 6));
                $enElTubo = $y >= 1 && $y <= 10 && ($x === 3 || $x === 4) && $y > 10 - $nivel;
                if ($enElBulbo || $enElTubo) {
                    $rects[] = '<rect class="mercurio" x="' . $x . '" y="' . $y . '" width="1" height="1"/>';
                }
            }
        }

        return implode('', $rects);
    }
}
