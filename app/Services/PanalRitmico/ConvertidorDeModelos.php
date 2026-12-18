<?php

namespace App\Services\PanalRitmico;

use App\Models\PanalModelo;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Habla con el convertidor de modelos 3D (el contenedor `panal-convertidor`, Blender).
 *
 * Le entrega el archivo original y recibe el .glb. Es una sola petición: convertir un
 * modelo tarda segundos (hasta unos dos minutos), no hace falta preguntar por el avance.
 */
class ConvertidorDeModelos
{
    /**
     * @return array{bytes: string, triangulos: int, avisos: array<int, string>}
     *
     * @throws ModeloInvalidoException si el archivo no sirve y repetirlo no ayuda
     */
    public function convertir(PanalModelo $modelo): array
    {
        $disco = Storage::disk(config('panal-ritmico.disco'));

        if (blank($modelo->ruta_original) || ! $disco->exists($modelo->ruta_original)) {
            throw new ModeloInvalidoException('El archivo original ya no está en el servidor. Súbelo de nuevo.');
        }

        // Si el convertidor está apagado, la excepción de conexión sube tal cual: el trabajo se reintenta.
        $respuesta = $this->cliente(200)
            ->attach('archivo', $disco->readStream($modelo->ruta_original), basename($modelo->ruta_original))
            ->post('/convertir', [
                'max_triangulos' => (int) config('panal-ritmico.modelos_max_triangulos'),
                'max_textura'    => (int) config('panal-ritmico.modelos_max_textura'),
            ]);

        $estado = $respuesta->status();
        $detalle = $respuesta->json('detail');

        if ($estado === 401) {
            throw new ModeloInvalidoException('fabOS no tiene el token correcto para el convertidor (PANAL_CONVERTIDOR_TOKEN).');
        }
        if (in_array($estado, [413, 415, 422, 504], true)) {
            throw new ModeloInvalidoException(is_string($detalle) && $detalle !== '' ? $detalle : 'El convertidor no aceptó este archivo.');
        }

        $respuesta->throw(); // 429 (ocupado) o 5xx: el trabajo lo reintenta más tarde

        $bytes = $respuesta->body();
        if (strlen($bytes) < 20 || ! str_starts_with($bytes, 'glTF')) {
            throw new ModeloInvalidoException('El convertidor devolvió algo que no es un .glb.');
        }

        $resumen = json_decode(rawurldecode((string) $respuesta->header('X-Panal-Resumen')), true);
        $resumen = is_array($resumen) ? $resumen : [];

        return [
            'bytes'      => $bytes,
            'triangulos' => (int) ($resumen['triangulos'] ?? 0),
            'avisos'     => array_values(array_filter(array_map('strval', (array) ($resumen['avisos'] ?? [])))),
        ];
    }

    private function cliente(int $segundos): PendingRequest
    {
        $url = rtrim((string) config('panal-ritmico.convertidor_url'), '/');

        if ($url === '') {
            throw new ModeloInvalidoException('El convertidor de modelos todavía no está configurado (PANAL_CONVERTIDOR_URL).');
        }

        return Http::baseUrl($url)
            ->withToken((string) config('panal-ritmico.convertidor_token'))
            ->acceptJson()
            ->timeout($segundos);
    }
}
