<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las gafas del Panal Rítmico, por la clave compartida: `Authorization: Bearer <clave>`.
 *
 * Si PANAL_VISOR_TOKEN no está puesto, nadie pasa: un catálogo con audio de
 * canciones no debe quedar abierto por un descuido de configuración.
 */
class AutenticarVisorPanal
{
    public function handle(Request $request, Closure $next): Response
    {
        $clave = (string) config('panal-ritmico.visor_token');
        $token = (string) $request->bearerToken();

        if ($clave === '' || $token === '' || ! hash_equals($clave, $token)) {
            return response()->json([
                'error' => 'sin_acceso',
                'mensaje' => 'Falta la clave del catálogo o no es correcta (Authorization: Bearer ...).',
            ], 401);
        }

        return $next($request);
    }
}
