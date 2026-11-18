<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: lo que se sabe de una canción mientras la procesa el contenedor.
 *
 * `procesador_id` es el número con que el procesador conoce la canción;
 * `detalle` lo que está haciendo ahora («Separando batería, voz…»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->string('procesador_id', 24)->nullable()->after('estado');
            $table->string('detalle')->nullable()->after('motivo');
            $table->decimal('bpm', 6, 1)->nullable()->after('detalle');
            $table->unsignedInteger('duracion_seg')->nullable()->after('bpm');
        });
    }

    public function down(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->dropColumn(['procesador_id', 'detalle', 'bpm', 'duracion_seg']);
        });
    }
};
