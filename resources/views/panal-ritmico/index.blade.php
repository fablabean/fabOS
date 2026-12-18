@extends('layouts.app')
@section('title', 'Panal Rítmico · ' . config('fabos.lab.name'))

@section('content')
    <style>
        .panal-fila{display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;padding:.7rem 0;border-bottom:1px solid var(--rule)}
        .panal-fila:last-child{border-bottom:0}
        .panal-datos{flex:1;min-width:14rem;display:flex;flex-direction:column}
        .panal-acciones{display:flex;gap:.4rem;flex-wrap:wrap}
        .panal-estado{font-size:.85rem;padding:.1rem .6rem;border:1px solid var(--rule);border-radius:999px;white-space:nowrap}
        .panal-listo{color:var(--ok);border-color:var(--ok)}
        .panal-procesando,.panal-en_cola{color:var(--warn);border-color:var(--warn)}
        .panal-error{color:var(--bad);border-color:var(--bad)}
        .panal-oculta{color:var(--muted);border-color:var(--muted)}
        .panal-portada{width:48px;height:48px;border-radius:6px;object-fit:cover;flex:none}
        .panal-sin-portada{display:flex;align-items:center;justify-content:center;background:var(--rule);color:var(--muted);font-size:1.3rem}
        .panal-prog{margin-top:.4rem}
        .panal-barra{height:6px;border-radius:999px;background:var(--rule);overflow:hidden}
        .panal-barra span{display:block;height:100%;background:var(--warn);transition:width .6s}
        .panal-pasos{display:flex;gap:.9rem;list-style:none;margin:.35rem 0 .1rem;padding:0;font-size:.8rem;color:var(--muted)}
        .panal-pasos .hecho{color:var(--ok)}
        .panal-pasos .hecho::before{content:"✓ "}
        .panal-pasos .actual{color:var(--warn);font-weight:700}
        .panal-zona{display:block;border:2px dashed var(--rule);border-radius:8px;padding:1.4rem;text-align:center;cursor:pointer;color:var(--muted)}
        .panal-zona.sobre{border-color:var(--accent);color:var(--accent)}
        .panal-zona input{display:none}
        .panal-sube{display:flex;gap:.8rem;flex-wrap:wrap;align-items:flex-start;padding:.7rem 0;border-bottom:1px solid var(--rule)}
        .panal-sube .campos{flex:1;min-width:15rem;display:flex;flex-direction:column;gap:.35rem}
        .panal-sube .dos{display:flex;gap:.4rem;flex-wrap:wrap}
        .panal-sube .dos input{flex:1;min-width:9rem}
        .panal-barra-sube{height:8px;border-radius:999px;background:var(--rule);overflow:hidden;margin-top:.6rem;display:none}
        .panal-barra-sube span{display:block;height:100%;width:0;background:var(--accent)}
        [hidden]{display:none!important}
        .panal-tabs{display:flex;gap:.3rem;border-bottom:1px solid var(--rule);margin:0 0 1rem}
        .panal-tab{background:none;border:0;border-bottom:3px solid transparent;border-radius:0;padding:.6rem 1rem;color:var(--muted);cursor:pointer;font:inherit}
        .panal-tab[aria-selected="true"]{color:var(--accent);border-bottom-color:var(--accent);font-weight:700}
        .panal-tab small{margin-left:.3rem;color:var(--muted);font-weight:400}
        .panal-filtros{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.6rem}
        .panal-filtros input{flex:1;min-width:12rem}
        .panal-manual{display:flex;flex-direction:column;gap:.4rem;margin-top:.4rem;padding:.5rem;border:1px solid var(--rule);border-radius:8px}
        .panal-manual .dos{display:flex;gap:.4rem;flex-wrap:wrap;align-items:center}
        .panal-manual .dos input{flex:1;min-width:10rem}
        .panal-resultado{display:flex;align-items:center;gap:.5rem;text-align:left;width:100%;padding:.25rem .4rem}
        .panal-mini{width:36px;height:36px;flex:none;display:flex;align-items:center;justify-content:center;object-fit:cover}
        #panal-editar{background:var(--surface);color:var(--ink);border:1px solid var(--rule);border-radius:10px;padding:1.2rem;max-width:min(34rem,92vw);max-height:90vh;overflow:auto}
        #panal-editar::backdrop{background:rgba(0,0,0,.55)}
        #panal-confirmar{background:var(--surface);color:var(--ink);border:1px solid var(--rule);border-radius:10px;padding:1.2rem;width:min(26rem,92vw);box-sizing:border-box}
        #panal-confirmar::backdrop{background:rgba(0,0,0,.55)}
        #panal-confirmar h2{margin:0 0 .6rem;font-size:1.1rem;color:var(--ink)}
        #panal-confirmar p{margin:0 0 1.1rem;white-space:pre-line;color:var(--ink);line-height:1.5}
        #panal-confirmar .panal-acciones{justify-content:flex-end}
        #panal-confirmar.es-peligro #conf-ok{background:#E02B20;border-color:#E02B20;color:#fff;font-weight:600}
        #panal-confirmar.es-peligro #conf-ok:hover{background:#F04438;border-color:#F04438}
        #panal-editar .panal-acciones{justify-content:flex-end}
        #ed-res{display:flex;flex-direction:column;gap:.3rem;max-height:14rem;overflow:auto}
        .panal-secciones{display:flex;gap:.6rem;flex-wrap:wrap;margin:0 0 1rem}
        .panal-seccion{flex:1;min-width:13rem;padding:.8rem 1rem;border:2px solid var(--rule);border-radius:10px;background:var(--surface);color:var(--ink);font:inherit;font-weight:700;font-size:1.05rem;cursor:pointer;text-align:left}
        .panal-seccion span{display:block;font-weight:400;font-size:.88rem;color:var(--ink);margin:.25rem 0 .35rem;line-height:1.35}
        .panal-seccion small{display:block;font-weight:400;font-size:.78rem;color:var(--muted)}
        .panal-intro{margin:0 0 .6rem;color:var(--muted)}
        .panal-seccion[aria-current="true"]{border-color:var(--accent);color:var(--accent)}
        model-viewer{display:block;width:100%;height:180px;background:var(--rule);border-radius:8px;--poster-color:transparent}
        .mod-rejilla{display:grid;grid-template-columns:repeat(auto-fill,minmax(14rem,1fr));gap:.9rem}
        .mod-tarjeta{border:1px solid var(--rule);border-radius:10px;padding:.6rem;display:flex;flex-direction:column;gap:.35rem}
        .mod-tarjeta .panal-acciones{margin-top:auto}
        .mod-tarjeta details form{display:flex;gap:.3rem;margin-top:.3rem}
        .mod-tarjeta details input{flex:1;min-width:0}
        .mod-etiqueta{font-size:.78rem;padding:.05rem .5rem;border:1px solid var(--rule);border-radius:999px;color:var(--muted)}
        .mod-estado{display:flex;align-items:center;justify-content:center;gap:.5rem;height:180px;border-radius:8px;background:var(--rule);color:var(--muted);font-weight:600;text-align:center;padding:0 .6rem}
        .mod-estado-error{color:var(--err, #b00020)}
        .mod-giro{width:1rem;height:1rem;border:3px solid var(--rule);border-top-color:var(--accent);border-radius:50%;animation:mod-giro 1s linear infinite;display:inline-block}
        @keyframes mod-giro{to{transform:rotate(360deg)}}
        .mod-sin-previa{width:220px;height:220px;flex:none;display:flex;align-items:center;justify-content:center;text-align:center;border-radius:8px;background:var(--rule);color:var(--muted);padding:0 .8rem;box-sizing:border-box}
        .mod-estado-reconvirtiendo{background:color-mix(in srgb,var(--warn) 10%,transparent);color:var(--warn);border-radius:8px;font-size:.85rem}
        .mod-texturas{font-size:.85rem}
        .mod-avisos{font-size:.85rem;color:var(--warn);border:1px solid var(--warn);border-radius:8px;padding:.25rem .6rem;background:color-mix(in srgb,var(--warn) 10%,transparent)}
        .mod-avisos summary{cursor:pointer;font-weight:600}
        .mod-avisos ul{margin:.3rem 0 .2rem;padding-left:1.1rem}
        .mod-elegido{display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-start;margin-top:.8rem}
        .mod-elegido model-viewer{width:220px;height:220px;flex:none}
        .mod-elegido .campos{flex:1;min-width:14rem;display:flex;flex-direction:column;gap:.45rem}
        .tema-item{display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;padding:.7rem 0;border-bottom:1px solid var(--rule)}
        .tema-item:last-child{border-bottom:0}
        .tema-item-datos{flex:1;min-width:14rem;display:flex;flex-direction:column}
        a.boton{display:inline-block;padding:.55rem 1.1rem;border-radius:4px;background:var(--accent);color:var(--surface);text-decoration:none;font-weight:600;font-size:.95rem;white-space:nowrap}
        a.boton:hover{filter:brightness(1.08)}
        /* Todo botón que borra (su formulario pide confirmación «peligro») se pone rojo al pasar el ratón. */
        form[data-peligro] button:hover,button.peligro:not(:disabled):hover{background:#E02B20;border-color:#E02B20;color:#fff;filter:none}
        /* Lista de escenarios: ocultar, borrar y abrir en una misma fila, todos de la misma altura. */
        .tema-item .panal-acciones{align-items:center;flex-wrap:nowrap}
        .tema-item .panal-acciones form{margin:0}
        .tema-item .panal-acciones button,.tema-item .panal-acciones a.boton{margin:0;padding:.55rem 1rem;font-size:.9rem;line-height:1.25;border:1px solid transparent;display:inline-flex;align-items:center;gap:.35rem;box-sizing:border-box}
        .tema-item .panal-acciones button.secundario{border-color:var(--rule)}
        .tema-pasos{margin:.2rem 0 .4rem;padding-left:1.3rem;line-height:1.6}
        .tema-cabeza{display:flex;gap:.8rem;align-items:flex-end;flex-wrap:wrap;margin-bottom:.9rem}
        .tema-nombre{display:flex;flex-direction:column;flex:1;min-width:14rem}
        .tema-nombre .help{margin:0}
        .tema-nombre input{font-size:1.15rem;font-weight:700}
        .tema-objetos{display:grid;grid-template-columns:repeat(auto-fill,minmax(13.5rem,1fr));gap:.7rem}
        .tema-objeto{border:1px solid var(--rule);border-radius:10px;padding:.6rem;display:flex;flex-direction:column;gap:.45rem;min-width:0;background:var(--surface)}
        .tema-objeto.cambiado{border-color:var(--accent);box-shadow:0 0 0 1px var(--accent)}
        .tema-objeto-cabeza{display:flex;gap:.5rem;align-items:flex-start;min-height:2.9rem}
        .tema-icono{font-size:1.5rem;line-height:1}
        .tema-objeto-cabeza small{display:block;color:var(--muted);font-size:.78rem;line-height:1.2}
        .tema-vista{position:relative;height:150px;border-radius:8px;overflow:hidden;background:var(--rule)}
        .tema-vista model-viewer{height:150px;border-radius:0}
        .tema-defecto{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;color:var(--muted)}
        .tema-defecto span{font-size:3rem;opacity:.75}
        .tema-objeto select{width:100%}
        .tema-acciones{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}
        .tema-resumen{font-size:.78rem;color:var(--muted)}
        .tema-pie{display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;margin-top:1rem;padding:.2rem 0}
        .tema-guardar{font-size:1.05rem;padding:.6rem 1.4rem}
        .tema-extra{margin-top:.2rem;padding-top:.6rem;border-top:1px solid var(--rule)}
        button.secundario{background:transparent;color:var(--ink);border:1px solid var(--rule)}
        button.secundario:hover{border-color:var(--accent);color:var(--accent)}
        button.peligro{color:var(--bad)}
        button:disabled{opacity:.45;cursor:not-allowed}
        #tema-ajustes{background:var(--surface);color:var(--ink);border:1px solid var(--rule);border-radius:12px;padding:1.2rem;width:min(52rem,94vw);max-height:92vh;overflow:auto}
        #tema-ajustes::backdrop{background:rgba(0,0,0,.55)}
        .aj-cuerpo{display:flex;flex-direction:column;gap:.8rem}
        .aj-columnas{display:flex;gap:1rem;flex-wrap:wrap}
        #aj-vista{flex:1;min-width:16rem;height:320px}
        .aj-controles{flex:1;min-width:17rem;display:flex;flex-direction:column;gap:.6rem}
        .aj-controles fieldset{border:1px solid var(--rule);border-radius:8px;margin:0;padding:.4rem .7rem .6rem}
        .aj-controles legend{font-weight:700;padding:0 .3rem}
        .aj-giros{display:grid;grid-template-columns:1fr auto auto 3rem;gap:.3rem .4rem;align-items:center;font-size:.9rem}
        .aj-giros button{padding:.25rem .5rem}
        .aj-giros output{text-align:right;color:var(--muted);font-size:.85rem}
        .aj-check{display:flex;gap:.45rem;align-items:center}
        .aj-check input{width:auto}
        .aj-rango{display:grid;grid-template-columns:5rem 1fr 3.2rem;gap:.5rem;align-items:center;margin-top:.4rem}
        .aj-rango output{text-align:right;color:var(--muted);font-size:.85rem}
        .aj-controles details summary{cursor:pointer;color:var(--muted)}
        .aj-check,.aj-rango,.tema-nombre{text-transform:none;letter-spacing:normal;font-family:inherit;font-size:.95rem;color:var(--ink)}
        .tem-lote{display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;margin:0 0 .4rem;padding:.35rem 0 .6rem;border-bottom:1px solid var(--rule)}
        .tem-lote button{margin:0;padding:.4rem .8rem;font-size:.88rem}
        .tem-lote button:disabled{opacity:.45;cursor:not-allowed}
        .tem-todos{display:inline-flex;gap:.4rem;align-items:center;text-transform:none;letter-spacing:normal;font-size:.9rem;color:var(--ink);margin:0}
        .tem-todos input,.tem-marca{width:1.1rem;height:1.1rem;margin:0;flex:none}
        #tem-filas{display:flex;flex-direction:column}
        #panal-toast{position:fixed;right:1rem;bottom:1rem;z-index:60;max-width:min(24rem,90vw);display:flex;flex-direction:column;gap:.5rem}
        #panal-toast div{background:var(--surface);color:var(--ink);border:1px solid var(--rule);border-left:5px solid var(--ok);border-radius:8px;padding:.6rem .8rem;box-shadow:0 4px 14px rgba(0,0,0,.25)}
        #panal-toast div.mal{border-left-color:var(--bad)}
        .tema-acciones button,.tema-extra button{display:inline-flex;align-items:center;gap:.35rem;white-space:nowrap}
</style>

    <p style="margin:0 0 .4rem"><a href="{{ url('/admin') }}">← Volver al backoffice</a></p>

    <h1>Panal Rítmico</h1>

    <p class="panal-avisar" style="margin:0 0 .8rem">
        <button type="button" class="secundario" id="panal-avisar" hidden></button>
        <span class="help" id="panal-avisar-ayuda" style="margin-left:.4rem"></span>
    </p>

    {{-- Dos secciones en la misma página: las canciones y los modelos que se ven en la pista. --}}
    <p class="panal-intro">
        Aquí se prepara lo que se juega en las gafas. Elige qué quieres administrar:
    </p>
    <nav class="panal-secciones" aria-label="Partes de Panal Rítmico">
        <button type="button" class="panal-seccion" data-seccion="canciones" data-ir="subir">
            Canciones
            <span>Sube canciones y se convierten en niveles para jugar.</span>
            <small>{{ $canciones->count() }} {{ $canciones->count() === 1 ? 'canción' : 'canciones' }}</small>
        </button>
        <button type="button" class="panal-seccion" data-seccion="mundo" data-ir="modelos">
            Escenarios personalizados
            <span>Dale otra cara a la pista: cambia las abejas, espinas y bombas por tus propios modelos 3D.</span>
            <small>{{ $modelos->count() }} {{ $modelos->count() === 1 ? 'modelo' : 'modelos' }} · {{ $temas->count() }} {{ $temas->count() === 1 ? 'escenario' : 'escenarios' }}</small>
        </button>
    </nav>

    <div data-de-seccion="canciones">
    <p class="help">
        Sube canciones y se convierten en niveles del juego de las gafas. Al terminar, las verás aquí como «Listo».
        Esta página es solo para administradores.
        Formatos: {{ strtoupper(implode(', ', $formatos)) }} (máximo {{ $maxMb }} MB cada una, hasta 10 a la vez).
    </p>

    <div class="panal-tabs" role="tablist" aria-label="Canciones">
        <button type="button" class="panal-tab" role="tab" id="pestana-subir" aria-controls="tab-subir" aria-selected="true" data-tab="subir" data-seccion="canciones">
            Subir
        </button>
        <button type="button" class="panal-tab" role="tab" id="pestana-canciones" aria-controls="tab-canciones" aria-selected="false" data-tab="canciones" data-seccion="canciones">
            Canciones <small id="cuenta-canciones">{{ $canciones->count() }}</small>
        </button>
    </div>
    </div>

    <div data-de-seccion="mundo" hidden>
    <p class="help">
        Primero sube tus modelos 3D (en .glb o en otros formatos, que el servidor convierte solos). Luego arma un <strong>escenario</strong>
        eligiendo qué modelo reemplaza a cada objeto de la pista. En las gafas, cada jugador elige el escenario en el menú.
        Lo que no cambies se ve como siempre.
    </p>

    <div class="panal-tabs" role="tablist" aria-label="Escenarios personalizados">
        <button type="button" class="panal-tab" role="tab" id="pestana-modelos" aria-controls="tab-modelos" aria-selected="false" data-tab="modelos" data-seccion="mundo">
            Modelos <small>{{ $modelos->count() }}</small>
        </button>
        <button type="button" class="panal-tab" role="tab" id="pestana-temas" aria-controls="tab-temas" aria-selected="false" data-tab="temas" data-seccion="mundo">
            Escenarios <small>{{ $temas->count() }}</small>
        </button>
    </div>
    </div>

    <div id="tab-subir" role="tabpanel" aria-labelledby="pestana-subir">
    <div class="panel">
        <label class="panal-zona" id="panal-zona" for="panal-archivos">
            <strong>Arrastra aquí tus canciones</strong> o pulsa para elegirlas
            <div class="help" style="margin:.3rem 0 0">
                Buscamos sus datos en Spotify con el nombre del archivo; los puedes corregir antes de subir.
            </div>
            <input id="panal-archivos" type="file" multiple accept="{{ '.' . implode(',.', $formatos) }}">
        </label>
        <div id="panal-errores" class="msg error" style="display:none" role="alert"></div>
        <div id="panal-subidas"></div>
        <div class="panal-barra-sube" id="panal-barra-sube"><span></span></div>
        <p style="margin:.8rem 0 0;display:none" id="panal-enviar-caja">
            <button type="button" id="panal-enviar">Subir canciones</button>
            <span class="help" id="panal-enviar-estado"></span>
        </p>
        <div id="panal-ok" class="msg" style="display:none" role="status"></div>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">Últimas subidas del equipo</h2>
        <div id="panal-recientes">@include('panal-ritmico._lista', ['canciones' => $canciones->take(5), 'pendientes' => $canciones->contains(fn ($c) => $c->pendiente())])</div>
        <p class="help" style="margin:.6rem 0 0"><a href="#canciones" data-ir="canciones">Ver todas →</a></p>
    </div>
    </div>

    <div id="tab-canciones" role="tabpanel" aria-labelledby="pestana-canciones" hidden>
    <div class="panel">
        <h2 style="margin-top:0">Canciones</h2>
        <p class="help">
            Todo lo que ha subido el equipo. Las que están en «Listo» ya se pueden elegir y descargar desde el juego; las «Ocultas» siguen aquí pero el juego no las muestra. Cualquier administrador puede escuchar, reintentar las que fallaron y borrar las que ya no sirvan.
        </p>
        @if ($canciones->contains(fn ($c) => $c->estado === \App\Models\PanalCancion::LISTO))
            <form method="POST" action="{{ route('panal.regenerar.todas') }}" style="margin:0 0 .75rem"
                  data-confirmar="Se procesan de una en una y cada una deja de estar disponible en el juego mientras tanto." data-confirmar-titulo="¿Volver a generar el nivel de TODAS las canciones listas?" data-confirmar-ok="Regenerar todas">
                @csrf
                <button type="submit">↻ Regenerar todas las listas</button>
                <span class="help">Úsalo cuando se actualice el generador de niveles.</span>
            </form>
        @endif
        <div class="panal-filtros">
            <input id="cat-q" type="search" placeholder="Buscar por título o artista" aria-label="Buscar canciones">
            <select id="cat-artista" aria-label="Filtrar por artista">
                <option value="">Todos los artistas</option>
            </select>
            <select id="cat-estado" aria-label="Filtrar por estado">
                <option value="todas">Todas</option>
                <option value="listo">Listas</option>
                <option value="proceso">En proceso</option>
                <option value="oculta">Ocultas</option>
                <option value="error">Con error</option>
            </select>
            <select id="cat-orden" aria-label="Ordenar las canciones">
                <option value="fecha">Más recientes</option>
                <option value="titulo">Título (A–Z)</option>
                <option value="artista">Artista (A–Z)</option>
                <option value="bpm">BPM (de menor a mayor)</option>
            </select>
        </div>
        <div id="panal-todas">@include('panal-ritmico._lista', ['canciones' => $canciones])</div>
        <p class="help" id="cat-vacio" style="display:none;margin:0">Ninguna canción coincide con la búsqueda.</p>
    </div>
    </div>

    @include('panal-ritmico._mundo')

    {{-- Confirmaciones con el estilo de fabOS (en lugar de la ventana del navegador). Se usan desde panalConfirmar(). --}}
    <dialog id="panal-confirmar" aria-labelledby="conf-titulo" aria-describedby="conf-texto">
        <form method="dialog">
            <h2 id="conf-titulo"></h2>
            <p id="conf-texto"></p>
            <div class="panal-acciones">
                <button type="submit" value="no" class="secundario" id="conf-cancelar">Cancelar</button>
                <button type="submit" value="si" id="conf-ok">Aceptar</button>
            </div>
        </form>
    </dialog>

    {{-- Editar una canción ya cargada. Está fuera de la lista porque la lista se redibuja sola cada 5 s. --}}
    <dialog id="panal-editar" aria-labelledby="ed-titulo-h">
        <form method="dialog" id="ed-form" style="display:flex;flex-direction:column;gap:.6rem;min-width:min(30rem,85vw)">
            <h2 id="ed-titulo-h" style="margin:0">Editar canción</h2>
            <div style="display:flex;gap:.75rem;align-items:center">
                <span id="ed-portada" class="panal-portada panal-sin-portada" aria-hidden="true">♪</span>
                <button type="button" id="ed-subir">📷 Subir mi imagen</button>
                <button type="button" id="ed-quitar">Quitar portada</button>
                <input type="file" id="ed-archivo" accept="image/jpeg,image/png,image/webp" hidden>
            </div>
            <label>Título <input id="ed-titulo" maxlength="150" required></label>
            <label>Artista <input id="ed-artista" maxlength="150"></label>
            <div class="panal-manual">
                <div class="dos">
                    <input id="ed-q" type="search" placeholder="Buscar en Spotify para cambiar datos y portada" aria-label="Buscar en Spotify">
                    <button type="button" id="ed-buscar">Buscar</button>
                </div>
                <span class="help" id="ed-msg"></span>
                <div id="ed-res"></div>
            </div>
            <span class="help" id="ed-error" style="color:var(--bad)"></span>
            <div class="panal-acciones">
                <button type="button" id="ed-cancelar">Cancelar</button>
                <button type="submit" id="ed-guardar">Guardar</button>
            </div>
        </form>
    </dialog>

    {{-- Avisos de «ya terminó» (canción lista, modelo convertido) cuando la pestaña está a la vista. --}}
    <div id="panal-toast" role="status" aria-live="polite"></div>

    <script>
    (function () {
        var URL_BUSCAR = @json(route('panal.buscar'));
        var URL_SUBIR = @json(route('panal.store'));
        var URL_ESTADO = @json(route('panal.estado'));
        var CSRF = @json(csrf_token());
        var MAX = {{ (int) config('panal-ritmico.max_kb') }} * 1024;
        var EXT = @json(array_values($formatos));
        var $ = function (id) { return document.getElementById(id); };

        // ---------- confirmaciones con el estilo de fabOS ----------
        // panalConfirmar({titulo, mensaje, ok, peligro}) devuelve una promesa: true si la persona acepta.
        // Los formularios con data-confirmar="…" (y opcionalmente data-confirmar-titulo, data-confirmar-ok, data-peligro)
        // la piden antes de enviarse.
        function panalConfirmar(o) {
            var d = $('panal-confirmar');
            if (!d || typeof d.showModal !== 'function') { return Promise.resolve(window.confirm((o.titulo || '') + (o.mensaje ? '\n\n' + o.mensaje : ''))); }
            $('conf-titulo').textContent = o.titulo || '¿Seguro?';
            $('conf-texto').textContent = o.mensaje || '';
            $('conf-texto').hidden = !o.mensaje;
            $('conf-ok').textContent = o.ok || 'Aceptar';
            d.classList.toggle('es-peligro', !!o.peligro);
            return new Promise(function (resolver) {
                d.addEventListener('close', function alCerrar() {
                    d.removeEventListener('close', alCerrar);
                    resolver(d.returnValue === 'si');
                });
                d.returnValue = 'no';
                d.showModal();
                $('conf-cancelar').focus(); // por defecto, lo seguro
            });
        }
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (!f.hasAttribute || !f.hasAttribute('data-confirmar') || f.dataset.confirmado) { return; }
            e.preventDefault();
            panalConfirmar({
                titulo: f.dataset.confirmarTitulo, mensaje: f.dataset.confirmar,
                ok: f.dataset.confirmarOk, peligro: f.hasAttribute('data-peligro')
            }).then(function (si) {
                if (si) { f.dataset.confirmado = '1'; f.submit(); }
            });
        });

        // ---------- avisos cuando algo termina ----------
        // Con la pestaña a la vista sale un aviso en la esquina; con otra pestaña al frente se pone una marca en el
        // título y, si la persona activó los avisos, una notificación del navegador. (Los navegadores atrasan los
        // temporizadores de las pestañas ocultas: el aviso puede tardar hasta un minuto en llegar.)
        var TITULO_BASE = document.title, avisosPend = 0;
        function avisosActivos() { try { return localStorage.getItem('panalAvisos') !== '0'; } catch (e) { return true; } }
        function guardarAvisos(si) { try { localStorage.setItem('panalAvisos', si ? '1' : '0'); } catch (e) {} }
        function notificacionesOk() { return 'Notification' in window && Notification.permission === 'granted' && avisosActivos(); }
        function pintarAvisar() {
            var b = $('panal-avisar'), a = $('panal-avisar-ayuda');
            if (!b || !('Notification' in window)) { return; }
            b.hidden = false; b.disabled = false;
            if (Notification.permission === 'denied') {
                b.textContent = '🔕 Avisos bloqueados'; b.disabled = true;
                a.textContent = 'El navegador los tiene bloqueados: se activan desde el candado de la barra de direcciones.';
            } else if (notificacionesOk()) {
                b.textContent = '🔔 Avisos activados'; a.textContent = 'Te avisamos cuando termine una canción o un modelo. Pulsa para desactivarlos.';
            } else {
                b.textContent = Notification.permission === 'granted' ? '🔕 Avisos desactivados' : '🔔 Avisarme cuando termine';
                a.textContent = 'Una notificación cuando termine una canción o un modelo, aunque estés en otra pestaña.';
            }
        }
        function alternarAvisos() {
            if (Notification.permission === 'granted') { guardarAvisos(!avisosActivos()); pintarAvisar(); return; }
            Notification.requestPermission().then(function (p) { if (p === 'granted') { guardarAvisos(true); } pintarAvisar(); });
        }
        function toast(texto, malo) {
            var caja = $('panal-toast'), d = document.createElement('div');
            d.textContent = texto; if (malo) { d.className = 'mal'; }
            caja.appendChild(d);
            setTimeout(function () { d.remove(); }, 9000);
        }
        function marcaTitulo() {
            if (!document.hidden || avisosPend <= 0) { return; }
            document.title = '(' + avisosPend + ') ✔ ' + TITULO_BASE;
        }
        function avisar(texto, malo) {
            if (document.hidden) {
                avisosPend++; marcaTitulo();
                if (notificacionesOk()) {
                    try {
                        var n = new Notification('Panal Rítmico', {body: texto, tag: 'panal-' + Date.now()});
                        n.onclick = function () { window.focus(); n.close(); };
                    } catch (e) {}
                }
            }
            toast(texto, malo);
        }
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { avisosPend = 0; document.title = TITULO_BASE; } });
        if ($('panal-avisar')) { $('panal-avisar').addEventListener('click', alternarAvisos); pintarAvisar(); }
        // Si la página se recargó justo al terminar un modelo, el aviso se muestra ahora.
        try {
            var guardado = sessionStorage.getItem('panalAviso');
            if (guardado) { sessionStorage.removeItem('panalAviso'); JSON.parse(guardado).forEach(function (a) { toast(a.texto, a.malo); }); }
        } catch (e) {}

        // ---------- un solo reproductor para todos los botones «Escuchar» ----------
        var audio = new Audio(), boton = null;
        function reposo() { if (boton) { boton.textContent = '▶ Escuchar'; boton = null; } }
        audio.addEventListener('ended', reposo);
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-audio]');
            if (!b) { return; }
            var mismo = boton === b;
            audio.pause(); reposo();
            if (mismo) { return; }
            audio.src = b.dataset.audio; boton = b; b.textContent = '⏸ Pausar';
            audio.play().catch(function () { reposo(); });
        });

        // ---------- secciones («Canciones» y «Escenarios personalizados») y sus pestañas ----------
        var pestanas = Array.prototype.slice.call(document.querySelectorAll('.panal-tab'));
        var secciones = Array.prototype.slice.call(document.querySelectorAll('.panal-seccion'));
        function ir(nombre, guardar) {
            var temaAbierto = null;
            var m = /^tema-(\d+)$/.exec(nombre || '');
            if (m && $(nombre)) { temaAbierto = nombre; nombre = 'temas'; }
            if (!document.getElementById('tab-' + nombre)) { nombre = 'subir'; }
            audio.pause(); reposo(); // al cambiar de sección se calla lo que suena
            var seccion = 'canciones';
            pestanas.forEach(function (t) {
                var activa = t.dataset.tab === nombre;
                if (activa) { seccion = t.dataset.seccion; }
                t.setAttribute('aria-selected', activa ? 'true' : 'false');
                t.tabIndex = activa ? 0 : -1;
                $('tab-' + t.dataset.tab).hidden = !activa;
            });
            secciones.forEach(function (b) { b.setAttribute('aria-current', b.dataset.seccion === seccion ? 'true' : 'false'); });
            document.querySelectorAll('[data-de-seccion]').forEach(function (d) { d.hidden = d.dataset.deSeccion !== seccion; });
            if (seccion === 'mundo') { abrirMundo(); }
            if (nombre === 'temas') { mostrarTema(temaAbierto); }
            if (guardar) { history.replaceState(null, '', nombre === 'subir' ? location.pathname + location.search : '#' + (temaAbierto || nombre)); }
        }
        pestanas.forEach(function (t) {
            t.addEventListener('click', function () { ir(t.dataset.tab, true); });
            t.addEventListener('keydown', function (e) {
                if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
                var hermanas = pestanas.filter(function (o) { return o.dataset.seccion === t.dataset.seccion; });
                var i = hermanas.indexOf(t);
                var otra = hermanas[(i + (e.key === 'ArrowRight' ? 1 : hermanas.length - 1)) % hermanas.length];
                ir(otra.dataset.tab, true); otra.focus();
            });
        });
        document.addEventListener('click', function (e) {
            var l = e.target.closest('[data-ir]');
            if (l) { e.preventDefault(); ir(l.dataset.ir, true); window.scrollTo(0, 0); }
        });

        // ---------- Escenarios personalizados (modelos y escenarios) ----------
        // <model-viewer> (vista previa 3D) solo se descarga al abrir esta sección.
        var mundoAbierto = false;
        function abrirMundo() {
            if (mundoAbierto) { return; }
            mundoAbierto = true;
            var s = document.createElement('script');
            s.type = 'module';
            s.src = 'https://cdn.jsdelivr.net/npm/@google/model-viewer@4.4.0/dist/model-viewer.min.js';
            document.head.appendChild(s);
            document.querySelectorAll('model-viewer[data-src]').forEach(function (mv) { mv.setAttribute('src', mv.dataset.src); });
        }

        var MOD_MAX = {{ (int) $modelosMaxMb }} * 1024 * 1024;           // un .glb
        var MOD_ORIGEN_MAX = {{ (int) $modelosOrigenMaxMb }} * 1024 * 1024; // otros formatos (se convierten)
        var MOD_FORMATOS = @json(array_merge(['glb'], $modelosFormatos));
        var URL_MODELOS = @json(route('panal.modelos.store'));
        var modArchivo = null, modUrl = null, modOcupado = false, modLista = [];
        // El modelo, de mejor a peor formato, cuando se eligen varios archivos a la vez.
        var MOD_PRIORIDAD = ['blend', 'fbx', 'gltf', 'glb', 'dae', 'usdz', 'usd', 'obj', 'ply', 'stl'].filter(function (e) { return MOD_FORMATOS.indexOf(e) >= 0; });
        var MOD_IMAGENES = ['jpg', 'jpeg', 'png', 'tga', 'bmp', 'tif', 'tiff', 'webp', 'dds', 'exr', 'hdr'];
        var MOD_MAX_ARCHIVOS = 500;
        // Formatos que casi siempre dependen de archivos aparte (texturas, .mtl, .bin).
        var MOD_AVISO_SUELTO = {
            fbx:  'Los .fbx casi siempre necesitan sus texturas en archivos aparte. Si las tiene, vuelve a elegir y selecciona también las imágenes, o arrastra la carpeta entera. Si este .fbx las trae dentro, ignora este aviso.',
            obj:  'Un .obj necesita su .mtl y sus imágenes para conservar colores y texturas. Selecciónalos junto con el .obj, o arrastra la carpeta entera.',
            gltf: 'Un .gltf suele venir con un .bin y sus imágenes aparte: selecciónalos todos juntos o arrastra la carpeta entera.',
            dae:  'Un .dae suele necesitar sus imágenes aparte: selecciónalas junto con él o arrastra la carpeta entera.'
        };
        function modError(msg) { var e = $('mod-error'); e.textContent = msg || ''; e.style.display = msg ? '' : 'none'; }
        function modAviso(msg) { var e = $('mod-aviso'); e.textContent = msg || ''; e.hidden = !msg; }
        function modExt(nombre) { var m = /\.([a-z0-9]+)$/i.exec(nombre); return m ? m[1].toLowerCase() : ''; }
        function modMb(bytes) { return (bytes / 1024 / 1024).toFixed(1) + ' MB'; }
        function modBase(nombre) { return nombre.replace(/^.*[\\/]/, '').replace(/\.[a-z0-9]+$/i, '').replace(/[_-]+/g, ' ').trim(); }

        // Un .zip «sin compresión» armado aquí mismo: las texturas ya vienen comprimidas (JPG, PNG),
        // así no hace falta ninguna librería y se sube un solo archivo en vez de decenas.
        var CRC_TABLA = (function () {
            var t = [], c, n, k;
            for (n = 0; n < 256; n++) { c = n; for (k = 0; k < 8; k++) { c = (c & 1) ? (0xEDB88320 ^ (c >>> 1)) : (c >>> 1); } t[n] = c >>> 0; }
            return t;
        })();
        function crc32(bytes) {
            var c = 0xFFFFFFFF;
            for (var i = 0; i < bytes.length; i++) { c = CRC_TABLA[(c ^ bytes[i]) & 0xFF] ^ (c >>> 8); }
            return (c ^ 0xFFFFFFFF) >>> 0;
        }
        function construirZip(items) {
            var enc = new TextEncoder(), partes = [], central = [], offset = 0, ahora = new Date();
            var dosHora = (ahora.getHours() << 11) | (ahora.getMinutes() << 5) | (ahora.getSeconds() >> 1);
            var dosFecha = ((ahora.getFullYear() - 1980) << 9) | ((ahora.getMonth() + 1) << 5) | ahora.getDate();
            return items.reduce(function (cadena, it) {
                return cadena.then(function () { return it.file.arrayBuffer(); }).then(function (buf) {
                    var datos = new Uint8Array(buf), nombre = enc.encode(it.ruta), crc = crc32(datos);
                    var cab = new DataView(new ArrayBuffer(30));
                    cab.setUint32(0, 0x04034b50, true); cab.setUint16(4, 20, true); cab.setUint16(6, 0x0800, true); cab.setUint16(8, 0, true);
                    cab.setUint16(10, dosHora, true); cab.setUint16(12, dosFecha, true); cab.setUint32(14, crc, true);
                    cab.setUint32(18, datos.length, true); cab.setUint32(22, datos.length, true);
                    cab.setUint16(26, nombre.length, true); cab.setUint16(28, 0, true);
                    partes.push(cab.buffer, nombre, datos);
                    var cen = new DataView(new ArrayBuffer(46));
                    cen.setUint32(0, 0x02014b50, true); cen.setUint16(4, 20, true); cen.setUint16(6, 20, true); cen.setUint16(8, 0x0800, true); cen.setUint16(10, 0, true);
                    cen.setUint16(12, dosHora, true); cen.setUint16(14, dosFecha, true); cen.setUint32(16, crc, true);
                    cen.setUint32(20, datos.length, true); cen.setUint32(24, datos.length, true); cen.setUint16(28, nombre.length, true);
                    cen.setUint32(42, offset, true);
                    central.push(cen.buffer, nombre);
                    offset += 30 + nombre.length + datos.length;
                });
            }, Promise.resolve()).then(function () {
                var tam = central.reduce(function (suma, b) { return suma + b.byteLength; }, 0);
                var fin = new DataView(new ArrayBuffer(22));
                fin.setUint32(0, 0x06054b50, true); fin.setUint16(8, items.length, true); fin.setUint16(10, items.length, true);
                fin.setUint32(12, tam, true); fin.setUint32(16, offset, true);
                return new Blob(partes.concat(central, [fin.buffer]), {type: 'application/zip'});
            });
        }

        function modMostrar(archivo, info, aviso, vistaPrevia, nombre) {
            modArchivo = archivo;
            if (modUrl) { URL.revokeObjectURL(modUrl); modUrl = null; }
            $('mod-previa').hidden = !vistaPrevia;
            $('mod-sin-previa').hidden = vistaPrevia;
            if (vistaPrevia) { modUrl = URL.createObjectURL(archivo); $('mod-previa').setAttribute('src', modUrl); }
            else { $('mod-previa').removeAttribute('src'); }
            $('mod-nombre').value = nombre;
            $('mod-info').textContent = info;
            modAviso(aviso);
            $('mod-elegido').hidden = false;
        }

        // Recibe lo elegido: [{file, ruta}]. Un archivo solo se sube tal cual; varios se empaquetan en un .zip.
        function modRecibir(lista) {
            modError(''); modAviso(''); $('mod-ok').style.display = 'none';
            lista = lista.filter(function (it) {
                var n = it.file.name;
                return n.charAt(0) !== '.' && n !== 'Thumbs.db' && it.ruta.indexOf('__MACOSX/') < 0;
            });
            if (!lista.length) { return; }
            modLista = lista;

            if (lista.length === 1) {
                var f = lista[0].file, ext = modExt(f.name), esGlb = ext === 'glb';
                if (MOD_FORMATOS.indexOf(ext) < 0) { modError('«' + f.name + '» no es un formato que se pueda subir. Usa ' + MOD_FORMATOS.map(function (e) { return '.' + e; }).join(', ') + '.'); return; }
                if (esGlb && f.size > MOD_MAX) { modError('«' + f.name + '» pesa demasiado (máximo {{ $modelosMaxMb }} MB).'); return; }
                if (f.size > MOD_ORIGEN_MAX) { modError('«' + f.name + '» pesa demasiado (máximo {{ $modelosOrigenMaxMb }} MB).'); return; }
                modMostrar(f, f.name + ' · ' + modMb(f.size) + '. ' + (esGlb ? 'Gíralo con el ratón para revisarlo antes de subir.' : 'Se convertirá a .glb en el servidor.'),
                           MOD_AVISO_SUELTO[ext] || '', esGlb, modBase(f.name));
                $('mod-complemento').hidden = esGlb || ext === 'zip'; // a un .glb o a un .zip ya armado no se le suma nada aquí
                return;
            }

            if (lista.length > MOD_MAX_ARCHIVOS) { modError('Elegiste demasiados archivos (' + lista.length + '; máximo ' + MOD_MAX_ARCHIVOS + '). Usa un .zip.'); return; }
            var total = lista.reduce(function (s, it) { return s + it.file.size; }, 0);
            if (total > MOD_ORIGEN_MAX) { modError('Los archivos elegidos pesan ' + modMb(total) + ' en total (máximo {{ $modelosOrigenMaxMb }} MB).'); return; }

            var modelos = lista.filter(function (it) { return MOD_PRIORIDAD.indexOf(modExt(it.file.name)) >= 0; })
                .sort(function (a, b) { return MOD_PRIORIDAD.indexOf(modExt(a.file.name)) - MOD_PRIORIDAD.indexOf(modExt(b.file.name)) || b.file.size - a.file.size; });
            if (!modelos.length) { modError('Entre los archivos elegidos no hay ningún modelo (' + MOD_PRIORIDAD.map(function (e) { return '.' + e; }).join(', ') + ').'); return; }
            var principal = modelos[0].file, ext = modExt(principal.name);
            var imagenes = lista.filter(function (it) { return MOD_IMAGENES.indexOf(modExt(it.file.name)) >= 0; }).length;

            modOcupado = true;
            $('mod-info').textContent = 'Empaquetando ' + lista.length + ' archivos…';
            $('mod-elegido').hidden = false;
            construirZip(lista.map(function (it) { return {file: it.file, ruta: it.ruta.replace(/\\/g, '/').replace(/^\/+/, '')}; })).then(function (blob) {
                modOcupado = false;
                var zip = new File([blob], modBase(principal.name).replace(/\s+/g, '_') + '.zip', {type: 'application/zip'});
                var aviso = '';
                if (MOD_AVISO_SUELTO[ext] && !imagenes) { aviso = 'No elegiste ninguna imagen: si el modelo usa texturas, saldrá sin ellas. Vuelve a elegir incluyendo las imágenes.'; }
                if (modelos.length > 1) { aviso = (aviso ? aviso + ' ' : '') + 'Elegiste varios modelos; se usará «' + principal.name + '».'; }
                modMostrar(zip, principal.name + ' + ' + (lista.length - 1) + ' archivos de apoyo (' + imagenes + ' imágenes) · ' + modMb(zip.size) + '. Se empaquetan solos y se convierten a .glb en el servidor.',
                           aviso, false, modBase(principal.name));
                $('mod-complemento').hidden = false;
            }).catch(function () {
                modOcupado = false; modCancelar();
                modError('No se pudieron leer los archivos elegidos. Prueba con un .zip.');
            });
        }

        function modDeInput(input) {
            return Array.prototype.map.call(input.files, function (f) { return {file: f, ruta: f.webkitRelativePath || f.name}; });
        }
        // Una carpeta soltada con el ratón: se recorre entera (readEntries entrega de 100 en 100).
        function modLeerEntrada(entrada, base, salida) {
            if (entrada.isFile) {
                return new Promise(function (ok) { entrada.file(function (f) { salida.push({file: f, ruta: base + f.name}); ok(); }, ok); });
            }
            var lector = entrada.createReader();
            function lote() {
                return new Promise(function (ok) { lector.readEntries(ok, function () { ok([]); }); }).then(function (hijos) {
                    if (!hijos.length) { return; }
                    return Promise.all(hijos.map(function (h) { return modLeerEntrada(h, base + entrada.name + '/', salida); })).then(lote);
                });
            }
            return lote();
        }
        function modCancelar() {
            modArchivo = null; modLista = []; $('mod-complemento').hidden = true; $('mod-elegido').hidden = true; $('mod-archivo').value = ''; $('mod-carpeta').value = ''; modAviso('');
            if (modUrl) { URL.revokeObjectURL(modUrl); modUrl = null; }
            $('mod-previa').removeAttribute('src'); $('mod-previa').hidden = false; $('mod-sin-previa').hidden = true;
        }
        $('mod-archivo').addEventListener('change', function () { modRecibir(modDeInput(this)); });
        $('mod-carpeta').addEventListener('change', function () { modRecibir(modDeInput(this)); });
        $('mod-carpeta-boton').addEventListener('click', function () { $('mod-carpeta').click(); });
        // Complementar lo ya elegido (por ejemplo las texturas de un .fbx) antes de subir: se suma a la lista y se vuelve a empaquetar.
        function modSumar(input) {
            var nuevos = modDeInput(input), tenidos = {};
            modLista.forEach(function (it) { tenidos[it.ruta] = true; });
            var base = modLista.concat(nuevos.filter(function (it) { return !tenidos[it.ruta]; }));
            input.value = '';
            modRecibir(base);
        }
        $('mod-mas-archivos').addEventListener('click', function () { $('mod-mas-input').click(); });
        $('mod-mas-carpeta').addEventListener('click', function () { $('mod-mas-dir').click(); });
        $('mod-mas-input').addEventListener('change', function () { modSumar(this); });
        $('mod-mas-dir').addEventListener('change', function () { modSumar(this); });
        ['dragenter', 'dragover'].forEach(function (ev) { $('mod-zona').addEventListener(ev, function (e) { e.preventDefault(); this.classList.add('sobre'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { $('mod-zona').addEventListener(ev, function (e) { e.preventDefault(); this.classList.remove('sobre'); }); });
        $('mod-zona').addEventListener('drop', function (e) {
            var items = e.dataTransfer.items, entradas = [];
            if (items && items.length && items[0].webkitGetAsEntry) {
                // Las entradas hay que tomarlas ya: pasado el evento, el navegador las suelta.
                for (var i = 0; i < items.length; i++) { var en = items[i].webkitGetAsEntry(); if (en) { entradas.push(en); } }
                var salida = [];
                Promise.all(entradas.map(function (en) { return modLeerEntrada(en, '', salida); })).then(function () { modRecibir(salida); });
            } else {
                modRecibir(Array.prototype.map.call(e.dataTransfer.files, function (f) { return {file: f, ruta: f.name}; }));
            }
        });
        $('mod-cancelar').addEventListener('click', modCancelar);
        $('mod-subir').addEventListener('click', function () {
            if (!modArchivo || modOcupado) { return; }
            var datos = new FormData();
            datos.append('archivo', modArchivo, modArchivo.name);
            datos.append('nombre', $('mod-nombre').value);
            var x = new XMLHttpRequest(), barra = $('mod-barra'), boton = this;
            boton.disabled = true; modError(''); barra.style.display = 'block';
            x.open('POST', URL_MODELOS);
            x.setRequestHeader('X-CSRF-TOKEN', CSRF);
            x.setRequestHeader('Accept', 'application/json');
            x.upload.onprogress = function (e) { if (e.lengthComputable) { barra.firstElementChild.style.width = (100 * e.loaded / e.total) + '%'; } };
            x.onloadend = function () {
                boton.disabled = false; barra.style.display = 'none'; barra.firstElementChild.style.width = '0';
                var r = {}; try { r = JSON.parse(x.responseText); } catch (err) {}
                if (x.status === 201 || x.status === 202) {
                    $('mod-ok').textContent = r.mensaje + ' Recargando…'; $('mod-ok').style.display = '';
                    modCancelar();
                    location.hash = 'modelos'; location.reload();
                    return;
                }
                var errores = r.errors ? Object.keys(r.errors).map(function (k) { return r.errors[k][0]; }) : [];
                modError(errores[0] || r.message || (x.status === 413 ? 'El archivo pesa demasiado para el servidor.' : 'No se pudo subir el modelo (error ' + x.status + ').'));
            };
            x.send(datos);
        });

        // «Añadir texturas» en una tarjeta: los archivos o la carpeta elegidos se empaquetan en un .zip
        // (el mismo empaquetador de arriba) y se mandan al modelo, que se convierte de nuevo.
        document.querySelectorAll('[data-texturas]').forEach(function (caja) {
            var lista = [], enviar = caja.querySelector('[data-tx-enviar]'), info = caja.querySelector('[data-tx-info]'), err = caja.querySelector('[data-tx-error]');
            function fallo(m) { err.textContent = m || ''; err.style.display = m ? '' : 'none'; }
            function recibir(items) {
                fallo('');
                lista = items.filter(function (it) { var n = it.file.name; return n.charAt(0) !== '.' && n !== 'Thumbs.db' && it.ruta.indexOf('__MACOSX/') < 0; });
                var total = lista.reduce(function (s, it) { return s + it.file.size; }, 0);
                if (lista.length > MOD_MAX_ARCHIVOS) { lista = []; fallo('Son demasiados archivos (máximo ' + MOD_MAX_ARCHIVOS + ').'); }
                else if (total > MOD_ORIGEN_MAX) { lista = []; fallo('Los archivos pesan ' + modMb(total) + ' (máximo {{ $modelosOrigenMaxMb }} MB).'); }
                info.textContent = lista.length ? lista.length + ' archivo(s) · ' + modMb(total) : '';
                enviar.disabled = !lista.length;
            }
            caja.querySelector('[data-tx-archivos]').addEventListener('change', function () { recibir(modDeInput(this)); });
            var carpeta = caja.querySelector('[data-tx-carpeta-input]');
            carpeta.addEventListener('change', function () { recibir(modDeInput(this)); });
            caja.querySelector('[data-tx-carpeta]').addEventListener('click', function () { carpeta.click(); });
            enviar.addEventListener('click', function () {
                if (!lista.length) { return; }
                enviar.disabled = true; fallo(''); info.textContent = 'Empaquetando…';
                construirZip(lista.map(function (it) { return {file: it.file, ruta: it.ruta.replace(/\\/g, '/').replace(/^\/+/, '')}; })).then(function (blob) {
                    var datos = new FormData();
                    datos.append('archivo', blob, 'texturas.zip');
                    info.textContent = 'Subiendo…';
                    return fetch(caja.dataset.texturas, {method: 'POST', body: datos, credentials: 'same-origin', redirect: 'manual',
                        headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}});
                }).then(function (r) {
                    if (r.ok || r.type === 'opaqueredirect' || (r.status >= 300 && r.status < 400)) { location.hash = 'modelos'; location.reload(); return; }
                    return r.json().catch(function () { return {}; }).then(function (d) {
                        var e = d.errors ? Object.keys(d.errors).map(function (k) { return d.errors[k][0]; })[0] : null;
                        fallo(e || d.message || (r.status === 413 ? 'Los archivos pesan demasiado para el servidor.' : 'No se pudo enviar (error ' + r.status + ').'));
                        enviar.disabled = false; info.textContent = '';
                    });
                }).catch(function () { fallo('No se pudieron leer los archivos elegidos.'); enviar.disabled = false; info.textContent = ''; });
            });
        });

        // Modelos que se están convirtiendo (FBX, OBJ, .blend…): se pregunta cada pocos segundos y,
        // cuando alguno cambia de estado, se recarga la página para ver el resultado.
        (function () {
            var lista = $('mod-lista');
            if (!lista) { return; }
            var antes = {}; try { antes = JSON.parse(lista.dataset.pendientes || '{}'); } catch (e) {}
            if (!Object.keys(antes).length) { return; }
            var espera = setInterval(function () {
                fetch(lista.dataset.urlEstado, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (d) {
                        if (!d) { return; }
                        var cambiados = Object.keys(antes).filter(function (id) { return d.modelos[id] !== antes[id]; });
                        if (!cambiados.length) { return; }
                        clearInterval(espera);
                        // Solo se avisa de lo que terminó (no de los pasos intermedios); el aviso sobrevive a la recarga.
                        var avisos = [];
                        cambiados.forEach(function (id) {
                            var nombre = d.nombres && d.nombres[id] ? '«' + d.nombres[id] + '»' : 'Un modelo', nuevo = d.modelos[id];
                            if (nuevo === 'error') { avisos.push({texto: nombre + ' no se pudo convertir.', malo: true}); }
                            else if (nuevo === 'listo' && d.fallos && d.fallos.indexOf(parseInt(id, 10)) >= 0) { avisos.push({texto: nombre + ': no se pudieron aplicar los archivos nuevos.', malo: true}); }
                            else if (nuevo === 'listo') { avisos.push({texto: nombre + ' ya está convertido.'}); }
                        });
                        if (document.hidden && notificacionesOk()) {
                            avisos.forEach(function (a) { try { new Notification('Panal Rítmico', {body: a.texto, tag: 'panal-' + Date.now() + Math.random()}); } catch (e) {} });
                        }
                        try { sessionStorage.setItem('panalAviso', JSON.stringify(avisos)); } catch (e) {}
                        location.hash = 'modelos'; location.reload();
                    }).catch(function () {});
            }, 4000);
        })();

        // ---------- escenarios: tarjeta por objeto y ventana «Ajustar» ----------
        function num(caja, campo) { var c = caja.querySelector('[data-campo="' + campo + '"]'); return c ? (parseFloat(c.value) || 0) : 0; }
        function poner(caja, campo, v) { var c = caja.querySelector('[data-campo="' + campo + '"]'); if (c) { c.value = v; } }
        // model-viewer: orientation = «balanceo cabeceo guiñada» (Z, X, Y), en grados.
        function orientar(visor, caja) { visor.setAttribute('orientation', num(caja, 'rot_z') + 'deg ' + num(caja, 'rot_x') + 'deg ' + num(caja, 'rot_y') + 'deg'); }
        function girarVisor(visor, gs) {
            if (gs) { visor.setAttribute('auto-rotate', ''); visor.setAttribute('auto-rotate-delay', '0'); visor.setAttribute('rotation-per-second', gs + 'deg'); }
            else { visor.removeAttribute('auto-rotate'); }
        }
        function urlDe(caja) { var s = caja.querySelector('[data-campo="modelo"]'), o = s.options[s.selectedIndex]; return o && o.value ? o.dataset.url : ''; }

        function pintarObjeto(caja) {
            var url = urlDe(caja), visor = caja.querySelector('[data-vista]');
            caja.querySelector('[data-defecto]').hidden = !!url;
            visor.hidden = !url;
            caja.querySelector('[data-ajustar]').disabled = !url;
            caja.classList.toggle('cambiado', !!url);
            if (url) {
                if (visor.getAttribute('src') !== url) { visor.setAttribute('src', url); }
                orientar(visor, caja);
                girarVisor(visor, num(caja, 'girar'));
            } else { visor.removeAttribute('src'); }
            var partes = [];
            if (url) {
                if (num(caja, 'rot_x') || num(caja, 'rot_y') || num(caja, 'rot_z')) { partes.push('girado'); }
                if (num(caja, 'girar')) { partes.push('da vueltas'); }
                if (num(caja, 'tenir') > 0) { partes.push('color del carril'); }
                var e = num(caja, 'escala');
                if (e && Math.abs(e - 1) > 0.001) { partes.push('tamaño ' + Math.round(e * 100) + ' %'); }
                if (num(caja, 'altura')) { partes.push('altura movida'); }
            }
            caja.querySelector('[data-resumen]').textContent = partes.join(' · ');
        }

        // Escenarios: primero la lista; al abrir uno se ve solo su editor (y se arman sus vistas previas).
        function hayCambiosSinGuardar() { return !!document.querySelector('[data-tema-form][data-sucio="1"]'); }
        function mostrarTema(id) {
            var lista = $('temas-lista');
            document.querySelectorAll('[data-tema-pista]').forEach(function (t) {
                var esta = t.id === id;
                t.hidden = !esta;
                if (esta && !t.dataset.listo) { t.dataset.listo = '1'; prepararTema(t); }
            });
            if (lista) { lista.hidden = !!id; }
            window.scrollTo(0, 0);
        }
        document.addEventListener('click', function (e) {
            var a = e.target.closest('[data-abrir-tema]');
            if (a) { e.preventDefault(); ir('tema-' + a.dataset.abrirTema, true); return; }
            var v = e.target.closest('[data-volver-temas]');
            if (v) {
                e.preventDefault();
                if (hayCambiosSinGuardar()) {
                    panalConfirmar({titulo: 'Tienes cambios sin guardar', mensaje: 'Si sales ahora, se pierden los cambios de este escenario.', ok: 'Salir sin guardar', peligro: true}).then(function (si) {
                        if (!si) { return; }
                        // se descartan: se vuelve a cargar la página tal como está guardada
                        document.querySelectorAll('[data-tema-form]').forEach(function (f) { f.dataset.sucio = ''; });
                        history.replaceState(null, '', '#temas'); location.reload();
                    });
                    return;
                }
                ir('temas', true);
            }
        });

        function prepararTema(tema) {
            var form = tema.querySelector('[data-tema-form]'), aviso = tema.querySelector('[data-sin-guardar]');
            function sucio() { aviso.hidden = false; form.dataset.sucio = '1'; }
            tema.querySelectorAll('.tema-objeto').forEach(function (caja) {
                pintarObjeto(caja);
                caja.querySelector('[data-campo="modelo"]').addEventListener('change', function () { pintarObjeto(caja); sucio(); });
                caja.querySelector('[data-ajustar]').addEventListener('click', function () { abrirAjustes(caja, function () { pintarObjeto(caja); sucio(); }); });
            });
            form.querySelector('input[name="nombre"]').addEventListener('input', sucio);
            form.addEventListener('submit', function () { form.dataset.sucio = ''; });
        }
        window.addEventListener('beforeunload', function (e) {
            if (hayCambiosSinGuardar()) { e.preventDefault(); e.returnValue = ''; }
        });

        // La ventana trabaja sobre una copia de los valores; «Listo» los pasa a la tarjeta.
        var aj = {caja: null, alCerrar: null, v: {}};
        var AJ_CAMPOS = ['escala', 'rot_x', 'rot_y', 'rot_z', 'altura', 'girar', 'tenir'];
        function ajPintar() {
            var v = aj.v, visor = $('aj-vista');
            visor.setAttribute('orientation', v.rot_z + 'deg ' + v.rot_x + 'deg ' + v.rot_y + 'deg');
            girarVisor(visor, v.girar);
            document.querySelectorAll('#tema-ajustes [data-ver]').forEach(function (o) { o.textContent = v[o.dataset.ver] + '°'; });
            $('aj-gira').checked = !!v.girar;
            $('aj-vel-caja').hidden = !v.girar;
            $('aj-vel').value = Math.abs(v.girar) || 120; $('aj-vel-ver').textContent = (Math.abs(v.girar) || 120) + '°/s';
            $('aj-tenir').checked = v.tenir > 0;
            $('aj-escala').value = v.escala; $('aj-escala-ver').textContent = Math.round(v.escala * 100) + ' %';
            $('aj-altura').value = v.altura; $('aj-altura-ver').textContent = Math.round(v.altura * 100) + ' cm';
        }
        function abrirAjustes(caja, alCerrar) {
            aj.caja = caja; aj.alCerrar = alCerrar; aj.v = {};
            AJ_CAMPOS.forEach(function (c) { aj.v[c] = num(caja, c); });
            if (!aj.v.escala) { aj.v.escala = 1; }
            var s = caja.querySelector('[data-campo="modelo"]');
            $('aj-titulo').textContent = 'Ajustar: ' + caja.querySelector('strong').textContent + ' · ' + s.options[s.selectedIndex].textContent;
            $('aj-vista').setAttribute('src', urlDe(caja));
            ajPintar();
            $('tema-ajustes').showModal();
        }
        function rotar(v, d) { v = ((v + d) % 360 + 360) % 360; return v > 180 ? v - 360 : v; }
        document.querySelectorAll('#tema-ajustes [data-girar]').forEach(function (b) {
            b.addEventListener('click', function () { var p = b.dataset.girar.split(':'); aj.v[p[0]] = rotar(aj.v[p[0]], +p[1]); ajPintar(); });
        });
        $('aj-gira').addEventListener('change', function () { aj.v.girar = this.checked ? (+$('aj-vel').value || 120) : 0; ajPintar(); });
        $('aj-vel').addEventListener('input', function () { aj.v.girar = +this.value; ajPintar(); });
        $('aj-tenir').addEventListener('change', function () { aj.v.tenir = this.checked ? 1 : 0; ajPintar(); });
        $('aj-escala').addEventListener('input', function () { aj.v.escala = +this.value; ajPintar(); });
        $('aj-altura').addEventListener('input', function () { aj.v.altura = +this.value; ajPintar(); });
        $('aj-restablecer').addEventListener('click', function () { aj.v = {escala: 1, rot_x: 0, rot_y: 0, rot_z: 0, altura: 0, girar: 0, tenir: 0}; ajPintar(); });
        $('aj-listo').addEventListener('click', function () {
            if (!aj.caja) { return; }
            AJ_CAMPOS.forEach(function (c) { poner(aj.caja, c, aj.v[c]); });
            if (aj.alCerrar) { aj.alCerrar(); }
        });
        $('tema-ajustes').addEventListener('close', function () { $('aj-vista').removeAttribute('src'); aj.caja = null; });

        ir(location.hash.replace('#', ''), false);
        window.addEventListener('hashchange', function () { ir(location.hash.replace('#', ''), false); });

        // ---------- subida de varias canciones ----------
        var items = [], zona = $('panal-zona'), entrada = $('panal-archivos');

        function limpiar(nombre) {
            var n = nombre.replace(/\.[^.]+$/, '');
            n = n.replace(/\[[^\]]*\]/g, ' ');
            n = n.replace(/\((?:[^)]*(?:mp3j\.cc|official|lyric|audio|video|remaster|hd|hq)[^)]*)\)/gi, ' ');
            n = n.replace(/\b(official (audio|video|music video)|lyrics?|remastered( \d{4})?|mp3j\.cc)\b/gi, ' ');
            n = n.replace(/_+/g, ' ').replace(/^\d{1,3}[\s._-]+/, '').replace(/\s{2,}/g, ' ').trim();
            return n || nombre;
        }
        function error(msg) { var e = $('panal-errores'); e.textContent = msg || ''; e.style.display = msg ? '' : 'none'; }
        function duracion(s) { return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }

        function agregar(lista) {
            error('');
            Array.prototype.forEach.call(lista, function (f) {
                var ext = (f.name.split('.').pop() || '').toLowerCase();
                if (EXT.indexOf(ext) < 0) { error('«' + f.name + '»: formato no permitido. Usa ' + EXT.join(', ').toUpperCase() + '.'); return; }
                if (f.size > MAX) { error('«' + f.name + '» pesa demasiado (máximo {{ $maxMb }} MB).'); return; }
                if (items.length >= 10) { error('Máximo 10 canciones a la vez.'); return; }
                var it = {file: f, titulo: limpiar(f.name), artista: '', portada: '', opciones: [], estado: 'Buscando en Spotify…'};
                items.push(it);
                cola.push(it);
            });
            dibujar(); sacarCola();
        }

        // Las búsquedas van de una en una para no pasar el límite de consultas.
        var cola = [], buscando = false;
        function sacarCola() {
            if (buscando || !cola.length) { return; }
            buscando = true;
            var it = cola.shift();
            buscar(it, it.titulo, true).then(function () { buscando = false; sacarCola(); });
        }
        function buscar(it, texto, automatico) {
            it.estado = 'Buscando en Spotify…'; dibujar();
            return fetch(URL_BUSCAR + '?q=' + encodeURIComponent(texto), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
                .then(function (x) {
                    if (!x.ok) { it.estado = (x.d.mensaje || 'No se pudo buscar en Spotify') + ' Escribe los datos a mano.'; return; }
                    it.opciones = x.d.resultados.slice(0, 10);
                    if (!it.opciones.length) { it.estado = 'No encontré esta canción en Spotify: escribe los datos a mano.'; return; }
                    elegir(it, 0);
                })
                .catch(function () { it.estado = 'No se pudo buscar en Spotify: escribe los datos a mano.'; })
                .then(dibujar);
        }
        // Búsqueda manual: el usuario escribe lo que quiera y elige el resultado correcto.
        function buscarManual(it) {
            var q = (it.qm || '').trim();
            if (q.length < 2) { it.msgManual = 'Escribe al menos 2 letras.'; dibujar(); return; }
            it.msgManual = 'Buscando…'; it.resManual = []; dibujar();
            fetch(URL_BUSCAR + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
                .then(function (x) {
                    if (!x.ok) { it.msgManual = x.d.mensaje || 'No se pudo buscar en Spotify.'; return; }
                    it.resManual = x.d.resultados.slice(0, 10);
                    it.msgManual = it.resManual.length ? 'Toca la canción correcta:' : 'Sin resultados. Prueba con otras palabras o escribe los datos a mano arriba.';
                })
                .catch(function () { it.msgManual = 'No se pudo buscar en Spotify.'; })
                .then(dibujar);
        }
        function elegirManual(it, o) {
            it.opciones = [o]; elegir(it, 0); it.manual = false; dibujar();
        }
        // Portada propia (una imagen del equipo): manda sobre la de Spotify.
        var TIPOS_IMG = ['image/jpeg', 'image/png', 'image/webp'], MAX_IMG = 2 * 1024 * 1024;
        function imagenValida(f) {
            if (TIPOS_IMG.indexOf(f.type) < 0) { return 'La portada propia debe ser JPG, PNG o WebP.'; }
            if (f.size > MAX_IMG) { return 'La portada propia pesa demasiado (máximo 2 MB).'; }
            return '';
        }
        function quitarImagen(it) { if (it.imagenUrl) { URL.revokeObjectURL(it.imagenUrl); } it.imagen = null; it.imagenUrl = ''; }
        function elegirImagen(it) {
            var inp = document.createElement('input'); inp.type = 'file'; inp.accept = TIPOS_IMG.join(',');
            inp.addEventListener('change', function () {
                var f = inp.files[0]; if (!f) { return; }
                var m = imagenValida(f); if (m) { error(m); return; }
                error(''); quitarImagen(it); it.imagen = f; it.imagenUrl = URL.createObjectURL(f); dibujar();
            });
            inp.click();
        }
        function elegir(it, i) {
            var o = it.opciones[i];
            it.titulo = o.titulo; it.artista = o.artista; it.portada = o.portada || '';
            quitarImagen(it);
            it.seleccion = i;
            it.estado = 'Datos tomados de Spotify (' + duracion(o.duracion) + '). Revísalos antes de subir.';
        }

        // ---------- canciones repetidas: mismo título y artista que una ya cargada (o que otra de esta subida) ----------
        function norm(t) {
            return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/\([^)]*\)|\[[^\]]*\]/g, ' ')
                .replace(/\s-\s.*(remaster|version|versión|live|mono|stereo).*$/i, ' ')
                .replace(/[^a-z0-9]+/g, ' ').trim();
        }
        function repetida(it) {
            var t = norm(it.titulo), a = norm(it.artista);
            if (t === '') { return null; }
            var mismo = function (t2, a2) { return t2 === t && (a === '' || a2 === '' || a2 === a); };
            var filas = document.querySelectorAll('#panal-todas .cancion-fila');
            for (var i = 0; i < filas.length; i++) {
                var f = filas[i], nombre = f.querySelector('strong');
                if (mismo(norm(nombre ? nombre.textContent : f.dataset.titulo), norm(f.dataset.artistaNombre))) {
                    return '«' + (nombre ? nombre.textContent : f.dataset.titulo) + '»' + (f.dataset.artistaNombre ? ' de ' + f.dataset.artistaNombre : '');
                }
            }
            for (var j = 0; j < items.length; j++) {
                if (items[j] === it) { break; }
                if (mismo(norm(items[j].titulo), norm(items[j].artista))) { return 'otra canción de esta misma subida'; }
            }
            return null;
        }

        function dibujar() {
            var cont = $('panal-subidas'); cont.textContent = '';
            items.forEach(function (it, idx) {
                var fila = document.createElement('div'); fila.className = 'panal-sube';
                var pic;
                var fuente = it.imagenUrl || it.portada;
                if (fuente) { pic = document.createElement('img'); pic.src = fuente; pic.alt = ''; pic.referrerPolicy = 'no-referrer'; }
                else { pic = document.createElement('div'); pic.textContent = '♪'; pic.setAttribute('aria-hidden', 'true'); }
                pic.className = 'panal-portada' + (fuente ? '' : ' panal-sin-portada');
                var campos = document.createElement('div'); campos.className = 'campos';
                var nombre = document.createElement('span'); nombre.className = 'help'; nombre.textContent = it.file.name;
                var dos = document.createElement('div'); dos.className = 'dos';
                var t = document.createElement('input'); t.value = it.titulo; t.maxLength = 150; t.placeholder = 'Título'; t.setAttribute('aria-label', 'Título');
                t.addEventListener('input', function () { it.titulo = t.value; });
                var a = document.createElement('input'); a.value = it.artista; a.maxLength = 150; a.placeholder = 'Artista'; a.setAttribute('aria-label', 'Artista');
                a.addEventListener('input', function () { it.artista = a.value; });
                dos.appendChild(t); dos.appendChild(a);
                campos.appendChild(nombre); campos.appendChild(dos);
                if (it.opciones.length > 1) {
                    var sel = document.createElement('select'); sel.setAttribute('aria-label', 'Otras coincidencias en Spotify');
                    it.opciones.forEach(function (o, i) {
                        var op = document.createElement('option'); op.value = i; op.textContent = o.titulo + ' · ' + o.artista + (o.explicita ? ' (explícita)' : ''); if (i === it.seleccion) { op.selected = true; }
                        sel.appendChild(op);
                    });
                    sel.addEventListener('change', function () { elegir(it, +sel.value); dibujar(); });
                    campos.appendChild(sel);
                }
                var est = document.createElement('span'); est.className = 'help'; est.textContent = it.estado; campos.appendChild(est);
                var rep = repetida(it);
                if (rep) {
                    var av = document.createElement('span'); av.className = 'help'; av.style.color = 'var(--warn)';
                    av.textContent = '⚠ Parece repetida: ya existe ' + rep + '. Revisa antes de subirla.'; campos.appendChild(av);
                }
                if (it.manual) {
                    var caja = document.createElement('div'); caja.className = 'panal-manual';
                    var fila2 = document.createElement('div'); fila2.className = 'dos';
                    var qi = document.createElement('input'); qi.type = 'search'; qi.value = it.qm || ''; qi.placeholder = 'Título y artista, p. ej. «Master of Puppets Metallica»'; qi.setAttribute('aria-label', 'Buscar en Spotify');
                    qi.addEventListener('input', function () { it.qm = qi.value; });
                    qi.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); buscarManual(it); } });
                    var go = document.createElement('button'); go.type = 'button'; go.textContent = 'Buscar';
                    go.addEventListener('click', function () { buscarManual(it); });
                    fila2.appendChild(qi); fila2.appendChild(go); caja.appendChild(fila2);
                    if (it.msgManual) { var m = document.createElement('span'); m.className = 'help'; m.textContent = it.msgManual; caja.appendChild(m); }
                    (it.resManual || []).forEach(function (o) {
                        var b = document.createElement('button'); b.type = 'button'; b.className = 'panal-resultado';
                        var im;
                        if (o.portada) { im = document.createElement('img'); im.src = o.portada; im.alt = ''; im.referrerPolicy = 'no-referrer'; } else { im = document.createElement('span'); im.textContent = '♪'; }
                        im.className = 'panal-portada panal-mini';
                        var tx = document.createElement('span'); tx.textContent = o.titulo + ' · ' + o.artista + ' · ' + duracion(o.duracion) + (o.explicita ? ' · explícita' : '');
                        b.appendChild(im); b.appendChild(tx);
                        b.addEventListener('click', function () { elegirManual(it, o); });
                        caja.appendChild(b);
                    });
                    campos.appendChild(caja);
                    setTimeout(function () { var el = caja.querySelector('input'); if (el && !it.msgManual) { el.focus(); } }, 0);
                }
                var acc = document.createElement('div'); acc.className = 'panal-acciones';
                var otra = document.createElement('button'); otra.type = 'button'; otra.textContent = it.manual ? 'Cerrar búsqueda' : '🔍 Buscar otra';
                otra.addEventListener('click', function () {
                    it.manual = !it.manual;
                    if (it.manual && it.qm === undefined) { it.qm = (it.titulo + ' ' + it.artista).trim(); }
                    dibujar();
                });
                var oir = document.createElement('button'); oir.type = 'button'; oir.textContent = '▶ Escuchar';
                oir.addEventListener('click', function () {
                    var mismo = boton === oir; audio.pause(); reposo(); if (mismo) { return; }
                    if (!it.url) { it.url = URL.createObjectURL(it.file); }
                    audio.src = it.url; boton = oir; oir.textContent = '⏸ Pausar'; audio.play().catch(reposo);
                });
                var mia = document.createElement('button'); mia.type = 'button'; mia.textContent = it.imagen ? '📷 Cambiar mi portada' : '📷 Mi portada';
                mia.addEventListener('click', function () { elegirImagen(it); });
                var quitar = document.createElement('button'); quitar.type = 'button'; quitar.textContent = 'Quitar';
                quitar.addEventListener('click', function () { items.splice(idx, 1); cola = cola.filter(function (x) { return x !== it; }); dibujar(); });
                acc.appendChild(oir); acc.appendChild(mia); acc.appendChild(otra); acc.appendChild(quitar);
                fila.appendChild(pic); fila.appendChild(campos); fila.appendChild(acc);
                cont.appendChild(fila);
            });
            $('panal-enviar-caja').style.display = items.length ? '' : 'none';
            $('panal-enviar').textContent = items.length > 1 ? 'Subir ' + items.length + ' canciones' : 'Subir canción';
        }

        function subir() {
            if (!items.length) { return; }
            var repes = items.filter(function (it) { return repetida(it); }).length;
            if (repes) {
                panalConfirmar({
                    titulo: repes === 1 ? 'Una de las canciones parece repetida' : repes + ' canciones parecen repetidas',
                    mensaje: repes === 1 ? '¿Subirla de todos modos?' : '¿Subirlas de todos modos?', ok: 'Subir de todos modos'
                }).then(function (si) { if (si) { subirYa(); } });
                return;
            }
            subirYa();
        }

        function subirYa() {
            error(''); $('panal-ok').style.display = 'none';
            var fd = new FormData();
            items.forEach(function (it, i) {
                fd.append('canciones[' + i + '][archivo]', it.file);
                fd.append('canciones[' + i + '][titulo]', it.titulo);
                fd.append('canciones[' + i + '][artista]', it.artista);
                if (it.portada) { fd.append('canciones[' + i + '][portada]', it.portada); }
                if (it.imagen) { fd.append('canciones[' + i + '][imagen]', it.imagen); }
            });
            var xhr = new XMLHttpRequest(), barra = $('panal-barra-sube');
            xhr.open('POST', URL_SUBIR);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', CSRF);
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable) { barra.firstElementChild.style.width = Math.round(100 * e.loaded / e.total) + '%'; }
            };
            barra.style.display = 'block'; barra.firstElementChild.style.width = '0';
            $('panal-enviar').disabled = true; $('panal-enviar-estado').textContent = 'Subiendo…';
            xhr.onload = function () {
                $('panal-enviar').disabled = false; $('panal-enviar-estado').textContent = ''; barra.style.display = 'none';
                var d = {}; try { d = JSON.parse(xhr.responseText); } catch (e) {}
                if (xhr.status === 201) {
                    items = []; cola = []; dibujar(); entrada.value = '';
                    var ok = $('panal-ok'); ok.textContent = d.mensaje; ok.style.display = '';
                    refrescar(true);
                } else if (xhr.status === 422 && d.errors) {
                    error(Object.keys(d.errors).map(function (k) { return d.errors[k][0]; }).join(' '));
                } else {
                    error('No se pudo subir (error ' + xhr.status + '). Intenta de nuevo.');
                }
            };
            xhr.onerror = function () {
                $('panal-enviar').disabled = false; $('panal-enviar-estado').textContent = ''; barra.style.display = 'none';
                error('Se cortó la conexión al subir. Intenta de nuevo.');
            };
            xhr.send(fd);
        }

        entrada.addEventListener('change', function () { agregar(entrada.files); entrada.value = ''; });
        ['dragenter', 'dragover'].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.add('sobre'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.remove('sobre'); }); });
        zona.addEventListener('drop', function (e) { agregar(e.dataTransfer.files); });
        $('panal-enviar').addEventListener('click', subir);

        // ---------- Las listas de canciones se actualizan solas mientras haya pendientes ----------
        var hayPendientes = {{ $canciones->contains(fn ($c) => $c->pendiente()) ? 'true' : 'false' }};
        // Qué canciones siguen en proceso, para avisar cuando una termina.
        function estadoCanciones() {
            var r = {};
            document.querySelectorAll('#panal-todas .cancion-fila').forEach(function (f) {
                r[f.dataset.id] = {pend: f.dataset.pendiente === '1', estado: f.dataset.estado, titulo: f.dataset.nombre};
            });
            return r;
        }
        function refrescar(forzar) {
            if (!forzar && !hayPendientes) { return; }
            if (!audio.paused && !forzar) { return; } // no cortar lo que suena
            fetch(URL_ESTADO, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) { return; }
                    var antes = estadoCanciones();
                    $('panal-recientes').innerHTML = d.recientes;
                    $('panal-todas').innerHTML = d.todas;
                    $('cuenta-canciones').textContent = d.total;
                    aplicarFiltros();
                    hayPendientes = d.pendientes;
                    var despues = estadoCanciones();
                    Object.keys(antes).forEach(function (id) {
                        if (antes[id].pend && despues[id] && !despues[id].pend) {
                            if (despues[id].estado === 'error') { avisar('«' + despues[id].titulo + '» no se pudo procesar.', true); }
                            else { avisar('«' + despues[id].titulo + '» ya está lista.'); }
                        }
                    });
                    reposo();
                })
                .catch(function () {});
        }
        setInterval(refrescar, 5000);

        // ---------- editar una canción ya cargada ----------
        var ed = {url: '', portada: '', propia: '', subir: '', archivo: null, archivoUrl: '', quitarPropia: false};
        function edPortada() {
            var c = $('ed-portada'), nuevo, fuente = ed.archivoUrl || (ed.propia && !ed.quitarPropia ? ed.propia : ed.portada);
            if (fuente) { nuevo = document.createElement('img'); nuevo.src = fuente; nuevo.alt = ''; nuevo.referrerPolicy = 'no-referrer'; nuevo.className = 'panal-portada'; }
            else { nuevo = document.createElement('span'); nuevo.textContent = '♪'; nuevo.className = 'panal-portada panal-sin-portada'; nuevo.setAttribute('aria-hidden', 'true'); }
            nuevo.id = 'ed-portada'; c.replaceWith(nuevo);
        }
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-editar]');
            if (!b) { return; }
            ed.url = b.dataset.editar; ed.portada = b.dataset.portada || '';
            ed.propia = b.dataset.propia || ''; ed.subir = b.dataset.subirPortada || ''; ed.quitarPropia = false; edLimpiarArchivo();
            $('ed-titulo').value = b.dataset.titulo || ''; $('ed-artista').value = b.dataset.artista || '';
            $('ed-q').value = ((b.dataset.titulo || '') + ' ' + (b.dataset.artista || '')).trim();
            $('ed-msg').textContent = ''; $('ed-res').textContent = ''; $('ed-error').textContent = '';
            edPortada(); $('panal-editar').showModal();
        });
        $('ed-cancelar').addEventListener('click', function () { $('panal-editar').close(); });
        function edLimpiarArchivo() { if (ed.archivoUrl) { URL.revokeObjectURL(ed.archivoUrl); } ed.archivo = null; ed.archivoUrl = ''; $('ed-archivo').value = ''; }
        $('ed-quitar').addEventListener('click', function () { edLimpiarArchivo(); ed.portada = ''; ed.quitarPropia = true; edPortada(); });
        $('ed-subir').addEventListener('click', function () { $('ed-archivo').click(); });
        $('ed-archivo').addEventListener('change', function () {
            var f = this.files[0]; if (!f) { return; }
            var m = imagenValida(f); if (m) { $('ed-error').textContent = m; this.value = ''; return; }
            $('ed-error').textContent = ''; edLimpiarArchivo(); ed.archivo = f; ed.archivoUrl = URL.createObjectURL(f); ed.quitarPropia = false; edPortada();
        });
        function edBuscar() {
            var q = $('ed-q').value.trim();
            if (q.length < 2) { $('ed-msg').textContent = 'Escribe al menos 2 letras.'; return; }
            $('ed-msg').textContent = 'Buscando…'; $('ed-res').textContent = '';
            fetch(URL_BUSCAR + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
                .then(function (x) {
                    if (!x.ok) { $('ed-msg').textContent = x.d.mensaje || 'No se pudo buscar en Spotify.'; return; }
                    var lista = x.d.resultados.slice(0, 10);
                    $('ed-msg').textContent = lista.length ? 'Toca la canción correcta:' : 'Sin resultados. Prueba con otras palabras.';
                    lista.forEach(function (o) {
                        var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'panal-resultado';
                        var im;
                        if (o.portada) { im = document.createElement('img'); im.src = o.portada; im.alt = ''; im.referrerPolicy = 'no-referrer'; } else { im = document.createElement('span'); im.textContent = '♪'; }
                        im.className = 'panal-portada panal-mini';
                        var tx = document.createElement('span'); tx.textContent = o.titulo + ' · ' + o.artista + (o.explicita ? ' · explícita' : '');
                        bt.appendChild(im); bt.appendChild(tx);
                        bt.addEventListener('click', function () {
                            $('ed-titulo').value = o.titulo; $('ed-artista').value = o.artista; ed.portada = o.portada || '';
                            edLimpiarArchivo(); ed.quitarPropia = true;
                            edPortada(); $('ed-res').textContent = ''; $('ed-msg').textContent = 'Datos de Spotify puestos. Revisa y guarda.';
                        });
                        $('ed-res').appendChild(bt);
                    });
                })
                .catch(function () { $('ed-msg').textContent = 'No se pudo buscar en Spotify.'; });
        }
        $('ed-buscar').addEventListener('click', edBuscar);
        $('ed-q').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); edBuscar(); } });
        $('ed-form').addEventListener('submit', function (e) {
            e.preventDefault();
            var titulo = $('ed-titulo').value.trim();
            if (!titulo) { $('ed-error').textContent = 'Escribe el título de la canción.'; return; }
            $('ed-guardar').disabled = true; $('ed-error').textContent = '';
            fetch(ed.url, {
                method: 'PATCH', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest'},
                body: JSON.stringify({titulo: titulo, artista: $('ed-artista').value.trim(), portada: ed.portada, quitar_propia: ed.quitarPropia && !ed.archivo})
            }).then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
              .then(function (x) {
                  if (!x.ok) { return x; }
                  if (!ed.archivo) { return x; }
                  var fd = new FormData(); fd.append('imagen', ed.archivo);
                  return fetch(ed.subir, {method: 'POST', credentials: 'same-origin', body: fd,
                      headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest'}})
                      .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); });
              })
              .then(function (x) {
                  if (!x.ok) {
                      var m = x.d && x.d.errors ? Object.keys(x.d.errors).map(function (k) { return x.d.errors[k][0]; }).join(' ') : (x.d && x.d.message) || 'No se pudo guardar.';
                      $('ed-error').textContent = m; return;
                  }
                  edLimpiarArchivo(); $('panal-editar').close(); refrescar(true);
              })
              .catch(function () { $('ed-error').textContent = 'No se pudo guardar. Intenta de nuevo.'; })
              .then(function () { $('ed-guardar').disabled = false; });
        });

        // ---------- «Canciones»: buscar, filtrar por estado y ordenar ----------
        // Se vuelve a aplicar cada vez que la lista se redibuja (se actualiza sola).
        // La lista de artistas sale de las canciones que hay; se conserva el elegido al redibujar.
        function llenarArtistas(filas) {
            var sel = $('cat-artista'), actual = sel.value, vistos = {}, sinArtista = false;
            filas.forEach(function (f) {
                if (f.dataset.artista === '') { sinArtista = true; } else if (!vistos[f.dataset.artista]) { vistos[f.dataset.artista] = f.dataset.artistaNombre; }
            });
            var claves = Object.keys(vistos).sort(function (a, b) { return a.localeCompare(b, 'es'); });
            sel.textContent = '';
            var todos = document.createElement('option'); todos.value = ''; todos.textContent = 'Todos los artistas'; sel.appendChild(todos);
            claves.forEach(function (k) { var o = document.createElement('option'); o.value = k; o.textContent = vistos[k]; sel.appendChild(o); });
            if (sinArtista) { var n = document.createElement('option'); n.value = '\u0000sin'; n.textContent = 'Sin artista'; sel.appendChild(n); }
            sel.value = (actual === '' || vistos[actual] || (actual === '\u0000sin' && sinArtista)) ? actual : '';
        }
        function aplicarFiltros() {
            var cont = document.querySelector('#panal-todas .panal-lista');
            if (!cont) { return; }
            var filas = Array.prototype.slice.call(cont.querySelectorAll('.cancion-fila'));
            llenarArtistas(filas);
            var q = $('cat-q').value.trim().toLowerCase(), est = $('cat-estado').value, o = $('cat-orden').value, art = $('cat-artista').value, visibles = 0;
            filas.sort(function (a, b) {
                if (o === 'fecha') { return b.dataset.fecha - a.dataset.fecha; }
                if (o === 'bpm') { return a.dataset.bpm - b.dataset.bpm; }
                return a.dataset[o].localeCompare(b.dataset[o], 'es');
            }).forEach(function (f) {
                var e = f.dataset.estado, deEstado = est === 'todas' || (est === 'proceso' ? (e === 'en_cola' || e === 'procesando') : est === 'oculta' ? f.dataset.oculta === '1' : est === 'listo' ? (e === 'listo' && f.dataset.oculta !== '1') : e === est);
                var deArtista = !art || (art === '\u0000sin' ? f.dataset.artista === '' : f.dataset.artista === art);
                var ver = deEstado && deArtista && (!q || f.dataset.titulo.indexOf(q) >= 0 || f.dataset.artista.indexOf(q) >= 0);
                f.style.display = ver ? '' : 'none'; if (ver) { visibles++; }
                cont.appendChild(f);
            });
            $('cat-vacio').style.display = (filas.length && !visibles) ? '' : 'none';
        }
        $('cat-q').addEventListener('input', aplicarFiltros);
        $('cat-artista').addEventListener('change', aplicarFiltros);
        $('cat-estado').addEventListener('change', aplicarFiltros);
        aplicarFiltros();
        $('cat-orden').addEventListener('change', aplicarFiltros);

        // ---------- «Modelos»: buscar, filtrar y ordenar (solo cambia lo que se ve) ----------
        // Se usa `order` de CSS en vez de mover las tarjetas, para que las vistas 3D no se vuelvan a cargar.
        (function () {
            var q = $('mod-q');
            if (!q) { return; }
            var tarjetas = Array.prototype.slice.call(document.querySelectorAll('#mod-lista .mod-tarjeta'));
            function aplicar() {
                var texto = q.value.trim().toLowerCase(), f = $('mod-filtro').value, o = $('mod-orden').value, visibles = 0;
                tarjetas.slice().sort(function (a, b) {
                    if (o === 'nombre') { return a.dataset.nombre.localeCompare(b.dataset.nombre, 'es'); }
                    return (b.dataset[o] - a.dataset[o]) || a.dataset.nombre.localeCompare(b.dataset.nombre, 'es');
                }).forEach(function (t, i) {
                    var d = t.dataset;
                    var deFiltro = f === 'todos' || (f === 'sin-usar' ? (d.usos === '0' && d.situacion === 'listo') : f === 'en-uso' ? d.usos !== '0' : f === 'avisos' ? d.avisos !== '0' : d.situacion === 'problema');
                    var ver = deFiltro && (!texto || d.nombre.indexOf(texto) >= 0);
                    t.style.order = i; t.style.display = ver ? '' : 'none'; if (ver) { visibles++; }
                });
                $('mod-vacio').style.display = visibles ? 'none' : '';
            }
            q.addEventListener('input', aplicar);
            $('mod-filtro').addEventListener('change', aplicar);
            $('mod-orden').addEventListener('change', aplicar);
            aplicar();
        })();

        // ---------- «Escenarios»: buscar, filtrar, ordenar y acciones en grupo ----------
        (function () {
            var q = $('tem-q'), lote = $('tem-lote');
            if (!q || !lote) { return; }
            var filas = Array.prototype.slice.call(document.querySelectorAll('#tem-filas .tema-item'));
            var botones = Array.prototype.slice.call(lote.querySelectorAll('[data-lote]'));
            var todos = $('tem-todos'), cuenta = $('tem-cuenta');
            function visible(f) { return f.style.display !== 'none'; }
            function marcadas() {
                return filas.filter(visible).map(function (f) { return f.querySelector('.tem-marca'); }).filter(function (c) { return c && c.checked; });
            }
            function pintarSeleccion() {
                var n = marcadas().length, total = filas.filter(visible).length;
                cuenta.textContent = n ? n + (n === 1 ? ' marcado' : ' marcados') : 'Marca los escenarios que quieras cambiar a la vez';
                botones.forEach(function (b) { b.disabled = n === 0; });
                todos.checked = n > 0 && n === total;
                todos.indeterminate = n > 0 && n < total;
            }
            function aplicar() {
                var texto = q.value.trim().toLowerCase(), f = $('tem-filtro').value, o = $('tem-orden').value, visibles = 0;
                filas.slice().sort(function (a, b) {
                    if (o === 'nombre') { return a.dataset.nombre.localeCompare(b.dataset.nombre, 'es'); }
                    return (b.dataset[o] - a.dataset[o]) || a.dataset.nombre.localeCompare(b.dataset.nombre, 'es');
                }).forEach(function (fila, i) {
                    var d = fila.dataset, ver = (f === 'todos' || d.situacion === f) && (!texto || d.nombre.indexOf(texto) >= 0);
                    fila.style.order = i; fila.style.display = ver ? '' : 'none'; if (ver) { visibles++; }
                    var c = fila.querySelector('.tem-marca'); if (c && !ver) { c.checked = false; } // lo que no se ve no se marca
                });
                $('tem-vacio').style.display = visibles ? 'none' : '';
                pintarSeleccion();
            }
            q.addEventListener('input', aplicar);
            $('tem-filtro').addEventListener('change', aplicar);
            $('tem-orden').addEventListener('change', aplicar);
            todos.addEventListener('change', function () {
                filas.filter(visible).forEach(function (f) { var c = f.querySelector('.tem-marca'); if (c) { c.checked = todos.checked; } });
                pintarSeleccion();
            });
            $('tem-filas').addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('tem-marca')) { pintarSeleccion(); } });
            botones.forEach(function (b) {
                b.addEventListener('click', function () {
                    var sel = marcadas(), accion = b.dataset.lote;
                    if (!sel.length) { return; }
                    function enviar() {
                        lote.querySelectorAll('input[name="ids[]"]').forEach(function (i) { i.remove(); });
                        lote.querySelector('[name="accion"]').value = accion;
                        sel.forEach(function (c) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = c.value; lote.appendChild(i); });
                        lote.submit();
                    }
                    if (accion !== 'borrar') { enviar(); return; }
                    var nombres = sel.map(function (c) { return '«' + c.dataset.nombreReal + '»'; });
                    var lista = nombres.slice(0, 8).join(', ') + (nombres.length > 8 ? ' y ' + (nombres.length - 8) + ' más' : '');
                    panalConfirmar({
                        titulo: sel.length === 1 ? '¿Borrar el escenario ' + nombres[0] + '?' : '¿Borrar ' + sel.length + ' escenarios?',
                        mensaje: (sel.length > 1 ? lista + '\n\n' : '') + 'Los modelos no se borran, solo ' + (sel.length === 1 ? 'este escenario' : 'estos escenarios') + '. No se puede deshacer.',
                        ok: sel.length === 1 ? 'Borrar escenario' : 'Borrar ' + sel.length + ' escenarios', peligro: true
                    }).then(function (si) { if (si) { enviar(); } });
                });
            });
            aplicar();
        })();
    })();
    </script>
@endsection
