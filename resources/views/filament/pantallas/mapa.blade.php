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
        .mapa-vistas { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; margin-bottom:1rem }
        .mapa-seg { display:inline-flex; border:1px solid rgb(0 0 0 / .15); border-radius:.5rem; overflow:hidden; font-size:.85rem }
        .dark .mapa-seg { border-color:rgb(255 255 255 / .18) }
        .mapa-seg button { padding:.35rem .8rem; font-weight:500 }
        .mapa-seg button + button { border-left:1px solid rgb(0 0 0 / .12) }
        .dark .mapa-seg button + button { border-left-color:rgb(255 255 255 / .14) }
        .mapa-seg button[aria-pressed="true"] { background:rgb(0 0 0 / .8); color:#fff }
        .dark .mapa-seg button[aria-pressed="true"] { background:rgb(255 255 255 / .85); color:#111 }
        .mapa-aviso { font-size:.85rem; padding:.55rem .8rem; border-radius:.5rem; background:rgb(242 165 22 / .14); border:1px solid rgb(242 165 22 / .45) }
        .mapa-lista { margin-top:1.5rem }
        .mapa-lista h2 { font-size:1rem; font-weight:600; margin-bottom:.6rem }
        .mapa-lista table { width:100%; font-size:.85rem; border-collapse:collapse }
        .mapa-lista th { text-align:left; font-weight:600; font-size:.75rem; text-transform:uppercase; letter-spacing:.04em; opacity:.6; padding:.4rem .6rem }
        .mapa-lista td { padding:.55rem .6rem; border-top:1px solid rgb(0 0 0 / .07); vertical-align:top }
        .dark .mapa-lista td { border-top-color:rgb(255 255 255 / .08) }
        .mapa-lista .sub { display:block; font-size:.78rem; opacity:.65 }
        .mapa-lista a, .mapa-lista button.enlace { text-decoration:underline; text-underline-offset:2px }
        .mapa-estado { display:inline-flex; align-items:center; gap:.4rem; font-weight:600; white-space:nowrap }
        .mapa-estado::before { content:''; width:.7rem; height:.7rem; border-radius:50%; background:var(--color); border:2px solid rgb(0 0 0 / .65) }
        .dark .mapa-estado::before { border-color:rgb(255 255 255 / .7) }
    </style>

    <div class="mapa-vistas">
        <div class="mapa-seg" role="group" aria-label="Qué mostrar">
            <button type="button" wire:click="verComo('estado')" aria-pressed="{{ $this->ver === 'estado' ? 'true' : 'false' }}">Estado de las pantallas</button>
            <button type="button" wire:click="verComo('llegadas')" aria-pressed="{{ $this->ver === 'llegadas' ? 'true' : 'false' }}">Llegadas</button>
        </div>
        @if ($this->ver === 'llegadas' && $sinRedes)
            <span class="mapa-aviso">Aún no están definidas las redes de la universidad: la llegada se acepta desde cualquier lado. Defínelas en «Control de llegada».</span>
        @endif
    </div>

    @if ($this->ver === 'llegadas')
        <div wire:poll.30s></div>
    @endif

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
                                <span class="alerta" title="{{ $this->ver === 'llegadas' ? 'Hay llegadas tarde o pendientes' : 'Hay pantallas por cargar o sin señal' }}"></span>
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
                    @include('filament.planos.lienzo', ['piso' => $piso, 'puntos' => $puntos, 'leyenda' => $leyenda])
                @elseif ($piso)
                    <p class="text-sm">Este piso aún no tiene plano.</p>
                @endif

                @if ($this->ver === 'llegadas')
                    @include('filament.pantallas.lista-de-llegadas')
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
