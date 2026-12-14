<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantallas', function (Blueprint $table) {
            // Las imágenes que se llevó en su última sincronización.
            $table->json('plan_versiones')->nullable();
            // Cuánto se había corrido su reloj al sincronizar (segundos).
            $table->integer('desfase_s')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pantallas', function (Blueprint $table) {
            $table->dropColumn(['plan_versiones', 'desfase_s']);
        });
    }
};
