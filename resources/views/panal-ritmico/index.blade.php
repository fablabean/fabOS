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
        #panal-editar .panal-acciones{justify-content:flex-end}
        #ed-res{display:flex;flex-direction:column;gap:.3rem;max-height:14rem;overflow:auto}
        .panal-secciones{display:flex;gap:.6rem;flex-wrap:wrap;margin:0 0 1rem}
        .panal-seccion{flex:1;min-width:13rem;padding:.8rem 1rem;border:2px solid var(--rule);border-radius:10px;background:var(--surface);color:var(--ink);font:inherit;font-weight:700;font-size:1.05rem;cursor:pointer;text-align:left}
        .panal-seccion small{display:block;font-weight:400;font-size:.8rem;color:var(--muted)}
        .panal-seccion[aria-current="true"]{border-color:var(--accent);color:var(--accent)}
        model-viewer{display:block;width:100%;height:180px;background:var(--rule);border-radius:8px;--poster-color:transparent}
        .mod-rejilla{display:grid;grid-template-columns:repeat(auto-fill,minmax(14rem,1fr));gap:.9rem}
        .mod-tarjeta{border:1px solid var(--rule);border-radius:10px;padding:.6rem;display:flex;flex-direction:column;gap:.35rem}
        .mod-tarjeta .panal-acciones{margin-top:auto}
        .mod-tarjeta details form{display:flex;gap:.3rem;margin-top:.3rem}
        .mod-tarjeta details input{flex:1;min-width:0}
        .mod-etiqueta{font-size:.78rem;padding:.05rem .5rem;border:1px solid var(--rule);border-radius:999px;color:var(--muted)}
        .mod-elegido{display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-start;margin-top:.8rem}
        .mod-elegido model-viewer{width:220px;height:220px;flex:none}
        .mod-elegido .campos{flex:1;min-width:14rem;display:flex;flex-direction:column;gap:.45rem}
        .tema-cuerpo{display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-start}
        .tema-objetos{flex:1;min-width:min(100%,30rem);display:grid;grid-template-columns:repeat(auto-fill,minmax(15.5rem,1fr));gap:.6rem}
        .tema-objeto{border:1px solid var(--rule);border-radius:8px;padding:.4rem .6rem .6rem;margin:0;min-width:0}
        .tema-objeto legend{font-weight:700;padding:0 .3rem}
        .tema-objeto.activa{border-color:var(--accent);box-shadow:0 0 0 1px var(--accent)}
        .tema-fila{display:flex;gap:.35rem;align-items:center}
        .tema-fila select{flex:1;min-width:0}
        .tema-ajustes{display:grid;grid-template-columns:repeat(3,1fr);gap:.35rem;margin-top:.45rem}
        .tema-ajustes label{display:flex;flex-direction:column;font-size:.75rem;color:var(--muted);gap:.1rem}
        .tema-ajustes input{width:100%;min-width:0;padding:.3rem .4rem}
        .tema-tenir{display:flex;gap:.4rem;align-items:center;font-size:.85rem;margin-top:.45rem}
        .tema-tenir input{width:auto}
        .tema-previa{width:240px;flex:none;position:sticky;top:1rem}
        .tema-previa model-viewer{height:240px}
        .tema-cabeza{display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;margin-bottom:.6rem}
        .tema-cabeza input{font-size:1.1rem;font-weight:700;flex:1;min-width:12rem}
