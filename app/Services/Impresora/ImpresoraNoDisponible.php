<?php

namespace App\Services\Impresora;

use RuntimeException;

/**
 * Lo que la impresora no pudo hacer, dicho para quien lo pidió.
 *
 * El mensaje es el que se muestra en la página: «el escáner está ocupado»,
 * «no hay hojas en el alimentador». El detalle técnico va aparte, para el
 * equipo, y nunca lleva el contenido de un documento.
 */
class ImpresoraNoDisponible extends RuntimeException
{
    public function __construct(string $mensaje, public readonly ?string $detalle = null)
    {
        parent::__construct($mensaje);
    }
}
