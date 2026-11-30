<?php

namespace App\Services\PanalRitmico;

use RuntimeException;

/**
 * Algo salió mal al procesar una canción y repetirlo no lo arregla.
 * El mensaje es para la persona; `$tecnico` es lo que dijo el procesador, para quien administra.
 */
class ProcesadorException extends RuntimeException
{
    public function __construct(string $message = '', public readonly ?string $tecnico = null)
    {
        parent::__construct($message);
    }
}
