<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Pantallas\PantallaResource;
use App\Filament\Resources\Pisos\PisoResource;
use App\Models\Piso;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * El plano de un piso. No va al disco público: es el interior de la
 * Universidad, y solo lo ve quien administra las pantallas o los planos.
 */
class PlanoController extends Controller
{
    public function __invoke(Piso $piso, string $version): Response
    {
        abort_unless(PantallaResource::canViewAny() || PisoResource::canViewAny(), 403);

        $ruta = $version === 'foto' ? $piso->foto : $piso->boceto;
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return response(Storage::disk('local')->get($ruta), 200, [
            'Content-Type' => 'image/webp',
            // La URL lleva la versión: si cambia el plano, cambia la URL.
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
