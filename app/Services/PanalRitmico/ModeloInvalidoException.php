<?php

namespace App\Services\PanalRitmico;

use RuntimeException;

/** Un .glb que el juego no podría cargar; el mensaje se muestra tal cual a quien lo subió. */
class ModeloInvalidoException extends RuntimeException
{
}
