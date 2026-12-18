<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: cuántas veces han descargado las gafas cada escenario y cuándo fue la última.
 *
 * Se cuenta cuando las gafas piden el tema.json de un escenario (así descargan o actualizan uno).
 * No cambia la versión del escenario ni su fecha de modificación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_temas', function (Blueprint $table) {
            $table->unsignedInteger('descargas')->default(0);
            $table->timestamp('ultima_descarga')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('panal_temas', function (Blueprint $table) {
            $table->dropColumn(['descargas', 'ultima_descarga']);
        });
    }
};
