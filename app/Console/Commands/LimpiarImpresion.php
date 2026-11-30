<?php

namespace App\Console\Commands;

use App\Models\TrabajoDeImpresion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra los documentos de impresión y escaneo que ya cumplieron su plazo.
 *
 * El laboratorio no se queda con lo que la gente escanea o imprime: ocupa
 * espacio y es información que no necesita. Del registro queda solo quién,
 * cuándo, qué tipo y cuántas hojas.
 *
 * También recoge carpetas sueltas (de una solicitud que ya no existe) y lo
 * que quedó en una solicitud terminada sin resultado, por ejemplo un error a
 * mitad de camino.
 */
class LimpiarImpresion extends Command
{
    protected $signature = 'fabos:limpiar-impresion';

    protected $description = 'Borra los escaneos y documentos de impresión que ya cumplieron su plazo';

    public function handle(): int
    {
        $limite = now()->subHours(config('fabos.impresora.horas_archivos'));
        $borradas = 0;

        TrabajoDeImpresion::query()
            ->whereNull('archivos_borrados_at')
            ->whereIn('estado', TrabajoDeImpresion::TERMINADOS)
            ->where(fn ($q) => $q
                ->where('terminado_at', '<', $limite)
                ->orWhere(fn ($q) => $q->whereNull('terminado_at')->where('created_at', '<', $limite)))
            ->orderBy('id')
            ->each(function (TrabajoDeImpresion $t) use (&$borradas) {
                $t->borrarArchivos();
                $borradas++;
            });

        // Carpetas sin solicitud viva detrás.
        $disco = Storage::disk('local');
        $sueltas = 0;
        foreach ($disco->directories('impresion') as $carpeta) {
            $codigo = basename($carpeta);
            $t = TrabajoDeImpresion::where('codigo', $codigo)->first();

            if (! $t || $t->archivos_borrados_at !== null) {
                $disco->deleteDirectory($carpeta);
                $sueltas++;
            }
        }

        $this->info("{$borradas} solicitudes limpiadas · {$sueltas} carpetas sueltas borradas.");

        return self::SUCCESS;
    }
}
