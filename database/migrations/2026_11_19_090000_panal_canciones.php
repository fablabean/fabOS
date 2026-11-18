<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: las canciones que sube cada persona.
 *
 * Cada canción pasa por estados: en_cola → procesando → listo (o error). Al
 * terminar queda el nivel generado, que la Quest descargará más adelante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panal_canciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('titulo');
            $table->string('artista')->nullable();
            // Cómo se llamaba el archivo cuando lo subieron.
            $table->string('archivo_nombre');
            $table->unsignedBigInteger('tamano_bytes');
            // Rutas dentro del disco privado.
            $table->string('ruta_audio');
            $table->string('ruta_nivel')->nullable();
            $table->string('estado', 12)->default('en_cola')->index();
            // Por qué falló, para mostrárselo a quien subió la canción.
            $table->text('motivo')->nullable();
            $table->timestamp('procesada_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panal_canciones');
    }
};
