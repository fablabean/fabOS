<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paneles_led', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->boolean('activo')->default(true);
            $table->string('clave_hash', 64)->nullable()->unique();
            $table->timestamp('visto_at')->nullable();
            // Lo último que el puente dice haber puesto en el panel, y su error si falló.
            $table->string('huella_aplicada', 64)->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('elementos_panel_led', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panel_led_id')->constrained('paneles_led')->cascadeOnDelete();
            $table->string('tipo', 10); // texto | imagen
            $table->string('texto', 250)->nullable();
            $table->string('imagen_path')->nullable();
            $table->string('color', 7)->default('#ffcc00');
            $table->string('fondo', 7)->default('#000000');
            $table->unsignedSmallInteger('duracion')->default(15);
            $table->boolean('activo')->default(true);
            $table->timestamp('desde_at')->nullable();
            $table->timestamp('hasta_at')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elementos_panel_led');
        Schema::dropIfExists('paneles_led');
    }
};
