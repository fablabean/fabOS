<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: «Añadir texturas» a un modelo ya convertido.
 *
 * El modelo sigue «listo» (con su .glb actual, que el juego puede seguir bajando) mientras se
 * vuelve a convertir con los archivos nuevos; `reconvirtiendo` solo avisa a la página de que
 * hay una pasada en curso. Si falla, queda el .glb anterior y el motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_modelos', function (Blueprint $table) {
            $table->boolean('reconvirtiendo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('panal_modelos', function (Blueprint $table) {
            $table->dropColumn('reconvirtiendo');
        });
    }
};
