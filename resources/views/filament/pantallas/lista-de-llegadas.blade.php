{{-- Las asignaciones de ahora o de hoy, en todos los pisos, con cómo va la llegada de quien está a cargo. --}}
@php($tz = config('fabos.lab.timezone'))
<section class="mapa-lista">
    <div class="mapa-vistas" style="margin-bottom:.6rem">
        <h2 style="margin:0">{{ $this->cuando === 'hoy' ? 'Asignaciones de hoy' : 'Asignaciones activas' }}
            <span class="text-sm font-normal opacity-70">· {{ $asignaciones->count() }}</span></h2>
        <div class="mapa-seg" role="group" aria-label="Cuándo">
            <button type="button" wire:click="verCuando('ahora')" aria-pressed="{{ $this->cuando === 'ahora' ? 'true' : 'false' }}">Ahora</button>
            <button type="button" wire:click="verCuando('hoy')" aria-pressed="{{ $this->cuando === 'hoy' ? 'true' : 'false' }}">Todo el día</button>
        </div>
    </div>

    @if ($asignaciones->isEmpty())
        <p class="text-sm opacity-75">
            {{ $this->cuando === 'hoy' ? 'Hoy no hay actividades con persona a cargo.' : 'Ahora no hay actividades con persona a cargo, ni empieza ninguna en la próxima media hora.' }}
            Se asigna desde la agenda de cada pantalla, en «Persona a cargo».
        </p>
    @else
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr><th>Salón</th><th>Actividad</th><th>A cargo</th><th>Llegada</th></tr>
                </thead>
                <tbody>
                    @foreach ($asignaciones as ['actividad' => $a, 'estado' => $e])
                        <tr wire:key="asignacion-{{ $a->id }}">
                            <td>
                                <a href="{{ \App\Filament\Resources\Pantallas\PantallaResource::getUrl('edit', ['record' => $a->pantalla]) }}">{{ $a->pantalla->salon }}</a>
                                <span class="sub">
                                    @if ($a->pantalla->piso)
                                        <button type="button" class="enlace" wire:click="elegirPiso({{ $a->pantalla->piso_id }})">{{ $a->pantalla->piso->nombreCompleto() }}</button>
                                    @else
                                        Sin ubicar en el mapa
                                    @endif
                                </span>
                            </td>
                            <td>{{ $a->titulo }}<span class="sub">{{ $a->horario() }}</span></td>
                            <td>{{ $a->persona?->name ?? '—' }}</td>
                            <td>
                                <span class="mapa-estado" style="--color:{{ $e['color'] }}">{{ $e['texto'] }}</span>
                                @if ($e['llegada_at'])
                                    <span class="sub">Marcó a las {{ $e['llegada_at']->timezone($tz)->format('H:i') }}</span>
                                @endif
                                @if ($e['fuera_de_red'])
                                    <span class="sub" style="color:#E0483E;opacity:1;font-weight:600">Desde otra red, no la de la U</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
