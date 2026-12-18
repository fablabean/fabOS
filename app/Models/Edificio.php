<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un edificio de la Universidad, con el plano de cada uno de sus pisos. */
class Edificio extends Model
{
    protected $fillable = ['nombre'];

    public function pisos(): HasMany
    {
        return $this->hasMany(Piso::class)->orderBy('nivel')->orderBy('nombre');
    }
}
