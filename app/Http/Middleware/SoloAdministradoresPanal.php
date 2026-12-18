<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panal Rítmico: la página de las canciones es solo para quien administra.
 *
 * Entran el rol Administrador y el Superadmin; para cualquier otra persona la
 * página no existe (404, no 403). Lo que consultan las gafas no pasa por aquí:
 * tiene su propia clave (AutenticarVisorPanal).
 */
class SoloAdministradoresPanal
{
    public function handle(Request $request, Closure $next): Response
    {
        $quien = $request->user();

        abort_unless(
            $quien && $quien->hasAnyRole([User::ROL_ADMINISTRADOR, User::ROL_SUPERADMIN]),
            404,
        );

        return $next($request);
    }
}
