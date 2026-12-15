<?php

namespace App\Models\Iot;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Un texto o una imagen que fabOS pone en un panel de LEDs, con su horario. */
class ElementoDePanelLed extends Model
{
    protected $table = 'elementos_panel_led';

    protected $fillable = [
        'panel_led_id', 'tipo', 'texto', 'imagen_path', 'color', 'fondo',
        'duracion', 'activo', 'desde_at', 'hasta_at', 'orden', 'medio',
    ];

    public const TIPOS = ['texto' => 'Texto', 'imagen' => 'Imagen', 'reloj' => 'Reloj y fecha'];

    /** Lo que el panel sabe mostrar. */
    public const EXTENSIONES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'duracion' => 'integer',
            'orden' => 'integer',
            'desde_at' => UtcDateTime::class,
            'hasta_at' => UtcDateTime::class,
        ];
    }

    public function panel(): BelongsTo
    {
        return $this->belongsTo(PanelLed::class, 'panel_led_id');
    }

    /** El nombre con que el puente guarda la imagen en el panel: solo suyo. */
    public function archivoEnElPanel(): ?string
    {
        $ext = strtolower(pathinfo((string) $this->imagen_path, PATHINFO_EXTENSION));

        return in_array($ext, self::EXTENSIONES, true) ? "fabos-{$this->id}.{$ext}" : null;
    }

    public function tieneImagen(): bool
    {
        return $this->archivoEnElPanel() !== null && Storage::disk('public')->exists($this->imagen_path);
    }

    public function estaActivo(Carbon $ahora): bool
    {
        if (! $this->activo) {
            return false;
        }

        if ($this->desde_at && $this->desde_at->gt($ahora)) {
            return false;
        }

        if ($this->hasta_at && $this->hasta_at->lte($ahora)) {
            return false;
        }

        return match ($this->tipo) {
            'texto' => filled($this->texto),
            'reloj' => true,
            default => filled($this->medio) || $this->tieneImagen(),
        };
    }

    /** @return array<string,mixed> */
    public function paraElPanel(): array
    {
        $base = ['id' => "fabos-{$this->id}", 'tipo' => $this->tipo, 'duracion' => (int) $this->duracion];

        if ($this->tipo === 'texto') {
            return $base + ['texto' => (string) $this->texto, 'color' => $this->color, 'fondo' => $this->fondo];
        }

        if ($this->tipo === 'reloj') {
            return $base + ['color' => $this->color];
        }

        // Una imagen que ya está en la biblioteca del panel: no hay nada que subir.
        if (filled($this->medio)) {
            return $base + ['medio' => $this->medio];
        }

        $disco = Storage::disk('public');

        return $base + [
            'archivo' => $this->archivoEnElPanel(),
            'md5' => md5($disco->get($this->imagen_path)),
            'bytes' => $disco->size($this->imagen_path),
        ];
    }
}
