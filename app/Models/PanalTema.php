<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Un tema de pista: qué modelo reemplaza a cada objeto (abejas, espinas, bombas).
 * El jugador lo elige en el menú del juego; lo que no tenga modelo se ve como siempre.
 */
class PanalTema extends Model
{
    /** Los objetos de la pista que se pueden reemplazar, con su nombre para la página. Igual que RolTema en el juego. */
    public const ROLES = [
        'normal' => 'Abeja normal',
        'larga'  => 'Abeja larga',
        'bonus'  => 'Abeja bonus',
        'vida'   => 'Abeja de vida',
        'espina' => 'Espina',
        'bomba'  => 'Bomba',
    ];

    protected $table = 'panal_temas';

    protected $fillable = ['user_id', 'nombre', 'oculto'];

    protected function casts(): array
    {
        return [
            'oculto'     => 'boolean',
            'descargas'  => 'integer',
            'ultima_descarga' => UtcDateTime::class,
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function objetos(): HasMany
    {
        return $this->hasMany(PanalTemaModelo::class, 'panal_tema_id');
    }

    /**
     * Anota que las gafas descargaron el escenario. Va directo a la base para no tocar
     * `updated_at` (es la fecha de la última modificación que ve la persona).
     */
    public function registrarDescarga(): void
    {
        static::query()->whereKey($this->getKey())->toBase()->update([
            'descargas'       => DB::raw('descargas + 1'),
            'ultima_descarga' => now()->utc()->format('Y-m-d H:i:s'),
        ]);
    }

    /** El juego solo lo ofrece si no está oculto y reemplaza al menos un objeto. */
    public function visibleEnJuego(): bool
    {
        return ! $this->oculto && $this->objetos->isNotEmpty();
    }

    /**
     * Lo que el juego guarda como tema.json (TemaPista.DatosTema en Unity): nombre y,
     * por cada objeto reemplazado, el archivo y sus ajustes.
     */
    public function datosParaJuego(): array
    {
        return [
            'nombre'  => $this->nombre,
            'modelos' => $this->objetos
                ->sortBy(fn (PanalTemaModelo $o) => array_search($o->rol, array_keys(self::ROLES), true))
                ->map(fn (PanalTemaModelo $o) => [
                    'rol'     => $o->rol,
                    'archivo' => $o->modelo->archivoEnGafas(),
                    'escala'  => (float) $o->escala,
                    'rotX'    => (float) $o->rot_x,
                    'rotY'    => (float) $o->rot_y,
                    'rotZ'    => (float) $o->rot_z,
                    'altura'  => (float) $o->altura,
                    'girar'   => (float) $o->girar,
                    'tenir'   => (bool) $o->tenir,
                ])
                ->values()
                ->all(),
        ];
    }

    /** Cambia si cambia cualquier cosa que el juego descarga: así sabe cuándo volver a bajarlo. */
    public function version(): string
    {
        return substr(sha1(json_encode($this->datosParaJuego())), 0, 12);
    }
}
