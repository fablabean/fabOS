<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una canción que alguien subió al Panal Rítmico para convertirla en nivel. */
class PanalCancion extends Model
{
    public const EN_COLA = 'en_cola';
    public const PROCESANDO = 'procesando';
    public const LISTO = 'listo';
    public const ERROR = 'error';

    protected $table = 'panal_canciones';

    protected $fillable = [
        'user_id', 'titulo', 'artista', 'archivo_nombre', 'tamano_bytes',
        'ruta_audio', 'ruta_nivel', 'estado', 'motivo', 'procesada_at',
        'procesador_id', 'detalle', 'bpm', 'duracion_seg',
    ];

    protected function casts(): array
    {
        return [
            'procesada_at' => UtcDateTime::class,
            'created_at'   => UtcDateTime::class,
            'updated_at'   => UtcDateTime::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Todavía le falta algo por hacer: la página debe seguir preguntando. */
    public function pendiente(): bool
    {
        return in_array($this->estado, [self::EN_COLA, self::PROCESANDO], true);
    }

    public function etiquetaDeEstado(): string
    {
        return match ($this->estado) {
            self::EN_COLA    => 'En cola',
            self::PROCESANDO => 'Procesando',
            self::LISTO      => 'Listo',
            default          => 'Con error',
        };
    }

    public function tamano(): string
    {
        $mb = $this->tamano_bytes / 1048576;

        return $mb >= 1
            ? number_format($mb, 1, ',', '.') . ' MB'
            : number_format($this->tamano_bytes / 1024, 0, ',', '.') . ' KB';
    }

    public function duracion(): ?string
    {
        return $this->duracion_seg === null
            ? null
            : intdiv($this->duracion_seg, 60) . ':' . str_pad((string) ($this->duracion_seg % 60), 2, '0', STR_PAD_LEFT);
    }

    /** La carpeta de esta canción en el disco: audio, pistas y nivel juntos. */
    public function carpeta(): string
    {
        return dirname($this->ruta_audio);
    }
}
