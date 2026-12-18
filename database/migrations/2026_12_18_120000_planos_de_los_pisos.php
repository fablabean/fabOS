<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los edificios de la Universidad y el plano isométrico de cada piso, para
 * ubicar con un punto dónde está cada pantalla de salón.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edificios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->timestamps();
        });

        Schema::create('pisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edificio_id')->constrained('edificios')->cascadeOnDelete();
            $table->string('nombre', 80);
            // Para ordenar de abajo arriba: el sótano va en negativo.
            $table->smallInteger('nivel')->default(0);
            // El plano a tamaño web y su versión en boceto (disco privado).
            $table->string('foto')->nullable();
            $table->string('boceto')->nullable();
            $table->unsignedSmallInteger('ancho')->nullable();
            $table->unsignedSmallInteger('alto')->nullable();
            $table->timestamps();
            $table->unique(['edificio_id', 'nombre']);
        });

        Schema::table('pantallas', function (Blueprint $table) {
            $table->foreignId('piso_id')->nullable()->constrained('pisos')->nullOnDelete();
            // El punto sobre el plano, en porcentaje del ancho y del alto: no depende del tamaño en que se vea.
            $table->decimal('punto_x', 5, 2)->nullable();
            $table->decimal('punto_y', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pantallas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('piso_id');
            $table->dropColumn(['punto_x', 'punto_y']);
        });
        Schema::dropIfExists('pisos');
        Schema::dropIfExists('edificios');
    }
};