</style>

    <h1>Panal Rítmico</h1>

    {{-- Dos secciones en la misma página: las canciones y los modelos que se ven en la pista. --}}
    <nav class="panal-secciones" aria-label="Partes de Panal Rítmico">
        <button type="button" class="panal-seccion" data-seccion="canciones" data-ir="subir">
            🎵 Canciones <small>{{ $canciones->count() }} {{ $canciones->count() === 1 ? 'canción' : 'canciones' }}</small>
        </button>
        <button type="button" class="panal-seccion" data-seccion="mundo" data-ir="modelos">
            🧊 Modelos del mundo <small>{{ $modelos->count() }} {{ $modelos->count() === 1 ? 'modelo' : 'modelos' }} · {{ $temas->count() }} {{ $temas->count() === 1 ? 'tema' : 'temas' }}</small>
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
        Los objetos que bajan por la pista (abejas, espinas y bombas) se pueden cambiar por modelos 3D propios.
        Sube los modelos y arma con ellos un <strong>tema</strong>; en el juego, cada jugador elige el tema en el menú.
        Lo que un tema no cambie se ve como siempre.
    </p>

    <div class="panal-tabs" role="tablist" aria-label="Modelos del mundo">
        <button type="button" class="panal-tab" role="tab" id="pestana-modelos" aria-controls="tab-modelos" aria-selected="false" data-tab="modelos" data-seccion="mundo">
            Modelos <small>{{ $modelos->count() }}</small>
        </button>
        <button type="button" class="panal-tab" role="tab" id="pestana-temas" aria-controls="tab-temas" aria-selected="false" data-tab="temas" data-seccion="mundo">
            Temas <small>{{ $temas->count() }}</small>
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
                  onsubmit="return confirm('¿Volver a generar el nivel de TODAS las canciones listas? Se procesan de una en una y cada una deja de estar disponible en el juego mientras tanto.')">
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

    <script>
    (function () {
        var URL_BUSCAR = @json(route('panal.buscar'));
        var URL_SUBIR = @json(route('panal.store'));
        var URL_ESTADO = @json(route('panal.estado'));
        var CSRF = @json(csrf_token());
        var MAX = {{ (int) config('panal-ritmico.max_kb') }} * 1024;
        var EXT = @json(array_values($formatos));
        var $ = function (id) { return document.getElementById(id); };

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

        // ---------- secciones («Canciones» y «Modelos del mundo») y sus pestañas ----------
        var pestanas = Array.prototype.slice.call(document.querySelectorAll('.panal-tab'));
        var secciones = Array.prototype.slice.call(document.querySelectorAll('.panal-seccion'));
        function ir(nombre, guardar) {
            var destino = null;
            var m = /^tema-(\d+)$/.exec(nombre || '');
            if (m && $(nombre)) { destino = $(nombre); nombre = 'temas'; }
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
            if (guardar) { history.replaceState(null, '', nombre === 'subir' ? location.pathname + location.search : '#' + (destino ? destino.id : nombre)); }
            if (destino) { setTimeout(function () { destino.scrollIntoView({block: 'start'}); }, 0); }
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

        // ---------- Modelos del mundo ----------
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
            document.querySelectorAll('[data-tema]').forEach(prepararTema);
        }

        var MOD_MAX = {{ (int) $modelosMaxMb }} * 1024 * 1024;
        var URL_MODELOS = @json(route('panal.modelos.store'));
        var modArchivo = null, modUrl = null;
        function modError(msg) { var e = $('mod-error'); e.textContent = msg || ''; e.style.display = msg ? '' : 'none'; }
        function modElegir(f) {
            modError(''); $('mod-ok').style.display = 'none';
            if (!f) { return; }
            if (!/\.glb$/i.test(f.name)) { modError('«' + f.name + '» no es un .glb. Exporta el modelo como glTF binario (.glb).'); return; }
            if (f.size > MOD_MAX) { modError('«' + f.name + '» pesa demasiado (máximo {{ $modelosMaxMb }} MB).'); return; }
            modArchivo = f;
            if (modUrl) { URL.revokeObjectURL(modUrl); }
            modUrl = URL.createObjectURL(f);
            $('mod-previa').setAttribute('src', modUrl);
            $('mod-nombre').value = f.name.replace(/\.glb$/i, '').replace(/[_-]+/g, ' ').trim();
            $('mod-info').textContent = f.name + ' · ' + (f.size / 1024 / 1024).toFixed(1) + ' MB. Gíralo con el ratón para revisarlo antes de subir.';
            $('mod-elegido').hidden = false;
        }
        function modCancelar() {
            modArchivo = null; $('mod-elegido').hidden = true; $('mod-archivo').value = '';
            if (modUrl) { URL.revokeObjectURL(modUrl); modUrl = null; }
            $('mod-previa').removeAttribute('src');
        }
        $('mod-archivo').addEventListener('change', function () { modElegir(this.files[0]); });
        ['dragenter', 'dragover'].forEach(function (ev) { $('mod-zona').addEventListener(ev, function (e) { e.preventDefault(); this.classList.add('sobre'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { $('mod-zona').addEventListener(ev, function (e) { e.preventDefault(); this.classList.remove('sobre'); }); });
        $('mod-zona').addEventListener('drop', function (e) { modElegir(e.dataTransfer.files[0]); });
        $('mod-cancelar').addEventListener('click', modCancelar);
        $('mod-subir').addEventListener('click', function () {
            if (!modArchivo) { return; }
            var datos = new FormData();
            datos.append('archivo', modArchivo);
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
                if (x.status === 201) {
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

        // Vista previa de cada tema: muestra el modelo de la fila elegida con su rotación y su giro.
        function prepararTema(caja) {
            var visor = caja.querySelector('[data-previa]'), texto = caja.querySelector('[data-previa-texto]'), actual = null;
            function valor(fila, campo) { var c = fila.querySelector('[data-campo="' + campo + '"]'); return c ? (parseFloat(c.value) || 0) : 0; }
            function mostrar(fila) {
                caja.querySelectorAll('[data-rol]').forEach(function (f) { f.classList.toggle('activa', f === fila); });
                actual = fila;
                var sel = fila.querySelector('[data-campo="modelo"]'), op = sel.options[sel.selectedIndex];
                var nombreObjeto = fila.querySelector('legend').textContent.trim();
                if (!op || !op.value) {
                    visor.removeAttribute('src');
                    texto.textContent = nombreObjeto + ': se ve como siempre.';
                    return;
                }
                if (visor.getAttribute('src') !== op.dataset.url) { visor.setAttribute('src', op.dataset.url); }
                // model-viewer: orientation = «balanceo cabeceo guiñada» (Z, X, Y), en grados.
                visor.setAttribute('orientation', valor(fila, 'rot_z') + 'deg ' + valor(fila, 'rot_x') + 'deg ' + valor(fila, 'rot_y') + 'deg');
                var giro = valor(fila, 'girar');
                if (giro) { visor.setAttribute('auto-rotate', ''); visor.setAttribute('auto-rotate-delay', '0'); visor.setAttribute('rotation-per-second', giro + 'deg'); }
                else { visor.removeAttribute('auto-rotate'); }
                texto.textContent = nombreObjeto + ': ' + op.textContent.trim() + (fila.querySelector('[data-campo="tenir"]').checked ? ' (teñido del color del carril en el juego)' : '') + '.';
            }
            caja.querySelectorAll('[data-rol]').forEach(function (fila) {
                fila.querySelector('[data-ver]').addEventListener('click', function () { mostrar(fila); });
                fila.addEventListener('change', function () { mostrar(fila); });
                fila.addEventListener('input', function () { if (actual === fila) { mostrar(fila); } });
            });
            var primera = Array.prototype.find.call(caja.querySelectorAll('[data-rol]'), function (f) { return f.querySelector('[data-campo="modelo"]').value; });
            if (primera) { mostrar(primera); }
        }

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
            if (repes && !confirm(repes === 1 ? 'Una de las canciones parece repetida. ¿Subirla de todos modos?' : repes + ' canciones parecen repetidas. ¿Subirlas de todos modos?')) { return; }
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
        function refrescar(forzar) {
            if (!forzar && !hayPendientes) { return; }
            if (!audio.paused && !forzar) { return; } // no cortar lo que suena
            fetch(URL_ESTADO, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) { return; }
                    $('panal-recientes').innerHTML = d.recientes;
                    $('panal-todas').innerHTML = d.todas;
                    $('cuenta-canciones').textContent = d.total;
                    aplicarFiltros();
                    hayPendientes = d.pendientes;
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
    })();
    </script>
@endsection
