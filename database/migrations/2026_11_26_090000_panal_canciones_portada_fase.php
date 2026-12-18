<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: la portada de la canción (la de Spotify, si se eligió) y en qué
 * paso va el procesamiento, para mostrar un progreso claro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->string('portada_url', 500)->nullable()->after('artista');
            $table->string('fase', 12)->nullable()->after('detalle');
        });
    }

    public function down(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->dropColumn(['portada_url', 'fase']);
        });
    }
};
