<?php

namespace App\Services\PanalRitmico;

use RuntimeException;

/** Algo que impide editar un nivel, con el código HTTP con que se le cuenta a la página. */
class EditorDeNivelesException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $codigo = 422)
    {
        parent::__construct($mensaje);
    }
}
