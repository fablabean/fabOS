<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una solicitud a la multifuncional del laboratorio: imprimir o escanear.
 *
 * La impresora hace una cosa a la vez —si imprime y se le pide escanear,
 * responde «ocupado»—, así que todas las solicitudes pasan por una cola y
 * este registro cuenta en qué punto va cada una.
 *
 * Quién la ve: su dueño, y el equipo desde el panel. Nadie más, ni siquiera
 * conociendo el código: detrás hay un documento de alguien.
 */
class TrabajoDeImpresion extends Model
{
    use HasUlids;

    protected $table = 'trabajos_de_impresion';

    public const TIPO_IMPRIMIR = 'imprimir';
    public const TIPO_ESCANEAR = 'escanear';

    public const RECIBIDO = 'recibido';
    public const CONVIRTIENDO = 'convirtiendo';
    public const EN_COLA = 'en_cola';
    public const IMPRIMIENDO = 'imprimiendo';
    public const ESCANEANDO = 'escaneando';
    public const COMPLETADO = 'completado';
    public const ERROR = 'error';
    public const CANCELADO = 'cancelado';

    /** Cómo se le cuenta cada estado a quien hizo la solicitud. */
    public const ESTADOS = [
        self::RECIBIDO => 'Recibido',
        self::CONVIRTIENDO => 'Preparando el documento',
        self::EN_COLA => 'En cola',
        self::IMPRIMIENDO => 'Imprimiendo',
        self::ESCANEANDO => 'Escaneando',
        self::COMPLETADO => 'Listo',
        self::ERROR => 'No se pudo',
        self::CANCELADO => 'Cancelado',
    ];

    /** Los que ya no van a cambiar. */
    public const TERMINADOS = [self::COMPLETADO, self::ERROR, self::CANCELADO];

    protected $fillable = [
        'user_id', 'tipo', 'estado', 'opciones',
        'archivo', 'nombre_original', 'mime', 'tamano', 'paginas',
        'resultados', 'mensaje', 'detalle',
        'iniciado_at', 'terminado_at', 'archivos_borrados_at',
    ];

    protected function casts(): array
    {
        return [
            'opciones' => 'array',
            'resultados' => 'array',
            'tamano' => 'integer',
            'paginas' => 'integer',
            'iniciado_at' => 'datetime',
            'terminado_at' => 'datetime',
            'archivos_borrados_at' => 'datetime',
        ];
    }

    /** El ulid va en `codigo`; el id sigue siendo el número de siempre. */
    public function uniqueIds(): array
    {
        return ['codigo'];
    }

    /** Las direcciones llevan el código, nunca el id. */
    public function getRouteKeyName(): string
    {
        return 'codigo';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeDe($query, User $user)
    {
        return $query->where('user_id', $user->id);
    }

    public function scopePendientes($query)
    {
        return $query->whereNotIn('estado', self::TERMINADOS);
    }

    /**
     * Si esta persona puede ver la solicitud y bajar lo que produjo.
     *
     * Solo su dueño. El equipo la ve desde el panel, con los permisos de la
     * matriz; aquí, en la cuenta de cada persona, no hay excepciones.
     */
    public function laPuedeVer(?User $user): bool
    {
        return $user !== null
            && $user->id === $this->user_id
            && $user->puedeUsarLaImpresora();
    }

    /** Hasta cuándo se pueden descargar los archivos; null si no hay qué descargar. */
    public function archivosDisponiblesHasta(): ?\Illuminate\Support\Carbon
    {
        if (! $this->resultados && ! $this->archivo) {
            return null;
        }

        return ($this->terminado_at ?? $this->created_at)
            ?->copy()->addHours(config('fabos.impresora.horas_archivos'));
    }

    /**
     * Borra del disco todo lo de esta solicitud (lo subido y lo escaneado).
     *
     * El registro se queda —quién, cuándo, cuántas hojas— pero sin las rutas:
     * el laboratorio no se queda con los documentos de nadie.
     */
    public function borrarArchivos(): void
    {
        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('impresion/' . $this->codigo);

        $this->forceFill([
            'archivo' => null,
            'resultados' => null,
            'archivos_borrados_at' => now(),
        ])->save();
    }

    public function estaTerminado(): bool
    {
        return in_array($this->estado, self::TERMINADOS, true);
    }

    public function etiquetaDelEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
