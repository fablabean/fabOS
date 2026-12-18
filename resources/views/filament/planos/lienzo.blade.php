{{--
    El plano de un piso con sus puntos, en boceto (lápiz sobre papel) o tal cual.

    $piso      el Piso, con plano
    $puntos    [['x','y','etiqueta','estado','detalle','url'], ...] en porcentaje
    $editable  null, o ['x' => ruta del estado, 'y' => ruta, 'etiqueta' => texto]: un clic pone ese punto
    $leyenda   opcional: [clave => [texto, color]] en vez de la del estado de las pantallas;
               entonces cada punto trae su 'color' y, si debe latir, 'alerta' => true
--}}
@php
    $editable = $editable ?? null;
    $puntos = $puntos ?? [];
    $leyenda = $leyenda ?? null;
@endphp

@once
<style>
    .plano { --tinta:#2B2A28; --papel:#F7F3E9; --cuadricula:rgb(70 110 160 / .09); }
    .dark .plano { --tinta:#ECE7DA; --papel:#1E1D1B; --cuadricula:rgb(255 255 255 / .05); }
    .plano-barra { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; margin-bottom:.6rem; font-size:.8rem }
    .plano-grupo { display:inline-flex; border:1px solid rgb(0 0 0 / .15); border-radius:.5rem; overflow:hidden }
    .dark .plano-grupo { border-color:rgb(255 255 255 / .18) }
    .plano-grupo button { padding:.3rem .7rem; background:transparent; color:inherit; font-weight:500 }
    .plano-grupo button + button { border-left:1px solid rgb(0 0 0 / .12) }
    .dark .plano-grupo button + button { border-left-color:rgb(255 255 255 / .14) }
    .plano-grupo button[aria-pressed="true"] { background:var(--tinta); color:var(--papel) }
    .plano-ayuda { opacity:.7; margin-left:auto }
    .plano-marco { overflow:auto; max-height:78vh; border-radius:.75rem; border:1px solid rgb(0 0 0 / .1); background:var(--papel);
        background-image:linear-gradient(var(--cuadricula) 1px, transparent 1px), linear-gradient(90deg, var(--cuadricula) 1px, transparent 1px);
        background-size:22px 22px }
    .dark .plano-marco { border-color:rgb(255 255 255 / .1) }
    .plano-lienzo { position:relative; margin:0 auto; transition:width .2s ease }
    .plano-lienzo img { display:block; width:100%; height:auto; user-select:none; -webkit-user-drag:none }
    .plano-lienzo.editable img { cursor:crosshair }
    .dark .plano-lienzo img.boceto { filter:invert(.88) sepia(.15) }
    .plano-punto { position:absolute; transform:translate(-50%, -50%); z-index:2; text-decoration:none }
    .plano-punto .marca { display:block; width:16px; height:16px; border-radius:50%; border:2.5px solid var(--tinta); background:var(--color); box-shadow:0 0 0 3px var(--papel) }
    .plano-punto .onda { position:absolute; inset:-9px; border-radius:50%; border:2px solid var(--color); opacity:0; animation:plano-onda 1.8s ease-out infinite; pointer-events:none }
    .plano-punto .rotulo { position:absolute; left:50%; bottom:calc(100% + 6px); transform:translateX(-50%) rotate(-2deg); white-space:nowrap;
        padding:.05rem .45rem; border:1.5px solid var(--tinta); border-radius:.35rem; background:var(--papel); color:var(--tinta);
        font:700 .78rem/1.35 ui-rounded, 'Segoe UI', system-ui, sans-serif; box-shadow:2px 2px 0 var(--tinta) }
    .plano-punto .detalle { display:none; position:absolute; left:50%; top:calc(100% + 8px); transform:translateX(-50%); white-space:nowrap; z-index:3;
        padding:.35rem .55rem; border-radius:.4rem; background:var(--tinta); color:var(--papel); font-size:.75rem; line-height:1.4 }
    .plano-punto:hover, .plano-punto:focus-visible { z-index:4 }
    .plano-punto:hover .detalle, .plano-punto:focus-visible .detalle { display:block }
    .plano-punto.otro { opacity:.45 } .plano-punto.otro .rotulo { box-shadow:none; font-weight:500 }
    .plano-punto.nuevo .marca { width:20px; height:20px; animation:plano-cae .35s cubic-bezier(.3,1.6,.5,1) }
    .plano-leyenda { display:flex; flex-wrap:wrap; gap:.9rem; margin-top:.6rem; font-size:.78rem; opacity:.85 }
    .plano-leyenda span::before { content:''; display:inline-block; width:.7rem; height:.7rem; border-radius:50%; margin-right:.35rem; vertical-align:-.05rem; background:var(--color); border:2px solid var(--tinta) }
    .plano [data-estado="bien"] { --color:#22A05A } .plano [data-estado="bateria"] { --color:#F2A516 }
    .plano [data-estado="sin_senal"] { --color:#E0483E } .plano [data-estado="nunca"] { --color:#A7A9AE }
    .plano [data-estado="nuevo"] { --color:#E0483E }
    @keyframes plano-onda { 0% { transform:scale(.5); opacity:.9 } 100% { transform:scale(1.6); opacity:0 } }
    @keyframes plano-cae { 0% { transform:translateY(-14px) scale(.6) } 100% { transform:none } }
    @media (prefers-reduced-motion: reduce) { .plano-punto .onda, .plano-punto.nuevo .marca { animation:none } }
</style>
@endonce

<div class="plano"
     wire:key="plano-{{ $piso->id }}-{{ $editable ? 'editable' : 'ver' }}"
     x-data="{
        modo: localStorage.getItem('plano-modo') || 'boceto',
        zoom: 1,
        @if ($editable)
            x: $wire.entangle(@js($editable['x'])),
            y: $wire.entangle(@js($editable['y'])),
        @endif
        verModo(m) { this.modo = m; localStorage.setItem('plano-modo', m) },
        poner(e) {
            @if ($editable)
                const b = e.currentTarget.getBoundingClientRect();
                this.x = Math.round(((e.clientX - b.left) / b.width) * 10000) / 100;
                this.y = Math.round(((e.clientY - b.top) / b.height) * 10000) / 100;
            @endif
        },
     }">
    <div class="plano-barra">
        <div class="plano-grupo" role="group" aria-label="Estilo del plano">
            <button type="button" :aria-pressed="modo === 'boceto'" @click="verModo('boceto')">Boceto</button>
            <button type="button" :aria-pressed="modo === 'foto'" @click="verModo('foto')">Original</button>
        </div>
        <div class="plano-grupo" role="group" aria-label="Acercar">
            <button type="button" @click="zoom = Math.max(1, zoom - .5)" :disabled="zoom <= 1" aria-label="Alejar">−</button>
            <button type="button" @click="zoom = 1" x-text="Math.round(zoom * 100) + ' %'"></button>
            <button type="button" @click="zoom = Math.min(3, zoom + .5)" :disabled="zoom >= 3" aria-label="Acercar">+</button>
        </div>
        @if ($editable)
            <span class="plano-ayuda">Haz clic sobre el plano donde está la pantalla.</span>
        @endif
    </div>

    <div class="plano-marco">
        <div class="plano-lienzo {{ $editable ? 'editable' : '' }}" :style="`width:${zoom * 100}%`">
            <img :src="modo === 'foto' ? @js($piso->urlDelPlano('foto')) : @js($piso->urlDelPlano('boceto'))"
                 src="{{ $piso->urlDelPlano('boceto') }}"
                 :class="{ boceto: modo === 'boceto' }"
                 width="{{ $piso->ancho }}" height="{{ $piso->alto }}"
                 alt="Plano de {{ $piso->nombreCompleto() }}"
                 @if ($editable) @click="poner($event)" @endif>

            @foreach ($puntos as $p)
                <a @if (! empty($p['url'])) href="{{ $p['url'] }}" @else tabindex="0" @endif
                   class="plano-punto {{ $editable ? 'otro' : '' }}"
                   data-estado="{{ $p['estado'] ?? 'bien' }}"
                   style="left:{{ $p['x'] }}%; top:{{ $p['y'] }}%; @if (! empty($p['color'])) --color:{{ $p['color'] }}; @endif">
                    @if (($p['alerta'] ?? in_array($p['estado'] ?? '', ['bateria', 'sin_senal'], true)) && ! $editable)
                        <span class="onda"></span>
                    @endif
                    <span class="marca"></span>
                    <span class="rotulo">{{ $p['etiqueta'] }}</span>
                    @if (! empty($p['detalle']))
                        <span class="detalle">{!! nl2br(e($p['detalle'])) !!}</span>
                    @endif
                </a>
            @endforeach

            @if ($editable)
                <template x-if="x !== null && x !== '' && y !== null && y !== ''">
                    <span class="plano-punto nuevo" data-estado="nuevo" :style="`left:${x}%; top:${y}%`">
                        <span class="onda"></span>
                        <span class="marca"></span>
                        <span class="rotulo">{{ $editable['etiqueta'] ?: 'Aquí' }}</span>
                    </span>
                </template>
            @endif
        </div>
    </div>

    @if ($leyenda)
        <div class="plano-leyenda">
            @foreach ($leyenda as $clave => [$texto, $color])
                <span data-estado="{{ $clave }}" style="--color:{{ $color }}">{{ $texto }}</span>
            @endforeach
        </div>
    @elseif (! $editable)
        <div class="plano-leyenda">
            <span data-estado="bien">Al día</span>
            <span data-estado="bateria">Cargar batería</span>
            <span data-estado="sin_senal">Sin señal</span>
            <span data-estado="nunca">Nunca se conectó</span>
        </div>
    @endif
</div>
