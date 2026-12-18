<?php

namespace App\Models;

use App\Models\Iot\Pantalla;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Un piso de un edificio y su plano isométrico: la imagen tal cual y su
 * versión en boceto, sobre la que se ubica cada pantalla con un punto.
 */
class Piso extends Model
{
    protected $fillable = ['edificio_id', 'nombre', 'nivel'];

    protected function casts(): array
    {
        return ['nivel' => 'integer', 'ancho' => 'integer', 'alto' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Piso $p) => Storage::disk('local')->deleteDirectory("pisos/{$p->id}"));
    }

    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class);
    }

    public function pantallas(): HasMany
    {
        return $this->hasMany(Pantalla::class);
    }

    /** «Fundadores · Piso 3». */
    public function nombreCompleto(): string
    {
        return ($this->edificio?->nombre ? $this->edificio->nombre . ' · ' : '') . $this->nombre;
    }

    public function tienePlano(): bool
    {
        return $this->boceto !== null;
    }

    /** La imagen del plano: «boceto» o «foto». La versión en la URL evita ver una vieja de caché. */
    public function urlDelPlano(string $version = 'boceto'): ?string
    {
        if (! $this->tienePlano()) {
            return null;
        }

        return route('pisos.plano', ['piso' => $this, 'version' => $version === 'foto' ? 'foto' : 'boceto', 'v' => $this->updated_at?->timestamp]);
    }

    /**
     * Los pisos para elegir, agrupados por edificio.
     *
     * @return array<string, array<int, string>>
     */
    public static function opcionesPorEdificio(): array
    {
        return static::query()
            ->with('edificio')
            ->get()
            ->sortBy(fn (Piso $p) => sprintf('%s|%05d|%s', $p->edificio?->nombre, $p->nivel + 1000, $p->nombre))
            ->groupBy(fn (Piso $p) => $p->edificio?->nombre ?? 'Sin edificio')
            ->map(fn ($pisos) => $pisos->mapWithKeys(fn (Piso $p) => [$p->id => $p->nombre])->all())
            ->all();
    }
}
