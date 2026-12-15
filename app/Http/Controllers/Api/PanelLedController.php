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
        ])->header('Cache-Control', 'no-store');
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
