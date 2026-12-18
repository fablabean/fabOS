<?php

namespace App\Http\Controllers;

use App\Models\Iot\ActividadDePantalla;
use App\Models\Iot\LlegadaDePantalla;
use App\Models\Iot\NovedadDePantalla;
use App\Models\Iot\Pantalla;
use App\Services\Iot\ControlDeLlegada;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * La página de un salón, a la que lleva el QR de su pantalla e-paper.
 *
 * Muestra lo que hay ahora en el salón. Quien dirige la actividad y quien
 * asiste marcan su llegada con su cuenta —así nadie marca por otro—, y
 * cualquiera, con o sin cuenta, reporta una novedad del espacio.
 *
 * Si la actividad tiene una persona a cargo y entra con su sesión, leer el
 * QR ya marca su llegada desde la red de la universidad; desde otra red se le
 * pregunta, y si confirma queda anotado que fue fuera de la red.
 */
class SalonController extends Controller
{
    /** Se puede marcar llegada desde un rato antes de empezar. */
    private const MINUTOS_ANTES = 30;

    public function show(Request $request, string $codigo)
    {
        $pantalla = $this->pantalla($codigo);
        $ahora = now();
        $abierta = $this->abierta($pantalla, $ahora);
        $llegada = auth()->check() && $abierta ? $abierta->llegadas()->where('user_id', auth()->id())->first() : null;
        $preguntarRed = false;

        // Quien está a cargo, con su sesión, llega con solo leer el QR: desde
        // la red de la U se marca de una vez; desde otra, se le pregunta.
        if ($abierta && ! $llegada && auth()->check() && $abierta->responsable_id === auth()->id()) {
            $ip = ControlDeLlegada::ipDe($request);

            if (ControlDeLlegada::desdeElCampus($ip)) {
                $llegada = $this->registrar($abierta, $request->user()->id, LlegadaDePantalla::DIRIGE, $ip, false);
                session()->now('status', $this->mensaje($abierta, $llegada, true));
            } else {
                $preguntarRed = $ip;
            }
        }

        return view('salones.show', [
            'pantalla' => $pantalla,
            'abierta' => $abierta,
            'actual' => $pantalla->actividadEn($ahora),
            'siguiente' => $pantalla->siguienteDespuesDe($ahora),
            'llegada' => $llegada,
            'preguntarRed' => $preguntarRed,
        ]);
    }

    /** Con la sesión iniciada: elegir si dirige o asiste. Quien está a cargo no elige: vuelve al salón, que lo marca. */
    public function llegada(string $codigo)
    {
        $pantalla = $this->pantalla($codigo);
        $actividad = $this->abierta($pantalla, now());

        if (! $actividad) {
            return redirect()->route('salon.show', $codigo)->withErrors(['llegada' => 'Ahora no hay una actividad en este salón para marcar llegada.']);
        }

        if ($actividad->responsable_id === auth()->id()) {
            return redirect()->route('salon.show', $codigo);
        }

        return view('salones.llegada', ['pantalla' => $pantalla, 'actividad' => $actividad]);
    }

    public function marcarLlegada(Request $request, string $codigo)
    {
        $pantalla = $this->pantalla($codigo);
        $datos = $request->validate(['rol' => ['required', 'in:' . implode(',', array_keys(LlegadaDePantalla::ROLES))]]);
        $actividad = $this->abierta($pantalla, now());

        if (! $actividad) {
            return redirect()->route('salon.show', $codigo)->withErrors(['llegada' => 'La actividad ya terminó o todavía no empieza.']);
        }

        $ip = ControlDeLlegada::ipDe($request);
        $aCargo = $actividad->responsable_id === $request->user()->id;
        $fueraDeRed = $aCargo && ! ControlDeLlegada::desdeElCampus($ip);

        // Desde otra red, quien está a cargo tiene que confirmarlo: queda anotado.
        if ($fueraDeRed && ! $request->boolean('de_todos_modos')) {
            return redirect()->route('salon.show', $codigo);
        }

        $llegada = $this->registrar($actividad, $request->user()->id, $aCargo ? LlegadaDePantalla::DIRIGE : $datos['rol'], $ip, $fueraDeRed);

        return redirect()->route('salon.show', $codigo)->with('status', $this->mensaje($actividad, $llegada, $aCargo));
    }

