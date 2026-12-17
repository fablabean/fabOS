<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Iot\ElementoDePanelLed;
use App\Models\Iot\PanelLed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Lo que pregunta el puente del panel de LEDs (docs/PANEL-LED.md): qué debe
 * mostrarse ahora. Cada pregunta es también la señal de vida, y lleva la
 * huella de lo último que quedó puesto, para que el panel de fabOS diga si
 * está al día.
 */
class PanelLedController extends Controller
{
    public function estado(Request $request): JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $datos = $request->validate([
            'huella' => ['nullable', 'string', 'max:64'],
            'error' => ['nullable', 'string', 'max:300'],
        ]);

        $cambios = ['visto_at' => now()];

        // Solo cuando el puente cuenta lo que hizo: sin huella no se pisa lo anterior.
        if (array_key_exists('huella', $datos) || array_key_exists('error', $datos)) {
            $cambios['huella_aplicada'] = $datos['huella'] ?? $panel->huella_aplicada;
            $cambios['error'] = $datos['error'] ?? null;
        }

        $panel->forceFill($cambios)->saveQuietly();

        $lista = $panel->lista();

        return response()->json([
            'panel' => $panel->nombre,
            'ahora' => now()->toIso8601String(),
            'huella' => PanelLed::huellaDe($lista),
            'elementos' => $lista,
            'ajustes' => $panel->ajustes(),
            'orden' => $panel->orden(),
            'borrar' => array_values($panel->borrar_medios ?? []),
            'quitar' => array_values($panel->quitar_items ?? []),
            'subir' => collect($panel->subir_medios ?? [])->filter(fn ($m) => Storage::disk('public')->exists($m['path']))
                ->map(fn ($m) => ['nombre' => $m['nombre'], 'md5' => md5(Storage::disk('public')->get($m['path']))])->values()->all(),
            'reproducir' => $panel->reproducir_id ? ['id' => $panel->reproducir_id, 'n' => $panel->reproducir_n] : null,
        ])->header('Cache-Control', 'no-store');
    }

    /** Lo que el puente cuenta del panel: qué se ve, su lista, su biblioteca y una foto. */
    public function reporte(Request $request): JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $d = $request->validate([
            'ahora' => ['nullable', 'string', 'max:250'],
            'actual' => ['nullable', 'string', 'max:40'],
            'lista' => ['array', 'max:200'],
            'lista.*.id' => ['required', 'string', 'max:40'],
            'lista.*.tipo' => ['required', 'string', 'max:10'],
            'lista.*.nombre' => ['nullable', 'string', 'max:250'],
            'lista.*.duracion' => ['nullable', 'numeric'],
            'lista.*.activo' => ['nullable', 'boolean'],
            'medios' => ['array', 'max:500'],
            'medios.*' => ['string', 'max:200'],
            'subidas_hechas' => ['array', 'max:50'],
            'subidas_hechas.*' => ['string', 'max:200'],
            'medios_info' => ['array', 'max:500'],
            'medios_info.*.name' => ['required', 'string', 'max:200'],
            'medios_info.*.mtime' => ['nullable', 'numeric'],
            'brillo' => ['nullable', 'integer', 'between:0,100'],
            'brillos' => ['nullable', 'array', 'max:8'],
            'brillos.*' => ['integer', 'between:0,100'],
            'solo_panel' => ['nullable', 'integer', 'between:0,16'],
            'vista' => ['nullable', 'string', 'max:400000'],
        ]);

        $cambios = ['visto_at' => now(), 'reportado' => collect($d)->except('vista')->all()];

        $png = isset($d['vista']) ? base64_decode($d['vista'], true) : false;

        if ($png !== false && str_starts_with($png, "\x89PNG")) {
            Storage::disk('public')->put("paneles-led/vista-{$panel->id}.png", $png);
            $cambios['vista_at'] = now();
        }

        // Miniaturas: las de lo que ya no está se borran; se piden las que faltan o cambiaron (pocas por vuelta).
        $biblioteca = $panel->biblioteca ?? [];
        $info = collect($d['medios_info'] ?? [])->keyBy('name');

        foreach (array_diff_key($biblioteca, $info->all()) as $nombre => $m) {
            Storage::disk('public')->delete($panel->miniatura($nombre));
            unset($biblioteca[$nombre]);
        }

        $faltan = $info->filter(fn ($i) => (int) ($biblioteca[$i['name']][0] ?? -1) !== (int) ($i['mtime'] ?? 0))
            ->keys()->take(4)->values()->all();

        // Lo pedido que el panel ya no tiene deja de estar pedido.
        $cambios['borrar_medios'] = array_values(array_intersect($panel->borrar_medios ?? [], $d['medios'] ?? []));

        // Lo que se pidió quitar y ya no está en la lista del panel deja de estar pedido.
        $cambios['quitar_items'] = array_values(array_intersect($panel->quitar_items ?? [], array_column($d['lista'] ?? [], 'id')));

        // Lo que el puente ya pasó al panel sale de la cola y su copia se borra.
        $cola = collect($panel->subir_medios ?? []);
        $cola->filter(fn ($m) => in_array($m['nombre'], $d['subidas_hechas'] ?? [], true))
            ->each(fn ($m) => Storage::disk('public')->delete($m['path']));
        $cambios['subir_medios'] = $cola->reject(fn ($m) => in_array($m['nombre'], $d['subidas_hechas'] ?? [], true))->values()->all();

        $panel->forceFill($cambios + ['biblioteca' => $biblioteca])->saveQuietly();

        return response()->json(['ok' => true, 'faltan' => $faltan])->header('Cache-Control', 'no-store');
    }

    /** La foto suelta del panel, para la vista en vivo; dice si hace falta seguir mandándolas. */
    public function vista(Request $request): JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $png = $request->getContent();

        if (! str_starts_with($png, "\x89PNG") || strlen($png) > 300_000) {
            return response()->json(['error' => 'foto_invalida'], 422);
        }

        Storage::disk('public')->put("paneles-led/vista-{$panel->id}.png", $png);
        $panel->forceFill(['visto_at' => now(), 'vista_at' => now()])->saveQuietly();

        return response()->json(['ok' => true, 'ver' => $panel->leEstanMirando()])->header('Cache-Control', 'no-store');
    }

    /** La foto que ve quien tiene abierto el panel en fabOS: nunca de caché, o no sería en vivo. */
    public function foto(PanelLed $panel): Response
    {
        abort_unless(\App\Filament\Resources\PanelesLed\PanelLedResource::canViewAny(), 403);

        $ruta = "paneles-led/vista-{$panel->id}.png";
        abort_unless(Storage::disk('public')->exists($ruta), 404);

        return response(Storage::disk('public')->get($ruta), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }

    /** El archivo que fabOS quiere pasar a la biblioteca del panel. */
    public function subida(Request $request): Response|JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $m = collect($panel->subir_medios ?? [])->firstWhere('nombre', (string) $request->query('nombre'));

        if (! $m || ! Storage::disk('public')->exists($m['path'])) {
            return response()->json(['error' => 'no_existe'], 404);
        }

        $bytes = Storage::disk('public')->get($m['path']);

        return response($bytes, 200, ['Content-Type' => 'application/octet-stream', 'Content-Length' => (string) strlen($bytes), 'Cache-Control' => 'no-store']);
    }

    /** La miniatura (o la imagen, si es pequeña) de un archivo de la biblioteca del panel. */
    public function medio(Request $request): JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $nombre = (string) $request->query('nombre');
        $bytes = $request->getContent();
        $ext = match (true) {
            str_starts_with($bytes, "\x89PNG") => 'png',
            str_starts_with($bytes, 'GIF8') => 'gif',
            str_starts_with($bytes, "\xFF\xD8") => 'jpg',
            str_starts_with($bytes, 'BM') => 'bmp',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };

        if ($nombre === '' || strlen($nombre) > 200 || $ext === null || strlen($bytes) > 1_500_000) {
            return response()->json(['error' => 'medio_invalido'], 422);
        }

        $biblioteca = $panel->biblioteca ?? [];
        $anterior = $panel->miniatura($nombre);
        $biblioteca[$nombre] = [(int) $request->query('mtime'), $ext];
        $panel->biblioteca = $biblioteca;

        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        Storage::disk('public')->put($panel->miniatura($nombre), $bytes);
        $panel->saveQuietly();

        return response()->json(['ok' => true]);
    }

    /** La imagen de un elemento, para que el puente la baje solo si cambió su md5. */
    public function imagen(Request $request, int $elemento): Response|JsonResponse
    {
        $panel = $this->panel($request);

        if ($panel instanceof JsonResponse) {
            return $panel;
        }

        $e = ElementoDePanelLed::where('panel_led_id', $panel->id)->where('tipo', 'imagen')->find($elemento);

        if (! $e || ! $e->tieneImagen()) {
            return response()->json(['error' => 'no_existe'], 404);
        }

        $bytes = Storage::disk('public')->get($e->imagen_path);

        return response($bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'no-store',
        ]);
    }

    private function panel(Request $request): PanelLed|JsonResponse
    {
        $panel = PanelLed::porClave($request->bearerToken());

        if (! $panel || ! $panel->activo) {
            return response()->json([
                'error' => 'clave_invalida',
                'mensaje' => 'La clave no corresponde a ningún panel activo. Genera una nueva en fabOS.',
            ], 401);
        }

        return $panel;
    }
}
