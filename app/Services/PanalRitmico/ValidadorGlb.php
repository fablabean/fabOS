<?php

namespace App\Services\PanalRitmico;

/**
 * Revisa un .glb (glTF 2.0 binario) antes de aceptarlo como modelo de la pista.
 *
 * Lo que el juego del Quest puede cargar sin sorpresas:
 * - un solo archivo: buffers e imágenes dentro del .glb (nada de archivos ni enlaces aparte);
 * - sin compresiones que el juego no trae (Draco, meshopt, texturas KTX2/Basis);
 * - al menos una malla y no más triángulos que el límite (un objeto de la pista se repite
 *   muchas veces en pantalla y el Quest lo nota).
 *
 * Devuelve un resumen (triángulos, mallas, materiales, texturas) o lanza
 * ModeloInvalidoException con un mensaje que se puede mostrar tal cual.
 */
class ValidadorGlb
{
    /** Extensiones que el juego entiende; si el archivo *exige* otra, no se puede cargar. */
    private const EXTENSIONES_ADMITIDAS = [
        'KHR_materials_unlit',
        'KHR_texture_transform',
        'KHR_mesh_quantization',
        'KHR_materials_emissive_strength',
        'KHR_materials_variants',
    ];

    /** @return array{triangulos:int, mallas:int, materiales:int, texturas:int} */
    public function revisar(string $bytes, int $maxTriangulos): array
    {
        $json = $this->leerJson($bytes);

        $version = (string) data_get($json, 'asset.version', '');
        if (! str_starts_with($version, '2.')) {
            throw new ModeloInvalidoException('El modelo es glTF ' . ($version ?: 'desconocido') . '; se necesita glTF 2.0.');
        }

        foreach ((array) ($json['extensionsRequired'] ?? []) as $ext) {
            if (! in_array($ext, self::EXTENSIONES_ADMITIDAS, true)) {
                throw new ModeloInvalidoException($this->mensajeExtension((string) $ext));
            }
        }

        foreach ((array) ($json['buffers'] ?? []) as $i => $buffer) {
            if (isset($buffer['uri'])) {
                throw new ModeloInvalidoException('El modelo usa un archivo aparte para sus datos («' . $this->corto($buffer['uri']) . '»). Expórtalo como .glb con todo dentro (en Blender: formato «glTF Binary»).');
            }
        }

        foreach ((array) ($json['images'] ?? []) as $imagen) {
            if (! isset($imagen['bufferView'])) {
                throw new ModeloInvalidoException('El modelo usa una textura en un archivo aparte' . (isset($imagen['uri']) ? ' («' . $this->corto($imagen['uri']) . '»)' : '') . '. Expórtalo como .glb con las texturas dentro.');
            }
            $tipo = (string) ($imagen['mimeType'] ?? '');
            if (! in_array($tipo, ['image/png', 'image/jpeg'], true)) {
                throw new ModeloInvalidoException('Una textura del modelo es ' . ($tipo ?: 'de un tipo desconocido') . '; el juego solo lee PNG o JPG.');
            }
        }

        $mallas = (array) ($json['meshes'] ?? []);
        if ($mallas === []) {
            throw new ModeloInvalidoException('El archivo no tiene ninguna malla: no hay nada que mostrar.');
        }

        $triangulos = $this->contarTriangulos($json);
        if ($triangulos === 0) {
            throw new ModeloInvalidoException('El modelo no tiene triángulos (¿solo puntos o líneas?).');
        }
        if ($triangulos > $maxTriangulos) {
            throw new ModeloInvalidoException(sprintf(
                'El modelo tiene %s triángulos y el máximo es %s. Simplifícalo (en Blender: modificador «Decimate») y vuelve a subirlo.',
                number_format($triangulos, 0, ',', '.'),
                number_format($maxTriangulos, 0, ',', '.'),
            ));
        }

        return [
            'triangulos' => $triangulos,
            'mallas'     => count($mallas),
            'materiales' => count((array) ($json['materials'] ?? [])),
            'texturas'   => count((array) ($json['images'] ?? [])),
        ];
    }

