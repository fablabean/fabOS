// Pagina web que sirve la placa: permite enviar un texto o una imagen desde el
// navegador (PC o celular), guardarlos en la galeria, programar envios y configurar
// el WiFi. La conversion a 400x300 en blanco y negro se hace en el navegador; a la
// placa se le manda la imagen ya lista.
#pragma once

static const char PAGINA_HTML[] PROGMEM = R"HTML(<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pantalla e-paper</title>
<style>
  body{font-family:system-ui,sans-serif;max-width:460px;margin:20px auto;padding:0 16px;color:#222}
  h2{margin:0 0 4px}
  h3{margin:30px 0 4px;border-top:1px solid #ccc;padding-top:16px}
  label{display:block;font-weight:600;margin-top:14px}
  select,input[type=time],textarea,input[type=text],input[type=password],input[type=file],input[type=datetime-local],input[type=number],button{
    width:100%;box-sizing:border-box;font-size:16px;padding:10px;margin-top:6px}
  textarea{resize:vertical}
  canvas{width:100%;height:auto;border:1px solid #888;image-rendering:pixelated;background:#fff;display:block}
  #vista{margin-top:14px}
  button{background:#111;color:#fff;border:0;border-radius:6px;cursor:pointer}
  button.sec{background:#e6e6e6;color:#111}
  button:disabled{opacity:.5}
  .nota{color:#555;font-size:14px;margin:4px 0}
  .aviso{color:#a04000;font-size:14px;margin:4px 0}
  .fila{display:flex;align-items:center;gap:8px;margin-top:10px}
  .fila input{width:auto;margin:0}
  .fila label{margin:0;font-weight:400}
  .botones{display:flex;gap:8px;margin-top:8px}
  .botones button{margin-top:0;padding:8px 4px;font-size:14px}
  #panelProg{border:2px solid #111;border-radius:8px;padding:4px 14px 14px;margin-top:16px}
  .tarjeta{border:1px solid #ccc;border-radius:8px;padding:10px;margin-top:12px}
  .tarjeta .nombre{font-weight:600;margin:8px 0 0;word-break:break-word}
  .prog{display:flex;align-items:center;gap:8px;border:1px solid #ccc;border-radius:8px;padding:8px 10px;margin-top:8px}
  .prog div{flex:1;font-size:14px}
  .prog button{width:auto;margin:0;padding:6px 10px;font-size:14px}
  details{margin-top:30px;border-top:1px solid #ccc;padding-top:12px}
  #msg{font-weight:600;min-height:1.4em}
  [hidden]{display:none!important}
</style>
</head>
<body>
<h2>Pantalla e-paper</h2>
<p class="nota" id="eWifi"></p>
<p class="nota" id="eHora"></p>
<p class="nota" id="eAlmacen"></p>
<p class="aviso" id="eAviso"></p>
<button class="sec" id="bFormatear" hidden>Formatear la tarjeta SD (borra todo su contenido)</button>

<div class="tarjeta">
  <b>Agenda del salón (fabOS)</b>
  <p class="nota" id="eFabos"></p>
  <label for="fabosClave">Clave de la pantalla</label>
  <input type="password" id="fabosClave" placeholder="pan_…" autocomplete="off" maxlength="200">
  <p class="nota">Se genera en el panel: Dispositivos IoT → Pantallas de salones → esta pantalla → Generar la clave (se ve una sola vez).</p>
  <button id="bFabos">Guardar la clave y mostrar la agenda</button>
  <div class="botones" id="fabosBotones" hidden>
    <button class="sec" id="bFabosSalir">Salir y mostrar la agenda</button>
    <button class="sec" id="bFabosQuitar">Quitar la clave</button>
  </div>
  <p id="msgFabos" style="font-weight:600"></p>
</div>

<div id="modoLocal">
<label for="texto">Texto</label>
<textarea id="texto" rows="2" placeholder="Escribe un nombre o un mensaje"></textarea>

<label for="archivo">o una imagen</label>
<input type="file" id="archivo" accept="image/*">

<div class="fila"><input type="checkbox" id="invertir"><label for="invertir">Invertir (fondo negro)</label></div>

<canvas id="vista" width="400" height="300"></canvas>
<p class="nota">Vista previa de lo que se enviará (400×300, blanco y negro).</p>

<button id="bEnviar">Enviar ahora a la pantalla</button>
<div class="fila"><input type="checkbox" id="tambienGuardar"><label for="tambienGuardar">Guardarla también en la galería</label></div>
<div class="botones">
  <button class="sec" id="bGuardar">Solo guardar</button>
  <button id="bProgramar">Programar este texto…</button>
</div>
<p class="nota">«Programar» sirve igual para un texto que para una imagen: lo que ves en la vista previa se mostrará en la pantalla a la fecha y hora que elijas.</p>
<p id="msg"></p>

<div id="panelProg" hidden>
  <label for="progCuando">Mostrar «<span id="progNombre"></span>» el</label>
  <input type="datetime-local" id="progCuando">
  <div class="fila"><input type="checkbox" id="progRep"><label for="progRep">Repetir todos los días a esa hora</label></div>
  <div class="botones">
    <button id="bProgOk">Programar</button>
    <button class="sec" id="bProgNo">Cancelar</button>
  </div>
</div>

<h3>Envíos programados</h3>
<p class="nota" id="progVacio">No hay ninguno.</p>
<div id="listaProg"></div>

<h3>Cronograma semanal</h3>
<p class="nota">Cada semana, durante la franja indicada, la pantalla muestra el texto de esa clase. Al terminar, si no empieza otra, sigue la presentación automática (si está activada) o aparece «Sin clase en este momento».</p>
<label for="crDia">Día</label>
<select id="crDia">
  <option value="0">Lunes</option><option value="1">Martes</option><option value="2">Miércoles</option>
  <option value="3">Jueves</option><option value="4">Viernes</option><option value="5">Sábado</option>
  <option value="6">Domingo</option>
</select>
<div class="botones">
  <div style="flex:1"><label for="crIni">Desde</label><input type="time" id="crIni" value="18:00"></div>
  <div style="flex:1"><label for="crFin">Hasta</label><input type="time" id="crFin" value="20:00"></div>
</div>
<label for="crTexto">Qué mostrar</label>
<input type="text" id="crTexto" maxlength="40" placeholder="Profesor Pepito">
<button id="bCrono">Agregar al cronograma</button>
<p class="nota" id="cronoVacio">El cronograma está vacío.</p>
<div id="listaCrono"></div>
<details style="margin-top:14px;border-top:0;padding-top:0">
  <summary>Subir el cronograma desde un archivo</summary>
  <p class="nota">Archivo de texto o CSV (por ejemplo, guardado desde Excel) con una clase por línea: día; desde; hasta; texto. Ejemplo:</p>
  <p class="nota"><code>lunes;18:00;20:00;Profesor Pepito</code><br><code>lunes;8pm;10pm;Profesora Ana</code></p>
  <input type="file" id="crArchivo" accept=".csv,.txt,text/plain,text/csv">
  <button class="sec" id="bCronoVaciar">Borrar todo el cronograma</button>
</details>

<h3>Presentación automática</h3>
<p class="nota">La pantalla va pasando sola las imágenes de la galería, en orden. Si envías o programas otra cosa, se queda en pantalla un turno completo y luego la presentación sigue.</p>
<div class="fila"><input type="checkbox" id="carOn"><label for="carOn">Activada</label></div>
<label for="carMin">Cambiar de imagen cada (minutos)</label>
<input type="number" id="carMin" min="1" max="1440" value="5">
<button id="bCarrusel">Guardar presentación</button>
<div class="botones">
  <button class="sec" id="bAnterior">◀ Anterior</button>
  <button class="sec" id="bSiguiente">Siguiente ▶</button>
</div>
<p class="nota">Botones de la placa: ruedita arriba/abajo = imagen anterior/siguiente; pulsar la ruedita = activar o desactivar la presentación; botón «menú» = ver la red y la dirección; botón «salir» = volver a la última imagen.</p>

<h3>Galería</h3>
<p class="nota" id="galVacia">Todavía no hay imágenes guardadas.</p>
<div id="galeria"></div>
</div>

<details>
  <summary>Conectar la pantalla a otro WiFi</summary>
  <form method="post" action="/wifi">
    <label for="red">Nombre de la red (2.4 GHz)</label>
    <input type="text" id="red" name="red" required maxlength="32">
    <label for="clave">Clave</label>
    <input type="password" id="clave" name="clave" maxlength="64">
    <label for="fabosWifi">Clave de fabOS (opcional)</label>
    <input type="password" id="fabosWifi" name="fabos" maxlength="200" placeholder="pan_…" autocomplete="off">
    <button type="submit">Conectar</button>
  </form>
  <p class="nota">Para volver al modo AP (red propia de la pantalla) sin el PC, mantén pulsado 10 segundos el botón «salir» de la placa.</p>
</details>

<details>
  <summary>Actualizar el programa de la placa</summary>
  <p class="nota" id="eVersion"></p>
  <p class="nota">Elige el archivo <code>epaper_receptor.bin</code> de la versión nueva. Tarda cerca de un minuto y la placa se reinicia sola. No subas otro tipo de archivo ni desconectes la placa mientras tanto.</p>
  <input type="file" id="otaArchivo" accept=".bin">
  <button id="bOta">Actualizar</button>
</details>

<script>
(function () {
  var W = 400, H = 300, MARGEN = 12, BYTES = W * H / 8;
  function el(id) { return document.getElementById(id); }
  var cv = el('vista');
  var cx = cv.getContext('2d', { willReadFrequently: true });
  var elTexto = el('texto'), elArchivo = el('archivo'), elInvertir = el('invertir'), elMsg = el('msg');
  var modo = 'texto', imagen = null, nombreImagen = '';
  var bits = new Uint8Array(BYTES);
  var archivoAProgramar = '';

  // ---------- Llamadas a la placa (de una en una: atiende una sola a la vez) ----------
  var cola = Promise.resolve();
  function enCola(fn) {
    var p = cola.then(fn, fn);
    cola = p.then(function () {}, function () {});
    return p;
  }
  function pedir(metodo, ruta, cuerpo) {
    return enCola(function () {
      var op = { method: metodo };
      if (cuerpo !== undefined) { op.headers = { 'Content-Type': 'text/plain' }; op.body = cuerpo; }
      return fetch(ruta, op).then(function (r) {
        return r.text().then(function (t) {
          if (!r.ok) throw new Error(t || ('error ' + r.status));
          return t;
        });
      });
    });
  }
  function pedirBytes(ruta) {
    return enCola(function () {
      return fetch(ruta).then(function (r) {
        if (!r.ok) throw new Error('error ' + r.status);
        return r.arrayBuffer();
      });
    });
  }
  function decir(t) { elMsg.textContent = t; }
  function fallo(e) { decir('Error: ' + (e && e.message ? e.message : 'no se pudo conectar con la pantalla')); }

  // ---------- Preparar la imagen ----------
  // Convierte lo dibujado en el lienzo a 1 bit por pixel (1 = negro) y lo vuelve
  // a pintar para que la vista previa sea exactamente lo que se envia.
  function empaquetar(tramado, sinInvertir) {
    var id = cx.getImageData(0, 0, W, H), d = id.data;
    var g = new Float32Array(W * H), i, x, y;
    var inv = elInvertir.checked && !sinInvertir;
    for (i = 0; i < W * H; i++) {
      var v = 0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2];
      g[i] = inv ? 255 - v : v;
    }
    bits.fill(0);
    for (y = 0; y < H; y++) {
      for (x = 0; x < W; x++) {
        i = y * W + x;
        var viejo = g[i], blanco = viejo >= 128;
        if (!blanco) bits[y * (W / 8) + (x >> 3)] |= 0x80 >> (x & 7);
        if (tramado) {
          var err = viejo - (blanco ? 255 : 0);
          if (x + 1 < W) g[i + 1] += err * 7 / 16;
          if (y + 1 < H) {
            if (x > 0) g[i + W - 1] += err * 3 / 16;
            g[i + W] += err * 5 / 16;
            if (x + 1 < W) g[i + W + 1] += err / 16;
          }
        }
        var c = blanco ? 255 : 0;
        d[i * 4] = c; d[i * 4 + 1] = c; d[i * 4 + 2] = c; d[i * 4 + 3] = 255;
      }
    }
    cx.putImageData(id, 0, 0);
  }

  // Parte el texto en lineas que quepan en el ancho; null si una palabra no cabe.
  function partir(parrafos, maxAncho) {
    var lineas = [];
    for (var p = 0; p < parrafos.length; p++) {
      var palabras = parrafos[p].split(/\s+/).filter(function (w) { return w.length > 0; });
      var linea = '';
      for (var k = 0; k < palabras.length; k++) {
        if (cx.measureText(palabras[k]).width > maxAncho) return null;
        var prueba = linea ? linea + ' ' + palabras[k] : palabras[k];
        if (cx.measureText(prueba).width <= maxAncho) linea = prueba;
        else { lineas.push(linea); linea = palabras[k]; }
      }
      lineas.push(linea);
    }
    return lineas;
  }

  // Escribe el texto centrado, lo mas grande que quepa, en la franja que empieza en y0.
  function pintarBloque(t, y0, alto, maxTam, margen) {
    var parrafos = t.split('\n');
    for (var tam = maxTam; tam >= 10; tam -= 2) {
      cx.font = 'bold ' + tam + 'px Arial, Helvetica, sans-serif';
      var lineas = partir(parrafos, W - 2 * MARGEN);
      var altoLinea = tam * 1.15;
      if (lineas && lineas.length * altoLinea <= alto - 2 * margen) {
        cx.fillStyle = '#000';
        cx.textAlign = 'center';
        cx.textBaseline = 'middle';
        var y = y0 + (alto - lineas.length * altoLinea) / 2 + altoLinea / 2;
        for (var n = 0; n < lineas.length; n++) { cx.fillText(lineas[n], W / 2, y); y += altoLinea; }
        break;
      }
    }
  }

  function dibujarTexto() {
    cx.fillStyle = '#fff';
    cx.fillRect(0, 0, W, H);
    var t = elTexto.value.trim();
    if (t) pintarBloque(t, 0, H, 200, MARGEN);
    empaquetar(false);
  }

  function dibujarImagen() {
    cx.fillStyle = '#fff';
    cx.fillRect(0, 0, W, H);
    if (imagen) {
      var e = Math.min(W / imagen.width, H / imagen.height);
      var w = Math.round(imagen.width * e), h = Math.round(imagen.height * e);
      cx.imageSmoothingEnabled = true;
      cx.imageSmoothingQuality = 'high';
      cx.drawImage(imagen, Math.round((W - w) / 2), Math.round((H - h) / 2), w, h);
    }
    empaquetar(true);
  }

  function redibujar() {
    if (modo === 'imagen') dibujarImagen(); else dibujarTexto();
    el('bProgramar').textContent = modo === 'imagen' ? 'Programar esta imagen…' : 'Programar este texto…';
  }
  // Para guardar o programar tiene que haber algo: un texto escrito o una imagen elegida.
  function hayContenido() {
    if (modo === 'imagen' ? !!imagen : elTexto.value.trim().length > 0) return true;
    decir('Primero escribe un texto o elige una imagen.');
    return false;
  }

  elTexto.addEventListener('input', function () { modo = 'texto'; redibujar(); });
  elInvertir.addEventListener('change', redibujar);
  elArchivo.addEventListener('change', function () {
    var f = elArchivo.files[0];
    if (!f) return;
    var img = new Image();
    img.onload = function () {
      imagen = img; modo = 'imagen'; nombreImagen = f.name.replace(/\.[^.]*$/, '');
      redibujar(); URL.revokeObjectURL(img.src);
    };
    img.onerror = function () { decir('No se pudo abrir esa imagen.'); };
    img.src = URL.createObjectURL(f);
  });

  // ---------- Enviar / guardar ----------
  function sinTildes(t) {
    return t.normalize ? t.normalize('NFD').replace(/[̀-ͯ]/g, '') : t;
  }
  function etiqueta() {
    var t = modo === 'imagen' ? nombreImagen : elTexto.value.trim();
    return sinTildes(t).slice(0, 24);
  }
  function enHex() {
    var h = '';
    for (var i = 0; i < bits.length; i++) h += (bits[i] < 16 ? '0' : '') + bits[i].toString(16);
    return h;
  }
  // Devuelve una promesa con el nombre del archivo guardado ('' si no se guardo).
  function subir(mostrar, guardar) {
    var ruta = '/img?mostrar=' + (mostrar ? 1 : 0) + '&guardar=' + (guardar ? 1 : 0) +
               '&nombre=' + encodeURIComponent(etiqueta());
    return pedir('POST', ruta, enHex()).then(function (t) { return t.replace(/^OK\s*/, '').trim(); });
  }
  function ocupado(si) {
    ['bEnviar', 'bGuardar', 'bProgramar'].forEach(function (id) { el(id).disabled = si; });
  }

  el('bEnviar').addEventListener('click', function () {
    var guardar = el('tambienGuardar').checked;
    ocupado(true); decir('Enviando...');
    subir(true, guardar).then(function () {
      decir('Listo: pantalla actualizada.');
      if (guardar) return cargarGaleria();
    }).catch(fallo).then(function () { ocupado(false); });
  });
  el('bGuardar').addEventListener('click', function () {
    if (!hayContenido()) return;
    ocupado(true); decir('Guardando...');
    subir(false, true).then(function () { decir('Guardada en la galería.'); return cargarGaleria(); })
      .catch(fallo).then(function () { ocupado(false); });
  });
  el('bProgramar').addEventListener('click', function () {
    if (!hayContenido()) return;
    ocupado(true); decir('Guardando...');
    subir(false, true).then(function (archivo) {
      decir(modo === 'imagen' ? 'Imagen guardada. Elige cuándo mostrarla.' : 'Texto guardado. Elige cuándo mostrarlo.');
      abrirProg(archivo);
      return cargarGaleria();
    }).catch(fallo).then(function () { ocupado(false); });
  });

  // ---------- Programar ----------
  function dos(n) { return (n < 10 ? '0' : '') + n; }
  function bonito(archivo) { return archivo.replace(/^\d+_/, '').replace(/\.bin$/, '').replace(/_/g, ' '); }
  function abrirProg(archivo) {
    archivoAProgramar = archivo;
    el('progNombre').textContent = bonito(archivo);
    var d = new Date(Date.now() + 5 * 60000);
    el('progCuando').value = d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate()) +
                             'T' + dos(d.getHours()) + ':' + dos(d.getMinutes());
    el('progRep').checked = false;
    el('panelProg').hidden = false;
    el('panelProg').scrollIntoView({ block: 'center' });
  }
  el('bProgNo').addEventListener('click', function () { el('panelProg').hidden = true; });
  el('bProgOk').addEventListener('click', function () {
    var ms = new Date(el('progCuando').value).getTime();
    if (!ms) { decir('Elige una fecha y una hora.'); return; }
    var ruta = '/programar?f=' + encodeURIComponent(archivoAProgramar) + '&t=' + Math.floor(ms / 1000) +
               '&rep=' + (el('progRep').checked ? 1 : 0);
    pedir('POST', ruta).then(function () {
      el('panelProg').hidden = true;
      decir('Envío programado.');
      return cargarProg();
    }).catch(fallo);
  });

  function cargarProg() {
    return pedir('GET', '/prog').then(function (t) {
      var caja = el('listaProg');
      caja.textContent = '';
      var filas = t.split('\n').filter(function (l) { return l.length > 0; }).map(function (l) {
        var p = l.split(';');
        return { id: p[0], t: parseInt(p[1], 10), rep: p[2] === '1', f: p.slice(3).join(';') };
      }).sort(function (a, b) { return a.t - b.t; });
      el('progVacio').hidden = filas.length > 0;
      filas.forEach(function (x) {
        var fila = document.createElement('div'); fila.className = 'prog';
        var txt = document.createElement('div');
        txt.textContent = new Date(x.t * 1000).toLocaleString() + (x.rep ? ' (cada día)' : '') + ' — ' + bonito(x.f);
        var b = document.createElement('button'); b.className = 'sec'; b.textContent = 'Quitar';
        b.addEventListener('click', function () {
          pedir('POST', '/desprogramar?id=' + x.id).then(cargarProg).catch(fallo);
        });
        fila.appendChild(txt); fila.appendChild(b); caja.appendChild(fila);
      });
    });
  }

  // ---------- Galeria ----------
  function pintarMiniatura(lienzo, buf) {
    var b = new Uint8Array(buf);
    if (b.length !== BYTES) return;
    var c = lienzo.getContext('2d'), id = c.createImageData(W, H), d = id.data;
    for (var i = 0; i < W * H; i++) {
      var negro = b[i >> 3] & (0x80 >> (i & 7));
      var v = negro ? 0 : 255;
      d[i * 4] = v; d[i * 4 + 1] = v; d[i * 4 + 2] = v; d[i * 4 + 3] = 255;
    }
    c.putImageData(id, 0, 0);
  }
  function boton(texto, clase, accion) {
    var b = document.createElement('button');
    b.textContent = texto; if (clase) b.className = clase;
    b.addEventListener('click', accion);
    return b;
  }
  function cargarGaleria() {
    return pedir('GET', '/lista').then(function (t) {
      var caja = el('galeria');
      caja.textContent = '';
      var archivos = t.split('\n').filter(function (l) { return l.length > 0; }).sort().reverse();
      el('galVacia').hidden = archivos.length > 0;
      archivos.forEach(function (f) {
        var tarjeta = document.createElement('div'); tarjeta.className = 'tarjeta';
        var lienzo = document.createElement('canvas'); lienzo.width = W; lienzo.height = H;
        var nombre = document.createElement('p'); nombre.className = 'nombre'; nombre.textContent = bonito(f);
        var fila = document.createElement('div'); fila.className = 'botones';
        fila.appendChild(boton('Mostrar', '', function () {
          decir('Enviando...');
          pedir('POST', '/mostrar?f=' + encodeURIComponent(f))
            .then(function () { decir('Listo: pantalla actualizada.'); }).catch(fallo);
        }));
        fila.appendChild(boton('Programar…', 'sec', function () { abrirProg(f); }));
        fila.appendChild(boton('Borrar', 'sec', function () {
          if (!confirm('¿Borrar «' + bonito(f) + '»? También se quitan sus envíos programados.')) return;
          pedir('POST', '/borrar?f=' + encodeURIComponent(f))
            .then(function () { return cargarGaleria(); }).then(cargarProg).catch(fallo);
        }));
        tarjeta.appendChild(lienzo); tarjeta.appendChild(nombre); tarjeta.appendChild(fila);
        caja.appendChild(tarjeta);
        pedirBytes('/bin?f=' + encodeURIComponent(f)).then(function (buf) { pintarMiniatura(lienzo, buf); })
          .catch(function () {});
      });
    });
  }

  // ---------- Estado ----------
  function cargarEstado() {
    return pedir('GET', '/estado').then(function (t) {
      var v = {};
      t.split('\n').forEach(function (l) { var i = l.indexOf('='); if (i > 0) v[l.slice(0, i)] = l.slice(i + 1); });
      el('eWifi').textContent = v.wifi || '';
      var h = parseInt(v.hora || '0', 10);
      el('eHora').textContent = h ? 'Reloj de la placa: ' + new Date(h * 1000).toLocaleString()
                                  : 'Reloj de la placa: sin poner en hora';
      el('eAlmacen').textContent = v.almacen ? 'Imágenes guardadas en: ' + v.almacen : '';
      el('eAviso').textContent = v.aviso || '';
      el('bFormatear').hidden = !(v.aviso && v.aviso.indexOf('FAT32') >= 0);
      el('eVersion').textContent = v.version ? 'Versión instalada: ' + v.version : '';
      var c = (v.carrusel || '0;5').split(';');
      el('carOn').checked = c[0] === '1';
      el('carMin').value = c[1] || '5';
      var f = (v.fabos || '0').split(';'), conClave = f[0] === '1';
      el('eFabos').textContent = conClave
        ? 'Clave guardada (termina en …' + f[1] + '). La pantalla muestra la agenda del salón y duerme entre consultas; la galería y el cronograma locales no se usan.'
        : 'Sin clave: la pantalla funciona en modo local (galería, cronograma, presentación).';
      el('fabosBotones').hidden = !conClave;
      el('modoLocal').hidden = conClave;
      el('bFabos').textContent = conClave ? 'Cambiar la clave y mostrar la agenda' : 'Guardar la clave y mostrar la agenda';
    });
  }

  // ---------- fabOS ----------
  var DORMIDA = 'Listo. La pantalla va a buscar la agenda en fabOS y luego se dormirá: esta página dejará de responder. ' +
                'Para volver a configurarla, mantén pulsado el botón «menú» 3 segundos.';
  function decirF(t) { el('msgFabos').textContent = t; }
  function falloF(e) { decirF('Error: ' + (e && e.message ? e.message : 'no se pudo conectar con la pantalla')); }
  function fabos(accion, cuerpo) { return pedir('POST', '/fabos?accion=' + accion, cuerpo); }
  el('bFabos').addEventListener('click', function () {
    var c = el('fabosClave').value.trim();
    if (!c) { decirF('Escribe la clave de la pantalla.'); return; }
    decirF('Guardando...');
    fabos('guardar', c).then(function (t) {
      el('fabosClave').value = '';
      if (t.indexOf('SIN_WIFI') === 0) {
        decirF('Clave guardada. Falta conectar la pantalla a un WiFi (más abajo).');
        return cargarEstado();
      }
      decirF(DORMIDA);
    }).catch(falloF);
  });
  el('bFabosSalir').addEventListener('click', function () {
    fabos('salir').then(function () { decirF(DORMIDA); }).catch(falloF);
  });
  el('bFabosQuitar').addEventListener('click', function () {
    if (!confirm('¿Quitar la clave? La pantalla dejará de mostrar la agenda de fabOS y volverá al modo local.')) return;
    fabos('quitar').then(function () { decirF('Clave quitada: la pantalla vuelve al modo local.'); return cargarEstado(); })
      .catch(falloF);
  });

  // ---------- Actualizar el programa ----------
  el('bOta').addEventListener('click', function () {
    var f = el('otaArchivo').files[0];
    if (!f) { decir('Elige primero el archivo .bin.'); return; }
    if (!/\.bin$/i.test(f.name) || f.size < 200000) { decir('Ese archivo no parece el programa de la placa.'); return; }
    if (!confirm('¿Actualizar el programa de la placa con «' + f.name + '»?')) return;
    el('bOta').disabled = true;
    decir('Actualizando... no cierres esta página.');
    enCola(function () {
      var datos = new FormData();
      datos.append('f', f, f.name);
      return fetch('/actualizar', { method: 'POST', body: datos }).then(function (r) {
        return r.text().then(function (t) { if (!r.ok) throw new Error(t || ('error ' + r.status)); });
      });
    }).then(function () {
      decir('Actualizado. La placa se está reiniciando; recarga la página en medio minuto.');
    }).catch(fallo).then(function () { el('bOta').disabled = false; });
  });

  // ---------- Cronograma semanal ----------
  var DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
  var CLAVES_DIA = ['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'];
  function hora12(m) {
    var h = Math.floor(m / 60), s = h % 24 < 12 ? 'a. m.' : 'p. m.';
    return (h % 12 || 12) + ':' + dos(m % 60) + ' ' + s;
  }
  // Acepta 18:00, 18, 6pm, 6:30 pm, 6 p. m. Devuelve minutos del dia, o -1.
  function aMinutos(s) {
    var m = /^\s*(\d{1,2})(?:[:.h](\d{2}))?\s*(?:(a|p)\.?\s*m?\.?)?\s*$/i.exec(s || '');
    if (!m) return -1;
    var h = parseInt(m[1], 10), mi = parseInt(m[2] || '0', 10);
    if (m[3]) {
      if (h < 1 || h > 12) return -1;
      h = h % 12 + (m[3].toLowerCase() === 'p' ? 12 : 0);
    }
    if (mi > 59 || h > 24 || (h === 24 && mi > 0)) return -1;
    return h * 60 + mi;
  }
  function aDia(s) { return CLAVES_DIA.indexOf(sinTildes((s || '').trim().toLowerCase()).slice(0, 3)); }

  // Dibuja un cartel (texto grande y, debajo, una linea pequeña) y lo devuelve listo
  // para enviar. Usa el lienzo de la vista previa y luego lo deja como estaba.
  function hexDeCartel(titulo, pie) {
    cx.fillStyle = '#fff';
    cx.fillRect(0, 0, W, H);
    var altoPie = pie ? 64 : 0;
    pintarBloque(titulo, 0, H - altoPie, 200, MARGEN);
    if (pie) {
      cx.fillStyle = '#000';
      cx.fillRect(MARGEN, H - altoPie, W - 2 * MARGEN, 3);
      pintarBloque(pie, H - altoPie + 3, altoPie - 3, 30, 8);
    }
    empaquetar(false, true);
    var h = enHex();
    redibujar();
    return h;
  }
  function subirClase(dia, ini, fin, texto) {
    var hex = hexDeCartel(texto, DIAS[dia] + ' · ' + hora12(ini) + ' – ' + hora12(fin));
    return pedir('POST', '/crono-agregar?dia=' + dia + '&ini=' + ini + '&fin=' + fin +
                 '&tz=' + (-new Date().getTimezoneOffset()) + '&texto=' + encodeURIComponent(texto), hex);
  }
  function cargarCrono() {
    return pedir('GET', '/crono').then(function (t) {
      var lineas = t.split('\n').filter(function (l) { return l.length > 0; });
      var hayLibre = lineas.length > 0 && lineas[0] === 'libre=1';
      var filas = lineas.filter(function (l) { return l.indexOf('libre=') !== 0; }).map(function (l) {
        var p = l.split(';');
        return { id: p[0], dia: parseInt(p[1], 10), ini: parseInt(p[2], 10), fin: parseInt(p[3], 10),
                 texto: p.slice(4).join(';') };
      }).sort(function (a, b) { return a.dia - b.dia || a.ini - b.ini; });
      var caja = el('listaCrono');
      caja.textContent = '';
      el('cronoVacio').hidden = filas.length > 0;
      filas.forEach(function (x) {
        var fila = document.createElement('div'); fila.className = 'prog';
        var txt = document.createElement('div');
        txt.textContent = DIAS[x.dia] + ' ' + hora12(x.ini) + ' – ' + hora12(x.fin) + ' — ' + x.texto;
        var b = document.createElement('button'); b.className = 'sec'; b.textContent = 'Quitar';
        b.addEventListener('click', function () {
          pedir('POST', '/crono-borrar?id=' + x.id).then(cargarCrono).catch(fallo);
        });
        fila.appendChild(txt); fila.appendChild(b); caja.appendChild(fila);
      });
      if (filas.length > 0 && !hayLibre) {
        return pedir('POST', '/crono-libre', hexDeCartel('Sin clase en este momento', '')).then(function () {});
      }
    });
  }
  el('bCrono').addEventListener('click', function () {
    var dia = parseInt(el('crDia').value, 10);
    var ini = aMinutos(el('crIni').value), fin = aMinutos(el('crFin').value);
    var texto = el('crTexto').value.trim();
    if (!texto) { decir('Escribe qué mostrar en esa franja.'); return; }
    if (ini < 0 || fin < 0) { decir('Pon la hora de inicio y la de fin.'); return; }
    if (fin <= ini) { decir('La hora de fin tiene que ser posterior a la de inicio.'); return; }
    decir('Guardando...');
    subirClase(dia, ini, fin, texto).then(function () {
      decir('Agregado al cronograma.');
      el('crTexto').value = '';
      el('crIni').value = el('crFin').value;
      return cargarCrono();
    }).catch(fallo);
  });
  el('bCronoVaciar').addEventListener('click', function () {
    if (!confirm('¿Borrar todas las clases del cronograma?')) return;
    pedir('POST', '/crono-borrar?id=todos').then(function () { decir('Cronograma borrado.'); return cargarCrono(); })
      .catch(fallo);
  });
  el('crArchivo').addEventListener('change', function () {
    var f = el('crArchivo').files[0];
    if (!f) return;
    var lector = new FileReader();
    lector.onload = function () {
      var txt;
      try { txt = new TextDecoder('utf-8', { fatal: true }).decode(lector.result); }
      catch (e) { txt = new TextDecoder('windows-1252').decode(lector.result); }
      var clases = [], malas = 0;
      txt.replace(/^﻿/, '').split(/\r?\n/).forEach(function (l, n) {
        if (!l.trim()) return;
        var p = l.split(l.indexOf(';') >= 0 ? ';' : (l.indexOf('\t') >= 0 ? '\t' : ','));
        var dia = aDia(p[0]), ini = aMinutos(p[1]), fin = aMinutos(p[2]);
        var texto = p.slice(3).join(' ').trim().replace(/^"|"$/g, '').slice(0, 40);
        if (dia < 0 || ini < 0 || fin <= ini || !texto) { if (n > 0 || dia >= 0) malas++; return; }
        clases.push([dia, ini, fin, texto]);
      });
      el('crArchivo').value = '';
      if (clases.length === 0) { decir('No encontré ninguna clase en ese archivo. Revisa el formato.'); return; }
      decir('Subiendo ' + clases.length + ' clases...');
      var p = Promise.resolve();
      clases.forEach(function (c) { p = p.then(function () { return subirClase(c[0], c[1], c[2], c[3]); }); });
      p.then(function () {
        decir('Subidas ' + clases.length + ' clases' + (malas ? '; ' + malas + ' líneas no se entendieron.' : '.'));
      }).catch(fallo).then(cargarCrono);
    };
    lector.readAsArrayBuffer(f);
  });

  // ---------- Presentacion automatica ----------
  el('bCarrusel').addEventListener('click', function () {
    var m = parseInt(el('carMin').value, 10);
    if (!(m >= 1 && m <= 1440)) { decir('Los minutos tienen que estar entre 1 y 1440.'); return; }
    var on = el('carOn').checked;
    pedir('POST', '/carrusel?activo=' + (on ? 1 : 0) + '&min=' + m).then(function () {
      decir(on ? 'Presentación activada: la imagen cambiará cada ' + m + ' min.' : 'Presentación desactivada.');
    }).catch(fallo);
  });
  function pasar(dir) {
    decir('Enviando...');
    pedir('POST', '/pasar?dir=' + dir).then(function () { decir('Listo: pantalla actualizada.'); }).catch(fallo);
  }
  el('bAnterior').addEventListener('click', function () { pasar(-1); });
  el('bSiguiente').addEventListener('click', function () { pasar(1); });

  el('bFormatear').addEventListener('click', function () {
    if (!confirm('Se borrará TODO lo que haya en la tarjeta SD. ¿Continuar?')) return;
    pedir('POST', '/formatear-sd?confirmar=SI').then(function () {
      el('bFormatear').hidden = true;
      el('eAviso').textContent = 'Formateando la tarjeta. Tarda varios minutos y la placa se reinicia sola; luego recarga esta página.';
    }).catch(fallo);
  });

  redibujar();
  pedir('POST', '/hora?t=' + Math.floor(Date.now() / 1000)).catch(function () {})
    .then(cargarEstado).then(cargarProg).then(cargarCrono).then(cargarGaleria).catch(function () {});
})();
</script>
</body>
</html>
)HTML";
