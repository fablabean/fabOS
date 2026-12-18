@extends('layouts.app')
@section('title', 'Editar niveles · Panal Rítmico · ' . config('fabos.lab.name'))
@section('ancho', 'completo')

@section('content')
    <style>
        /* Editar niveles: la ruta de una canción de izquierda a derecha, los 3 carriles como renglones (derecha arriba:
           cuando la melodía sube, la ruta sube). La interfaz usa los colores de fabOS (claro y oscuro); el lienzo y la
           simulación son escenarios oscuros, como el reproductor de un video, y sus colores (carriles, abejas, bombas) son datos. */
        #editor{--l0:#ff7a59;--l1:#5fd3a0;--l2:#6cb6ff;--espina:#c86bff;--bonus:#fff3b0;--miel:#f5b82e;
                --mono:ui-monospace,"SFMono-Regular",Menlo,Consolas,monospace;display:grid;gap:.9rem}
        #editor [hidden]{display:none!important}
        #editor h1{margin:0}
        #editor p.help{margin:0}
        #editor h2{margin:0 0 .6rem;font-size:.72rem}
        #editor .panel{margin:0;padding:1rem 1.1rem;min-width:0}
        #editor .controls{display:flex;flex-wrap:wrap;gap:.9rem 1.4rem;align-items:flex-end}
        #editor .field{display:grid;gap:.3rem;min-width:0}
        #editor .field>label,#editor .field>.lbl{margin:0;font-family:var(--mono);font-size:.66rem;letter-spacing:.14em;text-transform:uppercase;color:var(--muted)}
        #editor .fila{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}
        #editor button{margin:0;padding:.45rem .9rem;font-size:.88rem;font-weight:600;line-height:1.25;background:transparent;color:var(--ink);border:1px solid var(--rule);border-radius:4px;cursor:pointer}
        #editor button:hover:not(:disabled){border-color:var(--accent);color:var(--accent);filter:none}
        #editor button.primary{background:var(--accent);border-color:var(--accent);color:var(--surface)}
        #editor button.primary:hover:not(:disabled){color:var(--surface);filter:brightness(1.08)}
        #editor button.peligro:hover:not(:disabled){background:#E02B20;border-color:#E02B20;color:#fff}
        #editor button:disabled{opacity:.45;cursor:not-allowed}
        #editor button.mini{padding:.2rem .55rem;font-size:.8rem}
        #editor button:focus-visible,#editor select:focus-visible,#editor input:focus-visible,#editor canvas:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
        #editor select,#editor input[type=text]{width:auto;max-width:17rem;padding:.4rem .6rem;font-size:.9rem}
        #editor input[type=text]{width:11rem}
        #editor input[type=range]{width:8rem;padding:0;border:0;background:none;accent-color:var(--accent)}
        #editor .seg{display:inline-flex;border:1px solid var(--rule);border-radius:4px;overflow:hidden}
        #editor .seg button{border:0;border-radius:0}
        #editor .seg button[aria-pressed=true],#editor .herr[aria-pressed=true]{background:var(--accent);color:var(--surface);border-color:var(--accent)}
        #editor .check{display:flex;gap:.4rem;align-items:center;margin:0;font-family:inherit;font-size:.88rem;letter-spacing:0;text-transform:none;color:var(--ink)}
        #editor #estado{font-size:.9rem;color:var(--ink-soft);min-height:1.5em}
        #editor #estado.err{color:var(--bad)}

        #editor .lienzo{position:relative;display:grid;gap:.4rem}
        #editor canvas{display:block;width:100%;border-radius:6px;background:#0b1013;border:1px solid var(--rule);touch-action:none}
        #editor #mini{height:58px;cursor:pointer}
        #editor #linea{cursor:grab}
        #editor #linea.arrastrando{cursor:grabbing}
        #editor #tip{position:absolute;z-index:5;pointer-events:none;max-width:360px;background:#05090b;color:#e8eee6;border:1px solid #2b3c45;border-radius:6px;padding:7px 10px;font-size:13px;line-height:1.35;box-shadow:0 6px 20px rgba(0,0,0,.45)}
        #editor #tip b{color:var(--miel)}
        #editor #tip .t{font-family:var(--mono);color:#93a6a0}
        #editor .ayuda{font-size:.82rem;color:var(--muted);margin:0}
        #editor kbd{font:700 .75rem var(--mono);background:var(--ground);border:1px solid var(--rule);border-bottom-width:2px;border-radius:4px;padding:0 .3rem;color:var(--ink)}

        #editor .abajo{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:.9rem;align-items:start}
        @media (max-width:980px){#editor .abajo{grid-template-columns:minmax(0,1fr)}}
        #editor .col{display:grid;gap:.9rem;min-width:0}
        #editor table{font-size:.85rem}
        #editor th{padding:.25rem .5rem .4rem}
        #editor td{padding:.3rem .5rem;vertical-align:middle}
        #editor td.n,#editor th.n{text-align:right;font-family:var(--mono);font-variant-numeric:tabular-nums}
        #editor tr.actual td{background:color-mix(in srgb,var(--accent) 12%,transparent)}
        #editor .tabla-scroll{max-height:330px;overflow:auto}
        #editor .chip{display:inline-grid;place-items:center;min-width:24px;height:22px;padding:0 6px;border-radius:5px;font:700 .8rem var(--mono);color:#0b1013}
        #editor .barra{display:inline-block;height:8px;border-radius:4px;background:var(--miel);vertical-align:middle}
        #editor .leyenda{display:flex;flex-wrap:wrap;gap:.5rem 1.2rem;font-size:.88rem}
        #editor .leyenda span{display:inline-flex;align-items:center;gap:.45rem}
        #editor .leyenda svg{flex:none}
        #editor #inspector .motivo{margin:.4rem 0 0}
        #editor #inspector .dato,#editor .dato{font-family:var(--mono);color:var(--muted);font-size:.8rem}
        #editor #avisos ul{margin:0;padding:0;list-style:none;display:grid;gap:.25rem;max-height:220px;overflow:auto}
        #editor #avisos li button{width:100%;text-align:left;font-weight:400;font-size:.8rem;padding:.3rem .55rem}
        #editor #avisos .ok{color:var(--ok);margin:0}
        #editor .aviso{border:1px solid var(--warn);color:var(--warn);background:color-mix(in srgb,var(--warn) 10%,transparent);border-radius:4px;padding:.5rem .75rem;font-size:.88rem}
        #editor .sucio{font:700 .65rem var(--mono);letter-spacing:.06em;text-transform:uppercase;color:var(--warn);background:color-mix(in srgb,var(--warn) 16%,transparent);border-radius:3px;padding:.12rem .45rem;margin-left:.4rem}

        #editor .juego{display:grid;grid-template-columns:minmax(0,440px) minmax(0,1fr);gap:1.2rem;align-items:start}
        @media (max-width:860px){#editor .juego{grid-template-columns:minmax(0,1fr)}}
        #editor .escena{position:relative;width:100%;max-width:440px;aspect-ratio:4/5;border:1px solid var(--rule);border-radius:8px;overflow:hidden;background:#0b1013}
        #editor #cvJuego{width:100%;height:100%;border:0;border-radius:0}
        #editor .overlay{position:absolute;inset:0;display:grid;place-content:start center;text-align:center;gap:10px;color:#e8eee6;background:linear-gradient(rgba(11,16,19,.9) 0 52%,rgba(11,16,19,.15) 74%);padding:12% 20px 20px;pointer-events:none}
        #editor .overlay h3{font-weight:800;font-size:1.5rem;line-height:1.1;margin:0;color:var(--miel)}
        #editor .overlay p{margin:0}
        #editor .lado{display:grid;gap:.8rem;min-width:0}
        #editor #pads{display:grid;grid-template-columns:repeat(6,1fr);gap:.5rem;max-width:440px}
        #editor #pads button{padding:.8rem 0;touch-action:manipulation;grid-column:span 2}
        #editor #pads button[data-inc]{grid-column:span 3;font-size:.88rem}

        #ed-confirmar{background:var(--surface);color:var(--ink);border:1px solid var(--rule);border-radius:10px;padding:1.2rem;width:min(28rem,92vw);box-sizing:border-box}
        #ed-confirmar::backdrop{background:rgba(0,0,0,.55)}
        #ed-confirmar h2{margin:0 0 .6rem;font-size:1.1rem;color:var(--ink);font-family:inherit;letter-spacing:0;text-transform:none}
        #ed-confirmar p{margin:0 0 1.1rem;white-space:pre-line;color:var(--ink);line-height:1.5}
        #ed-confirmar .acciones{display:flex;gap:.4rem;justify-content:flex-end}
        #ed-confirmar button{margin:0;padding:.55rem 1rem;font-size:.9rem}
        #ed-confirmar.es-peligro #ed-conf-ok{background:#E02B20;border-color:#E02B20;color:#fff;font-weight:600}
        #ed-confirmar.es-peligro #ed-conf-ok:hover{background:#F04438;border-color:#F04438}
        @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
    </style>

    <div id="editor" data-base="{{ $base }}" data-audio="{{ $audio }}" data-inicial="{{ $inicial }}" data-csrf="{{ csrf_token() }}">
        <div>
            <a class="volver" href="{{ route('panal.index') }}#canciones">← Volver a Panal Rítmico</a>
            <h1>Editar niveles</h1>
            <p class="help">La ruta de cada nivel: qué abeja aparece, cuándo y con qué sonido de la canción. Modifica la ruta, guárdala con nombre y ponla en el juego; «Volver al generado» deshace el cambio.</p>
        </div>

        <section class="panel controls" aria-label="Controles">
            <div class="field">
                <label for="cancion">Canción</label>
                <div class="fila"><select id="cancion" disabled><option>Sin canciones</option></select></div>
            </div>
            <div class="field">
                <span class="lbl">Ruta</span>
                <div class="seg" role="group" aria-label="Qué ruta se ve">
                    <button id="vNormal" type="button" aria-pressed="true">Normal</button>
                    <button id="vDificil" type="button" aria-pressed="false">Difícil</button>
                    <button id="vComparar" type="button" aria-pressed="false">Comparar</button>
                </div>
            </div>
            <div class="field">
                <span class="lbl">Escuchar y jugar</span>
                <div class="fila">
                    <button id="btnJugar" class="primary" type="button" disabled>Jugar</button>
                    <button id="play" type="button" disabled>▶ Reproducir</button>
                    <select id="vel" aria-label="Velocidad de reproducción"><option value="1">1×</option><option value="0.75">0.75×</option><option value="0.5">0.5×</option></select>
                    <label class="check"><input id="clics" type="checkbox" checked> Clic en cada abeja</label>
                </div>
            </div>
            <div class="field">
                <label for="zoom">Zoom</label>
                <input id="zoom" type="range" min="12" max="320" step="1" value="90">
            </div>
            <div class="field">
                <span class="lbl">Rutas guardadas</span>
                <div class="fila">
                    <select id="guardadas" aria-label="Abrir una ruta guardada"><option value="">Nivel generado</option></select>
                    <input id="nombreRuta" type="text" placeholder="nombre de la ruta" aria-label="Nombre para guardar la ruta" maxlength="40">
                    <button id="guardar" type="button" disabled>Guardar ruta</button>
                    <button id="descargar" type="button" disabled>Descargar JSON</button>
                </div>
            </div>
            <div class="field" id="boxJuego">
                <span class="lbl">En el juego</span>
                <div class="fila">
                    <button id="usar" class="primary" type="button" disabled>Usar en el juego</button>
                    <button id="restaurar" type="button" disabled>Volver al generado</button>
                    <button id="borrar" class="peligro" type="button" disabled>Borrar ruta</button>
                </div>
            </div>
        </section>

        <div id="estado" role="status">Abriendo la lista de canciones…</div>

        <section class="panel juego" id="panelJuego" aria-label="Jugar la ruta" hidden>
            <div class="escena">
                <canvas id="cvJuego" aria-label="Simulación del nivel: las abejas llegan por tres carriles y las bombas a la altura de la cabeza"></canvas>
                <div class="overlay" id="ovJuego"><h3 id="ovTitulo">Listo para jugar</h3><p id="ovTexto">Elige desde dónde empezar.</p></div>
            </div>
            <div class="lado">
                <h2 id="tituloJuego" style="margin:0">Jugar</h2>
                <div class="fila">
                    <button id="jugarInicio" type="button" class="primary">Desde el inicio</button>
                    <button id="jugarVista" type="button">Desde lo que se ve en la ruta</button>
                    <button id="pararJuego" type="button">Parar</button>
                </div>
                <p class="ayuda"><kbd>A</kbd> <kbd>S</kbd> <kbd>D</kbd> (o <kbd>1</kbd>–<kbd>3</kbd>) golpean izquierda, centro y derecha; mantén la tecla en la abeja larga. <kbd>←</kbd> <kbd>→</kbd> inclinan el cuerpo: tienes que estar inclinado cuando llega la bomba. Una bomba al centro se esquiva a cualquier lado; dos bombas, hacia el lado libre.</p>
                <div id="pads" aria-label="Controles táctiles">
                    <button type="button" data-carril="0" style="border-color:var(--l0)">A</button>
                    <button type="button" data-carril="1" style="border-color:var(--l1)">S</button>
                    <button type="button" data-carril="2" style="border-color:var(--l2)">D</button>
                    <button type="button" data-inc="izquierda">← inclinarse</button>
                    <button type="button" data-inc="derecha">inclinarse →</button>
                </div>
                <div class="fila">
                    <label class="check"><input id="inmortal" type="checkbox" checked> Vida infinita (modo prueba)</label>
                    <label class="check" for="calib">Calibración <span id="calibVal" class="dato">0 ms</span> <input id="calib" type="range" min="-150" max="150" step="5" value="0"></label>
                </div>
                <p class="ayuda">Se juega la ruta que está a la vista (Normal o Difícil), con los cambios que le hayas hecho, a la velocidad elegida arriba. En cada sección de la tabla también hay un botón “Jugar”. Si sientes que las abejas llegan antes o después del sonido, ajusta la calibración.</p>
                <p id="resultado" class="dato" role="status"></p>
            </div>
        </section>

        <section class="panel lienzo" aria-label="Ruta del nivel">
            <canvas id="mini" aria-label="Canción completa. Clic para ir a un punto."></canvas>
            <canvas id="linea" tabindex="0" aria-label="Ruta del nivel: tiempo de izquierda a derecha, un renglón por carril. Flechas izquierda y derecha para pasar de un objeto a otro."></canvas>
            <div id="tip" hidden></div>
            <p class="ayuda">Arrastra o usa la rueda para moverte · <kbd>Ctrl</kbd> + rueda para acercar · clic en un objeto para ver su motivo · <kbd>←</kbd> <kbd>→</kbd> objeto anterior / siguiente · <kbd>Espacio</kbd> reproducir · <b>Jugar</b> abre la simulación con teclado.</p>
        </section>

        <div class="abajo">
            <div class="col">
                <section class="panel" aria-label="Comparación de rutas">
                    <h2>Normal y Difícil</h2>
                    <div id="comparacion"></div>
                </section>
                <section class="panel" aria-label="Secciones de la canción">
                    <h2>Secciones</h2>
                    <div class="tabla-scroll"><table id="secciones"></table></div>
                </section>
            </div>
            <div class="col">
                <section class="panel" id="inspector" aria-label="Objeto seleccionado">
                    <h2>Objeto <span id="sucio" class="sucio" hidden>ruta modificada</span></h2>
                    <div id="objeto"><p class="ayuda">Haz clic en un objeto de la ruta para ver cuándo aparece y a qué sonido responde.</p></div>
                    <div class="fila" style="margin-top:.8rem">
                        <button id="editar" type="button" aria-pressed="false" class="herr">Modificar ruta</button>
                        <button id="deshacer" type="button" class="mini" disabled>Deshacer (Ctrl+Z)</button>
                    </div>
                    <div id="edicion" hidden style="margin-top:.7rem;display:grid;gap:.5rem">
                        <div class="fila"><span class="dato">Agregar sobre un sonido libre:</span>
                            <button type="button" class="herr mini" data-h="normal" aria-pressed="true">Abeja</button>
                            <button type="button" class="herr mini" data-h="larga" aria-pressed="false">Larga</button>
                            <button type="button" class="herr mini" data-h="bonus" aria-pressed="false">Bonus</button>
                            <button type="button" class="herr mini" data-h="espinosa" aria-pressed="false">Espina</button>
                            <button type="button" class="herr mini" data-h="bomba" aria-pressed="false">Bomba</button>
                        </div>
                        <p class="ayuda">Los puntos huecos son sonidos reales de la canción que quedaron sin objeto: solo ahí se puede agregar, así nada queda sin respaldo musical. Clic en un punto, en el renglón del carril que quieras.</p>
                    </div>
                </section>
                <section class="panel" id="avisos" aria-label="Revisión de comodidad">
                    <h2>Comodidad en VR</h2>
                    <div id="listaAvisos"><p class="ayuda">Sin ruta cargada.</p></div>
                </section>
                <section class="panel" aria-label="Leyenda">
                    <h2>Leyenda</h2>
                    <div class="leyenda">
                        <span><svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="#f5b82e" stroke="#2a1d00" stroke-width="2"/></svg>Abeja normal</span>
                        <span><svg width="40" height="22" viewBox="0 0 40 22" aria-hidden="true"><rect x="10" y="7" width="27" height="8" rx="4" fill="#f5b82e" opacity=".55"/><circle cx="11" cy="11" r="7" fill="#f5b82e" stroke="#2a1d00" stroke-width="2"/></svg>Abeja larga (se sostiene)</span>
                        <span><svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><path d="M11 1.5l2.8 6 6.5.7-4.9 4.3 1.5 6.4L11 15.5 5.1 18.9l1.5-6.4L1.7 8.2l6.5-.7z" fill="#fff3b0" stroke="#f5b82e" stroke-width="1.5"/></svg>Bonus</span>
                        <span><svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><path d="M11 2l8.5 16h-17z" fill="#c86bff" stroke="#3b1458" stroke-width="1.5"/></svg>Espina (no tocar)</span>
                        <span><svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><circle cx="11" cy="11" r="8" fill="#1a0c10" stroke="#ff5470" stroke-width="2.5"/><path d="M7 7l8 8M15 7l-8 8" stroke="#ff5470" stroke-width="2.5" stroke-linecap="round"/></svg>Bomba (esquivar hacia la flecha)</span>
                        <span><svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><circle cx="11" cy="11" r="4" fill="none" stroke="#93968A" stroke-width="1.5"/></svg>Sonido libre (al modificar)</span>
                    </div>
                    <p class="ayuda" style="margin-top:.6rem">Renglones: Derecha arriba, Centro, Izquierda abajo. La línea une las abejas en el orden en que llegan. La franja roja es la zona despejada alrededor de cada bomba.</p>
                </section>
            </div>
        </div>
    </div>

    {{-- Confirmaciones con el estilo de fabOS (en lugar de la ventana del navegador). Se usan desde confirmar(). --}}
    <dialog id="ed-confirmar" aria-labelledby="ed-conf-titulo" aria-describedby="ed-conf-texto">
        <form method="dialog">
            <h2 id="ed-conf-titulo"></h2>
            <p id="ed-conf-texto"></p>
            <div class="acciones">
                <button type="submit" value="no" class="secundario" id="ed-conf-cancelar">Cancelar</button>
                <button type="submit" value="si" class="primary" id="ed-conf-ok">Aceptar</button>
            </div>
        </form>
    </dialog>

    @verbatim
    <script>
"use strict";
const $ = id => document.getElementById(id);
// Lo que pone la página (fabOS): dónde está la API de niveles, el audio, la canción a abrir y la clave contra falsificaciones.
const RAIZ = $("editor"), BASE = RAIZ.dataset.base, URL_AUDIO = RAIZ.dataset.audio, INICIAL = RAIZ.dataset.inicial, CSRF = RAIZ.dataset.csrf;
const NOMBRE_CARRIL = ["Izquierda", "Centro", "Derecha"], CORTO = ["Izq", "Centro", "Der"];
const NOMBRE_TIPO = { normal: "Abeja normal", larga: "Abeja larga", bonus: "Bonus", espinosa: "Espina", bomba: "Bomba" };
const COLOR_CARRIL = ["#ff7a59", "#5fd3a0", "#6cb6ff"];
const COLOR = { normal: "#f5b82e", larga: "#f5b82e", bonus: "#fff3b0", espinosa: "#c86bff", bomba: "#ff5470" };
const COLOR_SEC = ["#f5b82e", "#6cb6ff", "#5fd3a0", "#ff7a59", "#c86bff", "#7ee0d2", "#ffa3c4", "#b6d36a", "#9aa7ff", "#e0b08a"];
const PATRON = { centro: { carriles: [1], direccion: "cualquiera", flecha: "↔", texto: "Centro: inclínate a la izquierda o a la derecha" },
                 izq_centro: { carriles: [0, 1], direccion: "derecha", flecha: "→", texto: "Izquierda + centro: inclínate a la derecha" },
                 der_centro: { carriles: [1, 2], direccion: "izquierda", flecha: "←", texto: "Derecha + centro: inclínate a la izquierda" } };
const REGLAS_DEF = {
  normal: { mismo: 0.45, cualquier: 0.22, salto: 0.40, ventana: 2, max_ventana: 5, espina_nota: 0.30, espina_mismo: 0.70, entre_espinas: 1.5, entre_bombas: 12, bomba_antes: 0.9, bomba_despues: 0.6 },
  dificil: { mismo: 0.32, cualquier: 0.15, salto: 0.28, ventana: 2, max_ventana: 7, espina_nota: 0.24, espina_mismo: 0.55, entre_espinas: 1.0, entre_bombas: 8, bomba_antes: 0.7, bomba_despues: 0.5 } };
const DIFS = ["normal", "dificil"], NOMBRE_DIF = { normal: "Normal", dificil: "Difícil" };

const S = { servidor: null, cid: null, titulo: "", niveles: {}, generado: {}, vista: "normal", zoom: 90, t0: 0, sel: null,
            editar: false, herramienta: "normal", historial: [], sucio: {}, rutaAbierta: {}, bucle: null, enUso: {} };
const audio = new Audio(); audio.preload = "auto";
let acx = null, clicHasta = 0, zonas = [], hover = null, pendiente = false;

// Confirmaciones con el estilo de fabOS (en lugar de la ventana del navegador): devuelve una promesa, true si la persona acepta.
function confirmar(o) {
  const d = $("ed-confirmar");
  if (!d || typeof d.showModal !== "function") return Promise.resolve(window.confirm((o.titulo || "") + (o.mensaje ? "\n\n" + o.mensaje : "")));
  $("ed-conf-titulo").textContent = o.titulo || "¿Seguro?";
  $("ed-conf-texto").textContent = o.mensaje || ""; $("ed-conf-texto").hidden = !o.mensaje;
  $("ed-conf-ok").textContent = o.ok || "Aceptar";
  d.classList.toggle("es-peligro", !!o.peligro);
  return new Promise(resolver => {
    d.addEventListener("close", function alCerrar() { d.removeEventListener("close", alCerrar); resolver(d.returnValue === "si"); });
    d.returnValue = "no"; d.showModal(); $("ed-conf-cancelar").focus();
  });
}
function estado(msg, err) { $("estado").textContent = msg; $("estado").className = err ? "err" : ""; }
function fmt(t, ms = true) { const m = Math.floor(t / 60), s = t - 60 * m; return `${m}:${ms ? s.toFixed(3).padStart(6, "0") : Math.floor(s).toString().padStart(2, "0")}`; }
function slug(s) { return s.toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/[^a-z0-9_-]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 40); }
function activos() { return S.vista === "comparar" ? DIFS.filter(d => S.niveles[d]) : (S.niveles[S.vista] ? [S.vista] : []); }
function nivelBase() { return S.niveles[activos()[0]] || S.niveles.normal || S.niveles.dificil || null; }
function duracion() { const n = nivelBase(); return n ? n.duracion : 60; }
function reglasDe(nv) { return Object.assign({}, REGLAS_DEF[nv.dificultad] || REGLAS_DEF.normal, nv.reglas || {}); }

// ---------------------------------------------------------------- niveles
function preparar(nv) {
  // niveles de versiones anteriores: sin motivo, sin patrón de bomba, sin secciones
  nv.notas = (nv.notas || []).map(x => Object.assign({ dur: 0, motivo: "" }, x));
  nv.esquives = (nv.esquives || []).map(b => {
    const patron = PATRON[b.patron] ? b.patron : b.direccion === "derecha" ? "izq_centro" : b.direccion === "izquierda" ? "der_centro" : "centro";
    return Object.assign({ motivo: "" }, b, { patron, carriles: PATRON[patron].carriles.slice(), direccion: PATRON[patron].direccion });
  });
  nv.secciones = nv.secciones && nv.secciones.length ? nv.secciones : [{ t0: 0, t1: nv.duracion, etiqueta: "–", energia: 1, repite: -1 }];
  nv.frases = nv.frases || []; nv.silencios = nv.silencios || [];
  nv.candidatos = nv.candidatos || { t: [], carril: [], instrumento: [] };
  ordenar(nv);
  return nv;
}
function ordenar(nv) { nv.notas.sort((a, b) => a.t - b.t || a.carril - b.carril); nv.esquives.sort((a, b) => a.t - b.t); }
function abejas(nv) { return nv.notas.filter(x => x.tipo !== "espinosa"); }

function validar(nv) {
  const r = reglasDe(nv), tol = 0.002, P = [], ab = abejas(nv), esp = nv.notas.filter(x => x.tipo === "espinosa"), bo = nv.esquives;
  const p = (t, txt) => P.push({ t, txt });
  for (let i = 1; i < ab.length; i++) {
    const a = ab[i - 1], b = ab[i], d = b.t - a.t;
    if (d < r.cualquier - tol) p(b.t, `Dos abejas a ${Math.round(d * 1000)} ms (mínimo ${Math.round(r.cualquier * 1000)})`);
    if (Math.abs(b.carril - a.carril) === 2 && d < r.salto - tol) p(b.t, `Salto de extremo a extremo en ${Math.round(d * 1000)} ms`);
  }
  const fin = [-1e9, -1e9, -1e9];
  for (const x of ab) {
    if (x.t - fin[x.carril] < r.mismo - tol) p(x.t, `Mismo carril a ${Math.round((x.t - fin[x.carril]) * 1000)} ms de la anterior (mínimo ${Math.round(r.mismo * 1000)})`);
    fin[x.carril] = x.t + (x.tipo === "larga" ? x.dur : 0);
    if (x.tipo === "larga" && !(x.dur > 0)) p(x.t, "Abeja larga sin duración");
  }
  for (let i = 0, j = 0; i < ab.length; i++) {
    while (j < ab.length && ab[j].t < ab[i].t + r.ventana) j++;
    if (j - i > r.max_ventana) { p(ab[i].t, `${j - i} abejas en ${r.ventana} s (máximo ${r.max_ventana})`); i = j - 1; }
  }
  const largas = ab.filter(x => x.tipo === "larga");
  for (let i = 1; i < largas.length; i++) if (largas[i].t < largas[i - 1].t + largas[i - 1].dur - tol) p(largas[i].t, "Dos abejas largas a la vez");
  for (const e of esp) for (const x of ab) {
    const d = Math.abs(x.t - e.t);
    if (d < r.espina_nota - tol) p(e.t, `Espina a ${Math.round(d * 1000)} ms de una abeja`);
    else if (x.carril === e.carril && d < r.espina_mismo - tol) p(e.t, `Espina en el mismo carril que una abeja a ${Math.round(d * 1000)} ms`);
    else if (x.carril === e.carril && x.tipo === "larga" && x.t <= e.t && e.t <= x.t + x.dur) p(e.t, "Espina sobre una abeja larga");
  }
  for (let i = 1; i < esp.length; i++) if (esp[i].t - esp[i - 1].t < r.entre_espinas - tol) p(esp[i].t, "Dos espinas muy seguidas");
  for (const b of bo) for (const x of nv.notas) {
    const finX = x.t + (x.tipo === "larga" ? x.dur : 0);
    if (x.t < b.t + r.bomba_despues - tol && finX > b.t - r.bomba_antes + tol) p(b.t, `Hay un objeto (${NOMBRE_TIPO[x.tipo].toLowerCase()}, ${fmt(x.t)}) en la zona de la bomba`);
  }
  for (let i = 1; i < bo.length; i++) if (bo[i].t - bo[i - 1].t < r.entre_bombas - tol) p(bo[i].t, `Dos bombas a ${(bo[i].t - bo[i - 1].t).toFixed(1)} s (mínimo ${r.entre_bombas})`);
  return P.sort((a, b) => a.t - b.t);
}

function resumen(nv) {
  const ab = abejas(nv), c = { normal: 0, larga: 0, bonus: 0, espinosa: 0 };
  for (const x of nv.notas) c[x.tipo]++;
  const car = [0, 0, 0]; let cambios = 0;
  ab.forEach((x, i) => { car[x.carril]++; if (i && x.carril !== ab[i - 1].carril) cambios++; });
  const act = ab.length > 1 ? ab[ab.length - 1].t - ab[0].t : nv.duracion;
  const pat = { centro: 0, izq_centro: 0, der_centro: 0 }; for (const b of nv.esquives) pat[b.patron]++;
  return { abejas: ab.length, nps: ab.length / Math.max(1, act), c, car, cambios: ab.length > 1 ? cambios / (ab.length - 1) : 0, pat, bombas: nv.esquives.length, avisos: validar(nv).length };
}

// ---------------------------------------------------------------- dibujo
const GUT = 74, REGLA = 22, BANDA = 22, FRASE = 9, CAB = 20, ALTO_C = 42, SEP = 14;
function yPista(k) { return REGLA + BANDA + FRASE + 6 + k * (CAB + 3 * ALTO_C + SEP); }
function yCarril(k, c) { return yPista(k) + CAB + (2 - c) * ALTO_C + ALTO_C / 2; }
function xT(t) { return GUT + (t - S.t0) * S.zoom; }
function tX(x) { return S.t0 + (x - GUT) / S.zoom; }
function pedir() { if (!pendiente) { pendiente = true; requestAnimationFrame(() => { pendiente = false; dibujar(); }); } }
function ajustar(cv, alto) {
  const dpr = window.devicePixelRatio || 1, w = cv.clientWidth;
  if (cv.width !== Math.round(w * dpr) || cv.height !== Math.round(alto * dpr)) { cv.width = Math.round(w * dpr); cv.height = Math.round(alto * dpr); cv.style.height = alto + "px"; }
  const g = cv.getContext("2d"); g.setTransform(dpr, 0, 0, dpr, 0, 0); return [g, w, alto];
}
function limitar() {
  const cv = $("linea"), visible = (cv.clientWidth - GUT) / S.zoom;
  S.t0 = Math.max(-0.5, Math.min(S.t0, Math.max(-0.5, duracion() - visible + 1)));
}
function estrella(g, x, y, r) { g.beginPath(); for (let i = 0; i < 10; i++) { const a = -Math.PI / 2 + i * Math.PI / 5, rr = i % 2 ? r * 0.45 : r; g.lineTo(x + rr * Math.cos(a), y + rr * Math.sin(a)); } g.closePath(); }
function dibObjeto(g, x, y, tipo, r, tenue) {
  g.globalAlpha = tenue ? 0.45 : 1;
  if (tipo === "espinosa") { g.beginPath(); g.moveTo(x, y - r * 1.15); g.lineTo(x + r * 1.1, y + r * 0.9); g.lineTo(x - r * 1.1, y + r * 0.9); g.closePath(); g.fillStyle = COLOR.espinosa; g.fill(); g.lineWidth = 1.5; g.strokeStyle = "#3b1458"; g.stroke(); }
  else if (tipo === "bonus") { estrella(g, x, y, r * 1.35); g.fillStyle = COLOR.bonus; g.fill(); g.lineWidth = 1.5; g.strokeStyle = COLOR.normal; g.stroke(); }
  else if (tipo === "bomba") { g.beginPath(); g.arc(x, y, r * 1.15, 0, 7); g.fillStyle = "#1a0c10"; g.fill(); g.lineWidth = 2.5; g.strokeStyle = COLOR.bomba; g.stroke();
    g.beginPath(); const d = r * 0.5; g.moveTo(x - d, y - d); g.lineTo(x + d, y + d); g.moveTo(x + d, y - d); g.lineTo(x - d, y + d); g.lineCap = "round"; g.stroke(); g.lineCap = "butt"; }
  else { g.beginPath(); g.arc(x, y, r, 0, 7); g.fillStyle = COLOR.normal; g.fill(); g.lineWidth = 2; g.strokeStyle = "#2a1d00"; g.stroke(); }
  g.globalAlpha = 1;
}

function dibujar() {
  const pistas = activos(), alto = yPista(Math.max(1, pistas.length)) - SEP + 8;
  const [g, W, H] = ajustar($("linea"), alto);
  limitar();
  g.clearRect(0, 0, W, H); zonas = [];
  const base = nivelBase();
  if (!base) { g.fillStyle = "#93a6a0"; g.font = "15px sans-serif"; g.fillText("Elige una canción o abre los archivos de un nivel.", GUT, 60); dibujarMini(); return; }
  const tA = tX(GUT), tB = tX(W), cuerpo = getComputedStyle(document.body).fontFamily;
  g.save(); g.beginPath(); g.rect(GUT, 0, W - GUT, H); g.clip();
  // secciones y frases
  base.secciones.forEach((s, i) => {
    if (s.t1 < tA || s.t0 > tB) return;
    const x0 = Math.max(GUT, xT(s.t0)), x1 = Math.min(W, xT(s.t1)), col = colorSeccion(s);
    g.fillStyle = col; g.globalAlpha = 0.85; g.fillRect(x0 + 1, REGLA, x1 - x0 - 2, BANDA - 4); g.globalAlpha = 1;
    g.fillStyle = "#0b1013"; g.font = `700 13px ${cuerpo}`; g.textBaseline = "middle";
    if (x1 - x0 > 26) g.fillText(`${s.etiqueta}${s.repite >= 0 ? " ↺" : ""}`, x0 + 7, REGLA + (BANDA - 4) / 2 + 1);
    pistas.forEach((_, k) => { g.fillStyle = col; g.globalAlpha = 0.045; g.fillRect(x0, yPista(k) + CAB, x1 - x0, 3 * ALTO_C); g.globalAlpha = 1; });
  });
  g.strokeStyle = "#93a6a0"; g.lineWidth = 2;
  for (const f of base.frases) { if (f.t1 < tA || f.t0 > tB) continue; g.beginPath(); g.moveTo(xT(f.t0), REGLA + BANDA + 3); g.lineTo(Math.max(xT(f.t0) + 3, xT(f.t1)), REGLA + BANDA + 3); g.stroke(); }
  // regla de tiempo
  const pasos = [0.5, 1, 2, 5, 10, 15, 30, 60], paso = pasos.find(p => p * S.zoom >= 70) || 60;
  g.font = `12px ui-monospace, Menlo, Consolas, monospace`; g.textBaseline = "alphabetic";
  for (let t = Math.max(0, Math.floor(tA / paso) * paso); t <= tB; t += paso) {
    const x = xT(t); g.fillStyle = "#93a6a0"; g.fillText(paso < 1 ? fmt(t).slice(0, -2) : fmt(t, false), x + 3, 14);
    g.strokeStyle = "#2b3c45"; g.lineWidth = 1; g.beginPath(); g.moveTo(x + .5, 0); g.lineTo(x + .5, REGLA - 2); g.stroke();
  }
  pistas.forEach((dif, k) => {
    const nv = S.niveles[dif], r = reglasDe(nv), y0 = yPista(k) + CAB;
    // renglones
    for (let c = 0; c < 3; c++) { g.fillStyle = COLOR_CARRIL[c]; g.globalAlpha = 0.07; g.fillRect(GUT, y0 + (2 - c) * ALTO_C + 1, W, ALTO_C - 2); g.globalAlpha = 1; }
    // silencios
    for (const s of nv.silencios) { if (s.tipo !== "silencio" || s.t1 < tA || s.t0 > tB) continue; g.fillStyle = "rgba(5,9,11,.7)"; g.fillRect(xT(s.t0), y0, (s.t1 - s.t0) * S.zoom, 3 * ALTO_C); }
    // beats
    if (S.zoom >= 45 && nv.beats) { g.strokeStyle = "rgba(147,166,160,.16)"; g.lineWidth = 1; g.beginPath(); for (const b of nv.beats) { if (b < tA || b > tB) continue; const x = Math.round(xT(b)) + .5; g.moveTo(x, y0); g.lineTo(x, y0 + 3 * ALTO_C); } g.stroke(); }
    // zonas de bomba
    for (const b of nv.esquives) { if (b.t + 2 < tA || b.t - 2 > tB) continue; g.fillStyle = "rgba(255,84,112,.10)"; g.fillRect(xT(b.t - r.bomba_antes), y0, (r.bomba_antes + r.bomba_despues) * S.zoom, 3 * ALTO_C); }
    // la ruta: línea que une las abejas en orden
    const ab = abejas(nv);
    g.strokeStyle = "rgba(245,184,46,.5)"; g.lineWidth = 1.5; g.beginPath();
    let prev = null;
    for (const x of ab) {
      if (x.t < tA - 3) { prev = x; continue; }
      if (x.t > tB + 3) break;
      if (prev && x.t - prev.t < 2.2) { g.moveTo(xT(prev.t + (prev.tipo === "larga" ? prev.dur : 0)), yCarril(k, prev.carril)); g.lineTo(xT(x.t), yCarril(k, x.carril)); }
      prev = x;
    }
    g.stroke();
    // sonidos libres (al modificar)
    if (S.editar && S.vista !== "comparar") {
      const ct = nv.candidatos.t; g.strokeStyle = "#93a6a0"; g.lineWidth = 1.3;
      for (let i = 0; i < ct.length; i++) { if (ct[i] < tA || ct[i] > tB) continue; const x = xT(ct[i]), y = yCarril(k, nv.candidatos.carril[i]); g.beginPath(); g.arc(x, y, 4, 0, 7); g.stroke(); zonas.push({ x, y, r: 9, dif, clase: "libre", i }); }
    }
    // objetos
    const rad = Math.max(6, Math.min(11, S.zoom / 9 + 5));
    const enOtra = S.vista === "comparar" && dif === "dificil" && S.niveles.normal ? S.niveles.normal.notas.map(x => x.t) : null;
    nv.notas.forEach((x, i) => {
      const fin = x.t + (x.tipo === "larga" ? x.dur : 0);
      if (fin < tA - 1 || x.t > tB + 1) return;
      const px = xT(x.t), py = yCarril(k, x.carril);
      if (x.tipo === "larga") { g.fillStyle = "rgba(245,184,46,.5)"; const w = Math.max(2, x.dur * S.zoom); g.beginPath(); g.roundRect(px, py - 5, w, 10, 5); g.fill(); }
      dibObjeto(g, px, py, x.tipo, rad, false);
      if (enOtra && x.tipo !== "espinosa" && !enOtra.some(t => Math.abs(t - x.t) < 0.02)) { g.beginPath(); g.arc(px, py - rad - 5, 2.5, 0, 7); g.fillStyle = COLOR_CARRIL[2]; g.fill(); }
      zonas.push({ x: px, y: py, r: rad + 4, dif, clase: "nota", i });
    });
    nv.esquives.forEach((b, i) => {
      if (b.t < tA - 2 || b.t > tB + 2) return;
      const px = xT(b.t), ys = b.carriles.map(c => yCarril(k, c));
      g.strokeStyle = COLOR.bomba; g.lineWidth = 2; g.setLineDash([4, 3]); g.beginPath(); g.moveTo(px, y0 + 2); g.lineTo(px, y0 + 3 * ALTO_C - 2); g.stroke(); g.setLineDash([]);
      for (const y of ys) dibObjeto(g, px, y, "bomba", rad, false);
      const libres = [0, 1, 2].filter(c => !b.carriles.includes(c));
      g.fillStyle = COLOR.bomba; g.font = `700 16px ${cuerpo}`; g.textAlign = "center"; g.textBaseline = "middle";
      if (b.patron === "centro") g.fillText("↔", px, y0 - 9); else g.fillText(PATRON[b.patron].flecha, px, yCarril(k, libres[0]));
      g.textAlign = "left";
      zonas.push({ x: px, y: (Math.min(...ys) + Math.max(...ys)) / 2, r: rad + 4, alto: (Math.max(...ys) - Math.min(...ys)) / 2 + rad + 4, dif, clase: "bomba", i });
    });
    // selección
    if (S.sel && S.sel.dif === dif) {
      const o = objetoSel();
      if (o) { const px = xT(o.t), ys = S.sel.clase === "bomba" ? o.carriles.map(c => yCarril(k, c)) : [yCarril(k, o.carril)];
        g.strokeStyle = "#ffffff"; g.lineWidth = 2; for (const y of ys) { g.beginPath(); g.arc(px, y, rad + 6, 0, 7); g.stroke(); } }
    }
  });
  // cursor de reproducción
  if (audio.src) { const x = xT(audio.currentTime); if (x >= GUT && x <= W) { g.strokeStyle = COLOR.normal; g.lineWidth = 2; g.beginPath(); g.moveTo(x, REGLA - 4); g.lineTo(x, H); g.stroke(); } }
  if (S.bucle) { g.fillStyle = "rgba(245,184,46,.9)"; g.fillRect(xT(S.bucle.a), REGLA - 3, Math.max(2, (S.bucle.b - S.bucle.a) * S.zoom), 3); }
  g.restore();
  // margen izquierdo: nombres de carril
  g.fillStyle = "#0b1013"; g.fillRect(0, 0, GUT, H);
  pistas.forEach((dif, k) => {
    g.fillStyle = "#e8eee6"; g.font = `700 13px ${cuerpo}`; g.textBaseline = "alphabetic";
    g.fillText(NOMBRE_DIF[dif] + (S.sucio[dif] ? " *" : ""), 8, yPista(k) + 14);
    for (let c = 0; c < 3; c++) { g.fillStyle = COLOR_CARRIL[c]; g.font = `700 12px ${cuerpo}`; g.textBaseline = "middle"; g.fillText(CORTO[c], 8, yCarril(k, c)); }
  });
  dibujarMini();
}

function dibujarMini() {
  const [g, W, H] = ajustar($("mini"), 58), base = nivelBase();
  g.clearRect(0, 0, W, H);
  if (!base) return;
  const D = duracion(), X = t => t / D * W, pistas = activos(), top = 12, alto = (H - top - 2) / Math.max(1, pistas.length);
  base.secciones.forEach(s => { g.fillStyle = colorSeccion(s); g.globalAlpha = 0.85; g.fillRect(X(s.t0) + .5, 1, Math.max(1, X(s.t1) - X(s.t0) - 1), 8); g.globalAlpha = 1; });
  pistas.forEach((dif, k) => {
    const nv = S.niveles[dif], y0 = top + k * alto, h = (alto - 2) / 3;
    for (const x of nv.notas) { g.fillStyle = COLOR[x.tipo]; g.globalAlpha = x.tipo === "espinosa" ? 1 : 0.8; g.fillRect(X(x.t), y0 + (2 - x.carril) * h, Math.max(1.5, x.tipo === "larga" ? X(x.dur) : 1.5), Math.max(2, h - 1)); }
    g.globalAlpha = 1; g.fillStyle = COLOR.bomba;
    for (const b of nv.esquives) g.fillRect(X(b.t) - 1, y0, 2.5, alto - 2);
  });
  const vis = ($("linea").clientWidth - GUT) / S.zoom;
  g.strokeStyle = "#ffffff"; g.lineWidth = 1.5; g.strokeRect(X(Math.max(0, S.t0)) + .5, .5, Math.max(4, X(vis)), H - 1);
  if (audio.src) { g.fillStyle = COLOR.normal; g.fillRect(X(audio.currentTime), 0, 2, H); }
}

// ---------------------------------------------------------------- selección e inspector
function objetoSel() { if (!S.sel) return null; const nv = S.niveles[S.sel.dif]; if (!nv) return null; return S.sel.clase === "bomba" ? nv.esquives[S.sel.i] : nv.notas[S.sel.i]; }
function seccionDe(nv, t) { const i = nv.secciones.findIndex(s => t >= s.t0 && t < s.t1); return i < 0 ? nv.secciones.length - 1 : i; }
function colorSeccion(s) { const k = s.etiqueta.charCodeAt(0) - 65; return k >= 0 && k < 26 ? COLOR_SEC[k % COLOR_SEC.length] : "#93a6a0"; }
function esc(s) { return String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c])); }
function pintarInspector() {
  const o = objetoSel(), caja = $("objeto");
  if (!o) { caja.innerHTML = `<p class="ayuda">Haz clic en un objeto de la ruta para ver cuándo aparece y a qué sonido responde.</p>`; return; }
  const nv = S.niveles[S.sel.dif], bomba = S.sel.clase === "bomba", sec = nv.secciones[Number.isInteger(o.seccion) && nv.secciones[o.seccion] ? o.seccion : seccionDe(nv, o.t)];
  const puedo = S.editar && S.vista !== "comparar";
  let h = `<div><b style="font-size:17px">${bomba ? "Bomba" : NOMBRE_TIPO[o.tipo]}</b> <span class="dato">· ${NOMBRE_DIF[S.sel.dif]}</span></div>
    <div class="dato">Aparece en ${fmt(o.t)} · ${bomba ? "carriles " + o.carriles.map(c => NOMBRE_CARRIL[c]).join(" + ") : "carril " + NOMBRE_CARRIL[o.carril]}${!bomba && o.tipo === "larga" ? ` · se sostiene ${o.dur.toFixed(2)} s` : ""} · sección ${esc(sec.etiqueta)}</div>
    ${bomba ? `<div class="dato">${esc(PATRON[o.patron].texto)}</div>` : ""}
    <p class="motivo">${o.motivo ? esc(o.motivo) : "<span class='ayuda'>Este nivel no guarda el motivo de cada objeto (es de una versión anterior del generador).</span>"}</p>
    <div class="fila" style="margin-top:8px"><button type="button" class="mini" data-a="oir">▶ Oír desde aquí</button></div>`;
  if (puedo) {
    h += `<div class="fila" style="margin-top:8px">`;
    if (bomba) h += Object.keys(PATRON).map(p => `<button type="button" class="mini herr" data-a="patron" data-v="${p}" aria-pressed="${o.patron === p}">${PATRON[p].carriles.map(c => CORTO[c]).join("+")} ${PATRON[p].flecha}</button>`).join("");
    else {
      h += [0, 1, 2].map(c => `<button type="button" class="mini herr" data-a="carril" data-v="${c}" aria-pressed="${o.carril === c}">${CORTO[c]}</button>`).join("");
      h += `</div><div class="fila" style="margin-top:6px">` + ["normal", "larga", "bonus", "espinosa"].map(t => `<button type="button" class="mini herr" data-a="tipo" data-v="${t}" aria-pressed="${o.tipo === t}">${{ normal: "Normal", larga: "Larga", bonus: "Bonus", espinosa: "Espina" }[t]}</button>`).join("");
      if (o.tipo === "larga") h += `<button type="button" class="mini" data-a="dur" data-v="-0.1">− 0.1 s</button><button type="button" class="mini" data-a="dur" data-v="0.1">+ 0.1 s</button>`;
    }
    h += `<button type="button" class="mini" data-a="borrar" style="border-color:var(--bad);color:var(--bad)">Quitar</button></div>`;
  }
  caja.innerHTML = h;
}
function seleccionar(sel, centrar) {
  S.sel = sel; pintarInspector();
  const o = objetoSel();
  if (o && centrar) { const vis = ($("linea").clientWidth - GUT) / S.zoom; if (o.t < S.t0 + 0.5 || o.t > S.t0 + vis - 0.5) S.t0 = o.t - vis / 2; }
  pedir();
}
function vecino(delta) {
  const dif = S.sel ? S.sel.dif : activos()[0], nv = S.niveles[dif]; if (!nv) return;
  const lista = nv.notas.map((x, i) => ({ t: x.t, clase: "nota", i })).concat(nv.esquives.map((b, i) => ({ t: b.t, clase: "bomba", i }))).sort((a, b) => a.t - b.t);
  if (!lista.length) return;
  let k = S.sel ? lista.findIndex(x => x.clase === S.sel.clase && x.i === S.sel.i) : -1;
  if (k < 0) { const t = S.t0 + ($("linea").clientWidth - GUT) / S.zoom / 2; k = lista.findIndex(x => x.t >= t); if (k < 0) k = lista.length - 1; }
  else k = Math.max(0, Math.min(lista.length - 1, k + delta));
  seleccionar({ dif, clase: lista[k].clase, i: lista[k].i }, true);
}

