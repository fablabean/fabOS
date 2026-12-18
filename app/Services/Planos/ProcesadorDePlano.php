<?php

namespace App\Services\Planos;

use App\Models\Piso;
use Imagick;
use ImagickException;
use RuntimeException;

/**
 * Deja listo el plano de un piso: la imagen a tamaño web y su versión en
 * boceto, de lápiz sobre papel.
 *
 * El boceto es el truco clásico del dibujo a lápiz: la imagen en grises, una
 * copia invertida y desenfocada, y las dos juntas en «sobreexponer color»; lo
 * plano queda blanco y solo sobreviven los bordes. Se conserva la
 * transparencia del render, para que el edificio flote sobre el papel.
 */
class ProcesadorDePlano
{
    /** Ancho al que se guarda: de sobra para verlo entero y ubicar un punto. */
    public const ANCHO = 1920;

    public function procesar(string $origen, Piso $piso): Piso
    {
        if (! extension_loaded('imagick')) {
            throw new RuntimeException('El servidor no tiene Imagick para procesar la imagen.');
        }

        try {
            $foto = new Imagick($origen);
        } catch (ImagickException) {
            throw new RuntimeException('El archivo no es una imagen que se pueda leer.');
        }

        // Un GIF o un TIFF de varias páginas: vale la primera.
        $foto->setFirstIterator();
        $foto = $foto->getImage();
        $foto->stripImage();

        if ($foto->getImageWidth() > self::ANCHO) {
            $foto->resizeImage(self::ANCHO, 0, Imagick::FILTER_LANCZOS, 1);
        }

        $boceto = $this->boceto($foto);

        $carpeta = "pisos/{$piso->id}";
        $disco = \Illuminate\Support\Facades\Storage::disk('local');
        $disco->put("{$carpeta}/foto.webp", $this->webp($foto));
        $disco->put("{$carpeta}/boceto.webp", $this->webp($boceto));

        $piso->forceFill([
            'foto' => "{$carpeta}/foto.webp",
            'boceto' => "{$carpeta}/boceto.webp",
            'ancho' => $foto->getImageWidth(),
            'alto' => $foto->getImageHeight(),
        ]);
        $piso->updated_at = now();
        $piso->save();

        return $piso;
    }

    private function boceto(Imagick $foto): Imagick
    {
        $gris = clone $foto;
        $gris->setImageBackgroundColor('white');
        $gris = $gris->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $gris->modulateImage(100, 0, 100);

        $velo = clone $gris;
        $velo->negateImage(false);
        $velo->blurImage(0, 6);

        $gris->compositeImage($velo, Imagick::COMPOSITE_COLORDODGE, 0, 0);
        // Lápiz más oscuro, y el blanco casi puro se vuelve papel.
        $gris->levelImage(0, 0.55, Imagick::getQuantum() * 0.97);

        $gris->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $gris->compositeImage($foto, Imagick::COMPOSITE_DSTIN, 0, 0);

        return $gris;
    }

    private function webp(Imagick $imagen): string
    {
        $copia = clone $imagen;
        $copia->setImageFormat('webp');
        $copia->setImageCompressionQuality(82);
        $copia->setOption('webp:alpha-quality', '90');

        return $copia->getImageBlob();
    }
}
