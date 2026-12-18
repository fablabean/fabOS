<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un modelo 3D (.glb) que puede reemplazar a un objeto de la pista del Panal Rítmico.
 *
 * Un .glb subido queda «listo» al instante. Un modelo en otro formato (FBX, OBJ, .blend…)
 * pasa por «en cola» y «convirtiendo» hasta que el convertidor entrega su .glb; solo los
 * «listo» tienen archivo y se pueden usar en un tema.
 */
class PanalModelo extends Model
{
    public const EN_COLA = 'en_cola';
    public const CONVIRTIENDO = 'convirtiendo';
    public const LISTO = 'listo';
    public const ERROR = 'error';

    protected $table = 'panal_modelos';

    protected $fillable = [
        'user_id', 'nombre', 'archivo_nombre', 'formato_origen', 'ruta', 'ruta_original', 'tamano_bytes',
        'triangulos', 'huella', 'estado', 'motivo', 'detalle', 'avisos', 'reconvirtiendo',
    ];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'triangulos'   => 'integer',
            'reconvirtiendo' => 'boolean',
            'created_at'   => UtcDateTime::class,
            'updated_at'   => UtcDateTime::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Los objetos de pista (en algún tema) que usan este modelo. */
    public function usos(): HasMany
    {
        return $this->hasMany(PanalTemaModelo::class, 'panal_modelo_id');
    }

    /** Con su .glb listo: los únicos que se pueden poner en un tema. */
    public function scopeListos(Builder $query): Builder
    {
        return $query->where('estado', self::LISTO);
    }

    public function listo(): bool
    {
        return $this->estado === self::LISTO;
    }

    /** Todavía se está convirtiendo: la página debe seguir preguntando. */
    public function pendiente(): bool
    {
        return in_array($this->estado, [self::EN_COLA, self::CONVIRTIENDO], true) || $this->reconvirtiendo;
    }

    /** Lo que la página compara para saber si el modelo cambió (una reconversión no cambia `estado`). */
    public function estadoVisible(): string
    {
        return $this->reconvirtiendo ? 'reconvirtiendo' : (string) $this->estado;
    }

    /** ¿Se le pueden añadir texturas? Necesita su archivo original y que no haya otra pasada en curso. */
    public function aceptaTexturas(): bool
    {
        return $this->listo() && $this->convertido() && filled($this->ruta_original) && ! $this->reconvirtiendo;
    }

    /** Se subió en otro formato y se convirtió (o se está convirtiendo) a .glb. */
    public function convertido(): bool
    {
        return filled($this->formato_origen) && $this->formato_origen !== 'glb';
    }

    /** Cosas que revisar de un modelo ya convertido (una por línea en la base). */
    public function listaDeAvisos(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $this->avisos))));
    }

    /** Nombre del archivo dentro de la carpeta del tema en las gafas. */
    public function archivoEnGafas(): string
    {
        return 'modelo_' . $this->id . '_' . substr($this->huella, 0, 8) . '.glb';
    }

    public function tamanoLegible(): string
    {
        $kb = $this->tamano_bytes / 1024;

        return $kb >= 1024 ? number_format($kb / 1024, 1, ',', '.') . ' MB' : number_format($kb, 0, ',', '.') . ' KB';
    }
}