// ---------------------------------------------------------------- edición
function cambio(dif, fn) {
  const nv = S.niveles[dif];
  S.historial.push({ dif, datos: JSON.stringify({ notas: nv.notas, esquives: nv.esquives, candidatos: nv.candidatos }), sel: S.sel });
  if (S.historial.length > 100) S.historial.shift();
  fn(nv); ordenar(nv); S.sucio[dif] = true; nv.rutaEditada = true;
  trasCambio();
}
function trasCambio() {
  $("deshacer").disabled = !S.historial.length; $("sucio").hidden = !DIFS.some(d => S.sucio[d]);
  pintarTodo();
}
function deshacer() {
  const h = S.historial.pop(); if (!h) return;
  Object.assign(S.niveles[h.dif], JSON.parse(h.datos)); S.sel = h.sel; S.sucio[h.dif] = S.historial.some(x => x.dif === h.dif);
  trasCambio();
}
function reSeleccionar(dif, clase, ref) { const nv = S.niveles[dif]; S.sel = { dif, clase, i: (clase === "bomba" ? nv.esquives : nv.notas).indexOf(ref) }; }
function devolverLibre(nv, o, carril) { nv.candidatos.t.push(o.t); nv.candidatos.carril.push(carril); nv.candidatos.instrumento.push(o.instrumento || ""); }
$("objeto").addEventListener("click", e => {
  const b = e.target.closest("button[data-a]"); if (!b || !S.sel) return;
  const a = b.dataset.a, v = b.dataset.v, dif = S.sel.dif, clase = S.sel.clase, o = objetoSel();
  if (a === "oir") { reproducirDesde(Math.max(0, o.t - 1.5)); return; }
  cambio(dif, nv => {
    if (a === "borrar") {
      if (clase === "bomba") { nv.esquives.splice(S.sel.i, 1); devolverLibre(nv, o, 1); } else { nv.notas.splice(S.sel.i, 1); devolverLibre(nv, o, o.carril); }
      S.sel = null; return;
    }
    if (a === "patron") Object.assign(o, { patron: v, carriles: PATRON[v].carriles.slice(), direccion: PATRON[v].direccion });
    if (a === "carril") o.carril = +v;
    if (a === "tipo") { o.tipo = v; o.dur = v === "larga" ? Math.max(0.5, o.dur || 0.8) : 0; }
    if (a === "dur") o.dur = Math.max(0.3, Math.min(4, Math.round((o.dur + +v) * 1000) / 1000));
    if (!/modificad[oa] a mano/.test(o.motivo)) o.motivo = (o.motivo ? o.motivo + " · " : "") + "modificado a mano";
    ordenar(nv); reSeleccionar(dif, clase, o);
  });
});
function agregar(dif, i, carril) {
  cambio(dif, nv => {
    const t = nv.candidatos.t[i], inst = nv.candidatos.instrumento[i] || "";
    for (const k of ["t", "carril", "instrumento"]) nv.candidatos[k].splice(i, 1);
    const motivo = `Agregado a mano sobre un sonido libre${inst ? " (" + inst + ")" : ""}`;
    let ref;
    if (S.herramienta === "bomba") { ref = { t, slot: 0, patron: "centro", carriles: [1], direccion: "cualquiera", motivo, instrumento: inst }; nv.esquives.push(ref); }
    else { ref = { t, slot: 0, carril, tipo: S.herramienta, dur: S.herramienta === "larga" ? 0.8 : 0, capa: "", instrumento: inst, motivo, frase: -1, seccion: seccionDe(nv, t), fuerza: 0 }; nv.notas.push(ref); }
    ordenar(nv); reSeleccionar(dif, S.herramienta === "bomba" ? "bomba" : "nota", ref);
  });
}
$("editar").onclick = () => {
  S.editar = !S.editar; $("editar").setAttribute("aria-pressed", S.editar); $("edicion").hidden = !S.editar;
  if (S.editar && S.vista === "comparar") setVista("normal"); else pintarTodo();
};
document.querySelectorAll("#edicion [data-h]").forEach(b => b.onclick = () => { S.herramienta = b.dataset.h; document.querySelectorAll("#edicion [data-h]").forEach(x => x.setAttribute("aria-pressed", x === b)); });
$("deshacer").onclick = deshacer;

