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
        'procesador_id', 'detalle', 'bpm', 'duracion_seg', 'portada_url', 'portada_ruta', 'fase', 'oculta', 'regenerando', 'huella',
    ];

    protected function casts(): array
    {
        return [
            'oculta'       => 'boolean',
            'regenerando'  => 'boolean',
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

    /** La portada que se muestra: la propia (si el equipo subió una) o la de Spotify. */
    public function portadaSrc(): ?string
    {
        if (filled($this->portada_ruta)) {
            return route('panal.portada', ['cancion' => $this->id, 'v' => $this->updated_at?->getTimestamp()]);
        }

        return $this->portada_url ?: null;
    }

    /** A la vista del juego: lista (o regenerándose, con sus niveles anteriores) y no oculta. */
    public function visibleEnJuego(): bool
    {
        return ($this->estado === self::LISTO || $this->regenerando) && ! $this->oculta;
    }

    public function etiquetaDeEstado(): string
    {
        if ($this->oculta && $this->estado === self::LISTO) {
            return 'Oculta';
        }

        if ($this->regenerando && $this->pendiente()) {
            return 'Regenerando';
        }

        return match ($this->estado) {
            self::EN_COLA    => 'En cola',
            self::PROCESANDO => 'Procesando',
            self::LISTO      => 'Listo',
            default          => 'Con error',
        };
    }

    /**
     * Cómo va: porcentaje y paso (0 al 3 en «En fila, Separando, Generando, Listo»).
     *
     * @return array{porcentaje:int, paso:int, texto:string}
     */
    public function progreso(): array
    {
        if ($this->estado === self::LISTO) {
            return ['porcentaje' => 100, 'paso' => 3, 'texto' => 'Lista para jugar'];
        }

        if ($this->estado === self::EN_COLA) {
            return ['porcentaje' => 8, 'paso' => 0, 'texto' => 'Esperando su turno en la fila'];
        }

        return match ($this->fase) {
            'enviada'   => ['porcentaje' => 20, 'paso' => 0, 'texto' => 'Enviada al procesador'],
            'espera'    => ['porcentaje' => 25, 'paso' => 0, 'texto' => 'Esperando turno en el procesador'],
            'separando' => ['porcentaje' => 50, 'paso' => 1, 'texto' => 'Separando batería, bajo, guitarra y voz'],
            'generando' => ['porcentaje' => 80, 'paso' => 2, 'texto' => 'Generando los niveles Normal y Difícil'],
            default     => ['porcentaje' => 30, 'paso' => 0, 'texto' => $this->detalle ?: 'Procesando'],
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
