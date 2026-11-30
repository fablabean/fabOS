<?php

namespace App\Services\Impresora;

/**
 * Cómo está la multifuncional, en palabras para quien la va a usar.
 *
 * Los avisos llegan en el idioma de HP (LEDM); aquí se traducen. Algunos no
 * impiden escanear —el de los cartuchos recargados, por ejemplo—, así que no
 * todo aviso se muestra como error.
 */
final class EstadoDeLaImpresora
{
    /** Avisos de HP que vale la pena contar, y cómo decirlos. */
    private const AVISOS = [
        'doorOpen' => 'Hay una puerta o tapa abierta.',
        'closeDoorOrCover' => 'Hay una puerta o tapa abierta.',
        'jammed' => 'Hay papel atascado.',
        'trayEmptyOrOpen' => 'La bandeja de papel está vacía o abierta.',
        'outOfPaper' => 'No hay papel.',
        'cartridgeMissing' => 'Falta un cartucho.',
        'inkSystemFailure' => 'Falla en el sistema de tinta.',
    ];

    /** @param list<string> $avisos */
    public function __construct(
        public readonly bool $conectada,
        public readonly bool $escanerLibre = false,
        public readonly bool $alimentadorConHojas = false,
        public readonly array $avisos = [],
        public readonly bool $configurada = true,
    ) {}

    /** Para guardarlo en el caché, que solo acepta datos simples. */
    public function comoArreglo(): array
    {
        return [
            'conectada' => $this->conectada,
            'escanerLibre' => $this->escanerLibre,
            'alimentadorConHojas' => $this->alimentadorConHojas,
            'avisos' => $this->avisos,
            'configurada' => $this->configurada,
        ];
    }

    public static function desdeArreglo(array $datos): self
    {
        return new self(
            conectada: (bool) ($datos['conectada'] ?? false),
            escanerLibre: (bool) ($datos['escanerLibre'] ?? false),
            alimentadorConHojas: (bool) ($datos['alimentadorConHojas'] ?? false),
            avisos: array_values(array_filter((array) ($datos['avisos'] ?? []), 'is_string')),
            configurada: (bool) ($datos['configurada'] ?? true),
        );
    }

    public static function sinConexion(): self
    {
        return new self(conectada: false);
    }

    public static function sinConfigurar(): self
    {
        return new self(conectada: false, configurada: false);
    }

    /** La frase corta que va en la cabecera de la página. */
    public function titulo(): string
    {
        return match (true) {
            ! $this->configurada => 'Sin configurar',
            ! $this->conectada => 'Sin conexión',
            ! $this->escanerLibre => 'Ocupada',
            default => 'Lista',
        };
    }

    /** verde, ambar o rojo: el color del punto de estado. */
    public function tono(): string
    {
        return match (true) {
            ! $this->conectada => 'rojo',
            ! $this->escanerLibre || $this->avisosParaMostrar() !== [] => 'ambar',
            default => 'verde',
        };
    }

    /** @return list<string> */
    public function avisosParaMostrar(): array
    {
        $dichos = [];

        foreach ($this->avisos as $aviso) {
            if (isset(self::AVISOS[$aviso])) {
                $dichos[] = self::AVISOS[$aviso];
            }
        }

        return array_values(array_unique($dichos));
    }
}
