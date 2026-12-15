<x-filament-panels::page>
    <style>
        .sensor-vivo { --serie: #257de0; --superficie: #ffffff; --rejilla: rgba(0, 0, 0, .07); --eje: #6b7280; --texto: #111827; }
        .dark .sensor-vivo { --serie: #338ced; --superficie: #18181b; --rejilla: rgba(255, 255, 255, .08); --eje: #9ca3af; --texto: #f3f4f6; }
        .sensor-vivo .tarjetas { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr)); }
        .sensor-vivo .tarjeta { border: 1px solid var(--rejilla); border-radius: .75rem; padding: .75rem 1rem; background: var(--superficie); }
        .sensor-vivo .tarjeta span { display: block; font-size: .78rem; color: var(--eje); }
        .sensor-vivo .tarjeta strong { display: block; font-size: 1.5rem; font-weight: 600; color: var(--texto); font-variant-numeric: tabular-nums; }
        .sensor-vivo .graficas { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr)); }
        .sensor-vivo .grafica { position: relative; border: 1px solid var(--rejilla); border-radius: .75rem; padding: .75rem 1rem .5rem; background: var(--superficie); }
        .sensor-vivo .grafica h3 { font-size: .9rem; font-weight: 600; color: var(--texto); }
        .sensor-vivo .grafica p { font-size: .75rem; color: var(--eje); }
        .sensor-vivo .grafica svg { width: 100%; height: auto; display: block; touch-action: pan-y; }
        .sensor-vivo .grafica svg text { font-size: 11px; fill: var(--eje); font-variant-numeric: tabular-nums; }
        .sensor-vivo .tooltip { position: absolute; top: 2.6rem; transform: translateX(-50%); pointer-events: none; white-space: nowrap;
            background: var(--texto); color: var(--superficie); font-size: .75rem; padding: .2rem .5rem; border-radius: .375rem; }
        .sensor-vivo table { width: 100%; font-size: .8rem; border-collapse: collapse; }
        .sensor-vivo th, .sensor-vivo td { text-align: left; padding: .35rem .5rem; border-bottom: 1px solid var(--rejilla); font-variant-numeric: tabular-nums; }
        .sensor-vivo th { color: var(--eje); font-weight: 500; }
    </style>

    <div class="sensor-vivo" wire:poll.10s style="display:grid;gap:1.5rem">
        <div style="display:flex;flex-wrap:wrap;gap:.5rem 1rem;align-items:center;font-size:.85rem;color:var(--eje)">
            @if (! $sensor->activo)
                <x-filament::badge color="gray">Apagado</x-filament::badge>
            @elseif (! $sensor->ultima_lectura_at)
                <x-filament::badge color="danger">Sin datos todavía</x-filament::badge>
            @elseif ($sinSenal)
                <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">Sin señal</x-filament::badge>
            @else
                <x-filament::badge color="success" icon="heroicon-m-signal">Recibiendo</x-filament::badge>
            @endif

            @if ($sensor->ultima_lectura_at)
                <span>Último dato {{ $sensor->ultima_lectura_at->locale('es')->diffForHumans() }}
                    ({{ $sensor->ultima_lectura_at->copy()->timezone($zona)->format('H:i') }})</span>
            @endif
            @if ($intervalo)
                <span>Reporta cada ~{{ max(1, (int) round($intervalo / 60)) }} min</span>
            @endif
            @if ($sensor->rssi !== null)
                <span>Señal {{ $sensor->rssi }} dBm · SNR {{ number_format((float) $sensor->snr, 1, ',', '.') }} dB{{ $sensor->gateway ? ' · ' . $sensor->gateway : '' }}</span>
            @endif
            <span style="margin-left:auto">Se actualiza solo · {{ $actualizado }}</span>
        </div>

        @if ($ultimos->isEmpty())
            <x-filament::section>
                Todavía no llega ningún dato de este sensor. Revisa el webhook de TTN con «Conectar con TTN» en la lista de sensores.
            </x-filament::section>
        @else
            <div class="tarjetas">
                @foreach ($ultimos as $m)
                    <div class="tarjeta"><span>{{ $m['nombre'] }}</span><strong>{{ $m['valor'] }}</strong></div>
                @endforeach
            </div>

            <div style="display:flex;gap:.5rem;align-items:center">
                <span style="font-size:.85rem;color:var(--eje)">Ver las últimas</span>
                @foreach ($rangos as $r)
                    <x-filament::button size="sm" :color="$rango === $r ? 'primary' : 'gray'" wire:click="elegirRango('{{ $r }}')">
                        {{ ['6h' => '6 horas', '24h' => '24 horas', '7d' => '7 días'][$r] }}
                    </x-filament::button>
                @endforeach
            </div>

            @if ($graficas->isEmpty())
                <p style="font-size:.85rem;color:var(--eje)">No hay datos en este rango.</p>
            @endif

            <div class="graficas">
                @foreach ($graficas as $gr)
                    @php($g = $gr['g'])
                    {{-- La clave cambia con cada dato nuevo: así Alpine toma los puntos nuevos. --}}
                    <div class="grafica" wire:key="g-{{ $gr['clave'] }}-{{ $rango }}-{{ count($g['puntos']) }}-{{ md5($g['trazo']) }}"
                         x-data="{ p: @js($g['puntos']), i: null,
                             mover(e) {
                                 const r = this.$refs.svg.getBoundingClientRect();
                                 const x = (e.clientX - r.left) / r.width * {{ $g['ancho'] }};
                                 let mejor = null, d = Infinity;
                                 this.p.forEach((q, n) => { const k = Math.abs(q.x - x); if (k < d) { d = k; mejor = n; } });
                                 this.i = mejor;
                             } }">
                        <h3>{{ $gr['nombre'] }}{{ $gr['unidad'] ? ' (' . $gr['unidad'] . ')' : '' }}</h3>
                        <p>mín {{ $g['minimo'] }} · máx {{ $g['maximo'] }}</p>

                        <svg x-ref="svg" viewBox="0 0 {{ $g['ancho'] }} {{ $g['alto'] }}" role="img"
                             aria-label="{{ $gr['nombre'] }}: de {{ $g['minimo'] }} a {{ $g['maximo'] }} en el rango elegido"
                             x-on:pointermove="mover($event)" x-on:pointerleave="i = null">
                            @foreach ($g['marcas'] as $m)
                                <line x1="{{ \App\Support\GraficaDeLinea::IZQUIERDA }}" x2="{{ $g['ancho'] - 12 }}" y1="{{ $m['y'] }}" y2="{{ $m['y'] }}" stroke="var(--rejilla)" />
                                <text x="{{ \App\Support\GraficaDeLinea::IZQUIERDA - 6 }}" y="{{ $m['y'] + 4 }}" text-anchor="end">{{ $m['etiqueta'] }}</text>
                            @endforeach
                            @foreach ($g['horas'] as $n => $h)
                                <text x="{{ $h['x'] }}" y="{{ $g['alto'] - 6 }}" text-anchor="{{ $n === 0 ? 'start' : ($loop->last ? 'end' : 'middle') }}">{{ $h['etiqueta'] }}</text>
                            @endforeach

                            <path d="{{ $g['trazo'] }}" fill="none" stroke="var(--serie)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                            @foreach ($g['puntos'] as $q)
                                @if ($q['solo'])
                                    <circle cx="{{ $q['x'] }}" cy="{{ $q['y'] }}" r="3" fill="var(--serie)" />
                                @endif
                            @endforeach

                            <g x-show="i !== null" x-cloak>
                                <line x-bind:x1="i !== null ? p[i].x : 0" x-bind:x2="i !== null ? p[i].x : 0" y1="10" y2="{{ $g['base'] }}" stroke="var(--eje)" stroke-dasharray="3 3" />
                                <circle x-bind:cx="i !== null ? p[i].x : 0" x-bind:cy="i !== null ? p[i].y : 0" r="4.5" fill="var(--serie)" stroke="var(--superficie)" stroke-width="2" />
                            </g>
                        </svg>

                        <div class="tooltip" x-show="i !== null" x-cloak
                             x-bind:style="i !== null ? `left: calc(1rem + (100% - 2rem) * ${p[i].x / {{ $g['ancho'] }}})` : ''"
                             x-text="i !== null ? `${p[i].valor} · ${p[i].hora}` : ''"></div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($recientes->isNotEmpty())
            <x-filament::section heading="Últimas lecturas" collapsible collapsed>
                <table>
                    <thead>
                        <tr><th>Hora</th><th>Datos</th><th>Señal</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($recientes as $l)
                            <tr>
                                <td style="white-space:nowrap">{{ $l->recibida_at->copy()->timezone($zona)->locale('es')->isoFormat('D MMM, HH:mm:ss') }}</td>
                                <td>
                                    @php($valores = \App\Services\Iot\Magnitudes::ordenar($l->valores ?? []))
                                    {{ collect($valores)->map(fn ($v, $k) => \App\Services\Iot\Magnitudes::de($k)['nombre'] . ' ' . \App\Services\Iot\Magnitudes::formatear($k, $v))->implode(' · ') ?: 'Sin datos decodificados' }}
                                </td>
                                <td style="white-space:nowrap">{{ $l->rssi !== null ? $l->rssi . ' dBm' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
