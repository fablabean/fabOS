<?php

namespace App\Models\Iot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Un panel de LEDs del laboratorio (docs/PANEL-LED.md).
 *
 * Vive en la red local: fabOS no puede hablarle. Un programa en su Raspberry
 * pregunta aquí qué debe mostrarse y lo aplica; fabOS solo decide qué toca
 * ahora y se entera de si quedó puesto.
 */
class PanelLed extends Model
{
    protected $table = 'paneles_led';

    protected $fillable = ['nombre', 'activo', 'brillo', 'brillos', 'solo_panel', 'orden_lista'];

    protected $hidden = ['clave_hash'];

    /** Sin noticias del puente en tanto tiempo, el panel se da por sin señal. */
    public const SIN_SENAL_MIN = 5;

    protected function casts(): array
    {
        return [
            'activo' => 'boolean', 'visto_at' => 'datetime', 'vista_at' => 'datetime', 'vista_pedida_at' => 'datetime',
            'brillos' => 'array', 'reportado' => 'array', 'biblioteca' => 'array', 'orden_lista' => 'array', 'borrar_medios' => 'array', 'subir_medios' => 'array', 'quitar_items' => 'array',
        ];
    }

    public function elementos(): HasMany
    {
        return $this->hasMany(ElementoDePanelLed::class)->orderBy('orden')->orderBy('id');
    }

    /** La clave nueva, que se ve una sola vez; la anterior deja de servir. */
    public function generarClave(): string
    {
        $clave = 'led_' . Str::random(44);
        $this->forceFill(['clave_hash' => hash('sha256', $clave)])->save();

        return $clave;
    }

    public static function porClave(?string $clave): ?self
    {
        return filled($clave) ? static::where('clave_hash', hash('sha256', $clave))->first() : null;
    }

    /**
     * Lo que debe mostrar el panel en ese momento, ya decidido: el puente no
     * sabe de horarios.
     *
     * @return list<array<string,mixed>>
     */
    public function lista(?Carbon $ahora = null): array
    {
        $ahora ??= now();

        return $this->elementos->filter(fn (ElementoDePanelLed $e) => $e->estaActivo($ahora))
            ->map(fn (ElementoDePanelLed $e) => $e->paraElPanel())
            ->values()
            ->all();
    }

    /** La huella de la lista: si no cambia, el panel no hay que tocarlo. */
    public static function huellaDe(array $lista): string
    {
        return md5(json_encode($lista, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Los ajustes que fabOS manda (brillo, paneles), o null si no maneja ninguno.
     * Cambia la huella y el puente los aplica una vez; si alguien los cambia a
     * mano en el panel, no se pisan hasta que fabOS cambie algo.
     *
     * @return array<string,mixed>|null
     */
    public function ajustes(): ?array
    {
        $brillos = collect($this->brillos ?? [])->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v) => (int) $v)->values();

        $ajustes = array_filter([
            'brillo' => $this->brillo,
            'brillos' => $brillos->count() === 4 ? $brillos->all() : null,
            'solo_panel' => $this->solo_panel,
        ], fn ($v) => $v !== null);

        return $ajustes === [] ? null : $ajustes + ['huella' => md5(json_encode($ajustes))];
    }

    /** El orden pedido para la lista del panel, con su huella; null si fabOS no lo maneja. */
    public function orden(): ?array
    {
        $ids = array_values(array_filter(array_column($this->orden_lista ?? [], 'id')));

        return $ids === [] ? null : ['ids' => $ids, 'huella' => md5(json_encode($ids))];
    }

    /** Si una imagen de la biblioteca la usa algún elemento de la lista: esa no se borra. */
    public function medioEnUso(string $nombre): bool
    {
        return collect($this->listaDelPanel())->contains(fn ($i) => ($i['tipo'] ?? '') === 'image' && ($i['nombre'] ?? '') === $nombre);
    }

    /**
     * Quita de la lista lo que ya no está en el orden enviado: lo que el panel ya tenía se le
     * pide al puente; lo de fabOS se borra aquí. Devuelve cuántos.
     *
     * @param list<string> $conservar ids que se quedan
     */
    public function quitarDeLaLista(array $conservar): int
    {
        $quitados = collect($this->listaDelPanel())->pluck('id')->map(fn ($id) => (string) $id)->diff($conservar)->values();
        $propios = $quitados->filter(fn ($id) => str_starts_with($id, 'fabos-'));
        $ajenos = $quitados->reject(fn ($id) => str_starts_with($id, 'fabos-'))->values();

        $this->elementos()->whereIn('id', $propios->map(fn ($id) => (int) substr($id, 6))->all())->get()->each->delete();

        $reportado = $this->reportado ?? [];
        $reportado['lista'] = collect($reportado['lista'] ?? [])->reject(fn ($i) => $quitados->contains((string) $i['id']))->values()->all();

        $this->forceFill([
            'quitar_items' => $ajenos->merge($this->quitar_items ?? [])->unique()->values()->all(),
            'reportado' => $reportado,
        ])->save();

        return $quitados->count();
    }

    /** Un nombre que el panel acepta tal cual: sin espacios ni rarezas. */
    public static function nombreDeMedio(string $nombre): string
    {
        return trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $nombre), '.-') ?: 'imagen';
    }

    /** Deja un archivo ya guardado en fabOS esperando a que el puente lo suba a la biblioteca del panel. */
    public function pedirSubirMedio(string $path): string
    {
        $nombre = static::nombreDeMedio(basename($path));
        $cola = collect($this->subir_medios ?? [])->reject(fn ($s) => $s['nombre'] === $nombre)->push(['nombre' => $nombre, 'path' => $path]);
        $this->forceFill(['subir_medios' => $cola->values()->all()])->save();

        return $nombre;
    }

    /** Pide borrar un archivo de la biblioteca del panel. */
    public function pedirBorrarMedio(string $nombre): bool
    {
        if ($this->medioEnUso($nombre) || str_starts_with($nombre, 'fabos-')) {
            return false;
        }

        $this->forceFill(['borrar_medios' => array_values(array_unique([...($this->borrar_medios ?? []), $nombre]))])->save();

        return true;
    }

    /** La lista que el panel contó, en el orden en que la tiene. */
    public function listaDelPanel(): array
    {
        return $this->reportado['lista'] ?? [];
    }

    /** Ruta de la miniatura guardada de una imagen de la biblioteca del panel, si la hay. */
    public function miniatura(string $nombre): ?string
    {
        $m = $this->biblioteca[$nombre] ?? null;

        return $m ? "paneles-led/biblioteca/{$this->id}/" . sha1($nombre) . '.' . $m[1] : null;
    }

    /** «Reproducir ahora» un elemento de la lista del panel (suyo o de fabOS). */
    public function ordenarReproducir(string $id): void
    {
        $this->forceFill(['reproducir_id' => $id, 'reproducir_n' => $this->reproducir_n + 1])->save();
    }

    /** ¿Alguien tiene abierta la vista en vivo? Entonces el puente manda fotos seguidas. */
    public function leEstanMirando(): bool
    {
        return $this->vista_pedida_at !== null && $this->vista_pedida_at->gt(now()->subSeconds(45));
    }

    public function sinSenal(): bool
    {
        return $this->visto_at === null || $this->visto_at->lt(now()->subMinutes(self::SIN_SENAL_MIN));
    }

    public function alDia(?Carbon $ahora = null): bool
    {
        return ! $this->sinSenal() && $this->huella_aplicada === static::huellaDe($this->lista($ahora));
    }
}