    private function registrar(ActividadDePantalla $actividad, int $userId, string $rol, string $ip, bool $fueraDeRed): LlegadaDePantalla
    {
        return LlegadaDePantalla::firstOrCreate(
            ['actividad_id' => $actividad->id, 'user_id' => $userId],
            ['rol' => $rol, 'ip' => $ip, 'fuera_de_red' => $fueraDeRed],
        );
    }

    private function mensaje(ActividadDePantalla $actividad, LlegadaDePantalla $llegada, bool $aCargo): string
    {
        $tz = config('fabos.lab.timezone');
        $estado = $aCargo ? ControlDeLlegada::estado($actividad) : null;
        $como = $estado ? ' (' . mb_strtolower($estado['texto']) . ($llegada->fuera_de_red ? ', desde otra red' : '') . ')' : '';
        $hora = $llegada->created_at->timezone($tz)->format('H:i');

        return $llegada->wasRecentlyCreated
            ? 'Listo: quedó registrada tu llegada a «' . $actividad->titulo . '» a las ' . $hora . $como . '.'
            : 'Ya tenías tu llegada registrada a las ' . $hora . $como . '.';
    }

    public function novedad(Request $request, string $codigo)
    {
        $pantalla = $this->pantalla($codigo);
        $datos = $request->validate([
            'descripcion' => ['required', 'string', 'min:5', 'max:2000'],
            'contacto' => ['nullable', 'email', 'max:255'],
            'foto' => ['nullable', 'image', 'max:10240'],
        ], [
            'descripcion.required' => 'Cuéntanos qué pasa en el salón.',
            'descripcion.min' => 'Cuéntanos un poco más.',
            'contacto.email' => 'Ese correo no parece válido.',
            'foto.image' => 'La foto tiene que ser una imagen.',
            'foto.max' => 'La foto pesa demasiado (máximo 10 MB).',
        ]);

        $novedad = NovedadDePantalla::create([
            'pantalla_id' => $pantalla->id,
            'actividad_id' => $pantalla->actividadEn(now())?->id,
            'user_id' => $request->user()?->id,
            'descripcion' => $datos['descripcion'],
            'contacto' => $datos['contacto'] ?? $request->user()?->email,
            'foto_path' => $request->file('foto')?->store('pantallas/novedades', 'local'),
        ]);

        $avisos = app(NotificationService::class);

        foreach ($pantalla->correosDeNovedades() as $correo) {
            try {
                $avisos->enviarSinCuenta('pantalla.novedad', $correo, 'Responsable del salón', [
                    'salon' => $pantalla->salon,
                    'ubicacion' => $pantalla->ubicacion ?: '—',
                    'descripcion' => $novedad->descripcion,
                    'actividad' => $novedad->actividad?->titulo ?? 'Ninguna en ese momento',
                    'contacto' => $novedad->contacto ?: 'No dejó contacto',
                    'foto' => $novedad->foto_path ? 'Sí, se ve en el panel' : 'No',
                    'enlace' => url('/admin'),
                ], $novedad);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('salon.show', $codigo)->with('status', 'Gracias: la novedad le llegó a quien cuida este salón.');
    }

    private function pantalla(string $codigo): Pantalla
    {
        return Pantalla::where('codigo', $codigo)->where('activa', true)->firstOrFail();
    }

    /** La actividad en la que se puede marcar llegada: la actual o la que empieza pronto. */
    private function abierta(Pantalla $pantalla, Carbon $ahora): ?ActividadDePantalla
    {
        return $pantalla->actividadEn($ahora)
            ?? $pantalla->actividades()
                ->where('inicia_at', '>', $ahora->copy()->utc())
                ->where('inicia_at', '<=', $ahora->copy()->utc()->addMinutes(self::MINUTOS_ANTES))
                ->first();
    }
}
