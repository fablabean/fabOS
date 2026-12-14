<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * «Resultados del FabLab», agosto a diciembre de 2026: la presentación para las
 * directivas, con los números congelados al 4 de diciembre.
 *
 * Va sin publicar a propósito: lleva datos internos de operación, así que solo
 * la abre el equipo con su sesión. Se presenta o se imprime desde ahí.
 */
return new class extends Migration
{
    private const SLUG = 'resultados-2026-2';

    public function up(): void
    {
        $zona = DB::table('zonas')->where('slug', 'conocimiento')->value('id');

        if (! $zona || DB::table('modulos')->where('zona_id', $zona)->where('slug', self::SLUG)->exists()) {
            return;
        }

        $origen = resource_path('presentaciones/resultados-fablab-2026-2.html');
        $destino = 'zonas/resultados-fablab-2026-2.html';

        if (is_file($origen)) {
            Storage::disk('local')->put($destino, file_get_contents($origen));
        }

        $ahora = now();
        DB::table('modulos')->insert([
            'zona_id' => $zona, 'slug' => self::SLUG, 'titulo' => 'Resultados del FabLab · agosto a diciembre 2026',
            'resumen' => 'Proyectos, uso, personas, formación y operación del FabLab de agosto a diciembre de 2026, con los datos de fabOS al 4 de diciembre.',
            'tipo' => 'html', 'html_path' => is_file($origen) ? $destino : null,
            'acceso' => 'cuenta', 'publicado' => false, 'destacado' => false,
            'orden' => (int) DB::table('modulos')->where('zona_id', $zona)->max('orden') + 1,
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        DB::table('modulos')->where('slug', self::SLUG)->delete();
    }
};
