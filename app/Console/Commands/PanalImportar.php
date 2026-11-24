<?php

namespace App\Console\Commands;

use App\Jobs\ProcesarCancionPanal;
use App\Models\PanalCancion;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Panal Rítmico: manda a la cola las canciones que dejó el script de Jamendo.
 *
 * Lee `creditos.json` de la carpeta (título y artista de cada MP3) y hace con
 * cada archivo lo mismo que la página al subirlo. Las que ya se importaron
 * (mismo nombre de archivo, misma persona) se saltan.
 */
class PanalImportar extends Command
{
    protected $signature = 'panal:importar
        {--carpeta=storage/panal-importar : Carpeta con los MP3 y creditos.json}
        {--usuario= : Correo o id de quien queda como dueño de las canciones}';

    protected $description = 'Encola los MP3 de una carpeta (los del script de Jamendo) para que se procesen';

    public function handle(): int
    {
        $usuario = $this->option('usuario');
        $dueno = $usuario
            ? User::where('email', $usuario)->orWhere('id', ctype_digit((string) $usuario) ? $usuario : 0)->first()
            : null;

        if (! $dueno) {
            $this->error('Indica un usuario que exista: --usuario=correo@ejemplo.com');

            return self::FAILURE;
        }

        $carpeta = rtrim($this->option('carpeta'), '/');
        $base = str_starts_with($carpeta, '/') ? $carpeta : base_path($carpeta);
        $creditos = $base . '/creditos.json';

        if (! is_file($creditos)) {
            $this->error("No encuentro $creditos. Corre antes el script de Jamendo.");

            return self::FAILURE;
        }

        $lista = json_decode((string) file_get_contents($creditos), true);
        if (! is_array($lista)) {
            $this->error('creditos.json no se pudo leer.');

            return self::FAILURE;
        }

        $nuevas = 0;
        foreach ($lista as $c) {
            $nombre = basename((string) ($c['archivo'] ?? ''));
            $origen = $base . '/' . $nombre;

            if ($nombre === '' || strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'mp3' || ! is_file($origen)) {
                continue;
            }

            if (PanalCancion::where('user_id', $dueno->id)->where('archivo_nombre', $nombre)->exists()) {
                $this->line("Ya estaba: $nombre");

                continue;
            }

            $ruta = config('panal-ritmico.carpeta') . '/' . $dueno->id . '/' . Str::uuid() . '/original.mp3';
            Storage::disk(config('panal-ritmico.disco'))->put($ruta, fopen($origen, 'rb'));

            $cancion = PanalCancion::create([
                'user_id'        => $dueno->id,
                'titulo'         => Str::limit((string) ($c['titulo'] ?? pathinfo($nombre, PATHINFO_FILENAME)), 150, ''),
                'artista'        => filled($c['artista'] ?? null) ? Str::limit((string) $c['artista'], 150, '') : null,
                'archivo_nombre' => Str::limit($nombre, 250, ''),
                'tamano_bytes'   => filesize($origen),
                'ruta_audio'     => $ruta,
                'estado'         => PanalCancion::EN_COLA,
            ]);

            ProcesarCancionPanal::dispatch($cancion);
            $nuevas++;
            $this->info("En cola: {$cancion->titulo}");
        }

        $this->info("Listo: $nuevas canciones nuevas en la cola.");

        return self::SUCCESS;
    }
}
