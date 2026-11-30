<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: portada propia (una imagen que sube el equipo). Si existe, manda
 * sobre la de Spotify (`portada_url`), que se conserva por si se quita la propia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->string('portada_ruta', 300)->nullable()->after('portada_url');
        });
    }

    public function down(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->dropColumn('portada_ruta');
        });
    }
};
