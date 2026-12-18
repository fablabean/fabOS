<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dentro de un tema: el modelo que reemplaza a un objeto de la pista y sus ajustes. */
class PanalTemaModelo extends Model
{
    protected $table = 'panal_tema_modelos';

    protected $fillable = ['panal_tema_id', 'panal_modelo_id', 'rol', 'escala', 'rot_x', 'rot_y', 'rot_z', 'altura', 'girar', 'tenir'];

    protected function casts(): array
    {
        return [
            'escala' => 'float',
            'rot_x'  => 'float',
            'rot_y'  => 'float',
            'rot_z'  => 'float',
            'altura' => 'float',
            'girar'  => 'float',
            'tenir'  => 'boolean',
        ];
    }

    public function tema(): BelongsTo
    {
        return $this->belongsTo(PanalTema::class, 'panal_tema_id');
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(PanalModelo::class, 'panal_modelo_id');
    }
}
