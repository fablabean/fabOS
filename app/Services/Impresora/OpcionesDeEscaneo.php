<?php

namespace App\Services\Impresora;

use InvalidArgumentException;

/**
 * Lo que la persona eligió para escanear, ya revisado.
 *
 * Solo valores de una lista cerrada: nada de lo que llega del navegador va
 * tal cual a la impresora. Las listas salen de lo que la propia impresora
 * dice que sabe hacer (eSCL ScannerCapabilities de la HP Deskjet 4640):
 *
 *  · el vidrio llega a 1200 ppp y a 8,5 × 11,69 pulgadas (carta o A4);
 *  · el alimentador, a 600 ppp y a 8,5 × 14 (oficio), una cara, 35 hojas.
 */
final class OpcionesDeEscaneo
{
    public const ORIGENES = [
        'vidrio' => 'Vidrio (una hoja, una foto o un libro)',
        'alimentador' => 'Alimentador (varias hojas de una vez)',
    ];

    public const COLORES = [
        'color' => 'Color',
        'gris' => 'Blanco y negro (escala de grises)',
    ];

    /** ppp => etiqueta. 1200 solo en el vidrio. */
    public const RESOLUCIONES = [
        150 => '150 ppp · rápido, para leer en pantalla',
        200 => '200 ppp · documentos',
        300 => '300 ppp · buena calidad (recomendado)',
        600 => '600 ppp · alta, tarda más',
        1200 => '1200 ppp · máxima, solo vidrio y muy lento',
    ];

    public const FORMATOS = [
        'pdf' => 'PDF (un solo archivo con todas las hojas)',
        'jpg' => 'JPG (una imagen por hoja)',
        'png' => 'PNG (una imagen por hoja, sin pérdida)',
    ];

    /**
     * Tamaño => [ancho, alto] en trescientosavos de pulgada, que es la unidad
     * de eSCL. «Todo el vidrio» es para fotos o cosas que no son hojas.
     */
    public const TAMANOS = [
        'carta' => ['Carta', 2550, 3300],
        'a4' => ['A4', 2480, 3508],
        'oficio' => ['Oficio (solo alimentador)', 2550, 4200],
        'vidrio' => ['Todo el vidrio (fotos y objetos)', 2550, 3508],
    ];

    public function __construct(
        public readonly string $origen = 'vidrio',
        public readonly string $color = 'color',
        public readonly int $ppp = 300,
        public readonly string $formato = 'pdf',
        public readonly string $tamano = 'carta',
    ) {
        if (! isset(self::ORIGENES[$origen])) {
            throw new InvalidArgumentException('Origen no válido.');
        }
        if (! isset(self::COLORES[$color])) {
            throw new InvalidArgumentException('Color no válido.');
        }
        if (! isset(self::RESOLUCIONES[$ppp])) {
            throw new InvalidArgumentException('Resolución no válida.');
        }
        if (! isset(self::FORMATOS[$formato])) {
            throw new InvalidArgumentException('Formato no válido.');
        }
        if (! isset(self::TAMANOS[$tamano])) {
            throw new InvalidArgumentException('Tamaño no válido.');
        }
        if ($origen === 'alimentador' && $ppp > 600) {
            throw new InvalidArgumentException('El alimentador escanea hasta 600 ppp.');
        }
        if ($origen === 'alimentador' && $tamano === 'vidrio') {
            throw new InvalidArgumentException('«Todo el vidrio» es solo para el vidrio.');
        }
        if ($origen === 'vidrio' && $tamano === 'oficio') {
            throw new InvalidArgumentException('El tamaño oficio solo cabe por el alimentador.');
        }
    }

    /** @param array<string,mixed> $datos */
    public static function desde(array $datos): self
    {
        return new self(
            origen: (string) ($datos['origen'] ?? 'vidrio'),
            color: (string) ($datos['color'] ?? 'color'),
            ppp: (int) ($datos['ppp'] ?? 300),
            formato: (string) ($datos['formato'] ?? 'pdf'),
            tamano: (string) ($datos['tamano'] ?? 'carta'),
        );
    }

    /** @return array<string,string|int> */
    public function comoArreglo(): array
    {
        return [
            'origen' => $this->origen,
            'color' => $this->color,
            'ppp' => $this->ppp,
            'formato' => $this->formato,
            'tamano' => $this->tamano,
        ];
    }

    /** Lo que se le pide al escáner: él entrega PDF o JPEG; el PNG sale del JPEG. */
    public function formatoDelEscaner(): string
    {
        return $this->formato === 'pdf' ? 'application/pdf' : 'image/jpeg';
    }

    public function resumen(): string
    {
        return implode(' · ', [
            $this->origen === 'vidrio' ? 'Vidrio' : 'Alimentador',
            $this->color === 'color' ? 'Color' : 'Gris',
            $this->ppp . ' ppp',
            explode(' (', self::TAMANOS[$this->tamano][0])[0],
            strtoupper($this->formato),
        ]);
    }
}
