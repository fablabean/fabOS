<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * Al recibir una compra se avisa si llegó todo o qué falta, a quien se elija o,
 * si no se elige a nadie, a quien tramita las compras (Carolina).
 */
return new class extends Migration
{
    public function up(): void
    {
        NotificationTemplate::firstOrCreate(['key' => 'compra.recepcion'], [
            'name'         => 'Recepción de una compra: llegó todo o falta algo',
            'description'  => 'A quien se elige al recibir una solicitud de compra, o a compras si no se elige a nadie: dice si llegó todo y qué falta.',
            'is_essential' => true,
            'is_active'    => true,
            'subject'      => 'Compra {codigo}: {resultado}',
            'variables'    => ['nombre_pila', 'codigo', 'resultado', 'detalle', 'observaciones', 'quien', 'laboratorio'],
            'body'         => <<<'TXT'
                Hola {nombre_pila},

                {detalle}

                Observaciones: {observaciones}

                — {quien}, {laboratorio}
                TXT,
        ]);
    }

    public function down(): void
    {
        NotificationTemplate::where('key', 'compra.recepcion')->delete();
    }
};
