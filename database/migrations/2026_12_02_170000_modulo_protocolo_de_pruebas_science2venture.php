<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * «¿Funciona? Demuéstralo»: la sesión de Science2Venture sobre protocolos de
 * pruebas en prototipos funcionales (3 de diciembre de 2026), como módulo de
 * la zona de conocimiento general. Desde aquí se cambia en el panel, como
 * «Conoce el FabLab».
 */
return new class extends Migration
{
    private const SLUG = 'protocolo-de-pruebas';

    public function up(): void
    {
        $zona = DB::table('zonas')->where('slug', 'conocimiento')->value('id');

        if (! $zona || DB::table('modulos')->where('zona_id', $zona)->where('slug', self::SLUG)->exists()) {
            return;
        }

        $origen = resource_path('presentaciones/science2venture-protocolo-de-pruebas.html');
        $destino = 'zonas/science2venture-protocolo-de-pruebas.html';

        if (is_file($origen)) {
            Storage::disk('local')->put($destino, file_get_contents($origen));
        }

        $ahora = now();
        DB::table('modulos')->insert([
            'zona_id' => $zona, 'slug' => self::SLUG, 'titulo' => '¿Funciona? Demuéstralo',
            'resumen' => 'Diseño de protocolo de pruebas técnicas en prototipos funcionales, con validación técnico-comercial. Sesión de Science2Venture con los proyectos de la cohorte I 2026.',
            'tipo' => 'html', 'html_path' => is_file($origen) ? $destino : null,
            'acceso' => 'publico', 'publicado' => true, 'destacado' => false,
            'orden' => (int) DB::table('modulos')->where('zona_id', $zona)->max('orden') + 1,
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        DB::table('modulos')->where('slug', self::SLUG)->delete();
    }
};
