<?php

namespace App\Services\Iot;

/**
 * Los bytes de un Milesight AM107 (y el resto de la serie AM100), por si la
 * aplicación de TTN no tiene el decodificador puesto.
 *
 * El formato es una fila de canales: un byte de canal, uno de tipo y el valor
 * en little-endian. Es el mismo que el decodificador oficial de Milesight.
 */
class DecodificadorMilesight
{
    /**
     * @return array<string,int|float>|null  `null` si hay algo que no se
     *                                       conoce: mejor nada que un dato inventado
     */
    public function decodificar(string $bytes): ?array
    {
        $datos = [];
        $i = 0;
        $largo = strlen($bytes);

        while ($i + 2 <= $largo) {
            $canal = ord($bytes[$i]);
            $tipo = ord($bytes[$i + 1]);
            $i += 2;

            // Primero cuánto ocupa, y solo si alcanza se lee.
            $leidos = match (true) {
                $canal === 0x01 && $tipo === 0x75, $canal === 0x04 && $tipo === 0x68 => 1,
                $canal === 0x03 && $tipo === 0x67, $canal === 0x05 && $tipo === 0x6A,
                $canal === 0x07 && $tipo === 0x7D, $canal === 0x08 && $tipo === 0x7D,
                $canal === 0x09 && $tipo === 0x73 => 2,
                $canal === 0x06 && $tipo === 0x65 => 6,
                // Datos del aparato al encender (versiones, número de serie): no son medidas.
                $canal === 0xFF => $this->largoDeInfo($tipo),
                default => null,
            };

            if ($leidos === null || $i + $leidos > $largo) {
                return null;
            }

            $datos += match ($canal) {
                0x01 => ['battery' => ord($bytes[$i])],
                0x03 => ['temperature' => $this->i16($bytes, $i) / 10],
                0x04 => ['humidity' => ord($bytes[$i]) / 2],
                0x05 => ['activity' => $this->u16($bytes, $i)],
                0x06 => [
                    'illumination' => $this->u16($bytes, $i),
                    'infrared_and_visible' => $this->u16($bytes, $i + 2),
                    'infrared' => $this->u16($bytes, $i + 4),
                ],
                0x07 => ['co2' => $this->u16($bytes, $i)],
                0x08 => ['tvoc' => $this->u16($bytes, $i)],
                0x09 => ['pressure' => $this->u16($bytes, $i) / 10],
                default => [],
            };
            $i += $leidos;
        }

        return $i === $largo ? $datos : null;
    }

    private function largoDeInfo(int $tipo): ?int
    {
        return match ($tipo) {
            0x01, 0x0B, 0x0F => 1, // protocolo, encendido, clase
            0x09, 0x0A, 0xFF => 2, // hardware, firmware, versión del TSL
            0x16 => 8,             // número de serie
            default => null,
        };
    }

    private function u16(string $b, int $i): int
    {
        return unpack('v', substr($b, $i, 2))[1];
    }

    private function i16(string $b, int $i): int
    {
        $v = $this->u16($b, $i);

        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }
}
