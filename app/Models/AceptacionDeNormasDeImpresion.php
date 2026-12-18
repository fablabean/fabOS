<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Constancia de que una persona aceptó las normas de uso de la impresora
 * (App\Services\Impresora\NormasDeUso), en una versión concreta.
 *
 * Solo se crea; no se edita ni se borra desde la aplicación.
 */
class AceptacionDeNormasDeImpresion extends Model
{
    protected $table = 'aceptaciones_de_normas_de_impresion';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'version', 'ip', 'navegador'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
