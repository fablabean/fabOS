<?php

namespace App\Console\Commands;

use App\Models\AccionDeInventarioIa;
use App\Models\Asset;
use App\Models\Supply;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Uno por uno, qué activos e insumos no muestran foto y por qué. Solo lee. */
class RevisarFotosDeInventario extends Command
{
    protected $signature = 'inventario:revisar-fotos';

    protected $description = 'Dice, uno por uno, qué activos e insumos no tienen foto y por qué (no cambia nada)';

    public function handle(): int
    {
        foreach ([Supply::class => 'Insumos', Asset::class => 'Activos'] as $clase => $titulo) {
            $filas = [];
            $total = 0;

            foreach ($clase::with('fotosDeInventario')->orderBy('name')->get() as $r) {
                $total++;

                if ($motivo = $this->motivo($r)) {
                    $filas[] = [$r->id, $r->name, $motivo];
                }
            }

            $this->info("{$titulo}: {$total} en total, " . count($filas) . ' por revisar.');

            if ($filas !== []) {
                $this->table(['#', 'Nombre', 'Qué le pasa'], $filas);
            }
        }

        return self::SUCCESS;
    }

    private function motivo(Asset|Supply $r): ?string
    {
        if ($r->photo_path) {
            return Storage::disk('public')->exists($r->photo_path) ? null : 'La foto de la ficha ya no está en el servidor';
        }

        if ($r->tieneFotoClara()) {
            return null;
        }

        $fotos = $r->fotosDeInventario;

        if ($fotos->contains(fn ($f) => $f->enlace() !== null)) {
            return 'Solo foto de respaldo (repisa, tapado o puesta a mano)';
        }

        if ($fotos->isNotEmpty()) {
            return 'El archivo de su foto de Activo IA ya no está en el servidor';
        }

        $acciones = AccionDeInventarioIa::where('registro_type', $r::class)->where('registro_id', $r->id)->with('consulta')->get();

        return match (true) {
            filled($r->ilustracion_path ?? null) && $acciones->isEmpty() => 'Muestra una ilustración; falta la foto real',
            $acciones->isEmpty() => 'Nunca pasó por Activo IA: hay que tomarle foto',
            $acciones->contains(fn ($a) => filled($a->consulta?->foto_path)) => 'Pasó por Activo IA con foto, pero no le quedó ninguna',
            default => 'Pasó por Activo IA solo por texto: hay que tomarle foto',
        };
    }
}
