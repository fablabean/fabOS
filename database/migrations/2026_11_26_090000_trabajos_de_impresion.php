<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Impresión y escaneo: lo que cada persona le pide a la multifuncional.
 *
 * Una fila es una solicitud —imprimir un documento o escanear—, con las
 * opciones que eligió quien la hizo y el camino que recorrió: recibida, en
 * cola, imprimiendo o escaneando, y cómo terminó. Es también el registro de
 * quién usó la impresora y cuándo.
 *
 * El `codigo` es lo que va en las direcciones, y no el id: un número que
 * sube de uno en uno se adivina, y detrás de cada solicitud hay un documento
 * de alguien.
 *
 * Nunca se guarda el contenido de los documentos aquí: solo dónde está el
 * archivo en el disco privado, que se borra según la política de retención.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trabajos_de_impresion', function (Blueprint $table) {
            $table->id();
            $table->ulid('codigo')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 16);                 // imprimir | escanear
            $table->string('estado', 16)->default('recibido');
            $table->json('opciones')->nullable();      // lo que eligió la persona

            // Lo que subió (imprimir). El nombre original solo se muestra;
            // el archivo se guarda con un nombre aleatorio.
            $table->string('archivo')->nullable();
            $table->string('nombre_original')->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('tamano')->default(0);
            $table->unsignedInteger('paginas')->nullable();

            // Lo que entregó (escanear): uno o varios archivos en el disco privado.
            $table->json('resultados')->nullable();

            // El mensaje que ve la persona, y el detalle técnico para el equipo.
            $table->string('mensaje')->nullable();
            $table->text('detalle')->nullable();

            $table->timestamp('iniciado_at')->nullable();
            $table->timestamp('terminado_at')->nullable();
            $table->timestamp('archivos_borrados_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['estado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trabajos_de_impresion');
    }
};
