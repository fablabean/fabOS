<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paneles_led', function (Blueprint $table) {
            // Elementos que el panel ya tenía y fabOS pidió quitar de su lista (ids); salen solos cuando ya no están.
            $table->json('quitar_items')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('paneles_led', fn (Blueprint $t) => $t->dropColumn('quitar_items'));
    }
};