// ---------------------------------------------------------------- tablas
function pintarComparacion() {
  const ds = DIFS.filter(d => S.niveles[d]);
  if (!ds.length) { $("comparacion").innerHTML = `<p class="ayuda">Sin ruta cargada.</p>`; return; }
  const R = Object.fromEntries(ds.map(d => [d, resumen(S.niveles[d])]));
  const fila = (nombre, f) => `<tr><td>${nombre}</td>${ds.map(d => `<td class="n">${f(R[d], S.niveles[d])}</td>`).join("")}</tr>`;
  const reparto = r => r.car.map((n, c) => `<span style="color:${COLOR_CARRIL[c]}">${r.abejas ? Math.round(100 * n / r.abejas) : 0}%</span>`).join(" ");
  $("comparacion").innerHTML = `<table><thead><tr><th></th>${ds.map(d => `<th class="n">${NOMBRE_DIF[d]}${S.sucio[d] ? " *" : ""}</th>`).join("")}</tr></thead><tbody>
    ${fila("Abejas (sin espinas)", r => r.abejas)}
    ${fila("Abejas por segundo", r => r.nps.toFixed(2))}
    ${fila("Largas", r => r.c.larga)}${fila("Bonus", r => r.c.bonus)}${fila("Espinas", r => r.c.espinosa)}
    ${fila("Bombas: centro ↔ / izq+centro → / der+centro ←", r => `${r.pat.centro} / ${r.pat.izq_centro} / ${r.pat.der_centro}`)}
    ${fila("Cambios de carril entre abejas seguidas", r => Math.round(100 * r.cambios) + "%")}
    ${fila("Reparto Izq · Centro · Der", reparto)}
    ${fila("Avisos de comodidad", r => r.avisos ? `<span style="color:var(--bad)">${r.avisos}</span>` : `<span style="color:var(--l1)">0</span>`)}
    ${fila("Origen", (r, nv) => esc(nv.origen || (nv.modo === "gh" ? "audio, estilo Guitar Hero" : nv.modo === "ritmo" ? "audio, por ritmo" : nv.generador || "–")))}
  </tbody></table>${ds.length === 2 ? `<p class="ayuda" style="margin-top:8px">En “Comparar”, el punto azul sobre una abeja de Difícil marca las que no están en Normal.</p>` : ""}`;
}
function pintarSecciones() {
  const base = nivelBase(), tabla = $("secciones");
  if (!base) { tabla.innerHTML = ""; return; }
  const ds = DIFS.filter(d => S.niveles[d]);
  const cuenta = (d, s) => { const nv = S.niveles[d]; return nv.notas.filter(x => x.t >= s.t0 && x.t < s.t1).length + nv.esquives.filter(b => b.t >= s.t0 && b.t < s.t1).length; };
  const tAct = audio.src ? audio.currentTime : -1;
  tabla.innerHTML = `<thead><tr><th>Sección</th><th class="n">Inicio</th><th class="n">Dura</th><th>Energía</th>${ds.map(d => `<th class="n">${NOMBRE_DIF[d]}</th>`).join("")}<th></th></tr></thead><tbody>` +
    base.secciones.map((s, i) => `<tr data-i="${i}" class="${tAct >= s.t0 && tAct < s.t1 ? "actual" : ""}">
      <td><span class="chip" style="background:${colorSeccion(s)}">${esc(s.etiqueta)}</span>${s.repite >= 0 ? ` <span class="dato" title="Repite la música de la sección ${s.repite + 1}">↺ ${s.repite + 1}</span>` : ""}</td>
      <td class="n">${fmt(s.t0, false)}</td><td class="n">${(s.t1 - s.t0).toFixed(0)} s</td>
      <td><span class="barra" style="width:${Math.round(60 * Math.min(1, s.energia))}px"></span></td>
      ${ds.map(d => `<td class="n">${cuenta(d, s)}</td>`).join("")}
      <td style="white-space:nowrap"><button type="button" class="mini" data-a="ver">Ver</button> <button type="button" class="mini" data-a="oir" ${audio.src ? "" : "disabled"}>${S.bucle && S.bucle.i === i ? "■ Parar" : "▶ Oír"}</button> <button type="button" class="mini" data-a="jugar" ${audio.src ? "" : "disabled"}>Jugar</button></td></tr>`).join("") + "</tbody>";
}
$("secciones").addEventListener("click", e => {
  const b = e.target.closest("button[data-a]"); if (!b) return;
  const i = +b.closest("tr").dataset.i, s = nivelBase().secciones[i];
  if (b.dataset.a === "jugar") { b.blur(); jugar(s.t0, s.t1); pintarSecciones(); pedir(); return; }
  if (b.dataset.a === "ver" || !(S.bucle && S.bucle.i === i)) {
    const ancho = $("linea").clientWidth - GUT; S.zoom = Math.max(12, Math.min(320, ancho / (s.t1 - s.t0 + 1))); $("zoom").value = S.zoom; S.t0 = s.t0 - 0.5;
  }
  if (b.dataset.a === "oir") { if (enJuego()) pararJuego(); if (S.bucle && S.bucle.i === i) { S.bucle = null; audio.pause(); } else { S.bucle = { a: s.t0, b: s.t1, i }; reproducirDesde(s.t0); } }
  pintarSecciones(); pedir();
});
function pintarAvisos() {
  const ds = activos();
  if (!ds.length) { $("listaAvisos").innerHTML = `<p class="ayuda">Sin ruta cargada.</p>`; return; }
  let h = "";
  for (const d of ds) {
    const P = validar(S.niveles[d]);
    h += P.length ? `<p class="ayuda" style="margin-bottom:6px">${NOMBRE_DIF[d]}: ${P.length} aviso${P.length > 1 ? "s" : ""}. Clic para ir.</p><ul>${P.slice(0, 60).map(p => `<li><button type="button" data-d="${d}" data-t="${p.t}"><span class="dato">${fmt(p.t)}</span> ${esc(p.txt)}</button></li>`).join("")}</ul>`
      : `<p class="ok">${NOMBRE_DIF[d]}: cumple todas las reglas (tiempo entre abejas, saltos, densidad, espinas y zonas de bomba).</p>`;
  }
  $("listaAvisos").innerHTML = h;
}
$("listaAvisos").addEventListener("click", e => { const b = e.target.closest("button[data-t]"); if (!b) return; const vis = ($("linea").clientWidth - GUT) / S.zoom; S.t0 = +b.dataset.t - vis / 2; pedir(); });
function pintarTodo() { pintarComparacion(); pintarSecciones(); pintarAvisos(); pintarInspector(); actualizarBotones(); pedir(); }
function actualizarBotones() {
  const hay = !!nivelBase(), una = S.vista !== "comparar" && !!S.niveles[S.vista];
  $("guardar").disabled = !una; $("descargar").disabled = !una; $("play").disabled = !audio.src; $("btnJugar").disabled = !(audio.src && hay);
  $("jugarInicio").disabled = $("jugarVista").disabled = !(audio.src && hay); $("pararJuego").disabled = !enJuego();
  const abierta = una ? S.rutaAbierta[S.vista] : null;
  $("usar").disabled = !(S.servidor && S.cid && abierta && !S.sucio[S.vista]);
  $("borrar").disabled = !(S.servidor && S.cid && abierta);
  $("restaurar").disabled = !(S.servidor && S.cid && una);
  for (const [id, v] of [["vNormal", "normal"], ["vDificil", "dificil"], ["vComparar", "comparar"]]) { $(id).setAttribute("aria-pressed", S.vista === v); $(id).disabled = !hay || (v !== "comparar" && !S.niveles[v]) || (v === "comparar" && !(S.niveles.normal && S.niveles.dificil)); }
}
function setVista(v) { S.vista = v; if (v === "comparar" && S.editar) { S.editar = false; $("editar").setAttribute("aria-pressed", false); $("edicion").hidden = true; } if (S.sel && v !== "comparar" && S.sel.dif !== v) S.sel = null; pintarGuardadas(); pintarTodo(); }
$("vNormal").onclick = () => setVista("normal"); $("vDificil").onclick = () => setVista("dificil"); $("vComparar").onclick = () => setVista("comparar");

