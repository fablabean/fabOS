@extends('layouts.publico')
@section('title', config('fabos.lab.name') . ' · ' . config('fabos.lab.tagline'))

@section('styles')
@include('publico.banner-estilos')

    .anuncio{
        background:var(--surface);border:1px solid var(--rule);border-left:3px solid var(--accent);
        border-radius:6px;padding:.9rem 1rem;margin-bottom:.7rem;
    }
    .anuncio b{display:block;font-size:1rem;margin-bottom:.5rem}
    .anuncio audio{width:100%;max-width:28rem;height:2.4rem;display:block}
    .anuncio p{margin:.6rem 0 0;font-size:.9rem;color:var(--muted);white-space:pre-line}

    .areas{display:grid;grid-template-columns:repeat(auto-fit,minmax(13rem,1fr));gap:.7rem}
    .area{
        background:var(--surface);border:1px solid var(--rule);border-radius:6px;
        overflow:hidden;text-decoration:none;color:inherit;display:block;
    }
    .area:hover{border-color:var(--accent)}
    /* La foto del area, sobre el nombre: «impresion 3D» se reconoce de un
       vistazo por la maquina, no por el rotulo. Mas baja que la del equipo
       -16/9 y no 4/3- porque son nueve tarjetas y no tienen que empujar el
       resto de la portada fuera de la pantalla. */
    .area .foto{aspect-ratio:16/9;background:var(--ground);display:block;
                width:100%;object-fit:cover}
    .area .txt{padding:1rem}
    .area b{display:block;font-size:1rem;margin-bottom:.15rem}
    .area span{font-size:.85rem;color:var(--muted)}

    .equipos{display:grid;grid-template-columns:repeat(auto-fill,minmax(16rem,1fr));gap:1rem}
    .equipo{
        background:var(--surface);border:1px solid var(--rule);border-radius:6px;
        overflow:hidden;text-decoration:none;color:inherit;display:block;
    }
    .equipo:hover{border-color:var(--accent)}
    .equipo .foto{aspect-ratio:4/3;background:var(--ground);display:block;
                  width:100%;object-fit:cover}
    .equipo .sinfoto{
        aspect-ratio:4/3;display:flex;align-items:center;justify-content:center;
        background:var(--ground);color:var(--muted);
        font-family:ui-monospace,Consolas,monospace;font-size:.66rem;letter-spacing:.14em;
    }
    .equipo .txt{padding:.8rem .9rem}
    .equipo .txt b{display:block;font-size:.95rem;margin-bottom:.15rem}
    .equipo .txt span{font-size:.8rem;color:var(--muted)}

    /* Tres columnas fijas: con `auto-fill` la rejilla metia cinco modulos por
       fila en un monitor ancho y cada uno quedaba en una columna angosta con
       el texto partido palabra por palabra. */
    .mapa{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.7rem}
    @media (max-width:62rem){.mapa{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media (max-width:40rem){.mapa{grid-template-columns:minmax(0,1fr)}}
    .modulo{
        background:var(--surface);border:1px solid var(--rule);border-radius:6px;
        padding:.9rem 1rem;position:relative;
    }
    /* El dibujo, en la esquina de enfrente del rotulo: no empuja el texto ni
       le anade altura a la tarjeta, que son nueve. Discreto a proposito -lo
       que hay que leer es el nombre del modulo, no el icono-. */
    .modulo .icono{
        position:absolute;top:.85rem;right:1rem;
        width:1.5rem;height:1.5rem;color:var(--muted);opacity:.5;
    }
    .modulo.listo .icono{color:var(--accent);opacity:.65}
    .modulo .icono svg{width:100%;height:100%;display:block}
    .modulo.listo{border-left:3px solid var(--accent)}
    .modulo.curso{border-left:3px solid #A45A17}
    .modulo.proximo{opacity:.72}
    .modulo b{display:block;font-size:.98rem;margin-bottom:.2rem}
    .modulo span{font-size:.86rem;color:var(--muted);display:block}
    .marca{
        display:inline-flex;align-items:center;gap:.35rem;
        font-family:ui-monospace,Consolas,monospace;font-size:.6rem;letter-spacing:.14em;
        text-transform:uppercase;margin-bottom:.45rem;
    }
    .marca.listo{color:var(--accent)}
    .marca.curso{color:#A45A17}
    .marca.proximo{color:var(--muted)}
    @media (prefers-color-scheme:dark){
        .modulo.curso{border-left-color:#DFA163}
        .marca.curso{color:#DFA163}
    }
    .avance{
        display:flex;align-items:center;gap:.8rem;margin:0 0 1.4rem;
        font-size:.88rem;color:var(--muted);flex-wrap:wrap;
    }
    .barra{flex:1;min-width:10rem;height:5px;background:var(--rule);border-radius:3px;overflow:hidden}
    .barra i{display:block;height:100%;background:var(--accent)}

    /* ---------- la temperatura del laboratorio ----------
       Un display de siete segmentos con su termómetro en píxeles. La pantalla
       es oscura en los dos temas, como un LCD de verdad. */
    .ahora{display:flex;align-items:center;justify-content:space-between;gap:1.2rem;flex-wrap:wrap}
    .ahora .txt{flex:1;min-width:14rem}
    .ahora .txt p{margin:.2rem 0 0;color:var(--muted);font-size:.9rem;max-width:30rem}
    /* En claro, una pantalla LCD reflectiva, como la de una calculadora; en
       oscuro, la de segmentos que brillan. */
    .clima{
        --lcd-fondo:#C9D3B6; --lcd-borde:#9AA68A; --lcd-marco:#B8C3A4; --lcd-seg:#1F2A1C;
        --lcd-fantasma:.1; --lcd-brillo:none; --lcd-texto:#3E4A38; --lcd-vivo:#1F2A1C;
        --lcd-termo:#2E3A2B; --lcd-mercurio:#C4391F; --lcd-barrido:rgba(0,0,0,.03);
        --lcd-luz:inset 0 2px 6px rgba(0,0,0,.18);
        background:var(--lcd-fondo);border:1px solid var(--lcd-borde);border-radius:10px;padding:.7rem .95rem .55rem;
        box-shadow:inset 0 0 0 3px var(--lcd-marco), var(--lcd-luz);
        position:relative;overflow:hidden;
    }
    @media (prefers-color-scheme:dark){
        :root:not([data-theme="light"]) .clima{
            --lcd-fondo:#0B1410; --lcd-borde:#23362D; --lcd-marco:#101C17; --lcd-seg:#5CF2D6;
            --lcd-fantasma:.07; --lcd-brillo:drop-shadow(0 0 3px rgba(92,242,214,.55)); --lcd-texto:#7FA79B; --lcd-vivo:#5CF2D6;
            --lcd-termo:#9FB8AE; --lcd-mercurio:#FF6B4A; --lcd-barrido:rgba(255,255,255,.035);
            --lcd-luz:inset 0 0 22px rgba(92,201,184,.08);
        }
    }
    :root[data-theme="dark"] .clima{
        --lcd-fondo:#0B1410; --lcd-borde:#23362D; --lcd-marco:#101C17; --lcd-seg:#5CF2D6;
        --lcd-fantasma:.07; --lcd-brillo:drop-shadow(0 0 3px rgba(92,242,214,.55)); --lcd-texto:#7FA79B; --lcd-vivo:#5CF2D6;
        --lcd-termo:#9FB8AE; --lcd-mercurio:#FF6B4A; --lcd-barrido:rgba(255,255,255,.035);
        --lcd-luz:inset 0 0 22px rgba(92,201,184,.08);
    }
    /* Las líneas de barrido de una pantalla, muy suaves. */
    .clima::after{
        content:"";position:absolute;inset:0;pointer-events:none;
        background:repeating-linear-gradient(to bottom, var(--lcd-barrido) 0 1px, transparent 1px 3px);
    }
    .clima .lcd{display:flex;align-items:flex-end;gap:.7rem}
    .clima .pix{width:1.7rem;height:3.4rem;flex:none}
    .clima .pix .borde{fill:var(--lcd-termo)}
    .clima .pix .mercurio{fill:var(--lcd-mercurio)}
    .clima .dig{height:3.4rem;width:auto;display:block}
    .clima .dig .on{fill:var(--lcd-seg);filter:var(--lcd-brillo)}
    .clima .dig .off{fill:var(--lcd-seg);opacity:var(--lcd-fantasma)}
    .clima .unidad{
        font-family:ui-monospace,Consolas,monospace;font-weight:700;font-size:1.1rem;
        color:var(--lcd-seg);align-self:flex-start;margin-top:.1rem;
    }
    .clima .lcd-pie{
        display:flex;gap:.9rem;margin-top:.45rem;
        font-family:ui-monospace,Consolas,monospace;font-size:.62rem;letter-spacing:.14em;color:var(--lcd-texto);
    }
    .clima .vivo{display:inline-flex;align-items:center;gap:.35rem;color:var(--lcd-vivo);font-weight:700}
    .clima .vivo i{width:6px;height:6px;background:var(--lcd-mercurio);display:inline-block;animation:parpadeo 1.2s steps(2,start) infinite}
    @keyframes parpadeo{to{visibility:hidden}}
    @media (prefers-reduced-motion:reduce){.clima .vivo i{animation:none}}
@endsection

@section('content')

@include('publico.banner')

<main>
    {{-- Los anuncios con voz, lo primero: son lo que tiene fecha —un horario
         especial, una feria—. El texto va escrito además de dicho: quien está
         en una sala con el sonido apagado, o no oye, también tiene que
         enterarse. Sin anuncios no se pinta nada. --}}
    @if ($anuncios->isNotEmpty())
        <section class="anuncios" style="padding-bottom:0">
            <p class="rotulo">Anuncios</p>
            @foreach ($anuncios as $anuncio)
                <article class="anuncio">
                    <b>{{ $anuncio->titulo }}</b>
                    <audio controls preload="none" src="{{ $anuncio->audioUrl() }}"
                           aria-label="Escuchar: {{ $anuncio->titulo }}"></audio>
                    <p>{{ $anuncio->texto }}</p>
                </article>
            @endforeach
        </section>
    @endif

    {{-- La temperatura del laboratorio, de su sensor LoRaWAN. Se refresca
         sola cada minuto; sin dato reciente la franja no aparece. --}}
    @if ($clima)
        <section class="ahora" style="padding-bottom:0">
            <div class="txt">
                <p class="rotulo">Ahora en el FabLab</p>
                <p>Así está el laboratorio en este momento, según el sensor del piso 3 que nos habla por LoRaWAN.</p>
            </div>
            <div id="clima-portada" data-url="{{ route('publico.clima') }}">
                @include('publico.clima')
            </div>
        </section>
        <script>
            (() => {
                const caja = document.getElementById('clima-portada');
                const refrescar = async () => {
                    if (document.hidden) return;
                    try {
                        const r = await fetch(caja.dataset.url + '?t=' + Date.now(), {headers: {'X-Requested-With': 'fetch'}});
                        if (r.ok) caja.innerHTML = await r.text();
                    } catch (e) {}
                };
                setInterval(refrescar, 60000);
            })();
        </script>
    @endif

    {{-- La guía de reservas, también aquí: es la primera pregunta de quien
         llega —«¿y yo por dónde?»— y no debería tener que encontrar la
         página de reservas para hacerla. La respuesta lleva a reservas con
         el camino resaltado. --}}
    @if (app(\App\Services\Ia\GuiaDeReservas::class)->disponible())
        <section style="padding-bottom:0">
            @include('publico.guia')
        </section>
    @endif

    <section>
        <p class="rotulo">Qué hay</p>
        {{-- El numero se cuenta, no se escribe: decia «Siete areas de trabajo»
             con nueve tarjetas debajo. Un area nueva ya no deja mintiendo a la
             portada. --}}
        <h2 style="margin-bottom:1.2rem">
            {{ $areas->count() }} {{ $areas->count() === 1 ? 'área de trabajo' : 'áreas de trabajo' }}
        </h2>
        <div class="areas">
            @foreach ($areas as $area)
                {{-- Al area, no a un ancla: la pagina ya no pinta todas las
                     secciones de golpe, asi que el ancla no llevaba a ningun
                     sitio. --}}
                <a class="area" href="{{ route('publico.reservas', ['area' => $area->slug]) }}">
                    {{-- Sin foto no se pinta un hueco gris: la tarjeta se queda
                         como estaba, que es como esta seccion funcionaba hasta
                         ahora y sigue leyendose bien. --}}
                    @if ($area->fotoUrl())
                        <img class="foto" src="{{ $area->fotoUrl() }}" alt="{{ $area->name }}" loading="lazy">
                    @endif
                    <div class="txt">
                        <b>{{ $area->name }}</b>
                        <span>{{ $area->equipos_count }} {{ $area->equipos_count === 1 ? 'equipo' : 'equipos' }}</span>
                    </div>
                </a>
            @endforeach
        </div>
    </section>

    <section style="padding-top:0">
        <p class="rotulo">Algunos equipos</p>
        <h2 style="margin-bottom:1.2rem">Con lo que puedes trabajar</h2>
        <div class="equipos">
            @foreach ($destacados as $e)
                <a class="equipo" href="{{ route('publico.equipo', $e) }}">
                    @if ($e->photoUrl())
                        <img class="foto" src="{{ $e->photoUrl() }}" alt="{{ $e->name }}" loading="lazy">
                    @else
                        <div class="sinfoto">sin foto</div>
                    @endif
                    <div class="txt">
                        <b>{{ $e->name }}</b>
                        <span>{{ $e->area?->name }}</span>
                    </div>
                </a>
            @endforeach
        </div>
        <p style="margin-top:1.4rem">
            <a href="{{ route('publico.reservas') }}">Ver el catálogo completo →</a>
        </p>
    </section>

    <section style="padding-top:0">
        <p class="rotulo">En construcción</p>
        <h2 style="margin-bottom:.4rem">El sistema se está armando por partes</h2>
        <p class="lead" style="margin-bottom:1.4rem">
            Esto es lo que ya funciona y lo que viene. Se actualiza a medida que avanzamos.
        </p>

        @php
            $mapa = config('fabos.roadmap');
            $listos = collect($mapa)->where('estado', 'listo')->count();
            $total = count($mapa);
            $rotulos = ['listo' => 'Funcionando', 'curso' => 'En curso', 'proximo' => 'Próximo'];
        @endphp

        <div class="avance">
            <span><strong>{{ $listos }}</strong> de {{ $total }} módulos funcionando</span>
            <span class="barra"><i style="width:{{ round($listos / $total * 100) }}%"></i></span>
        </div>

        <div class="mapa">
            @foreach ($mapa as $m)
                <div class="modulo {{ $m['estado'] }}">
                    @include('publico.icono-modulo', ['icono' => $m['icono'] ?? null])
                    <span class="marca {{ $m['estado'] }}">{{ $rotulos[$m['estado']] }}</span>
                    <b>{{ $m['nombre'] }}</b>
                    <span>{{ $m['detalle'] }}</span>
                </div>
            @endforeach
        </div>
    </section>

    {{-- «Tres pasos» —ingresa, habilitate, reserva— se retira: lo que hay que
         hacer se dice en cada sitio donde toca hacerlo, y repetirlo al final
         de la portada alargaba la pagina sin añadir nada. --}}
</main>

@endsection
