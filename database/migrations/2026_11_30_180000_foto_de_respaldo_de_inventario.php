<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Nada registrado desde una foto se queda sin la suya.
 *
 * Lo que estaba casi tapado, se agregó a mano o se confirmó tarde se guardaba
 * sin foto. Ahora le queda una de **respaldo**: se ve, pero no sirve para
 * reconocer. Y a lo ya guardado sin ninguna se le pone la foto completa de la
 * que salió, que cada acción recuerda por su consulta. No se adivina un
 * recorte: no hay con qué saber cuál era el suyo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fotos_de_inventario', fn (Blueprint $t) => $t->boolean('respaldo')->default(false));

        DB::table('acciones_de_inventario_ia as a')
            ->join('consultas_de_inventario_ia as c', 'c.id', '=', 'a.consulta_id')
            ->whereNotNull('c.foto_path')
            ->whereNotNull('a.registro_id')
            ->whereIn('a.accion', ['crear_activo', 'crear_insumo', 'entrada_insumo', 'vincular_foto'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fotos_de_inventario as f')
                ->whereColumn('f.registro_type', 'a.registro_type')->whereColumn('f.registro_id', 'a.registro_id'))
            ->orderByDesc('a.id')
            ->get(['a.accion', 'a.registro_type', 'a.registro_id', 'a.despues', 'a.user_id', 'a.created_at', 'c.foto_path'])
            // Un «Es este» que sí dejó foto y ya no la tiene es porque se quitó a propósito.
            ->reject(fn ($a) => $a->accion === 'vincular_foto' && blank(json_decode((string) $a->despues, true)['sin_foto'] ?? null))
            // Un registro borrado o fusionado con otro ya no la necesita.
            ->filter(fn ($a) => match ($a->registro_type) {
                'App\Models\Supply' => DB::table('supplies')->where('id', $a->registro_id)->exists(),
                'App\Models\Asset' => DB::table('assets')->where('id', $a->registro_id)->exists(),
                default => false,
            })
            ->filter(fn ($a) => Storage::disk('local')->exists($a->foto_path))
            ->unique(fn ($a) => $a->registro_type . ':' . $a->registro_id)
            ->each(fn ($a) => DB::table('fotos_de_inventario')->insert([
                'registro_type' => $a->registro_type,
                'registro_id' => $a->registro_id,
                'ruta' => $a->foto_path,
                'huella' => '[]',
                'respaldo' => true,
                'user_id' => $a->user_id,
                'created_at' => $a->created_at,
                'updated_at' => $a->created_at,
            ]));
    }

    public function down(): void
    {
        // Sin la columna, una de respaldo pasaría por ejemplo para reconocer.
        DB::table('fotos_de_inventario')->where('respaldo', true)->delete();
        Schema::table('fotos_de_inventario', fn (Blueprint $t) => $t->dropColumn('respaldo'));
    }
};