// ---------------------------------------------------------------- ratón y teclado
const linea = $("linea");
function buscar(ev) {
  const r = linea.getBoundingClientRect(), x = ev.clientX - r.left, y = ev.clientY - r.top;
  let mejor = null, md = 1e9;
  for (const z of zonas) {            // primero los objetos
    if (z.clase === "libre") continue;
    const dx = Math.abs(x - z.x), dy = Math.abs(y - z.y);
    if (dx <= z.r && dy <= (z.alto || z.r) && dx + dy * 0.3 < md) { mejor = z; md = dx + dy * 0.3; }
  }
  if (!mejor) for (const z of zonas) {   // luego los sonidos libres: vale cualquier renglón de su pista
    if (z.clase !== "libre") continue;
    const dx = Math.abs(x - z.x), k = activos().indexOf(z.dif);
    if (dx <= z.r && dx < md && y >= yPista(k) + CAB && y <= yPista(k) + CAB + 3 * ALTO_C) { mejor = z; md = dx; }
  }
  return { z: mejor, x, y };
}
let arrastre = null;
linea.addEventListener("pointerdown", ev => { linea.setPointerCapture(ev.pointerId); arrastre = { x: ev.clientX, t0: S.t0, movido: false }; linea.classList.add("arrastrando"); });
linea.addEventListener("pointermove", ev => {
  if (arrastre) { const dx = ev.clientX - arrastre.x; if (Math.abs(dx) > 3) arrastre.movido = true; if (arrastre.movido) { S.t0 = arrastre.t0 - dx / S.zoom; $("tip").hidden = true; pedir(); } return; }
  const { z, x, y } = buscar(ev), tip = $("tip");
  if (!z) { tip.hidden = true; linea.style.cursor = ""; return; }
  linea.style.cursor = "pointer";
  const nv = S.niveles[z.dif];
  if (z.clase === "libre") tip.innerHTML = `<b>Sonido libre</b> <span class="t">${fmt(nv.candidatos.t[z.i])}</span><br>${esc(nv.candidatos.instrumento[z.i] || "mezcla")} · clic para agregar aquí`;
  else { const o = z.clase === "bomba" ? nv.esquives[z.i] : nv.notas[z.i];
    tip.innerHTML = `<b>${z.clase === "bomba" ? "Bomba " + PATRON[o.patron].flecha : NOMBRE_TIPO[o.tipo]}</b> <span class="t">${fmt(o.t)} · ${z.clase === "bomba" ? o.carriles.map(c => CORTO[c]).join("+") : NOMBRE_CARRIL[o.carril]}</span>${o.motivo ? "<br>" + esc(o.motivo) : ""}`; }
  tip.hidden = false;
  const caja = linea.parentElement.getBoundingClientRect(), r = linea.getBoundingClientRect();
  tip.style.left = Math.min(x + 14, r.width - 370 > 0 ? r.width - 370 : 0) + (r.left - caja.left) + "px"; tip.style.top = (y + 18 + (r.top - caja.top)) + "px";
});
linea.addEventListener("pointerleave", () => { $("tip").hidden = true; });
linea.addEventListener("pointerup", ev => {
  linea.classList.remove("arrastrando");
  const a = arrastre; arrastre = null;
  if (!a || a.movido) return;
  const { z, y } = buscar(ev);
  if (!z) { const r = linea.getBoundingClientRect(); if (ev.clientY - r.top < REGLA + BANDA && audio.src) reproducirDesde(Math.max(0, tX(ev.clientX - r.left)), true); else seleccionar(null); return; }
  if (z.clase === "libre") { const k = activos().indexOf(z.dif), c = 2 - Math.max(0, Math.min(2, Math.floor((y - yPista(k) - CAB) / ALTO_C))); agregar(z.dif, z.i, c); return; }
  seleccionar({ dif: z.dif, clase: z.clase, i: z.i });
});
linea.addEventListener("wheel", ev => {
  ev.preventDefault();
  if (ev.ctrlKey || ev.metaKey) { const r = linea.getBoundingClientRect(), x = ev.clientX - r.left, t = tX(x); S.zoom = Math.max(12, Math.min(320, S.zoom * Math.exp(-ev.deltaY * 0.0015))); S.t0 = t - (x - GUT) / S.zoom; $("zoom").value = S.zoom; }
  else S.t0 += (ev.deltaY + ev.deltaX) / S.zoom;
  pedir();
}, { passive: false });
linea.addEventListener("keydown", ev => {
  if (ev.key === "ArrowRight") { vecino(1); ev.preventDefault(); } else if (ev.key === "ArrowLeft") { vecino(-1); ev.preventDefault(); }
  else if (ev.key === " ") { alternar(); ev.preventDefault(); }
});
addEventListener("keydown", ev => { if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === "z" && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) { deshacer(); ev.preventDefault(); } });
$("zoom").oninput = () => { const centro = S.t0 + (linea.clientWidth - GUT) / S.zoom / 2; S.zoom = +$("zoom").value; S.t0 = centro - (linea.clientWidth - GUT) / S.zoom / 2; pedir(); };
const mini = $("mini"); let miniAbajo = false;
function irMini(ev) { const r = mini.getBoundingClientRect(), vis = (linea.clientWidth - GUT) / S.zoom; S.t0 = (ev.clientX - r.left) / r.width * duracion() - vis / 2; pedir(); }
mini.addEventListener("pointerdown", ev => { miniAbajo = true; mini.setPointerCapture(ev.pointerId); irMini(ev); });
mini.addEventListener("pointermove", ev => { if (miniAbajo) irMini(ev); });
mini.addEventListener("pointerup", () => { miniAbajo = false; });
addEventListener("resize", pedir);

