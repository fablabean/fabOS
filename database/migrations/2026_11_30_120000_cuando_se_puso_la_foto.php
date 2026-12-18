<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuándo se puso la foto de la ficha, para saber si la de Activo IA es más
 * nueva. De las que ya estaban no se sabe: cuentan desde hoy, y las cambia la
 * próxima foto que se tome, no una vieja.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['assets', 'supplies'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->timestamp('foto_puesta_el')->nullable());

            DB::table($tabla)->whereNotNull('photo_path')
                ->update(['foto_puesta_el' => now()->utc()->format('Y-m-d H:i:s')]);
        }
    }

    public function down(): void
    {
        foreach (['assets', 'supplies'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('foto_puesta_el'));
        }
    }
};
