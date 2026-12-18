<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Iot\ReceptorTtn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * El webhook de The Things Network (docs/IOT-TTN.md). TTN lo llama con cada
 * dato de los nodos de la aplicación, con la clave en `Authorization`.
 */
class TtnController extends Controller
{
    public function uplink(Request $request, ReceptorTtn $receptor): JsonResponse
    {
        $clave = (string) config('fabos.iot.ttn_clave');

        if ($clave === '') {
            return response()->json(['error' => 'sin_configurar', 'mensaje' => 'Falta TTN_WEBHOOK_CLAVE en el servidor.'], 503);
        }

        if (! hash_equals($clave, (string) $request->bearerToken())) {
            return response()->json(['error' => 'clave_invalida'], 401);
        }

        try {
            $r = $receptor->recibir($request->json()->all());
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => 'mensaje_invalido', 'mensaje' => $e->getMessage()], 422);
        }

        return response()->json([
            'estado' => $r['estado'],
            'sensor' => isset($r['sensor']) ? $r['sensor']->id : null,
        ], $r['estado'] === 'ignorada' ? 202 : 200);
    }
}
