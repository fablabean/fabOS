<?php

namespace App\Services\PanalRitmico;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * La portada que sube el equipo: se recorta a cuadrado, se reduce a 400 px y se
 * guarda como JPEG en la carpeta de la canción (así no depende de ningún sitio externo).
 */
final class PortadaPropia
{
    private const LADO = 400;
    private const MAX_PX = 8000;

    /** @return string  la ruta guardada en el disco de Panal Rítmico */
    public static function guardar(UploadedFile $archivo, string $carpeta, ?string $anterior = null): string
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));
        $info = @getimagesize($archivo->getRealPath());

        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_PX || $info[1] > self::MAX_PX) {
            throw ValidationException::withMessages([
                'imagen' => 'No se pudo leer la imagen, o es demasiado grande (máximo ' . self::MAX_PX . ' px por lado).',
            ]);
        }

        $datos = (string) file_get_contents($archivo->getRealPath());
        $origen = function_exists('imagecreatefromstring') ? @imagecreatefromstring($datos) : false;

        if ($origen !== false) {
            $ancho = imagesx($origen);
            $alto = imagesy($origen);
            $lado = min($ancho, $alto);

            $salida = imagecreatetruecolor(self::LADO, self::LADO);
            imagefill($salida, 0, 0, (int) imagecolorallocate($salida, 255, 255, 255)); // las transparencias, sobre blanco
            imagecopyresampled($salida, $origen, 0, 0, intdiv($ancho - $lado, 2), intdiv($alto - $lado, 2), self::LADO, self::LADO, $lado, $lado);

            ob_start();
            imagejpeg($salida, null, 85);
            $binario = (string) ob_get_clean();
            $ruta = $carpeta . '/portada.jpg';
        } else {
            // Sin poder procesarla, se guarda tal cual (ya se validó que es una imagen).
            $binario = $datos;
            $ruta = $carpeta . '/portada.' . ($archivo->guessExtension() ?: 'jpg');
        }

        if ($anterior !== null && $anterior !== $ruta) {
            $disco->delete($anterior);
        }

        $disco->put($ruta, $binario);

        return $ruta;
    }

    public static function borrar(?string $ruta): void
    {
        if ($ruta !== null && $ruta !== '') {
            Storage::disk(config('panal-ritmico.disco'))->delete($ruta);
        }
    }
}