// ---------------------------------------------------------------- audio
function reproducirDesde(t, mantenerBucle) { if (!audio.src) return; if (!mantenerBucle && S.bucle && (t < S.bucle.a || t >= S.bucle.b)) S.bucle = null; audio.currentTime = t; clicHasta = t; audio.playbackRate = +$("vel").value; audio.play(); }
function alternar() { if (!audio.src) return; if (audio.paused) { if (audio.ended) audio.currentTime = 0; clicHasta = audio.currentTime; audio.playbackRate = +$("vel").value; audio.play(); } else audio.pause(); }
$("play").onclick = alternar;
$("vel").onchange = () => { audio.playbackRate = +$("vel").value; anclarReloj(); };
$("calib").oninput = () => { $("calibVal").textContent = `${$("calib").value} ms`; };
let cicloVivo = false;
audio.onplay = () => { $("play").textContent = "❚❚ Pausa"; acx = acx || new (window.AudioContext || window.webkitAudioContext)(); if (acx.state === "suspended") acx.resume(); anclarReloj(); if (J) J.pausado = false; if (!cicloVivo) { cicloVivo = true; ciclo(); } };
audio.onpause = () => { $("play").textContent = "▶ Reproducir"; if (J) J.pausado = true; pintarSecciones(); pedir(); dibujarJuego(); };
audio.onerror = () => { if (audio.src) estado("El navegador no pudo leer el audio de esta canción.", true); };
function tic(cuando, f, vol, largo) { const o = acx.createOscillator(), g = acx.createGain(); o.frequency.value = f; g.gain.setValueAtTime(vol, cuando); g.gain.exponentialRampToValueAtTime(0.001, cuando + largo); o.connect(g).connect(acx.destination); o.start(cuando); o.stop(cuando + largo + 0.02); }
let seccionSonando = -1;
function ciclo() {
  if (audio.paused) { cicloVivo = false; return; }
  const t = audio.currentTime, vel = audio.playbackRate || 1;
  pasoJuego();
  if (audio.paused) { cicloVivo = false; return; }       // la partida terminó en este cuadro
  if (S.bucle && t >= S.bucle.b) { audio.currentTime = S.bucle.a; clicHasta = S.bucle.a; }
  if ($("clics").checked && acx) {
    const hasta = t + 0.12 * vel;
    for (const d of activos().slice(0, 1)) {
      const nv = S.niveles[d];
      for (const x of nv.notas) { if (x.t < clicHasta) continue; if (x.t >= hasta) break; if (x.tipo !== "espinosa") tic(acx.currentTime + Math.max(0, (x.t - t) / vel), [1200, 1800, 2600][x.carril], 0.22, 0.03); }
      for (const b of nv.esquives) if (b.t >= clicHasta && b.t < hasta) tic(acx.currentTime + Math.max(0, (b.t - t) / vel), 300, 0.4, 0.12);
    }
    clicHasta = Math.max(clicHasta, hasta);
  }
  const vis = (linea.clientWidth - GUT) / S.zoom;
  if (!arrastre && (t > S.t0 + vis * 0.8 || t < S.t0)) S.t0 = t - vis * 0.2;
  const base = nivelBase(), sec = base ? seccionDe(base, t) : -1;
  if (sec !== seccionSonando) { seccionSonando = sec; pintarSecciones(); }
  dibujar(); dibujarJuego();
  requestAnimationFrame(ciclo);
}

