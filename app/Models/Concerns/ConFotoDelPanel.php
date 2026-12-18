<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Qué foto se enseña en las listas del panel: la más nueva.
 *
 * Un activo o insumo puede tener la foto de su ficha y las que se confirmaron
 * en Activo IA. Si se le acaba de tomar una, esa es la que se ve; si después
 * alguien cambia la de la ficha, vuelve a mandar la ficha. Nada se borra ni se
 * reemplaza: quitar una foto vinculada por error devuelve la anterior.
 *
 * Solo en el panel: la de Activo IA es una foto de trabajo, su enlace va
 * firmado y pide sesión. La tienda y la vitrina siguen con la de la ficha.
 */
trait ConFotoDelPanel
{
    protected static function bootConFotoDelPanel(): void
    {
        static::saving(function ($registro) {
            if ($registro->isDirty('photo_path')) {
                $registro->foto_puesta_el = now()->utc()->format('Y-m-d H:i:s');
            }
        });
    }

    /** @return array{url:string,deActivoIa:bool}|null */
    public function fotoDelPanel(): ?array
    {
        $deFicha = $this->photo_path
            ? ['url' => asset('storage/' . $this->photo_path), 'deActivoIa' => false]
            : null;

        // De la más reciente a la más vieja; las que perdieron su archivo se saltan.
        foreach ($this->fotosDeInventario->where('respaldo', false) as $foto) {
            if ($deFicha && ! $this->esMasNuevaQueLaFicha($foto->created_at)) {
                return $deFicha;
            }

            if ($enlace = $foto->enlace()) {
                return ['url' => url($enlace), 'deActivoIa' => true];
            }
        }

        if ($deFicha) {
            return $deFicha;
        }

        // Solo si no hay ninguna clara: la de respaldo (tapado, o la foto
        // completa de la repisa) no le quita el puesto a una buena.
        foreach ($this->fotosDeInventario->where('respaldo', true) as $foto) {
            if ($enlace = $foto->enlace()) {
                return ['url' => url($enlace), 'deActivoIa' => true];
            }
        }

        return null;
    }

    /** Con foto de ficha o de reconocimiento. La de respaldo no cuenta: se puede mejorar. */
    public function tieneFotoClara(): bool
    {
        return filled($this->photo_path)
            || $this->fotosDeInventario->where('respaldo', false)->contains(fn ($f) => $f->enlace() !== null);
    }

    private function esMasNuevaQueLaFicha(?Carbon $tomada): bool
    {
        return $tomada !== null && $this->foto_puesta_el !== null
            && $tomada->gt(Carbon::parse($this->foto_puesta_el, 'UTC'));
    }
}
