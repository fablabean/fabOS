<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sensores LoRaWAN que llegan por The Things Network (TTN): cada nodo se
 * registra solo con su primer dato, y cada dato queda como una lectura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iot_sensores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            // El identificador del nodo en LoRaWAN: no cambia aunque se renombre en TTN.
            $table->string('dev_eui', 16)->unique();
            $table->string('ttn_device_id', 64)->nullable();
            $table->string('ttn_application_id', 64)->nullable();
            $table->string('marca', 60)->nullable();
            $table->string('modelo', 60)->nullable();
            $table->string('ubicacion')->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            // Lo último de cada medida, para la lista sin leer el historial.
            $table->json('ultimos_valores')->nullable();
            $table->timestamp('ultima_lectura_at')->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->decimal('snr', 5, 2)->nullable();
            $table->string('gateway', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('iot_lecturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sensor_id')->constrained('iot_sensores')->cascadeOnDelete();
            $table->timestamp('recibida_at');
            $table->json('valores');
            $table->unsignedSmallInteger('f_port')->nullable();
            $table->unsignedInteger('f_cnt')->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->decimal('snr', 5, 2)->nullable();
            $table->string('gateway', 64)->nullable();
            // Los bytes tal como llegaron (base64), por si hay que volver a decodificarlos.
            $table->string('crudo', 512)->nullable();
            $table->timestamps();

            $table->index(['sensor_id', 'recibida_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iot_lecturas');
        Schema::dropIfExists('iot_sensores');
    }
};
