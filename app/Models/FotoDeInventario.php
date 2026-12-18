<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Una foto confirmada de un activo o insumo, con su huella.
 *
 * Es lo que permite reconocer el objeto la próxima vez. Va en el disco
 * privado: es una foto de trabajo, no la de la vitrina pública.
 */
class FotoDeInventario extends Model
{
    protected $table = 'fotos_de_inventario';

    protected $fillable = ['registro_type', 'registro_id', 'ruta', 'huella', 'modelo_huella', 'respaldo', 'user_id'];

    protected function casts(): array
    {
        return ['huella' => 'array', 'respaldo' => 'boolean'];
    }

    /** El enlace firmado y relativo a la miniatura; null si ya no está el archivo. */
    public function enlace(): ?string
    {
        $mini = preg_replace('/\.jpg$/', '.mini.jpg', $this->ruta);
        $ruta = Storage::disk('local')->exists($mini) ? $mini : $this->ruta;

        if (! Storage::disk('local')->exists($ruta)) {
            return null;
        }

        return URL::temporarySignedRoute('activo-ia.foto', now()->addDay(), ['ruta' => $ruta], absolute: false);
    }

    public function registro(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
