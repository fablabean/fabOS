<?php

namespace App\Services\Iot;

use App\Models\Iot\Pantalla;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Publica una versión de firmware subida desde el panel (un .bin ya compilado).
 *
 * Lo que entra aquí puede terminar en todas las pantallas, y una versión mala
 * solo se arregla con un cable: por eso se revisa el archivo antes de guardarlo.
 * Queda en `storage`, que el despliegue no toca, y se sirve en la misma
 * dirección que las compiladas.
 */
class PublicadorDeFirmware
{
    /** El tamaño de una partición de programa (default_8MB). */
    public const TAMANO_MAXIMO = 0x330000;

    /** @return string el número de versión, leído del propio archivo */
    public function publicar(string $programa, string $nombre, string $cambios, User $autor): string
    {
        $this->exigir(
            strlen($programa) > 64 && $programa[0] === "\xE9" && ord($programa[12]) === 9
                && substr($programa, 32, 4) === "\x32\x54\xCD\xAB",
            'No es un programa de ESP32-S3. Sube el «.ino.bin», no el «merged» ni el «bootloader».',
        );
        $this->exigir(strlen($programa) <= self::TAMANO_MAXIMO, 'El programa no cabe en la pantalla.');
        $this->exigir(str_contains($programa, 'https://fablabean.com/api/iot/pantalla'), 'Ese programa no habla con fabOS.');
        $this->exigir(
            str_contains($programa, 'fablabean.com/firmware/pantalla/') && str_contains($programa, 'vuelve la anterior'),
            'Ese programa no sabe actualizarse por wifi ni volver atrás: las pantallas quedarían solo con cable.',
        );
        $this->exigir(
            preg_match('/estado\?firmware=(\d+(?:\.\d+)+)/', $programa, $hallado) === 1,
            'No encuentro el número de versión (FW_API) dentro del archivo.',
        );

        $version = $hallado[1];
        $publicadas = Pantalla::firmwaresPublicados();
        $this->exigir(! isset($publicadas[$version]), "La versión {$version} ya está publicada. Sube FW_API y vuelve a compilar.");

        // El arranque y el reparto de memoria salen de la última compilada.
        $base = collect(array_keys($publicadas))
            ->map(fn ($v) => Pantalla::carpetaDeFirmware($v))
            ->first(fn ($carpeta) => is_file($carpeta . '/bootloader.bin'));
        $this->exigir($base !== null, 'No hay ninguna versión compilada de la que tomar el arranque.');

        $disco = Storage::disk('local');
        $destino = "firmware/pantalla/{$version}";

        foreach (['bootloader.bin', 'particiones.bin', 'boot_app0.bin'] as $archivo) {
            $disco->put("$destino/$archivo", file_get_contents("$base/$archivo"));
        }

        $disco->put("$destino/programa.bin", $programa);
        // El manifiesto al final: hasta que existe, la versión no está publicada.
        $disco->put("$destino/manifiesto.json", json_encode([
            'version' => $version,
            'nombre' => trim($nombre),
            'fecha' => now()->timezone(config('fabos.lab.timezone'))->toDateString(),
            'estable' => false,
            'cambios' => array_values(array_filter(array_map('trim', preg_split('/\R/', $cambios)))),
            'subido_por' => $autor->name,
            'chip' => 'ESP32-S3',
            'md5' => md5($programa),
            'bytes' => strlen($programa),
            'partes' => [
                ['archivo' => 'bootloader.bin', 'direccion' => 0],
                ['archivo' => 'particiones.bin', 'direccion' => 0x8000],
                ['archivo' => 'boot_app0.bin', 'direccion' => 0xE000],
                ['archivo' => 'programa.bin', 'direccion' => 0x10000],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $version;
    }

    /**
     * Las que se subieron desde el panel, que son las que se pueden borrar (las
     * compiladas vienen con el código).
     *
     * @return array<string,string> versión => nombre con fecha
     */
    public function subidas(): array
    {
        $disco = Storage::disk('local');

        return collect(Pantalla::opcionesDeFirmware())
            // Si además viene con el código, borrar la copia subida no la quitaría.
            ->filter(fn ($nombre, $version) => Pantalla::carpetaDeFirmware($version) === $disco->path('firmware/pantalla') . "/{$version}")
            ->all();
    }

    /** Borra una versión subida y anula las actualizaciones que la estaban esperando. */
    public function borrar(string $version): void
    {
        $this->exigir(isset($this->subidas()[$version]), 'Esa versión no se subió desde el panel: no se puede borrar aquí.');

        Storage::disk('local')->deleteDirectory("firmware/pantalla/{$version}");
        Pantalla::where('firmware_objetivo', $version)->update(['firmware_objetivo' => null, 'firmware_intentos' => 0]);
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (! $condicion) {
            throw new RuntimeException($mensaje);
        }
    }
}
