<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paneles_led', function (Blueprint $table) {
            // Ajustes que fabOS manda; vacío = «no tocar lo que tenga el panel».
            $table->unsignedTinyInteger('brillo')->nullable();
            $table->json('brillos')->nullable();            // brillo de cada uno de los 4 paneles
            $table->unsignedTinyInteger('solo_panel')->nullable(); // 0 = todos; 1-4 = solo ese
            // «Reproducir ahora»: el número sube con cada orden para que el puente sepa cuál es nueva.
            $table->string('reproducir_id', 40)->nullable();
            $table->unsignedInteger('reproducir_n')->default(0);
            // Lo que el puente cuenta del panel: qué se ve, su lista, su biblioteca y la foto.
            $table->json('reportado')->nullable();
            $table->timestamp('vista_at')->nullable();
            // Miniaturas de la biblioteca del panel guardadas aquí: nombre => [mtime, extensión].
            $table->json('biblioteca')->nullable();
            // El orden que fabOS quiere para la lista completa del panel (ids); vacío = no tocar.
            $table->json('orden_lista')->nullable();
            // Archivos de la biblioteca del panel que fabOS pidió borrar; salen solos cuando el panel ya no los tiene.
            $table->json('borrar_medios')->nullable();
            // Archivos subidos en fabOS que el puente debe pasar a la biblioteca del panel: [{nombre, path}].
            $table->json('subir_medios')->nullable();
        });

        Schema::table('elementos_panel_led', function (Blueprint $table) {
            $table->string('medio', 200)->nullable(); // imagen que ya está en la biblioteca del panel
        });
    }

    public function down(): void
    {
        Schema::table('elementos_panel_led', fn (Blueprint $t) => $t->dropColumn('medio'));
        Schema::table('paneles_led', fn (Blueprint $t) => $t->dropColumn([
            'brillo', 'brillos', 'solo_panel', 'reproducir_id', 'reproducir_n', 'reportado', 'vista_at', 'biblioteca', 'orden_lista', 'borrar_medios', 'subir_medios',
        ]));
    }
};
