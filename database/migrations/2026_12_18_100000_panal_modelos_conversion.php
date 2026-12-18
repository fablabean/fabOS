<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panal Rítmico: modelos que se convierten a .glb.
 *
 * Además de .glb, la página acepta FBX, OBJ, .blend, etc. Esos se guardan primero tal
 * cual (`ruta_original`) y un trabajo los convierte con el contenedor panal-convertidor.
 * Mientras tanto el modelo está «en_cola» o «convirtiendo» y todavía no tiene .glb:
 * por eso `ruta`, `tamano_bytes`, `triangulos` y `huella` pasan a poder estar vacíos.
 *
 * Los modelos que ya existen quedan «listo» (todos eran .glb ya revisados).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panal_modelos', function (Blueprint $table) {
            $table->string('estado', 12)->default('listo')->after('nombre');
            $table->string('formato_origen', 10)->nullable()->after('archivo_nombre');
            $table->string('ruta_original')->nullable()->after('ruta');
            $table->text('motivo')->nullable();   // por qué falló, para la persona
            $table->string('detalle', 250)->nullable(); // lo técnico, para quien administra
            $table->text('avisos')->nullable();   // cosas a revisar de un modelo ya convertido (una por línea)
        });

        Schema::table('panal_modelos', function (Blueprint $table) {
            $table->string('ruta')->nullable()->change();
            $table->unsignedBigInteger('tamano_bytes')->nullable()->change();
            $table->unsignedInteger('triangulos')->nullable()->change();
            $table->string('huella', 40)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Los modelos que aún no tienen .glb no caben en las columnas de antes: se quitan primero.
        DB::table('panal_modelos')->where('estado', '!=', 'listo')->delete();

        Schema::table('panal_modelos', function (Blueprint $table) {
            $table->dropColumn(['estado', 'formato_origen', 'ruta_original', 'motivo', 'detalle', 'avisos']);
        });
    }
};
