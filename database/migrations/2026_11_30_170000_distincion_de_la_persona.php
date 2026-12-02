<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Una distinción de la persona —fundador, consejo superior, rectoría— para
 * que el equipo la reconozca donde aparezca. No es la categoría: esa decide
 * tarifas y cupos, y esto no cambia nada de eso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('distincion', 80)->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('distincion'));
    }
};
