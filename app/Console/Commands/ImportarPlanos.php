<?php

namespace App\Console\Commands;

use App\Models\Edificio;
use App\Models\Piso;
use App\Services\Planos\ProcesadorDePlano;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Carga de una vez los planos isométricos de una carpeta, por el nombre del
 * archivo: «EAN_PlanoIsometrico_Fundadores_Piso-03_3840x2715.png» es el piso 3
 * de Fundadores; «…_Sotano-01_…» el sótano 1. Si el piso ya existe se le
 * cambia el plano. Los borradores se saltan.
 *
 * Los planos no van en el repositorio (es público): se suben así al servidor
 * o, de uno en uno, desde «Planos de los pisos».
 */
class ImportarPlanos extends Command
{
    protected $signature = 'fabos:importar-planos {carpeta : Carpeta con los PNG o JPG de los planos}';

    protected $description = 'Carga los planos isométricos de los pisos desde una carpeta';

    public function handle(ProcesadorDePlano $procesador): int
    {
        $carpeta = rtrim((string) $this->argument('carpeta'), '/\\');

        if (! is_dir($carpeta)) {
            $this->error("No existe la carpeta {$carpeta}");

            return self::FAILURE;
        }

        $archivos = glob($carpeta . '/*.{png,PNG,jpg,JPG,jpeg,webp}', GLOB_BRACE) ?: [];
        $cargados = 0;

        foreach ($archivos as $archivo) {
            $datos = self::leerNombre(basename($archivo));

            if ($datos === null) {
                $this->line('  Se salta ' . basename($archivo));

                continue;
            }

            $edificio = Edificio::firstOrCreate(['nombre' => $datos['edificio']]);
            $piso = Piso::firstOrCreate(
                ['edificio_id' => $edificio->id, 'nombre' => $datos['piso']],
                ['nivel' => $datos['nivel']],
            );

            try {
                $procesador->procesar($archivo, $piso);
            } catch (RuntimeException $e) {
                $this->error('  ' . basename($archivo) . ': ' . $e->getMessage());

                continue;
            }

            $this->info("  {$piso->nombreCompleto()}");
            $cargados++;
        }

        $this->info("Planos cargados: {$cargados}");

        return self::SUCCESS;
    }

    /**
     * Edificio, piso y nivel a partir del nombre del archivo, o null si no se entiende o es un borrador.
     *
     * @return array{edificio:string, piso:string, nivel:int}|null
     */
    public static function leerNombre(string $nombre): ?array
    {
        $base = preg_replace('/^EAN_PlanoIsometrico_/i', '', pathinfo($nombre, PATHINFO_FILENAME));
        $base = preg_replace('/_\d+x\d+$/', '', $base);

        if (stripos($base, 'borrador') !== false) {
            return null;
        }

        if (preg_match('/^S[oó]tano-?(\d+)(?:_(.+))?$/iu', $base, $m)) {
            return ['edificio' => 'Sótanos', 'piso' => 'Sótano ' . (int) $m[1] . self::extra($m[2] ?? null), 'nivel' => -(int) $m[1]];
        }

        if (preg_match('/^(.+?)_Piso-?(\d+)(?:_(.+))?$/i', $base, $m)) {
            return ['edificio' => str_replace(['_', '-'], ' ', $m[1]), 'piso' => 'Piso ' . (int) $m[2] . self::extra($m[3] ?? null), 'nivel' => (int) $m[2]];
        }

        return null;
    }

    private static function extra(?string $extra): string
    {
        return $extra ? ' · ' . str_replace(['_', '-'], ' ', $extra) : '';
    }
}
