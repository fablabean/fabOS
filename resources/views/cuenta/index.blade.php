@extends('layouts.app')
@section('title', 'Mi cuenta · ' . config('fabos.lab.name'))
{{-- A todo el ancho: el tablero de tres columnas lo necesita. --}}
@section('ancho', 'completo')

@php $tz = config('fabos.lab.timezone'); @endphp

@section('content')
    {{-- La foto o las iniciales, y desde aqui mismo se cambia: es el
         circulo que sale en la barra de todo el sitio. --}}
    {{-- El saludo. Lo que se edita —foto, nombre, calendario, avisos, carné—
         vive en «Editar perfil», que también abre el menú de la persona. --}}
    <div class="saludo">
        <x-avatar :usuario="$usuario" tamano="4.6rem"/>
        <div>
            <h1 style="margin:0">Hola, {{ $usuario->name }}</h1>
            <p class="help" style="margin:.2rem 0 0">
                <span class="who">{{ $usuario->email }}</span>
                · Categoría <strong>{{ $usuario->category?->name ?? 'sin asignar' }}</strong>
                @unless ($usuario->category_confirmed)
                    <span class="pill warn" style="margin-left:.4rem">pendiente de confirmar</span>
                @endunless
            </p>
            <p style="margin:.4rem 0 0;font-size:.85rem">
                <a href="{{ route('cuenta.perfil') }}"><x-icono nombre="editar"/>Editar perfil</a>
                {{-- La rocola, solo cuando el Parlante está tocando Spotify. --}}
                @if (\App\Services\Musica\Rocola::abierta())
                    · <a href="{{ route('rocola') }}">♪ Pon una canción en el laboratorio</a>
                @endif
            </p>
        </div>
    </div>
    <style>
        .saludo{display:flex;gap:1rem;align-items:center;margin-bottom:1.4rem}
        .saludo .avatar{font-size:1.5rem}

        /* El tablero: dos columnas en pantalla ancha, una en el teléfono. Cada bloque es una tarjeta con su icono; los que
           no tienen nada que decir no ocupan sitio. */
        .tablero{display:grid;gap:0 1.4rem;grid-template-columns:repeat(2,minmax(0,1fr));align-items:start}
        .tablero .bloque{min-width:0}
        .tablero .bloque.ancho{grid-column:1 / -1}
        .tablero .bloque:not(:has(h2)){display:none}
        .tablero h2{display:flex;align-items:center;gap:.5rem;margin-top:.6rem}
        .tablero h2 .ico{display:inline-flex;color:var(--accent)}
        .tablero .panel{overflow-x:auto}

        /* Los textos con su icono delante: las explicaciones de cada bloque,
           los estados vacíos, y de dónde sale cada código. */
        .ayuda{display:flex;gap:.5rem;align-items:flex-start}
        .ayuda .ico{flex:none;margin-top:.2rem;color:var(--accent)}
        .origen{display:flex;gap:.35rem;align-items:center;margin-top:.2rem}
        .origen .ico{flex:none;color:var(--accent)}
        .origen .ico svg{width:14px;height:14px}
        a.codigo{display:inline-flex;gap:.35rem;align-items:center}
        a.codigo .ico svg{width:14px;height:14px}

        /* Los enlaces de acción con su icono delante, alineado con el texto. */
        a .ico,summary .ico,button .ico{display:inline-flex;vertical-align:-3px;margin-right:.3rem}
        a .ico svg,summary .ico svg,button .ico svg{width:14px;height:14px}
        button .ico{color:inherit}
        @media (max-width:900px){.tablero{grid-template-columns:minmax(0,1fr)}}

        /* A todo el ancho, pero no pegado a los bordes: en un monitor grande
           el tablero respira con margen a los lados y un tope de anchura. */
        @media (min-width:1200px){
            main.completo{max-width:100rem;padding-left:3.5rem;padding-right:3.5rem}
        }
        @media (min-width:1700px){
            main.completo{padding-left:5rem;padding-right:5rem}
        }
    </style>

    {{-- El tablero, en dos columnas: primero las asesorías que atiendo a
         todo el ancho; luego mis reservas y lo que estoy habilitado a usar,
         una al lado de la otra; luego mi formación a todo el ancho; y
         después el resto. En el teléfono, una columna. --}}
    <div class="tablero">
    <section class="bloque ancho" data-bloque="atiendo">

    @if ($asesoriasQueAtiendo->isNotEmpty())
        <h2><x-icono nombre="atender"/>Asesorías que voy a atender</h2>

        <div class="panel">
            <p class="help ayuda" style="margin-top:0"><x-icono nombre="info"/>
                Una asesoría no tiene QR: la llegada la validas tú. Si se te olvidó, se puede
                validar hasta {{ \App\Services\Booking\AsistenciaDeAsesoria::DIAS_PARA_VALIDAR }} días
                después; si la persona no vino, dilo aquí para que quede anotado. Si ese día no
                puedes, pásasela a alguien del equipo: queda a su nombre cuando acepte.
            </p>

            @error('asesoria') <p class="msg error">{{ $message }}</p> @enderror
            @if ($traspasosRecibidos->isEmpty()) @error('traspaso') <p class="msg error">{{ $message }}</p> @enderror @endif

            <table>
                <thead><tr><th>Sobre qué</th><th>Quién la pidió</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($asesoriasQueAtiendo as $a)
                    @php
                        $abre = $a->starts_at->copy()->subMinutes(config('fabos.checkin.antes'));
                        $tol  = $a->starts_at->copy()->addMinutes(config('fabos.checkin.tolerancia'));
                    @endphp
                    <tr>
                        <td>
                            @if ($a->esPractica())
                                <span class="pill warn" style="margin:0 .3rem 0 0">Práctica</span>
                            @endif
                            {{ $a->sobreQue() ?? '—' }}
                            {{-- El area debajo, salvo que ya este dicha arriba. --}}
                            @if (($area = $a->areaDeLoQueAtiende()) && ! str_contains($a->sobreQue() ?? '', $area->name))
                                <br><span class="help" style="margin:0;font-size:.82rem">{{ $area->name }}</span>
                            @endif
                        </td>
                        <td>
                            {{ $a->user?->name ?? '—' }}
                            @if ($a->purpose && ! $a->esPractica())
                                <br><span class="help" style="margin:0;font-size:.82rem">«{{ $a->purpose }}»</span>
                            @endif
                        </td>
                        <td>
                            {{ $a->starts_at->timezone($tz)->format('d/m/Y H:i') }}
                            — {{ $a->ends_at->timezone($tz)->format('H:i') }}
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            @if ($a->checked_in_at)
                                <span class="pill ok">{{ $a->esPractica() ? 'Firmada' : 'Validada' }}</span>
                            @elseif ($a->esPractica() && $a->status === 'confirmada' && now()->greaterThanOrEqualTo($abre))
                                {{-- Una practica no se valida aqui: la firma la
                                     coordinacion en el panel, y esa firma da el
                                     certifab. --}}
                                <span class="help" style="margin:0;font-size:.82rem">Se firma en el panel, en la edición del curso</span>
                            @elseif ($a->status === 'confirmada' && now()->greaterThanOrEqualTo($abre))
                                <form method="POST" action="{{ route('asesoria.llego', $a) }}" style="display:inline">
                                    @csrf
                                    <button type="submit">Llegó</button>
                                </form>
                                @if (now()->greaterThan($tol))
                                    <form method="POST" action="{{ route('asesoria.no_vino', $a) }}" style="display:inline"
                                          onsubmit="return confirm('¿No vino? Queda como no presentada, con tu nombre.')">
                                        @csrf
                                        <button type="submit" class="secundario">No vino</button>
                                    </form>
                                @endif
                                {{-- Ya se puede validar la llegada, pero todavía no
                                     empezó: hasta ese momento se puede pasar. --}}
                                @if ($a->ends_at->isFuture() && ($a->traspasoPendiente || $candidatos->has($a->id)))
                                    <br>@include('cuenta._pasar', ['reserva' => $a, 'candidatos' => $candidatos->get($a->id)])
                                @endif
                            @elseif ($a->status === 'solicitada')
                                <span class="pill warn">Pendiente</span>
                            @elseif ($a->traspasoPendiente || $candidatos->has($a->id))
                                {{-- Confirmada y todavía lejos: es el momento de
                                     pasarla si ese día no se puede. --}}
                                @include('cuenta._pasar', ['reserva' => $a, 'candidatos' => $candidatos->get($a->id)])
                            @else
                                <span class="help">Desde las {{ $abre->timezone($tz ?? config('fabos.lab.timezone'))->format('H:i') }}</span>
                            @endif
                            @if (in_array($a->status, ['confirmada', 'en_curso'], true) && $a->ends_at->isFuture())
                                <br><a href="{{ route('calendario.reserva', $a) }}"><x-icono nombre="calendario"/>Añadir a mi calendario</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="reservas">
    {{-- ---------------------------------------------------- reservas --}}
    <h2><x-icono nombre="reservas"/>Mis próximas reservas</h2>

    @if ($reservas->isEmpty())
        <div class="panel">
            <p class="ayuda" style="margin:0"><x-icono nombre="reservas"/>No tienes reservas próximas.</p>
            <a href="{{ route('publico.reservas') }}"><button type="button">Reservar un equipo</button></a>
        </div>
    @else
        <div class="panel">
            <table>
                <thead><tr><th>Qué</th><th>Cuándo</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($reservas as $r)
                    @php $esEspacio = $r->reservable_type === \App\Models\Space::class; @endphp
                    <tr>
                        <td>
                            {{ $r->reservable?->name ?? '—' }}
                            <br><span class="help" style="margin:0;font-size:.82rem">
                                {{ $esEspacio ? ($r->esRecorrido() ? 'Recorrido' : 'Espacio') : 'Equipo' }}
                                @if ($esEspacio && $r->participants > 1) · {{ $r->participants }} personas @endif
                            </span>
                            @if ($esEspacio && $r->supervisor)
                                <br><span class="help" style="margin:0;font-size:.82rem">Te recibe {{ $r->supervisor->name }}</span>
                            @endif
                        </td>
                        <td>
                            {{ $r->starts_at->timezone($tz)->format('d/m/Y H:i') }}
                            — {{ $r->ends_at->timezone($tz)->format('H:i') }}
                        </td>
                        <td>
                            <span class="pill {{ in_array($r->status, ['confirmada', 'en_curso'], true) ? 'ok' : 'warn' }}">
                                {{ \App\Models\Reservation::ESTADOS[$r->status] ?? $r->status }}
                            </span>
                            @if ($r->status === 'solicitada')
                                <br><span class="help" style="margin:0;font-size:.82rem">Esperando decisión de la coordinación</span>
                            @endif
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            {{-- Validar la llegada desde aquí: hasta ahora había
                                 que salir a buscar la cámara del teléfono. --}}
                            @if (in_array($r->status, ['confirmada', 'en_curso'], true))
                                <a href="{{ route('escaneo.camara') }}"><strong>Validar mi llegada</strong></a>
                                ·
                            @endif
                            <a href="{{ route('calendario.reserva', $r) }}"><x-icono nombre="calendario"/>Añadir a mi calendario</a>
                            {{-- Cancelar desde aquí: sin esto, quien pedía una
                                 sala y quería cambiarla volvía a pedirla. --}}
                            @if (in_array($r->status, ['solicitada', 'confirmada'], true) && $r->starts_at->isFuture())
                                <form method="POST" action="{{ route('reservas.cancel', $r) }}" style="display:inline"
                                      onsubmit="return confirm('¿Cancelar? Esa hora queda libre para alguien más.')">
                                    @csrf
                                    <button type="submit" class="secundario" style="margin:0 0 0 .4rem;padding:.15rem .5rem;font-size:.78rem">Cancelar</button>
                                </form>
                                {{-- Cuántas personas, sin cancelar y volver a
                                     pedir: reservar para diez y ser dos es lo
                                     normal. --}}
                                @if ($esEspacio && ! $r->esRecorrido())
                                    <br>
                                    <details class="plegable" style="margin-top:.3rem">
                                        <summary style="font-size:.85rem">Cambiar personas</summary>
                                        <form method="POST" action="{{ route('reservas.personas', $r) }}">
                                            @csrf
                                            <label for="personas-{{ $r->id }}">Cuántas van</label>
                                            <input id="personas-{{ $r->id }}" name="participantes" type="number" min="1" max="500" required value="{{ $r->participants }}">
                                            <button type="submit">Guardar</button>
                                        </form>
                                    </details>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="certifabs">
    {{-- ---------------------------------------------------- certifabs --}}
    <h2><x-icono nombre="habilitado"/>Lo que estoy habilitado a usar</h2>

    @if ($certifabs->isEmpty())
        <div class="panel">
            <p class="ayuda" style="margin:0"><x-icono nombre="habilitado"/>Todavía no tienes ninguna habilitación.</p>
            <p class="help ayuda" style="margin:.6rem 0 0"><x-icono nombre="info"/>
                Cada equipo pide un certifab. Entra al catálogo, elige el que te interesa
                y ahí verás qué necesitas para habilitarte.
            </p>
            <a href="{{ route('publico.reservas', ['modo' => 'autonomia']) }}"><button type="button">Ver los equipos</button></a>
        </div>
    @else
        <div class="panel">
            <table>
                <thead>
                    <tr>
                        <th>Habilita</th><th>Nivel</th>
                        <th>Otorgado por</th><th>Verificación</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($certifabs as $c)
                    @php $estado = $c->estado(); @endphp
                    <tr>
                        <td>
                            <strong>{{ $c->asset?->name ?? $c->riskFamily?->name }}</strong>
                            <div class="quien">
                                {{ $c->asset?->area?->name ?? $c->riskFamily?->area?->name }}
                                · {{ $c->asset_id ? 'equipo puntual' : 'toda la familia' }}
                            </div>
                        </td>
                        <td>{{ $c->level }}</td>
                        <td>
                            {{ $c->grantedBy?->name ?? '—' }}
                            <div class="quien">{{ $c->granted_at?->timezone($tz)->format('d/m/Y') }}</div>
                            {{-- Por donde llego, solo cuando NO fue por un curso:
                                 la que salio de un curso ya se ve en «Mi
                                 formacion», con «Te habilito: …». --}}
                            @if ($c->granted_via && $c->granted_via !== 'curso')
                                <div class="quien origen"><x-icono nombre="verificar"/>{{ \App\Models\Certifab::VIAS[$c->granted_via] ?? $c->granted_via }}</div>
                            @endif
                        </td>
                        <td>
                            {{-- El código es lo que le sirve a la persona para
                                 demostrar su habilitación fuera del sistema. --}}
                            <a href="{{ route('publico.verificar', $c->public_code) }}" target="_blank" class="codigo">
                                <x-icono nombre="verificar"/><span class="who">{{ $c->public_code }}</span>
                            </a>
                            {{-- El estado va aquí y no en columna propia: es lo
                                 que dice el enlace de verificación, y así la
                                 tabla cabe en media pantalla. --}}
                            <div style="margin-top:.25rem">
                                <span class="pill {{ $estado === 'vigente' ? 'ok' : 'bad' }}" style="margin:0">{{ $estado }}</span>
                                @if ($c->expires_at)
                                    <span class="quien" style="margin-left:.3rem">hasta {{ $c->expires_at->timezone($tz)->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="foot" style="margin-top:.9rem">
                Comparte el código o el enlace para que cualquiera verifique tu habilitación
                sin tener que preguntarle al laboratorio.
            </p>
        </div>
    @endif
    </section>

    <section class="bloque ancho" data-bloque="cursos">
    {{-- ---------------------------------------------------- cursos --}}
    @if ($cursos->isNotEmpty() || $preinscripciones->isNotEmpty())
        <h2><x-icono nombre="formacion"/>Mi formación</h2>
        <div class="panel">
            <table>
                <thead><tr><th>Curso</th><th>Cohorte</th><th>Estado</th><th>Certificado</th></tr></thead>
                <tbody>
                {{-- Lo preinscrito primero: todavía no es un cupo, y lo que
                     falta es que se abra la cohorte, o completar los datos. --}}
                @foreach ($preinscripciones as $pre)
                    @php
                        $cursoPre = $pre->edition?->course;
                        $faltanDatos = blank($pre->city) || blank($pre->motivation) || blank($pre->funding);
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $cursoPre?->name }}</strong>
                            @if ($cursoPre?->level)<div class="quien">nivel {{ $cursoPre->level }}</div>@endif
                        </td>
                        <td>
                            {{ $pre->edition?->starts_on?->format('d/m/Y') }}
                            <div class="quien">{{ $pre->edition?->code }}</div>
                        </td>
                        <td>
                            <span class="pill warn">{{ \App\Models\Preenrollment::ESTADOS[$pre->status] ?? $pre->status }}</span>
                            <div class="quien" style="margin-top:.3rem">
                                Todavía no es un cupo: te avisamos cuando se abran las inscripciones.
                            </div>
                            @if ($faltanDatos && $cursoPre)
                                <div class="quien">
                                    <a href="{{ $cursoPre->urlDePreinscripcion() }}"><strong>Faltan tus datos: completa tu preinscripción →</strong></a>
                                </div>
                            @endif
                        </td>
                        <td>—</td>
                    </tr>
                @endforeach

                @foreach ($cursos as $inscripcion)
                    <tr>
                        <td>
                            <strong>{{ $inscripcion->edition?->course?->name }}</strong>
                            <div class="quien">nivel {{ $inscripcion->edition?->course?->level }}</div>
                        </td>
                        <td>
                            {{ $inscripcion->edition?->starts_on?->format('d/m/Y') }}
                            <div class="quien">{{ $inscripcion->edition?->code }}</div>
                        </td>
                        <td>
                            <span class="pill {{ $inscripcion->aprobada() ? 'ok' : ($inscripcion->status === 'reprobado' ? 'bad' : 'warn') }}">
                                {{ \App\Models\Enrollment::ESTADOS[$inscripcion->status] ?? $inscripcion->status }}
                            </span>

                            {{-- Qué falta y por dónde seguir. Sin esto, quien
                                 aprueba el examen y no recibe el certifab no
                                 tiene forma de saber que espera una práctica. --}}
                            @if ($inscripcion->enEspera())
                                <div class="quien">Todavía sin cupo: te escribimos si se libera uno.</div>
                            @elseif (! $inscripcion->aprobada() && $inscripcion->status !== 'retirado')
                                @php $curso = $inscripcion->edition?->course; @endphp

                                @if ($curso?->lessons?->isNotEmpty())
                                    <div class="quien" style="margin-top:.3rem">
                                        <a href="{{ route('formacion.teoria', $inscripcion) }}"><x-icono nombre="teoria"/>Ver la teoría</a>
                                        @if ($curso->tieneExamen())
                                            ·
                                            <a href="{{ route('formacion.examen', $inscripcion) }}">
                                                <x-icono nombre="examen"/>{{ $inscripcion->teoriaAprobada() ? 'Repetir el examen' : 'Hacer el examen' }}
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                @if ($falta = $inscripcion->queFaltaParaAprobar())
                                    <div class="quien">{{ $falta }}</div>
                                @endif

                                {{-- La práctica se pide aquí, no por correo: el
                                     sistema ofrece las horas en que alguien del
                                     área puede verla. --}}
                                @if ($practica = $inscripcion->practicaAgendada())
                                    <div class="quien" style="margin-top:.3rem">
                                        <strong>Práctica agendada:</strong>
                                        {{ $practica->starts_at->timezone($tz)->format('d/m/Y H:i') }}
                                        con {{ $practica->reservable?->name ?? 'el equipo' }}
                                        · <a href="{{ route('calendario.reserva', $practica) }}"><x-icono nombre="calendario"/>Añadir a mi calendario</a>
                                        <form method="POST" action="{{ route('reservas.cancel', $practica) }}" style="display:inline"
                                              onsubmit="return confirm('¿Cancelar la práctica? Podrás pedir otra hora.')">
                                            @csrf
                                            <button type="submit" class="secundario" style="margin:0 0 0 .3rem;padding:.15rem .5rem;font-size:.78rem">Cancelar</button>
                                        </form>
                                    </div>
                                @elseif ($inscripcion->puedeAgendarPractica())
                                    <div class="quien" style="margin-top:.3rem">
                                        <a href="{{ route('formacion.practica', $inscripcion) }}"><strong>Agendar la prueba práctica →</strong></a>
                                    </div>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if ($inscripcion->certificate_code)
                                <a href="{{ route('publico.verificar', $inscripcion->certificate_code) }}" target="_blank" class="codigo">
                                    <x-icono nombre="certificado"/><span class="who">{{ $inscripcion->certificate_code }}</span>
                                </a>
                                {{-- Lo que ese certificado abrió: las habilitaciones
                                     que salen de él, que están en el otro bloque. --}}
                                @php $habilito = $inscripcion->edition?->course?->riskFamilies ?? collect(); @endphp
                                @if ($inscripcion->aprobada() && $habilito->isNotEmpty())
                                    <div class="quien origen"><x-icono nombre="habilitado"/>Te habilitó: {{ $habilito->pluck('name')->implode(', ') }}</div>
                                @endif
                            @elseif (in_array($inscripcion->status, ['inscrito', 'en_espera'], true))
                                <form method="POST" action="{{ route('formacion.retirar', $inscripcion) }}">
                                    @csrf
                                    <button type="submit"
                                            style="margin:0;padding:.3rem .7rem;font-size:.78rem;
                                                   background:transparent;color:var(--muted);
                                                   border:1px solid var(--rule)">
                                        {{ $inscripcion->enEspera() ? 'Salir de la lista de espera' : 'Liberar mi cupo' }}
                                    </button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="foot" style="margin-top:.9rem">
                El código del certificado sirve fuera del laboratorio: cualquiera puede
                verificarlo sin preguntarle a la Universidad.
            </p>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="asesorias">
    {{-- --------------------------------------------------- asesorías --}}
    @if ($asesorias->isNotEmpty())
        <h2><x-icono nombre="asesorias"/>Mis próximas asesorías</h2>

        <div class="panel">
            <p class="help ayuda" style="margin-top:0"><x-icono nombre="info"/>
                Alguien del laboratorio te acompaña. No reservan la máquina: si además vas a
                usarla, resérvala aparte.
            </p>

            @error('asesoria') <p class="msg error">{{ $message }}</p> @enderror

            <table>
                <thead><tr><th>Equipo</th><th>Te atiende</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($asesorias as $a)
                    @php $tol = $a->starts_at->copy()->addMinutes(config('fabos.checkin.tolerancia')); @endphp
                    <tr>
                        <td>
                            {{-- Una general no tiene máquina: decir «—» obligaba a
                                 adivinar de qué iba. --}}
                            {{ $a->sobreQue() ?? '—' }}
                            {{-- El area debajo, salvo que ya este dicha arriba. --}}
                            @if (($area = $a->areaDeLoQueAtiende()) && ! str_contains($a->sobreQue() ?? '', $area->name))
                                <br><span class="help" style="margin:0;font-size:.82rem">{{ $area->name }}</span>
                            @endif
                        </td>
                        <td>{{ $a->reservable?->name ?? '—' }}</td>
                        <td>{{ $a->starts_at->timezone($tz ?? config('fabos.lab.timezone'))->format('d/m/Y H:i') }}</td>
                        <td style="text-align:right;white-space:nowrap">
                            @if ($a->checked_in_at)
                                <span class="pill ok">Atendida</span>
                            @elseif ($a->status === 'confirmada' && now()->greaterThan($tol))
                                {{-- La otra cara de la validación: si quien atiende
                                     no ha dicho nada pasada la tolerancia, quien
                                     pidió puede decir que no lo atendieron. --}}
                                <form method="POST" action="{{ route('asesoria.no_me_atendieron', $a) }}" style="display:inline"
                                      onsubmit="return confirm('¿Nadie te atendió? Queda anotado con tu nombre y el de quien debía atenderte.')">
                                    @csrf
                                    <button type="submit" class="secundario">No me atendieron</button>
                                </form>
                            @elseif ($a->status === 'solicitada')
                                <span class="pill warn">Pendiente</span>
                            @endif
                            @if (in_array($a->status, ['confirmada', 'en_curso'], true) && $a->ends_at->isFuture())
                                <br><a href="{{ route('calendario.reserva', $a) }}"><x-icono nombre="calendario"/>Añadir a mi calendario</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="traspasos">

    {{-- Para quien es del equipo: lo que le proponen y lo que le toca atender. --}}
    @if ($traspasosRecibidos->isNotEmpty())
        <h2><x-icono nombre="proponen"/>Me proponen atender</h2>

        <div class="panel">
            <p class="help ayuda" style="margin-top:0"><x-icono nombre="info"/>
                Alguien del equipo quiere pasarte una atención suya. Sigue a su nombre hasta que
                aceptes: si no puedes, recházala y se queda como estaba.
            </p>

            @error('traspaso') <p class="msg error">{{ $message }}</p> @enderror

            <table>
                <thead><tr><th>Qué</th><th>Quién te la pasa</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($traspasosRecibidos as $t)
                    @php $r = $t->reservation; @endphp
                    <tr>
                        <td>
                            {{ $r->queAtiende() }}
                            @if ($area = $r->areaDeLoQueAtiende())
                                <br><span class="help" style="margin:0;font-size:.82rem">{{ $area->name }}</span>
                            @endif
                            <br><span class="help" style="margin:0;font-size:.82rem">Para {{ $r->user?->name ?? '—' }}</span>
                        </td>
                        <td>
                            {{ $t->from?->name ?? '—' }}
                            @if ($t->note)
                                <br><span class="help" style="margin:0;font-size:.82rem">«{{ $t->note }}»</span>
                            @endif
                        </td>
                        <td>
                            {{ $r->starts_at->timezone($tz)->format('d/m/Y H:i') }}
                            — {{ $r->ends_at->timezone($tz)->format('H:i') }}
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            <form method="POST" action="{{ route('traspaso.aceptar', $t) }}" style="display:inline">
                                @csrf
                                <button type="submit" style="margin-top:0;padding:.35rem .7rem;font-size:.85rem">Acepto</button>
                            </form>
                            <form method="POST" action="{{ route('traspaso.rechazar', $t) }}" style="display:inline"
                                  onsubmit="return confirm('¿No puedes? Se queda a nombre de quien te la propuso, y se le avisa.')">
                                @csrf
                                <button type="submit" class="secundario" style="margin-top:0;padding:.35rem .7rem;font-size:.85rem">No puedo</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="acompanamientos">

    {{-- Y los acompañamientos: una máquina que exige a alguien al lado, o
         un espacio donde se apuntó a acompañar. --}}
    @if ($acompanamientos->isNotEmpty())
        <h2><x-icono nombre="acompanar"/>Acompañamientos que voy a hacer</h2>

        <div class="panel">
            <p class="help ayuda" style="margin-top:0"><x-icono nombre="info"/>
                Te toca estar ahí. Si ese día no puedes, pásaselo a alguien del equipo: sigue a
                tu nombre hasta que acepte. Donde solo te toca <strong>recibir</strong> son unos
                minutos al empezar: ubicar a la persona y darle lo que necesite; no te ocupa la hora.
            </p>

            @if ($traspasosRecibidos->isEmpty() && $asesoriasQueAtiendo->isEmpty()) @error('traspaso') <p class="msg error">{{ $message }}</p> @enderror @endif

            <table>
                <thead><tr><th>Dónde</th><th>A quién</th><th>Cuándo</th><th></th></tr></thead>
                <tbody>
                @foreach ($acompanamientos as $r)
                    <tr>
                        <td>
                            {{ $r->reservable?->name ?? '—' }}
                            @if ($area = $r->areaDeLoQueAtiende())
                                <br><span class="help" style="margin:0;font-size:.82rem">{{ $area->name }}</span>
                            @elseif ($r->esRecorrido())
                                <br><span class="help" style="margin:0;font-size:.82rem">Recorrido</span>
                            @endif
                            @if ($r->laRecibe(auth()->user()) && ! $r->companions->contains('id', auth()->id()))
                                <br><span class="pill">Recibir · {{ \App\Services\Booking\EspacioBookingService::MINUTOS_RECIBIR }} min</span>
                            @endif
                        </td>
                        <td>
                            {{ $r->user?->name ?? '—' }}
                            @if ($r->purpose)
                                <br><span class="help" style="margin:0;font-size:.82rem">«{{ $r->purpose }}»</span>
                            @endif
                        </td>
                        <td>
                            {{ $r->starts_at->timezone($tz)->format('d/m/Y H:i') }}
                            — {{ $r->ends_at->timezone($tz)->format('H:i') }}
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            @if ($r->status === 'en_curso')
                                <span class="pill ok">En curso</span>
                            @else
                                @include('cuenta._pasar', ['reserva' => $r, 'candidatos' => $candidatos->get($r->id)])
                            @endif
                            <br><a href="{{ route('calendario.reserva', $r) }}"><x-icono nombre="calendario"/>Añadir a mi calendario</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="impresion">
    {{-- ------------------------------------------- impresión y escaneo --}}
    @if ($usuario->puedeUsarLaImpresora())
        <h2><x-icono nombre="impresora"/>Impresión y escaneo</h2>
        <div class="panel" style="padding:1rem 1.1rem">
            <p style="margin:0 0 .6rem">Escanea en la multifuncional del laboratorio y descarga el resultado en PDF, JPG o PNG.</p>
            <a href="{{ route('impresion') }}">Ir a Impresión y escaneo →</a>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="proyectos">
    {{-- --------------------------------------------------- proyectos --}}
    @if ($proyectos->isNotEmpty())
        <h2><x-icono nombre="proyectos"/>Mis proyectos</h2>

        <div class="panel">
            <table>
                <thead><tr><th>Código</th><th>Proyecto</th><th>En qué va</th><th></th></tr></thead>
                <tbody>
                @foreach ($proyectos as $proyecto)
                    <tr>
                        <td class="quien">{{ $proyecto->code }}</td>
                        <td>
                            {{ $proyecto->name }}
                            @if ($proyecto->organization)
                                <div class="quien">{{ $proyecto->organization }}</div>
                            @endif
                        </td>
                        <td>
                            {{-- De los hechos y no de la etapa: «Idea» no
                                 significa nada para quien ya aceptó. --}}
                            @php $estado = $proyecto->estadoParaElCliente(); @endphp
                            {{ $estado['titulo'] }}
                            @if ($estado['detalle'])
                                <div class="quien">{{ $estado['detalle'] }}</div>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('proyectos.propuesta', $proyecto) }}">
                                {{ $proyecto->proposal_sent_at ? 'Ver la propuesta' : 'Ver el proyecto' }} →
                            </a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    <section class="bloque" data-bloque="tiempo">
    {{-- ------------------------------------------- tiempo de proyecto --}}
    @if ($bloques->isNotEmpty())
        <h2><x-icono nombre="tiempo"/>Tiempo apartado para proyectos</h2>

        <div class="panel">
            <p class="help ayuda" style="margin-top:0"><x-icono nombre="info"/>
                En estas horas no se te asignan asesorías ni acompañamientos. Se aparta desde la
                tarea, en el proyecto.
            </p>

            <table>
                <thead><tr><th>Proyecto</th><th>Tarea</th><th>Cuándo</th></tr></thead>
                <tbody>
                @foreach ($bloques as $b)
                    <tr>
                        <td>{{ $b->project?->code ?? '—' }}</td>
                        <td>{{ $b->task?->title ?? '—' }}</td>
                        <td>
                            {{ $b->starts_at->timezone($tz ?? config('fabos.lab.timezone'))->format('d/m/Y H:i') }}
                            — {{ $b->ends_at->timezone($tz ?? config('fabos.lab.timezone'))->format('H:i') }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </section>

    </div>

@endsection
