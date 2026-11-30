<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: ocultar una canción del juego sin borrarla (moderación).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->boolean('oculta')->default(false)->after('fase');
        });
    }

    public function down(): void
    {
        Schema::table('panal_canciones', function (Blueprint $table) {
            $table->dropColumn('oculta');
        });
    }
};
