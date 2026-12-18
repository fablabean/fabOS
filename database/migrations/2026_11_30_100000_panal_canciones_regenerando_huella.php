<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: `regenerando` (la canción se vuelve a procesar pero el juego sigue
 * usando los niveles anteriores) y `huella` (SHA-1 del archivo, para no aceptar dos
 * veces exactamente el mismo audio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->boolean('regenerando')->default(false)->after('oculta');
            $table->string('huella', 40)->nullable()->index()->after('regenerando');
        });
    }

    public function down(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->dropIndex(['huella']);
            $table->dropColumn(['regenerando', 'huella']);
        });
    }
};
