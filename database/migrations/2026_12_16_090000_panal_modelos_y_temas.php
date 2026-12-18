<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: «Modelos del mundo».
 *
 * - panal_modelos: los .glb que sube el equipo (validados al subir).
 * - panal_temas: un tema de pista, con nombre; el jugador lo elige en el menú del juego.
 * - panal_tema_modelos: qué modelo reemplaza a cada objeto de la pista (abeja normal,
 *   larga, bonus, vida, espina, bomba) dentro de un tema, con sus ajustes. Un objeto
 *   sin fila se queda con el modelo de siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panal_modelos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nombre', 120);
            $table->string('archivo_nombre');
            $table->string('ruta');
            $table->unsignedBigInteger('tamano_bytes');
            $table->unsignedInteger('triangulos');
            $table->string('huella', 40);
            $table->timestamps();
        });

        Schema::create('panal_temas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nombre', 80);
            $table->boolean('oculto')->default(false);
            $table->timestamps();
        });

        Schema::create('panal_tema_modelos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panal_tema_id')->constrained('panal_temas')->cascadeOnDelete();
            // Un modelo en uso no se puede borrar (lo impide la aplicación y, por si acaso, la base).
            $table->foreignId('panal_modelo_id')->constrained('panal_modelos')->restrictOnDelete();
            $table->string('rol', 10);
            $table->float('escala')->default(1);
            $table->float('rot_x')->default(0);
            $table->float('rot_y')->default(0);
            $table->float('rot_z')->default(0);
            $table->float('altura')->default(0);
            $table->float('girar')->default(0);
            $table->boolean('tenir')->default(false);
            $table->timestamps();

            $table->unique(['panal_tema_id', 'rol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panal_tema_modelos');
        Schema::dropIfExists('panal_temas');
        Schema::dropIfExists('panal_modelos');
    }
};
