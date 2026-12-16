<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un modelo 3D (.glb) que puede reemplazar a un objeto de la pista del Panal Rítmico. */
class PanalModelo extends Model
{
    protected $table = 'panal_modelos';

    protected $fillable = ['user_id', 'nombre', 'archivo_nombre', 'ruta', 'tamano_bytes', 'triangulos', 'huella'];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'triangulos'   => 'integer',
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