// ---------------------------------------------------------------- jugar (simulación con teclado)
// La misma partida que en el visor, vista desde atrás del jugador: las abejas llegan por su carril y
// se golpean con A S D; las bombas llegan a la altura de la cabeza por SU carril y se esquivan
// inclinándose con ← →. Se juega la ruta que está a la vista, con los cambios que tenga.
const VENTANA = { excelente: 0.06, normal: 0.13 }, TECLAS = { a: 0, s: 1, d: 2, "1": 0, "2": 1, "3": 2 };
const POSE_MS = 450, POSE_VUELTA = 200, VER_BOMBA = 1.6;
const cvJ = $("cvJuego"), gj = cvJ.getContext("2d");
let J = null;                                         // la partida en curso (o la última)
const pulsado = [false, false, false];
const inclinar = { dir: null, t: -1e9, sostenida: false, suelta: -1e9 };
const reloj = { perf: 0, t: 0 };
function anclarReloj() { reloj.perf = performance.now(); reloj.t = audio.currentTime; }
function tJuego() {
  // segundo de la canción, suavizado entre cuadros (el reloj del audio avanza a saltos)
  const calib = +$("calib").value / 1000;
  if (audio.paused) return audio.currentTime - calib;
  const est = reloj.t + (performance.now() - reloj.perf) / 1000 * (audio.playbackRate || 1);
  if (Math.abs(est - audio.currentTime) > 0.06) { anclarReloj(); return audio.currentTime - calib; }
  return est - calib;
}
function enJuego() { return !!J && !J.terminado; }
function inclinadoHacia() { return inclinar.dir && (inclinar.sostenida || performance.now() - inclinar.t < POSE_MS) ? inclinar.dir : null; }
function poseJ() {
  if (!inclinar.dir) return { lado: 0, a: 0 };
  const ya = performance.now(), lado = inclinar.dir === "izquierda" ? -1 : 1;
  if (inclinar.sostenida) return { lado, a: Math.min(1, (ya - inclinar.t) / 80) };
  const fin = Math.max(inclinar.suelta, inclinar.t + POSE_MS);
  return { lado, a: ya < fin ? Math.min(1, (ya - inclinar.t) / 80) : Math.max(0, 1 - (ya - fin) / POSE_VUELTA) };
}
function nuevaPartida(dif, desde, hasta) {
  const nv = S.niveles[dif];
  return { dif, nv, desde, hasta,
    notas: nv.notas.map(n => Object.assign({}, n, { hecho: n.t < desde + 0.3, sost: false, fin: false })),
    bombas: nv.esquives.map(b => Object.assign({}, b, { hecho: b.t < desde + 0.3, ok: false })),
    vida: 100, puntos: 0, combo: 0, maxCombo: 0, pops: [], flash: [0, 0, 0], terminado: false, pausado: false,
    cuenta: { excelente: 0, normal: 0, fallo: 0, esquivadas: 0, golpes: 0, espinas: 0 } };
}
function jugar(desde = 0, hasta = null) {
  const dif = activos()[0];
  if (!dif) return;
  if (!audio.src) { estado("Para jugar hace falta el audio de la canción: ábrelo con “Abrir archivos…”.", true); return; }
  const ini = Math.max(0, desde - 1.5);
  S.bucle = null;
  J = nuevaPartida(dif, ini, hasta);
  $("panelJuego").hidden = false; $("ovJuego").hidden = true; $("resultado").textContent = "";
  $("tituloJuego").textContent = `Jugar · ${NOMBRE_DIF[dif]}${S.sucio[dif] ? " (ruta modificada)" : S.rutaAbierta[dif] ? ` (ruta “${S.rutaAbierta[dif]}”)` : ""}`;
  audio.currentTime = ini; clicHasta = ini; audio.playbackRate = +$("vel").value;
  audio.play(); anclarReloj();
  $("panelJuego").scrollIntoView({ block: "nearest", behavior: "smooth" });
  actualizarBotones();
}
function pararJuego() {
  if (J && !J.terminado) { J = null; audio.pause(); }
  $("ovTitulo").textContent = "Listo para jugar"; $("ovTexto").textContent = "Elige desde dónde empezar."; $("ovJuego").hidden = false;
  actualizarBotones(); dibujarJuego();
}
function finJuego(titulo) {
  if (!J || J.terminado) return;
  J.terminado = true; const c = J.cuenta, t = Math.max(0, tJuego()); audio.pause();
  const total = J.bombas.filter(b => b.t >= J.desde + 0.3 && (J.hasta == null || b.t < J.hasta)).length;
  $("ovTitulo").textContent = titulo;
  $("ovTexto").innerHTML = `Puntos <b>${Math.round(J.puntos)}</b> · combo máx. ${J.maxCombo}<br>Excelente ${c.excelente} · Normal ${c.normal} · Fallo ${c.fallo}<br>Bombas esquivadas ${c.esquivadas} de ${total} · espinas tocadas ${c.espinas}<br>Vida ${Math.max(0, Math.round(J.vida))} · llegaste a ${fmt(t, false)}`;
  $("ovJuego").hidden = false;
  $("resultado").textContent = `Última partida (${NOMBRE_DIF[J.dif]}): ${Math.round(J.puntos)} puntos, ${c.excelente} excelentes, ${c.normal} normales, ${c.fallo} fallos, ${c.esquivadas} de ${total} bombas esquivadas.`;
  actualizarBotones(); dibujarJuego();
}
function popJ(texto, color, carril) { J.pops.push({ texto, color, carril, t: performance.now() }); }
function zumbido(f) { if (!acx) return; const o = acx.createOscillator(), g = acx.createGain(); o.type = "square"; o.frequency.value = f; g.gain.setValueAtTime(0.05, acx.currentTime); g.gain.exponentialRampToValueAtTime(0.001, acx.currentTime + 0.08); o.connect(g).connect(acx.destination); o.start(); o.stop(acx.currentTime + 0.09); }
function multCombo() { return 1 + Math.min(3, Math.floor(J.combo / 10)); }
function puntosNivel() { return J.nv.multiplicadorPuntos || 1; }
function falloJ(carril, dano, texto = "Fallo") {
  J.cuenta.fallo++; J.combo = 0; popJ(texto, "#ff5470", carril);
  if ($("inmortal").checked) return;                 // modo prueba: los fallos no quitan vida
  J.vida -= dano; if (J.vida <= 0) finJuego("Sin vida");
}
function golpeJ(c) {
  if (!enJuego() || J.pausado) return;
  pulsado[c] = true; J.flash[c] = performance.now();
  const t = tJuego(); let mejor = null, mErr = 1e9;
  for (const n of J.notas) {
    if (n.t > t + 0.3) break;
    if (n.hecho || n.carril !== c) continue;
    const e = t - n.t; if (Math.abs(e) < Math.abs(mErr) && Math.abs(e) <= VENTANA.normal) { mejor = n; mErr = e; }
  }
  if (!mejor) return;
  mejor.hecho = true;
  if (mejor.tipo === "espinosa") { J.cuenta.espinas++; falloJ(c, 5, "¡Espinas!"); return; }
  const ex = Math.abs(mErr) <= VENTANA.excelente, extra = mejor.tipo === "bonus" ? 3 : 1;
  J.cuenta[ex ? "excelente" : "normal"]++; J.combo++; J.maxCombo = Math.max(J.maxCombo, J.combo);
  J.puntos += (ex ? 100 : 50) * extra * multCombo() * puntosNivel();
  popJ(mejor.tipo === "bonus" ? "Bonus ×3" : ex ? "Excelente" : "Normal", ex || extra > 1 ? "#f5b82e" : "#e8eee6", c); zumbido(ex ? 660 : 520);
  if (mejor.tipo === "bonus") J.vida = Math.min(100, J.vida + 5);
  if (mejor.tipo === "larga") mejor.sost = true;
}
function soltarJ(c) {
  pulsado[c] = false;
  if (!J) return;
  for (const n of J.notas) if (n.sost && n.carril === c && !n.fin) { n.sost = false; n.fin = true; }
}
function inclinarse(dir) { inclinar.dir = dir; inclinar.t = performance.now(); inclinar.sostenida = true; animarPose(); }
function enderezarse(dir) { if (inclinar.dir === dir && inclinar.sostenida) { inclinar.sostenida = false; inclinar.suelta = performance.now(); animarPose(); } }
function animarPose() {
  if (!audio.paused) return;                         // con la música sonando ya dibuja el ciclo
  const paso = () => { dibujarJuego(); if (audio.paused && (inclinar.sostenida || poseJ().a > 0)) requestAnimationFrame(paso); };
  requestAnimationFrame(paso);
}
function pasoJuego() {
  if (!enJuego() || J.pausado) return;
  const t = tJuego(), m = puntosNivel();
  for (const n of J.notas) {
    if (n.t > t) break;
    if (!n.hecho && t - n.t > VENTANA.normal) { n.hecho = true; if (n.tipo !== "espinosa") falloJ(n.carril, 3); if (!enJuego()) return; }
    if (n.sost) {
      if (t >= n.t + n.dur) { n.sost = false; n.fin = true; J.puntos += 80 * m; popJ("Sostenida", "#f5b82e", n.carril); }
      else J.puntos += 2 * m;
    }
  }
  for (const b of J.bombas) {
    if (b.t > t) break;
    if (b.hecho) continue;
    b.hecho = true;                                  // en el instante en que llega: ¿dónde está la cabeza?
    const dir = inclinadoHacia();
    b.ok = b.direccion === "cualquiera" ? !!dir : dir === b.direccion;
    if (b.ok) { J.cuenta.esquivadas++; J.puntos += 150 * m; popJ("¡Esquivado!", "#5fd3a0", 1); }
    else { J.cuenta.golpes++; falloJ(1, 8, "¡Golpe!"); zumbido(140); if (!enJuego()) return; }
  }
  if (J.hasta != null && t >= J.hasta) finJuego("Sección completa");
}

