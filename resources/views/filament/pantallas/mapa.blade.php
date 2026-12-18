<x-filament-panels::page>
    <style>
        .mapa { display:grid; grid-template-columns:minmax(0, 1fr); gap:1.25rem }
        @media (min-width: 1024px) { .mapa { grid-template-columns:14rem minmax(0, 1fr) } }
        .mapa-pisos h3 { font-size:.72rem; font-weight:600; letter-spacing:.06em; text-transform:uppercase; opacity:.6; margin:.9rem 0 .35rem }
        .mapa-pisos h3:first-child { margin-top:0 }
        .mapa-pisos button { display:flex; width:100%; align-items:center; gap:.5rem; padding:.4rem .6rem; border-radius:.5rem; font-size:.875rem; text-align:left }
        .mapa-pisos button:hover { background:rgb(0 0 0 / .05) }
        .dark .mapa-pisos button:hover { background:rgb(255 255 255 / .06) }
        .mapa-pisos button[aria-current="true"] { background:rgb(0 0 0 / .08); font-weight:600 }
        .dark .mapa-pisos button[aria-current="true"] { background:rgb(255 255 255 / .1) }
        .mapa-pisos .n { margin-left:auto; font-size:.75rem; opacity:.65 }
        .mapa-pisos .alerta { width:.5rem; height:.5rem; border-radius:50%; background:#E0483E }
        .mapa-sin { margin-top:1rem; font-size:.85rem }
        .mapa-sin a { text-decoration:underline; text-underline-offset:2px }
        .mapa-titulo { font-size:1rem; font-weight:600; margin-bottom:.6rem }
    </style>

    @if ($edificios->isEmpty())
        <x-filament::section>
            <p class="text-sm">Aún no hay planos. Súbelos en
                <a class="underline" href="{{ \App\Filament\Resources\Pisos\PisoResource::getUrl() }}">Planos de los pisos</a>
                y después ubica cada pantalla desde su ficha.</p>
        </x-filament::section>
    @else
        <div class="mapa">
            <nav class="mapa-pisos" aria-label="Pisos">
                @foreach ($edificios as $edificio)
                    <h3>{{ $edificio->nombre }}</h3>
                    @foreach ($edificio->pisos as $p)
                        <button type="button" wire:click="elegirPiso({{ $p->id }})" aria-current="{{ $piso?->id === $p->id ? 'true' : 'false' }}">
                            {{ $p->nombre }}
                            @if (($alertas[$p->id] ?? 0) > 0)
                                <span class="alerta" title="Hay pantallas por cargar o sin señal"></span>
                            @endif
                            <span class="n">{{ $cuantas[$p->id] ?? 0 }}</span>
                        </button>
                    @endforeach
                @endforeach
            </nav>

            <div>
                @if ($piso?->tienePlano())
                    <p class="mapa-titulo">{{ $piso->nombreCompleto() }}
                        <span class="text-sm font-normal opacity-70">· {{ count($puntos) }} {{ count($puntos) === 1 ? 'pantalla' : 'pantallas' }}</span></p>
                    @include('filament.planos.lienzo', ['piso' => $piso, 'puntos' => $puntos])
                @elseif ($piso)
                    <p class="text-sm">Este piso aún no tiene plano.</p>
                @endif

                @if ($sinUbicar->isNotEmpty())
                    <p class="mapa-sin">
                        <strong>Sin ubicar ({{ $sinUbicar->count() }}):</strong>
                        @foreach ($sinUbicar as $p)
                            <a href="{{ \App\Filament\Resources\Pantallas\PantallaResource::getUrl('edit', ['record' => $p]) }}">{{ $p->salon }}</a>@if (! $loop->last), @endif
                        @endforeach
                    </p>
                @endif
            </div>
        </div>
    @endif
</x-filament-panels::page>