    /** Cabecera de 12 bytes y primer bloque (JSON), según la especificación de GLB. */
    private function leerJson(string $bytes): array
    {
        if (strlen($bytes) < 20 || substr($bytes, 0, 4) !== 'glTF') {
            throw new ModeloInvalidoException('El archivo no es un modelo .glb (glTF binario). Si tienes .gltf, .fbx u .obj, conviértelo a .glb.');
        }

        ['version' => $version, 'largo' => $largo] = unpack('Vversion/Vlargo', substr($bytes, 4, 8));
        if ($version !== 2) {
            throw new ModeloInvalidoException('El .glb es de la versión ' . $version . '; se necesita la versión 2.');
        }
        if ($largo !== strlen($bytes)) {
            throw new ModeloInvalidoException('El archivo .glb está incompleto o dañado.');
        }

        ['largo' => $largoJson, 'tipo' => $tipo] = unpack('Vlargo/Vtipo', substr($bytes, 12, 8));
        if ($tipo !== 0x4E4F534A || $largoJson <= 0 || 20 + $largoJson > strlen($bytes)) {
            throw new ModeloInvalidoException('El archivo .glb está dañado (no se encuentra su descripción).');
        }

        $json = json_decode(substr($bytes, 20, $largoJson), true);
        if (! is_array($json)) {
            throw new ModeloInvalidoException('El archivo .glb está dañado (su descripción no se puede leer).');
        }

        return $json;
    }

    /**
     * Triángulos que se dibujan: se recorre la escena (una malla usada por varios nodos cuenta
     * varias veces, como en el juego). Si el archivo no trae escena, se suman las mallas.
     */
    private function contarTriangulos(array $json): int
    {
        $porMalla = [];
        foreach ((array) ($json['meshes'] ?? []) as $i => $malla) {
            $porMalla[$i] = 0;
            foreach ((array) ($malla['primitives'] ?? []) as $p) {
                $porMalla[$i] += $this->triangulosDe($p, (array) ($json['accessors'] ?? []));
            }
        }

        $nodos = (array) ($json['nodes'] ?? []);
        $escena = $json['scenes'][$json['scene'] ?? 0] ?? null;
        if ($escena === null || $nodos === []) {
            return array_sum($porMalla);
        }

        $total = 0;
        $pendientes = array_values((array) ($escena['nodes'] ?? []));
        $vistos = 0;
        while ($pendientes !== [] && $vistos++ < 10000) {
            $n = $nodos[array_pop($pendientes)] ?? null;
            if ($n === null) {
                continue;
            }
            if (isset($n['mesh'])) {
                $total += $porMalla[$n['mesh']] ?? 0;
            }
            foreach ((array) ($n['children'] ?? []) as $hijo) {
                $pendientes[] = $hijo;
            }
        }

        return $total;
    }

    private function triangulosDe(array $primitiva, array $accesores): int
    {
        $modo = (int) ($primitiva['mode'] ?? 4);
        $indice = $primitiva['indices'] ?? ($primitiva['attributes']['POSITION'] ?? null);
        $n = $indice === null ? 0 : (int) ($accesores[$indice]['count'] ?? 0);

        return match ($modo) {
            4       => intdiv($n, 3),          // triángulos
            5, 6    => max(0, $n - 2),         // tira o abanico
            default => 0,                      // puntos o líneas: no cuentan
        };
    }

    private function mensajeExtension(string $ext): string
    {
        return match ($ext) {
            'KHR_draco_mesh_compression' => 'El modelo está comprimido con Draco y el juego no lo puede leer. Expórtalo sin compresión (en Blender: desmarca «Compression»).',
            'EXT_meshopt_compression'    => 'El modelo está comprimido con meshopt y el juego no lo puede leer. Expórtalo sin compresión.',
            'KHR_texture_basisu'         => 'Las texturas del modelo están en KTX2/Basis y el juego no las lee. Usa texturas PNG o JPG.',
            default                      => 'El modelo necesita la extensión «' . $ext . '», que el juego no tiene. Expórtalo como glTF 2.0 básico.',
        };
    }

    private function corto(mixed $uri): string
    {
        $uri = (string) $uri;

        return str_starts_with($uri, 'data:') ? 'datos incrustados en texto' : mb_strimwidth($uri, 0, 60, '…');
    }
}