function proy(carril, z, W, H) {
  const esc = 1 / (1 + 3 * z), hz = H * 0.12, hitY = H * 0.84;
  return { x: W / 2 + (carril - 1) * W * 0.27 * esc, y: hz + (hitY - hz) * esc, s: esc };
}
function hexagono(x, y, r) { gj.beginPath(); for (let i = 0; i < 6; i++) { const a = Math.PI / 6 + i * Math.PI / 3; gj.lineTo(x + r * Math.cos(a), y + r * Math.sin(a)); } gj.closePath(); }
function cabezaJ(W, H, sx) { return { x: sx, y: H * 0.66, r: W * 0.06 }; }
function silueta(W, H, sx, cab, lean) {
  const sh = cab.y + cab.r * 1.5, sw = W * 0.13, hitY = H * 0.84;
  gj.save();
  gj.lineCap = "round"; gj.lineJoin = "round"; gj.lineWidth = W * 0.045; gj.strokeStyle = "rgba(232,238,230,.22)";
  for (const s of [-1, 1]) {                           // brazos hacia el panal
    const hx = W / 2 + s * W * 0.27 + lean * W * 0.08, hy = hitY - W * 0.02;
    gj.beginPath(); gj.moveTo(sx + s * sw * 0.8, sh + sw * 0.3); gj.lineTo(sx + s * W * 0.22, sh + W * 0.13); gj.lineTo(hx, hy); gj.stroke();
    gj.fillStyle = "rgba(232,238,230,.35)"; gj.beginPath(); gj.arc(hx, hy, W * 0.03, 0, 7); gj.fill();
  }
  gj.fillStyle = "rgba(232,238,230,.13)"; gj.strokeStyle = "rgba(232,238,230,.5)"; gj.lineWidth = 2;
  gj.beginPath(); gj.moveTo(W / 2 - W * 0.11, H); gj.lineTo(sx - sw, sh + sw * 0.4);   // la cadera se queda, los hombros siguen a la cabeza
  gj.quadraticCurveTo(sx - sw, sh, sx - sw * 0.6, sh); gj.lineTo(sx + sw * 0.6, sh);
  gj.quadraticCurveTo(sx + sw, sh, sx + sw, sh + sw * 0.4); gj.lineTo(W / 2 + W * 0.11, H); gj.closePath(); gj.fill(); gj.stroke();
  gj.beginPath(); gj.arc(cab.x, cab.y, cab.r, 0, 7); gj.fill(); gj.stroke();           // cabeza con el visor
  gj.strokeStyle = "rgba(16,22,26,.8)"; gj.lineWidth = cab.r * 0.28;
  gj.beginPath(); gj.ellipse(cab.x, cab.y + cab.r * 0.05, cab.r * 1.02, cab.r * 0.22, 0, 0, Math.PI); gj.stroke();
  gj.fillStyle = "rgba(16,22,26,.85)"; gj.fillRect(cab.x - cab.r * 0.35, cab.y - cab.r * 0.15, cab.r * 0.7, cab.r * 0.4);
  gj.restore();
}
function abejaJ(x, y, r, tipo, carril) {
  gj.save(); gj.translate(x, y);
  if (tipo === "espinosa") {
    gj.fillStyle = COLOR.espinosa; gj.beginPath();
    for (let i = 0; i < 16; i++) { const a = i * Math.PI / 8, rr = i % 2 ? r * 0.7 : r * 1.25; gj.lineTo(rr * Math.cos(a), rr * Math.sin(a)); }
    gj.closePath(); gj.fill(); gj.fillStyle = "#2a0f38"; gj.beginPath(); gj.arc(0, 0, r * 0.35, 0, 7); gj.fill(); gj.restore(); return;
  }
  if (tipo === "bonus") { gj.shadowColor = COLOR.normal; gj.shadowBlur = 18; }
  gj.fillStyle = "rgba(220,240,255,.75)";
  gj.beginPath(); gj.ellipse(-r * 0.35, -r * 0.75, r * 0.4, r * 0.6, -0.4, 0, 7); gj.fill();
  gj.beginPath(); gj.ellipse(r * 0.35, -r * 0.75, r * 0.4, r * 0.6, 0.4, 0, 7); gj.fill();
  gj.fillStyle = tipo === "bonus" ? "#ffd75e" : COLOR.normal;
  gj.beginPath(); gj.ellipse(0, 0, r, r * 0.72, 0, 0, 7); gj.fill(); gj.shadowBlur = 0;
  gj.save(); gj.clip(); gj.fillStyle = "#1b1407"; for (const dx of [-0.35, 0.15]) gj.fillRect(dx * r, -r, r * 0.22, 2 * r); gj.restore();
  gj.lineWidth = Math.max(1.5, r * 0.12); gj.strokeStyle = COLOR_CARRIL[carril]; gj.beginPath(); gj.ellipse(0, 0, r, r * 0.72, 0, 0, 7); gj.stroke();
  if (tipo === "bonus") { gj.fillStyle = "#10161a"; gj.font = `700 ${Math.round(r * 0.7)}px ui-monospace, Menlo, Consolas, monospace`; gj.textAlign = "center"; gj.textBaseline = "middle"; gj.fillText("×3", r * 0.62, 0); }
  gj.restore();
}
function bombaJ(x, y, r) {
  gj.save();
  gj.fillStyle = "#1a0c10"; gj.beginPath(); gj.arc(x, y, r, 0, 7); gj.fill();
  gj.lineWidth = Math.max(2, r * 0.16); gj.strokeStyle = COLOR.bomba; gj.stroke();
  gj.fillStyle = "rgba(255,255,255,.18)"; gj.beginPath(); gj.arc(x - r * 0.35, y - r * 0.35, r * 0.22, 0, 7); gj.fill();
  gj.strokeStyle = "#c9a26b"; gj.lineWidth = Math.max(1.5, r * 0.12); gj.lineCap = "round";      // mecha y chispa
  gj.beginPath(); gj.moveTo(x + r * 0.5, y - r * 0.85); gj.quadraticCurveTo(x + r * 0.95, y - r * 1.35, x + r * 0.55, y - r * 1.6); gj.stroke();
  gj.fillStyle = COLOR.normal; gj.beginPath(); gj.arc(x + r * 0.55, y - r * 1.6, r * (0.16 + 0.08 * Math.sin(performance.now() / 60)), 0, 7); gj.fill();
  gj.restore();
}
function guiaJ(lado, W, cab, urgente) {
  // a dónde debe ir la cabeza (contorno punteado) y una flecha desde donde está
  const pulso = 0.55 + 0.45 * Math.sin(performance.now() / 90), col = urgente ? "#ff5470" : COLOR.normal, gx = W / 2 + lado * W * 0.17;
  gj.save(); gj.globalAlpha = pulso; gj.setLineDash([5, 5]); gj.strokeStyle = col; gj.lineWidth = 2;
  gj.beginPath(); gj.arc(gx, cab.y, cab.r, 0, 7); gj.stroke(); gj.setLineDash([]);
  const L = Math.abs(gx - cab.x);
  if (L > cab.r * 1.2) {
    gj.translate(cab.x, cab.y); if (gx < cab.x) gj.rotate(Math.PI); gj.fillStyle = col;
    gj.fillRect(cab.r * 0.4, -W * 0.012, L - cab.r * 0.9, W * 0.024);
    gj.beginPath(); gj.moveTo(L - cab.r * 0.2, 0); gj.lineTo(L - cab.r * 0.75, -W * 0.03); gj.lineTo(L - cab.r * 0.75, W * 0.03); gj.closePath(); gj.fill();
  }
  gj.restore();
}
function dibujarJuego() {
  if ($("panelJuego").hidden) return;
  const caja = cvJ.getBoundingClientRect(), dpr = Math.min(2, window.devicePixelRatio || 1), W = caja.width, H = caja.height;
  if (!W) return;
  if (cvJ.width !== Math.round(W * dpr) || cvJ.height !== Math.round(H * dpr)) { cvJ.width = Math.round(W * dpr); cvJ.height = Math.round(H * dpr); }
  gj.setTransform(dpr, 0, 0, dpr, 0, 0);
  const cuerpo = getComputedStyle(document.body).fontFamily, titular = cuerpo;
  gj.clearRect(0, 0, W, H);
  const grd = gj.createLinearGradient(0, 0, 0, H); grd.addColorStop(0, "#0b1013"); grd.addColorStop(1, "#13202a"); gj.fillStyle = grd; gj.fillRect(0, 0, W, H);
  const nv = J ? J.nv : S.niveles[activos()[0]];
  if (!nv) return;
  const t = tJuego(), lead = 2.2 / (nv.velocidad || 1), ahoraMs = performance.now();
  for (let c = 0; c < 3; c++) {                                   // carriles
    const a = proy(c - 0.5, 1, W, H), b = proy(c + 0.5, 1, W, H), d = proy(c + 0.5, -0.05, W, H), e = proy(c - 0.5, -0.05, W, H);
    gj.fillStyle = c % 2 === 0 ? "rgba(255,255,255,.035)" : "rgba(255,255,255,.015)";
    gj.beginPath(); gj.moveTo(a.x, a.y); gj.lineTo(b.x, b.y); gj.lineTo(d.x, d.y); gj.lineTo(e.x, e.y); gj.fill();
  }
  gj.lineWidth = 1;                                               // líneas de beat
  for (let k = 0; k < (nv.beats || []).length; k++) {
    const z = (nv.beats[k] - t) / lead; if (z > 1) break; if (z < 0) continue;
    const a = proy(-0.5, z, W, H), b = proy(2.5, z, W, H);
    gj.strokeStyle = "rgba(147,166,160,.14)"; gj.beginPath(); gj.moveTo(a.x, a.y); gj.lineTo(b.x, b.y); gj.stroke();
  }
  const pose = poseJ(), sx = W / 2 + pose.lado * pose.a * W * 0.17, cab = cabezaJ(W, H, sx);
  silueta(W, H, sx, cab, pose.lado * pose.a);
  for (let c = 0; c < 3; c++) {                                   // zona de golpe (panal)
    const p = proy(c, 0, W, H), viva = pulsado[c] || (J && ahoraMs - J.flash[c] < 120);
    hexagono(p.x, p.y, W * 0.1); gj.fillStyle = viva ? COLOR_CARRIL[c] + "66" : "rgba(255,255,255,.04)"; gj.fill();
    gj.lineWidth = 3; gj.strokeStyle = COLOR_CARRIL[c]; gj.stroke();
    gj.fillStyle = COLOR_CARRIL[c]; gj.font = `700 ${Math.round(W * 0.034)}px ${cuerpo}`; gj.textAlign = "center"; gj.textBaseline = "middle"; gj.fillText("ASD"[c], p.x, p.y);
  }
  if (!J) return;
  const vis = [];                                                  // abejas largas (cinta de miel) y abejas
  for (const n of J.notas) {
    if (n.t - t > lead) break;
    if (n.tipo === "larga" && n.t + n.dur > t && !n.fin) {
      const z1 = Math.max(0, (n.t - t) / lead), z2 = Math.min(1, (n.t + n.dur - t) / lead);
      if (z2 > z1) { const a = proy(n.carril, z1, W, H), b = proy(n.carril, z2, W, H);
        gj.strokeStyle = n.sost ? "rgba(245,184,46,.9)" : "rgba(245,184,46,.45)"; gj.lineCap = "round"; gj.lineWidth = W * 0.05 * a.s; gj.beginPath(); gj.moveTo(a.x, a.y); gj.lineTo(b.x, b.y); gj.stroke(); }
    }
    if (!n.hecho && n.t - t >= -VENTANA.normal) vis.push(n);
  }
  for (let i = vis.length - 1; i >= 0; i--) { const n = vis[i], p = proy(n.carril, Math.max(-0.05, (n.t - t) / lead), W, H); abejaJ(p.x, p.y, W * 0.055 * p.s, n.tipo, n.carril); }
  // bombas: una por carril del patrón, a la altura de la cabeza. Izquierda, centro y derecha llegan
  // justo a donde queda la cabeza inclinada a la izquierda, quieta e inclinada a la derecha.
  let aviso = null;
  const altura = cabezaJ(W, H, W / 2).y + W * 0.02;
  for (const b of J.bombas) {
    const dt = b.t - t;
    if (dt > VER_BOMBA) break;
    if (dt < -0.3 || (b.hecho && !b.ok)) continue;                 // la que golpea, explota y desaparece
    const s = 1 / (1 + 3 * Math.max(0, dt / VER_BOMBA));
    const y = dt < 0 ? altura - dt * H * 0.6 : H * 0.12 + (altura - H * 0.12) * s;
    gj.globalAlpha = b.ok ? 0.4 : 1;
    for (const c of b.carriles) bombaJ(W / 2 + (c - 1) * W * 0.17 * s, y, W * 0.078 * s);
    gj.globalAlpha = 1;
    if (!aviso && !b.hecho && dt >= 0) aviso = { b, dt };
  }
  if (aviso) {
    const b = aviso.b, urgente = aviso.dt <= 0.6;
    const txt = { cualquiera: "⚠ BOMBA AL CENTRO: ← o →", derecha: "⚠ BOMBAS IZQUIERDA + CENTRO: A LA DERECHA →", izquierda: "⚠ BOMBAS DERECHA + CENTRO: ← A LA IZQUIERDA" }[b.direccion];
    gj.fillStyle = urgente ? "#ff5470" : COLOR.normal; gj.textAlign = "center"; gj.textBaseline = "alphabetic";
    gj.font = `800 ${Math.round(W * 0.034)}px ${titular}`; gj.fillText(txt, W / 2, H * 0.16);
    for (const lado of b.direccion === "cualquiera" ? [-1, 1] : [b.direccion === "izquierda" ? -1 : 1]) guiaJ(lado, W, cab, urgente);
  }
  // marcador
  gj.textBaseline = "alphabetic"; gj.textAlign = "left"; gj.fillStyle = "#e8eee6"; gj.font = `700 ${Math.round(W * 0.04)}px ui-monospace, Menlo, Consolas, monospace`;
  gj.fillText(String(Math.round(J.puntos)).padStart(6, "0"), 14, H * 0.05 + 4);
  gj.textAlign = "right"; gj.fillText(`x${multCombo()} · ${J.combo}`, W - 14, H * 0.05 + 4);
  const bw = W * 0.4, bx = W / 2 - bw / 2, by = H - 18;
  gj.fillStyle = "rgba(255,255,255,.08)"; gj.fillRect(bx, by, bw, 8);
  gj.fillStyle = J.vida > 35 ? "#5fd3a0" : "#ff5470"; gj.fillRect(bx, by, bw * Math.max(0, J.vida) / 100, 8);
  gj.textAlign = "center"; gj.fillStyle = "#93a6a0"; gj.font = `700 ${Math.round(W * 0.026)}px ${cuerpo}`;
  gj.fillText(`VIDA ${Math.max(0, Math.round(J.vida))} · ${fmt(Math.max(0, t), false)}`, W / 2, by - 4);
  J.pops = J.pops.filter(p => ahoraMs - p.t < 600);                // textos emergentes
  for (const p of J.pops) {
    const k = (ahoraMs - p.t) / 600, q = proy(p.carril, 0, W, H);
    gj.globalAlpha = 1 - k; gj.fillStyle = p.color; gj.font = `800 ${Math.round(W * 0.045)}px ${titular}`;
    gj.fillText(p.texto, q.x, q.y - W * 0.13 - k * 30); gj.globalAlpha = 1;
  }
  if (J.pausado && !J.terminado) { gj.fillStyle = "rgba(11,16,19,.6)"; gj.fillRect(0, 0, W, H); gj.fillStyle = COLOR.normal; gj.font = `800 ${Math.round(W * 0.08)}px ${titular}`; gj.fillText("PAUSA", W / 2, H / 2); }
}

