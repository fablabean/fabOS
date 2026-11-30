<?php

namespace App\Services\PanalRitmico;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/** Traduce lo que falla en el procesador a algo que una persona entienda y sepa qué hacer. */
final class ErroresAmigables
{
    /** Lo que escribió el procesador (texto técnico) → qué pasó y qué hacer. */
    public static function deTexto(string $tecnico): string
    {
        return match (true) {
            (bool) preg_match('/out of memory|cuda|\boom\b|memoria/i', $tecnico)
                => 'Al procesador se le acabó la memoria con esta canción. Prueba con una más corta o avisa al equipo técnico.',
            (bool) preg_match('/no space|disk|espacio/i', $tecnico)
                => 'Al servidor se le acabó el espacio en disco. Avisa al equipo técnico.',
            (bool) preg_match('/timeout|timed out|tard/i', $tecnico)
                => 'El procesador tardó demasiado con esta canción. Prueba de nuevo o con una más corta.',
            (bool) preg_match('/ffmpeg|decod|invalid data|moov atom|corrupt|format|no se pudo leer|could not/i', $tecnico)
                => 'No se pudo leer el audio: el archivo parece dañado o tiene un formato raro. Prueba con otro archivo de la misma canción.',
            default => 'El procesador no pudo con esta canción. Prueba de nuevo; si se repite, avisa al equipo técnico.',
        };
    }

    /** Un fallo de conexión o de respuesta (el procesador apagado, caído, sin respuesta). */
    public static function deExcepcion(Throwable $e): string
    {
        if ($e instanceof ConnectionException) {
            return 'No se pudo conectar con el procesador: puede estar apagado o reiniciándose. Intenta de nuevo en unos minutos o avisa al equipo técnico.';
        }

        if ($e instanceof RequestException) {
            $estado = $e->response->status();

            return match (true) {
                in_array($estado, [401, 403], true) => 'fabOS no tiene permiso para usar el procesador. Avisa al equipo técnico (token del procesador).',
                $estado === 413 => 'La canción es demasiado grande para el procesador. Prueba con un archivo más liviano.',
                $estado >= 500 => 'El procesador tuvo un problema interno. Intenta de nuevo; si se repite, avisa al equipo técnico.',
                default => 'El procesador rechazó la canción. Intenta de nuevo; si se repite, avisa al equipo técnico.',
            };
        }

        return 'El procesador no respondió a tiempo. Intenta de nuevo en un rato.';
    }
}