// teclado: mientras hay partida, A S D y las flechas son del juego (no de la ruta)
addEventListener("keydown", ev => {
  if (!enJuego() || ev.ctrlKey || ev.metaKey || ev.altKey) return;
  const el = document.activeElement;
  if (el && (el.tagName === "SELECT" || el.tagName === "TEXTAREA" || (el.tagName === "INPUT" && el.type === "text"))) return;
  const k = ev.key.toLowerCase();
  if (k in TECLAS) { if (!ev.repeat) golpeJ(TECLAS[k]); }
  else if (k === "arrowleft") { if (!ev.repeat) inclinarse("izquierda"); }
  else if (k === "arrowright") { if (!ev.repeat) inclinarse("derecha"); }
  else if (k === "escape" || k === " ") { if (!ev.repeat) alternar(); }
  else return;
  ev.preventDefault(); ev.stopPropagation();
}, true);
addEventListener("keyup", ev => {
  const k = ev.key.toLowerCase();
  if (k in TECLAS) soltarJ(TECLAS[k]); else if (k === "arrowleft") enderezarse("izquierda"); else if (k === "arrowright") enderezarse("derecha");
});
document.querySelectorAll("#pads button").forEach(b => {
  b.addEventListener("pointerdown", ev => { ev.preventDefault(); if (b.dataset.carril) golpeJ(+b.dataset.carril); else inclinarse(b.dataset.inc); });
  for (const tipo of ["pointerup", "pointerleave", "pointercancel"]) b.addEventListener(tipo, () => { if (b.dataset.carril) soltarJ(+b.dataset.carril); else enderezarse(b.dataset.inc); });
});
cvJ.addEventListener("pointerdown", ev => { const r = cvJ.getBoundingClientRect(); golpeJ(Math.min(2, Math.floor((ev.clientX - r.left) / r.width * 3))); });
cvJ.addEventListener("pointerup", () => [0, 1, 2].forEach(soltarJ));
$("btnJugar").onclick = () => { $("btnJugar").blur(); jugar(0); };
$("jugarInicio").onclick = () => { $("jugarInicio").blur(); jugar(0); };
$("jugarVista").onclick = () => { $("jugarVista").blur(); jugar(Math.max(0, S.t0 + 1.5)); };
$("pararJuego").onclick = pararJuego;
audio.addEventListener("seeked", () => {
  anclarReloj();
  if (enJuego()) { const t = audio.currentTime; for (const n of J.notas) { n.hecho = n.t < t + 0.3; n.sost = false; n.fin = false; } for (const b of J.bombas) { b.hecho = b.t < t + 0.3; b.ok = false; } }
});
audio.addEventListener("ended", () => finJuego("¡Canción completa!"));
addEventListener("resize", dibujarJuego);

// ---------------------------------------------------------------- canciones, rutas guardadas, archivos
function reiniciar() { J = null; $("panelJuego").hidden = true; S.niveles = {}; S.generado = {}; S.sel = null; S.historial = []; S.sucio = {}; S.rutaAbierta = {}; S.bucle = null; S.t0 = -0.5; audio.pause(); }
function ponerNivel(nv, generado) {
  if (!nv || !DIFS.includes(nv.dificultad)) throw new Error("no es un nivel de Panal Rítmico");
  S.niveles[nv.dificultad] = preparar(nv); S.sucio[nv.dificultad] = false;
  if (generado) S.generado[nv.dificultad] = JSON.stringify(nv);
}
async function json(url, op) {
  op = Object.assign({ cache: "no-store" }, op);
  op.headers = Object.assign({ "Accept": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": CSRF }, op.headers || {});
  const r = await fetch(BASE + url, op);
  if (!r.ok) {
    if (r.status === 419) throw new Error("La sesión caducó: recarga la página (se pierden los cambios sin guardar).");
    let d = ""; try { d = (await r.json()).detail; } catch (e) {}
    throw new Error(d || `error ${r.status}`);
  }
  return r.json();
}
async function cargarLista(elegir) {
  const lista = (await json("canciones")).filter(c => c.estado === "listo"), sel = $("cancion");
  sel.innerHTML = lista.length ? lista.map(c => `<option value="${c.id}">${esc(c.titulo)}${c.duracion ? " · " + fmt(c.duracion, false) : ""}</option>`).join("") : "<option value=''>Sin canciones listas</option>";
  sel.disabled = !lista.length;
  const id = elegir || new URLSearchParams(location.search).get("cancion") || (lista[0] && lista[0].id);
  if (id && lista.some(c => c.id === id)) { sel.value = id; await abrirCancion(id, lista.find(c => c.id === id)); }
  else if (!lista.length) { estado("Todavía no hay canciones listas. Sube una en la página de Panal Rítmico y vuelve aquí cuando termine de procesarse."); pintarTodo(); }
}
async function abrirCancion(id, info) {
  reiniciar(); S.cid = id; S.titulo = info ? info.titulo : id;
  estado(`Abriendo “${S.titulo}”…`);
  try {
    for (const d of DIFS) {
      const nv = await json(`canciones/${id}/nivel/${d}`);
      ponerNivel(nv, true);
      // Con una ruta puesta en el juego, "Nivel generado" tiene que ser el del generador, no esa ruta.
      if (nv.rutaEnUso) { try { S.generado[d] = JSON.stringify(await json(`canciones/${id}/nivel/${d}?generado=1`)); } catch (e) {} }
    }
    for (const d of DIFS) { S.enUso[d] = S.niveles[d].rutaEnUso || ""; }
    audio.src = URL_AUDIO.replace("__ID__", id);
    if (!S.niveles[S.vista] && S.vista !== "comparar") S.vista = "normal";
    await pintarGuardadas();
    const nv = S.niveles.normal;
    estado(`“${S.titulo}” · ${fmt(nv.duracion, false)} · ~${Math.round(nv.bpm)} BPM · ${nv.secciones.length} secciones.` + (nv.aviso ? " " + nv.aviso : "") + (S.enUso.normal || S.enUso.dificil ? ` En el juego se usa la ruta guardada “${S.enUso.normal || S.enUso.dificil}”.` : ""));
  } catch (e) { estado("No se pudo abrir la canción: " + e.message, true); }
  pintarTodo();
}
$("cancion").onchange = () => { const o = $("cancion"); if (o.value) abrirCancion(o.value, { titulo: o.selectedOptions[0].textContent.split(" · ")[0] }); };
function clavesLocales() { const pre = `panal_ruta::${S.titulo}::`; return Object.keys(localStorage).filter(k => k.startsWith(pre)).map(k => k.slice(pre.length)); }
async function pintarGuardadas() {
  const sel = $("guardadas"); let lista = [];
  try {
    if (S.servidor && S.cid) lista = await json(`canciones/${S.cid}/rutas`);
    else lista = clavesLocales().map(n => { const nv = JSON.parse(localStorage.getItem(`panal_ruta::${S.titulo}::${n}`)); return { nombre: n, dificultad: nv.dificultad }; });
  } catch (e) {}
  const abierta = S.vista !== "comparar" ? S.rutaAbierta[S.vista] : "";
  sel.innerHTML = `<option value="">Nivel generado</option>` + lista.map(r => `<option value="${esc(r.nombre)}" ${r.nombre === abierta ? "selected" : ""}>${esc(r.nombre)} (${NOMBRE_DIF[r.dificultad] || "?"})${S.enUso[r.dificultad] === r.nombre ? " · en el juego" : ""}</option>`).join("");
}
$("guardadas").onchange = async () => {
  const nombre = $("guardadas").value;
  try {
    if (!nombre) {            // volver al nivel generado en la vista actual
      for (const d of (S.vista === "comparar" ? DIFS : [S.vista])) if (S.generado[d]) { ponerNivel(JSON.parse(S.generado[d])); S.rutaAbierta[d] = ""; }
      estado("Mostrando el nivel generado.");
    } else {
      const nv = S.servidor && S.cid ? await json(`canciones/${S.cid}/rutas/${nombre}`) : JSON.parse(localStorage.getItem(`panal_ruta::${S.titulo}::${nombre}`));
      ponerNivel(nv); S.rutaAbierta[nv.dificultad] = nombre; S.vista = nv.dificultad; $("nombreRuta").value = nombre;
      estado(`Ruta “${nombre}” abierta (${NOMBRE_DIF[nv.dificultad]}).`);
    }
    S.sel = null; S.historial = []; await pintarGuardadas();
  } catch (e) { estado("No se pudo abrir la ruta: " + e.message, true); }
  pintarTodo();
};
$("guardar").onclick = async () => {
  const d = S.vista, nv = S.niveles[d]; if (!nv) return;
  const nombre = slug($("nombreRuta").value || `${d}-${new Date().toISOString().slice(0, 16).replace(/[T:]/g, "-")}`);
  if (!nombre) { estado("Escribe un nombre para la ruta (letras, números, - y _).", true); return; }
  $("nombreRuta").value = nombre;
  try {
    let avisos = validar(nv).length;
    if (S.servidor && S.cid) { const r = await json(`canciones/${S.cid}/rutas/${nombre}`, { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify(nv) }); avisos = r.problemas.length; }
    else localStorage.setItem(`panal_ruta::${S.titulo}::${nombre}`, JSON.stringify(Object.assign({}, nv, { rutaNombre: nombre, rutaGuardada: Date.now() / 1000 })));
    S.sucio[d] = false; S.rutaAbierta[d] = nombre; S.historial = S.historial.filter(h => h.dif !== d);
    estado(`Ruta “${nombre}” guardada (${NOMBRE_DIF[d]})${S.servidor ? " en fabOS, junto a la canción" : " en este navegador"}.` + (avisos ? ` Tiene ${avisos} aviso${avisos > 1 ? "s" : ""} de comodidad.` : ""));
    await pintarGuardadas(); trasCambio();
  } catch (e) { estado("No se pudo guardar: " + e.message, true); }
};
$("descargar").onclick = () => {
  const nv = S.niveles[S.vista]; if (!nv) return;
  const a = document.createElement("a"); a.href = URL.createObjectURL(new Blob([JSON.stringify(nv, null, 1)], { type: "application/json" }));
  a.download = `${nv.cancion || "nivel"}_${nv.dificultad}.json`; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
};
$("usar").onclick = async () => {
  const d = S.vista, nombre = S.rutaAbierta[d]; if (!nombre) return;
  if (!(await confirmar({ titulo: "¿Poner esta ruta en el juego?", ok: "Poner en el juego",
    mensaje: `La ruta “${nombre}” será el nivel ${NOMBRE_DIF[d]} de esta canción. El nivel del generador queda guardado y se puede restaurar.\n\nLas gafas que aún no tienen la canción descargarán esta ruta. Las que ya la tienen guardada seguirán con la anterior hasta que la borren y la bajen otra vez.` }))) return;
  try { const r = await json(`canciones/${S.cid}/rutas/${nombre}/usar`, { method: "POST" }); S.enUso[d] = nombre;
    estado(`Listo: las gafas que descarguen la canción recibirán la ruta “${nombre}” como nivel ${NOMBRE_DIF[d]}.` + (r.problemas.length ? ` Ojo: tiene ${r.problemas.length} aviso${r.problemas.length > 1 ? "s" : ""} de comodidad.` : "")); await pintarGuardadas(); }
  catch (e) { estado("No se pudo poner en el juego: " + e.message, true); }
};
$("restaurar").onclick = async () => {
  const d = S.vista;
  if (!(await confirmar({ titulo: "¿Volver al nivel del generador?", mensaje: `El nivel ${NOMBRE_DIF[d]} de esta canción vuelve a ser el que hizo el generador. Tus rutas guardadas se conservan.`, ok: "Volver al generado" }))) return;
  try { const r = await json(`canciones/${S.cid}/nivel/${d}/restaurar`, { method: "POST" }); S.enUso[d] = "";
    ponerNivel(await json(`canciones/${S.cid}/nivel/${d}`), true); S.rutaAbierta[d] = ""; S.sel = null; S.historial = [];
    estado(r.restaurado ? `El juego vuelve a usar el nivel ${NOMBRE_DIF[d]} generado.` : `El juego ya usaba el nivel ${NOMBRE_DIF[d]} generado.`); await pintarGuardadas(); }
  catch (e) { estado("No se pudo restaurar: " + e.message, true); }
  pintarTodo();
};
$("borrar").onclick = async () => {
  const d = S.vista, nombre = S.rutaAbierta[d];
  if (!nombre || !(await confirmar({ titulo: "¿Borrar la ruta guardada?", mensaje: `“${nombre}”. El nivel que usa el juego no cambia.`, ok: "Borrar", peligro: true }))) return;
  try { await json(`canciones/${S.cid}/rutas/${nombre}`, { method: "DELETE" }); S.rutaAbierta[d] = ""; estado(`Ruta “${nombre}” borrada.`); await pintarGuardadas(); }
  catch (e) { estado("No se pudo borrar: " + e.message, true); }
  pintarTodo();
};
addEventListener("beforeunload", ev => { if (DIFS.some(d => S.sucio[d])) { ev.preventDefault(); ev.returnValue = ""; } });

(async () => {
  pintarTodo();
  S.servidor = { servicio: "panal" };
  try { await cargarLista(INICIAL || undefined); } catch (e) { estado("No se pudo leer la lista de canciones: " + e.message, true); }
})();

    </script>
    @endverbatim
@endsection
