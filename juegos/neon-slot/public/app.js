/* NEON SLOT — cliente (Canvas 2D + Web Audio, sin frameworks) */
(() => {
  'use strict';
  const { BASE_W, BASE_H, LANE_GAP } = Track;
  const $ = (s) => document.querySelector(s);
  // El juego puede vivir en la raíz o bajo una ruta (en fabOS,
  // /juegos/neon-slot/): todo se pide relativo a la carpeta de esta página.
  const BASE = location.pathname.replace(/[^/]*$/, '');
  const EN_FABOS = BASE !== '/';
  const socket = io({ path: BASE + 'socket.io', transports: ['websocket', 'polling'] });
  let lastCode = null;      // para volver a la sala si se corta la conexión
  let wasDropped = false;

  // ---------------- Estado ----------------
  let room = null;          // último estado de sala
  let myIndex = 0;
  let view = 'home';
  let track = null, trackKey = '', gfx = null;
  let snap = null, snapAt = 0;        // último snapshot del servidor
  let prevSeq = [];
  let particles = [];
  let lastLights = -1;
  let inputDown = false;

  // ---------------- Vistas ----------------
  function show(v) {
    view = v;
    for (const id of ['home', 'lobby', 'game']) $('#' + id).classList.toggle('active', id === v);
    if (v !== 'game') $('#podium').classList.add('hidden');
  }

  function toast(msg, ms = 3500) {
    const t = $('#toast');
    t.textContent = msg;
    t.classList.remove('hidden');
    clearTimeout(toast._t);
    toast._t = setTimeout(() => t.classList.add('hidden'), ms);
  }

  function goFullscreen() {
    const el = document.documentElement;
    const fn = el.requestFullscreen || el.webkitRequestFullscreen;
    if (fn && !document.fullscreenElement) { try { fn.call(el).catch(() => {}); } catch (e) {} }
    if (navigator.wakeLock) navigator.wakeLock.request('screen').catch(() => {});
  }

  // ---------------- Inicio ----------------
  $('#btn-create').addEventListener('click', () => {
    Sound.unlock(); goFullscreen();
    socket.emit('create', (res) => {
      if (!res.ok) $('#home-error').textContent = res.error; else lastCode = res.code;
    });
  });
  $('#join-code').addEventListener('input', (e) => {
    e.target.value = e.target.value.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 4);
  });
  $('#join-form').addEventListener('submit', (e) => {
    e.preventDefault();
    Sound.unlock(); goFullscreen();
    const code = $('#join-code').value;
    if (code.length !== 4) { $('#home-error').textContent = 'El código tiene 4 letras'; return; }
    socket.emit('join', code, (res) => {
      if (!res.ok) $('#home-error').textContent = res.error; else lastCode = res.code;
    });
  });
  // Permite compartir enlaces del tipo http://IP:3000/?sala=ABCD
  const urlCode = new URLSearchParams(location.search).get('sala');
  if (urlCode) {
    // Llegó por el QR o por un enlace: unirse es lo único que tiene sentido,
    // así que ese botón pasa a ser el principal.
    $('#join-code').value = urlCode.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 4);
    $('#btn-join').classList.add('primary');
    $('#btn-create').classList.remove('primary');
    $('#btn-join').textContent = 'Unirse a ' + $('#join-code').value;
  }
  if (!EN_FABOS) $('#fablab').remove();

  $('#btn-start').addEventListener('click', () => { Sound.unlock(); goFullscreen(); socket.emit('start'); });
  $('#btn-rematch').addEventListener('click', () => socket.emit('rematch'));
  $('#btn-lobby').addEventListener('click', () => socket.emit('lobby'));
  $('#btn-share').addEventListener('click', async () => {
    if (!room) return;
    const url = joinUrl(room.code);
    try {
      if (navigator.share) await navigator.share({ title: 'NEON SLOT', text: 'Únete a mi pista ' + room.code, url });
      else { await navigator.clipboard.writeText(url); toast('Enlace copiado'); }
    } catch (e) { /* la persona cerró el diálogo */ }
  });

  socket.on('notice', (m) => toast(m));
  socket.on('disconnect', (reason) => {
    // Un corte del túnel dura uno o dos segundos y Socket.io reconecta solo.
    // En vez de tirar a la persona al inicio, se intenta volver a la sala.
    if (room) toast('Se cortó la conexión. Reconectando…', 6000);
    wasDropped = !!room && reason !== 'io client disconnect';
    room = null; show('home');
  });
  socket.on('connect', () => {
    if (!wasDropped || !lastCode) return;
    wasDropped = false;
    socket.emit('join', lastCode, (res) => {
      if (res.ok) toast('De vuelta en la pista ' + res.code);
      else { toast(res.error + '. Crea o únete a otra pista.'); lastCode = null; }
    });
  });

  // ---------------- Sala ----------------
  socket.on('room', (r) => {
    room = r;
    myIndex = Math.max(0, r.screens.findIndex((s) => s.id === socket.id));
    if (r.phase === 'lobby') {
      renderLobby();
      show('lobby');
      Sound.silence();
    } else {
      ensureTrack(r.spec || { f: 'fila', n: r.n, layout: r.layout || 0, amp: 0 });
      if (r.phase === 'countdown') {
        snap = null; particles = []; prevSeq = []; lastLights = -1;
        $('#podium').classList.add('hidden');
      }
      show('game');
      resize();
    }
  });

  function joinUrl(code) {
    return location.origin + BASE + '?sala=' + code;
  }

  function renderLobby() {
    $('#lobby-code').textContent = room.code;
    const qr = $('#lobby-qr');
    if (EN_FABOS && qr.dataset.code !== room.code) {
      // El QR lo dibuja fabOS (mismo sitio): así el juego no carga librerías.
      qr.dataset.code = room.code;
      qr.innerHTML = '';
      const img = new Image();
      img.alt = 'QR para unirse a la pista ' + room.code;
      img.src = '/juegos/qr/neon-slot/' + room.code;
      img.onerror = () => qr.classList.add('hidden');
      qr.appendChild(img);
      qr.classList.remove('hidden');
    }
    // Con 5 pantallas ya no cabe nadie: el QR solo confundiría.
    $('#invite').classList.toggle('hidden', room.screens.length >= 5);
    const me = room.screens[myIndex];
    $('#my-screen').innerHTML =
      `<div class="label">Esta es la</div>
       <div class="big" style="color:${me.color};text-shadow:0 0 30px ${me.color}">${myIndex + 1}</div>
       <div class="who">Pantalla ${myIndex + 1} de ${room.screens.length} · tu auto: <b style="color:${me.color}">${me.colorName}</b></div>`;
    renderFormations();
  }

  // Botones de formación: las que no admiten el número de pantallas actual
  // quedan apagadas, con lo que necesitan en el título.
  function renderFormations() {
    const n = room.screens.length;
    const box = $('#formations');
    if (!box.childElementCount) {
      for (const f of Track.FORMATIONS) {
        const b = document.createElement('button');
        b.type = 'button';
        b.dataset.id = f.id;
        b.textContent = f.name;
        b.setAttribute('role', 'radio');
        b.addEventListener('click', () => socket.emit('formation', f.id));
        box.appendChild(b);
      }
    }
    for (const b of box.children) {
      const f = Track.formation(b.dataset.id);
      const ok = n >= f.min && n <= f.max;
      b.disabled = !ok;
      b.classList.toggle('on', f.id === room.formation);
      b.setAttribute('aria-checked', f.id === room.formation ? 'true' : 'false');
      b.title = ok ? '' : `Necesita ${f.min === f.max ? f.min : f.min + ' a ' + f.max} celulares`;
    }
    const f = Track.formation(room.formation) || Track.FORMATIONS[0];
    const ok = n >= f.min && n <= f.max;
    $('#formation-hint').textContent = ok
      ? f.hint
      : `${f.name} necesita ${f.min === f.max ? f.min : f.min + ' a ' + f.max} celulares: faltan ${Math.max(0, f.min - n)}.`;
    $('#phones').innerHTML = diagram(ok ? f.id : 'fila', n);
  }

  // Dibujo de dónde va cada celular, con la parte de arriba marcada.
  function diagram(fid, n) {
    const sc = Track.screens(fid, n);
    let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
    for (const p of sc) {
      for (const [a, b] of [[-250, -450], [250, -450], [250, 450], [-250, 450]]) {
        const c = Math.cos(p.rot), s = Math.sin(p.rot);
        const X = p.x + c * a - s * b, Y = p.y + s * a + c * b;
        x0 = Math.min(x0, X); x1 = Math.max(x1, X); y0 = Math.min(y0, Y); y1 = Math.max(y1, Y);
      }
    }
    const pad = 40;
    let g = '';
    sc.forEach((p, i) => {
      const s = room.screens[i];
      const mine = s && s.id === socket.id;
      const col = s ? s.color : '#555';
      g += `<g transform="translate(${p.x.toFixed(1)} ${p.y.toFixed(1)}) rotate(${(p.rot * 180 / Math.PI).toFixed(2)})">
        <rect x="-236" y="-436" width="472" height="872" rx="60" fill="${mine ? col : '#1b1e19'}" stroke="${col}" stroke-width="16"/>
        <rect x="-70" y="-405" width="140" height="22" rx="11" fill="${mine ? '#06201c' : col}" opacity=".6"/>
        <text y="110" text-anchor="middle" font-size="300" font-weight="900" fill="${mine ? '#06201c' : col}">${i + 1}</text>
      </g>`;
    });
    return `<svg viewBox="${x0 - pad} ${y0 - pad} ${x1 - x0 + 2 * pad} ${y1 - y0 + 2 * pad}" role="img" aria-label="Posición de cada celular">${g}</svg>`;
  }

  // ---------------- Pista: precomputar gráficos ----------------
  function ensureTrack(spec) {
    // El servidor manda el plan de la pista (formación, trazado, amplitud):
    // con eso todos los celulares construyen exactamente la misma.
    const key = JSON.stringify(spec);
    if (track && trackKey === key) return;
    track = Track.build(spec);
    trackKey = key;
    const lanes = track.n;
    const band = lanes * LANE_GAP + 22;
    const offsetPath = (off) => {
      const p = new Path2D();
      for (let i = 0; i < track.N; i++) {
        const x = track.xs[i] + track.nx[i] * off, y = track.ys[i] + track.ny[i] * off;
        i ? p.lineTo(x, y) : p.moveTo(x, y);
      }
      p.closePath();
      return p;
    };
    // Zonas de peligro (curvas cerradas): bordillo rojo en ambos lados
    const danger = new Path2D();
    const K = 1 / 260;
    for (const side of [-1, 1]) {
      let open = false;
      for (let i = 0; i <= track.N; i++) {
        const j = i % track.N;
        const on = Math.abs(track.curv[j]) > K;
        const off = side * (band / 2 + 4);
        const x = track.xs[j] + track.nx[j] * off, y = track.ys[j] + track.ny[j] * off;
        if (on && !open) { danger.moveTo(x, y); open = true; }
        else if (on) danger.lineTo(x, y);
        else open = false;
      }
    }
    gfx = {
      band,
      center: offsetPath(0),
      edgeA: offsetPath(-band / 2),
      edgeB: offsetPath(band / 2),
      lanes: Array.from({ length: lanes }, (_, i) => offsetPath(Track.laneOffset(i, lanes))),
      danger,
    };
  }

  // ---------------- Canvas ----------------
  const canvas = $('#canvas');
  const ctx = canvas.getContext('2d');
  let cw = 0, ch = 0, dpr = 1, scale = 1, offX = 0, offY = 0;
  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 2.5);
    cw = canvas.clientWidth || innerWidth;
    ch = canvas.clientHeight || innerHeight;
    canvas.width = Math.round(cw * dpr);
    canvas.height = Math.round(ch * dpr);
    scale = Math.min(cw / BASE_W, ch / BASE_H);
    offX = (cw - BASE_W * scale) / 2;
    offY = (ch - BASE_H * scale) / 2;
  }
  addEventListener('resize', resize);
  addEventListener('orientationchange', () => setTimeout(resize, 200));

  // ---------------- Controles ----------------
  function setDown(d) {
    if (d === inputDown) return;
    inputDown = d;
    socket.emit('input', d);
  }
  const pointers = new Set();
  canvas.addEventListener('pointerdown', (e) => {
    e.preventDefault();
    Sound.unlock();
    pointers.add(e.pointerId);
    setDown(true);
  });
  const up = (e) => { pointers.delete(e.pointerId); setDown(pointers.size > 0); };
  addEventListener('pointerup', up);
  addEventListener('pointercancel', up);
  canvas.addEventListener('contextmenu', (e) => e.preventDefault());
  addEventListener('keydown', (e) => {
    if (e.code === 'Space' && room && room.phase !== 'lobby' && !e.repeat) { e.preventDefault(); Sound.unlock(); setDown(true); }
  });
  addEventListener('keyup', (e) => { if (e.code === 'Space') { e.preventDefault(); setDown(false); } });
  addEventListener('blur', () => { pointers.clear(); setDown(false); });
  document.addEventListener('visibilitychange', () => { if (document.hidden) { pointers.clear(); setDown(false); } });

  // ---------------- Snapshots ----------------
  socket.on('t', (s) => {
    snap = s; snapAt = performance.now();
    if (!track) return;
    s.c.forEach((c, i) => {
      const seq = c[6];
      if (prevSeq[i] !== undefined && seq !== prevSeq[i]) onCrash(i, c);
      prevSeq[i] = seq;
    });
  });

  function onCrash(i, c) {
    const lanes = room.screens.length;
    const p = Track.posAt(track, c[4], Track.laneOffset(i, lanes));
    const color = room.screens[i] ? room.screens[i].color : '#fff';
    for (let k = 0; k < 46; k++) {
      const a = p.a + (Math.random() - 0.5) * 2.2;
      const sp = 120 + Math.random() * 420;
      particles.push({
        x: p.x, y: p.y, vx: Math.cos(a) * sp, vy: Math.sin(a) * sp,
        life: 0, max: 0.35 + Math.random() * 0.5,
        color: Math.random() < 0.6 ? '#fff6c8' : color,
      });
    }
    const onMyScreen = onMine(p.x, p.y, 40);
    if (i === myIndex || onMyScreen) Sound.crash(i === myIndex ? 1 : 0.5);
    if (i === myIndex && navigator.vibrate) navigator.vibrate([60, 40, 120]);
  }

  // Estado interpolado de cada auto
  function carStates(now) {
    if (!snap) return null;
    const age = Math.min(0.1, (now - snapAt) / 1000);
    const racing = snap.ph === 'race';
    const L = track.length;
    const lanes = room.screens.length;
    return snap.c.map((c, i) => {
      const [u, v, lap, crashE, cu, cv, , place] = c;
      const off = Track.laneOffset(i, lanes);
      const color = room.screens[i] ? room.screens[i].color : '#fff';
      if (crashE >= 0) {
        const e = crashE + age;
        const p = Track.posAt(track, cu, off);
        const tau = 0.28;
        const dist = cv * tau * (1 - Math.exp(-e / tau));
        const drift = (1 - Math.exp(-e / 0.4)) * 60 * Math.sign(Track.curvatureAt(track, cu) || 1);
        // sale por la tangente y hacia el exterior de la curva
        const x = p.x + p.tx * dist - p.nx * drift;
        const y = p.y + p.ty * dist - p.ny * drift;
        const spin = (1 - Math.exp(-e / 0.35)) * (cv / 70) * (i % 2 ? 1 : -1);
        return { i, x, y, a: p.a + spin, v: 0, u, lap, crashed: true, crashE: e, place, color, off };
      }
      const ur = racing || place ? (u + v * age) % L : u;
      const p = Track.posAt(track, ur, off);
      return { i, x: p.x, y: p.y, a: p.a, v, u: ur, lap, crashed: false, place, color, off };
    });
  }

  // ---------------- Dibujo ----------------
  // La ventana de este celular en el mundo (posición y giro).
  function myPose() {
    return (track && track.screens[myIndex]) || { x: BASE_W / 2, y: BASE_H / 2, rot: 0 };
  }
  // ¿El punto del mundo cae en esta pantalla, con `m` de margen por fuera?
  function onMine(x, y, m) {
    return Track.inScreens([myPose()], x, y, -m);
  }

  // Cuadrícula de fondo, en las coordenadas de la pantalla (sin girar).
  function drawGrid() {
    const w = BASE_W / 2, h = BASE_H / 2;
    ctx.lineWidth = 1;
    ctx.strokeStyle = 'rgba(255,255,255,0.035)';
    ctx.beginPath();
    for (let x = -w; x <= w; x += 50) { ctx.moveTo(x, -h); ctx.lineTo(x, h); }
    for (let y = -h; y <= h; y += 50) { ctx.moveTo(-w, y); ctx.lineTo(w, y); }
    ctx.stroke();
  }

  function drawTrack() {
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';
    // asfalto
    ctx.strokeStyle = '#1b1b1b';
    ctx.lineWidth = gfx.band;
    ctx.stroke(gfx.center);
    // bordes
    ctx.strokeStyle = 'rgba(255,255,255,0.22)';
    ctx.lineWidth = 1.2;
    ctx.stroke(gfx.edgeA);
    ctx.stroke(gfx.edgeB);
    // bordillos de peligro
    ctx.save();
    ctx.setLineDash([8, 8]);
    ctx.strokeStyle = 'rgba(255,60,80,0.75)';
    ctx.lineWidth = 4;
    ctx.stroke(gfx.danger);
    ctx.restore();
    // carriles (ranura) blancos finos
    ctx.strokeStyle = 'rgba(255,255,255,0.7)';
    ctx.lineWidth = 1;
    for (const p of gfx.lanes) ctx.stroke(p);
    // línea de salida/meta a cuadros
    const s = Track.posAt(track, 0, 0);
    ctx.save();
    ctx.translate(s.x, s.y);
    ctx.rotate(s.a);
    const half = gfx.band / 2, sq = 5;
    for (let r = 0; r < 2; r++) {
      for (let k = -half, c = 0; k < half; k += sq, c++) {
        ctx.fillStyle = (c + r) % 2 ? '#e8e8e8' : '#222';
        ctx.fillRect(-sq + r * sq, k, sq, Math.min(sq, half - k));
      }
    }
    ctx.restore();
  }

  function drawTrail(c) {
    const len = Math.min(c.v * 0.34, 340);
    if (len < 6) return;
    const L = track.length;
    const segs = 14, stepLen = len / segs;
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    ctx.lineCap = 'round';
    ctx.strokeStyle = c.color;
    for (let pass = 0; pass < 2; pass++) {
      ctx.lineWidth = pass === 0 ? 9 : 2.6;
      for (let sgi = 0; sgi < segs; sgi++) {
        const t = (sgi + 1) / segs;
        ctx.globalAlpha = (pass === 0 ? 0.16 : 0.9) * t * t;
        ctx.beginPath();
        const ua = c.u - len + sgi * stepLen, ub = ua + stepLen;
        for (let uu = ua; uu <= ub + 0.01; uu += 4) {
          const p = Track.posAt(track, ((uu % L) + L) % L, c.off);
          uu === ua ? ctx.moveTo(p.x, p.y) : ctx.lineTo(p.x, p.y);
        }
        ctx.stroke();
      }
    }
    ctx.restore();
  }

  function drawCar(c, now) {
    if (c.crashed && c.crashE > room.crashTime - 0.5 && Math.floor(now / 80) % 2) return; // parpadeo al volver
    let danger = 0;
    if (!c.crashed && c.v > 0) {
      const kAhead = Track.maxCurvAhead(track, c.u, Math.max(20, c.v * 0.3));
      danger = Math.min(1, (c.v * c.v * kAhead) / room.phys.GRIP);
    }
    ctx.save();
    ctx.translate(c.x, c.y);
    ctx.rotate(c.a);
    ctx.shadowColor = c.color;
    ctx.shadowBlur = 16;
    ctx.fillStyle = c.color;
    roundRect(-12, -6, 24, 12, 4);
    ctx.fill();
    ctx.shadowBlur = 0;
    ctx.fillStyle = 'rgba(0,0,0,0.55)';
    roundRect(-4, -4, 9, 8, 2);
    ctx.fill();
    ctx.fillStyle = '#fff';
    ctx.fillRect(10, -4.5, 2.5, 2.5);
    ctx.fillRect(10, 2, 2.5, 2.5);
    if (danger > 0.8 && c.i === myIndex) {
      ctx.strokeStyle = `rgba(255,50,70,${0.4 + 0.6 * Math.abs(Math.sin(now / 60))})`;
      ctx.lineWidth = 2;
      roundRect(-16, -10, 32, 20, 7);
      ctx.stroke();
    }
    ctx.restore();
  }

  function roundRect(x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function drawParticles(dt) {
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    ctx.lineCap = 'round';
    particles = particles.filter((p) => (p.life += dt) < p.max);
    for (const p of particles) {
      p.vx *= 0.93; p.vy *= 0.93;
      p.x += p.vx * dt; p.y += p.vy * dt;
      const a = 1 - p.life / p.max;
      ctx.globalAlpha = a;
      ctx.strokeStyle = p.color;
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.moveTo(p.x, p.y);
      ctx.lineTo(p.x - p.vx * 0.03, p.y - p.vy * 0.03);
      ctx.stroke();
    }
    ctx.restore();
  }

  // Semáforo sincronizado (se dibuja en todas las pantallas)
  function drawLights() {
    if (!snap) return;
    let reds = 0, green = false;
    if (snap.ph === 'countdown') reds = Math.min(3, Math.floor(snap.pt) + 1);
    else if (snap.ph === 'race' && snap.pt < 1.2) green = true;
    else return;

    const key = green ? 9 : reds;
    if (key !== lastLights) {
      lastLights = key;
      Sound.beep(green ? 880 : 440, green ? 0.45 : 0.18);
    }
    const r = Math.min(cw, ch) * 0.075;
    const gap = r * 0.6;
    const w = 3 * 2 * r + 4 * gap, h = 2 * r + 2 * gap;
    const x0 = (cw - w) / 2, y0 = ch * 0.38 - h / 2;
    ctx.fillStyle = '#0a0a0a';
    ctx.strokeStyle = '#333';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.roundRect ? ctx.roundRect(x0, y0, w, h, r * 0.6) : ctx.rect(x0, y0, w, h);
    ctx.fill(); ctx.stroke();
    for (let k = 0; k < 3; k++) {
      const cx = x0 + gap + r + k * (2 * r + gap), cy = y0 + h / 2;
      const on = green || k < reds;
      const col = green ? '#3dff7a' : '#ff2a3d';
      ctx.beginPath();
      ctx.arc(cx, cy, r, 0, Math.PI * 2);
      ctx.fillStyle = on ? col : '#1f1f1f';
      ctx.shadowColor = col;
      ctx.shadowBlur = on ? 30 : 0;
      ctx.fill();
      ctx.shadowBlur = 0;
    }
    if (green) {
      ctx.fillStyle = '#3dff7a';
      ctx.font = `900 ${Math.round(r * 1.3)}px system-ui, sans-serif`;
      ctx.textAlign = 'center';
      ctx.fillText('¡YA!', cw / 2, y0 + h + r * 1.6);
    } else if (room && room.trackName) {
      // Durante el semáforo: qué pista toca y en qué carrera va el torneo.
      ctx.textAlign = 'center';
      ctx.fillStyle = '#5cc9b8';
      ctx.font = `900 ${Math.round(r * 0.9)}px system-ui, sans-serif`;
      ctx.fillText(room.trackName.toUpperCase(), cw / 2, y0 + h + r * 1.4);
      ctx.fillStyle = 'rgba(255,255,255,0.55)';
      ctx.font = `700 ${Math.round(r * 0.45)}px system-ui, sans-serif`;
      ctx.fillText(`CARRERA ${room.raceNo} · PISTA ${room.layout + 1} DE ${Track.NAMES.length}`, cw / 2, y0 + h + r * 2.3);
    }
  }

  function standings(cs) {
    const L = track.length;
    return cs.slice().sort((A, B) => {
      if (A.place && B.place) return A.place - B.place;
      if (A.place) return -1;
      if (B.place) return 1;
      return B.lap + B.u / L - (A.lap + A.u / L);
    });
  }

  function drawHUD(cs, now) {
    const me = cs && cs[myIndex];
    const myColor = room.screens[myIndex] ? room.screens[myIndex].color : '#fff';
    const pad = 14;
    ctx.textBaseline = 'top';

    // Número de pantalla (siempre visible y discreto)
    ctx.textAlign = 'right';
    ctx.fillStyle = 'rgba(255,255,255,0.28)';
    ctx.font = '700 12px system-ui, sans-serif';
    ctx.fillText(`PANTALLA ${myIndex + 1}/${room.screens.length}`, cw - 14, pad);

    if (!me) return;
    const pos = standings(cs).findIndex((c) => c.i === myIndex) + 1;
    const lap = Math.min(room.laps, me.lap + 1);

    ctx.textAlign = 'left';
    ctx.fillStyle = myColor;
    ctx.shadowColor = myColor;
    ctx.shadowBlur = 10;
    ctx.font = '900 22px system-ui, sans-serif';
    ctx.fillText(me.place ? 'META' : `VUELTA ${lap}/${room.laps}`, 14, pad);
    ctx.shadowBlur = 0;
    ctx.fillStyle = '#cfcfcf';
    ctx.font = '700 15px system-ui, sans-serif';
    ctx.fillText(`Posición ${pos}º de ${cs.length}`, 14, pad + 28);
    if (snap && snap.ph === 'race') ctx.fillText(fmtTime(snap.rt + Math.min(0.1, (now - snapAt) / 1000)), 14, pad + 48);

    // velocímetro
    const vRatio = Math.min(1, me.v / room.phys.VMAX);
    const bw = Math.min(160, cw * 0.4);
    ctx.fillStyle = '#222';
    ctx.fillRect(cw - 14 - bw, pad + 22, bw, 6);
    ctx.fillStyle = myColor;
    ctx.fillRect(cw - 14 - bw, pad + 22, bw * vRatio, 6);

    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    if (me.crashed) {
      const left = Math.max(0, room.crashTime - me.crashE);
      ctx.fillStyle = '#ff3a4f';
      ctx.font = '900 30px system-ui, sans-serif';
      ctx.fillText('¡DESCARRILASTE!', cw / 2, ch * 0.62);
      ctx.font = '700 16px system-ui, sans-serif';
      ctx.fillStyle = '#ffb3bd';
      ctx.fillText(`Volviendo al carril en ${left.toFixed(1)} s`, cw / 2, ch * 0.62 + 32);
    } else if (me.place) {
      ctx.fillStyle = myColor;
      ctx.font = '900 34px system-ui, sans-serif';
      ctx.fillText(`¡${me.place}º LUGAR!`, cw / 2, ch * 0.62);
    } else if (snap && (snap.ph === 'countdown' || snap.rt < 4)) {
      ctx.fillStyle = 'rgba(255,255,255,0.6)';
      ctx.font = '600 15px system-ui, sans-serif';
      ctx.fillText('Mantén presionada la pantalla para acelerar · suelta para frenar', cw / 2, ch * 0.88, cw - 28);
    }
  }

  function fmtTime(t) {
    const m = Math.floor(t / 60), s = t - m * 60;
    return `${m}:${s.toFixed(2).padStart(5, '0')}`;
  }

  // ---------------- Bucle de render ----------------
  let lastFrame = performance.now();
  function frame(now) {
    requestAnimationFrame(frame);
    const dt = Math.min(0.05, (now - lastFrame) / 1000);
    lastFrame = now;
    if (view !== 'game' || !track || !room) { Sound.silence(); return; }

    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.fillStyle = '#121212';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    const s = scale * dpr;
    // Centro de la pantalla → girar al revés que la ventana → ir a su centro
    // en el mundo. En la fila no hay giro; en el círculo, cada uno el suyo.
    const pose = myPose();
    ctx.setTransform(s, 0, 0, s, (offX + (BASE_W * scale) / 2) * dpr, (offY + (BASE_H * scale) / 2) * dpr);
    ctx.save();
    ctx.beginPath();
    ctx.rect(-BASE_W / 2, -BASE_H / 2, BASE_W, BASE_H);
    ctx.clip();
    drawGrid();
    ctx.rotate(-pose.rot);
    ctx.translate(-pose.x, -pose.y);
    drawTrack();
    const cs = carStates(now);
    if (cs) {
      for (const c of cs) if (!c.crashed) drawTrail(c);
      for (const c of cs) drawCar(c, now);
    }
    drawParticles(dt);
    ctx.restore();

    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    drawLights();
    drawHUD(cs, now);

    // Audio: motor de cada auto
    if (cs && room.phase !== 'results') {
      for (const c of cs) {
        const onScreen = onMine(c.x, c.y, 60);
        const g = c.crashed ? 0 : c.i === myIndex ? 0.11 : onScreen ? 0.05 : 0;
        Sound.engine(c.i, c.v / room.phys.VMAX, g);
      }
    } else Sound.silence();
  }
  requestAnimationFrame(frame);

  // ---------------- Podio ----------------
  socket.on('results', (ranking) => {
    const meRank = ranking.findIndex((r) => r.index === myIndex) + 1;
    $('#podium-title').textContent = meRank === 1 ? '¡Ganaste! 🏆' : `Llegaste ${meRank}º`;
    if (room && room.trackName) $('#podium-label').textContent = `Carrera ${room.raceNo} · ${room.trackName}`;
    // La revancha es la siguiente del torneo, en otra pista.
    $('#btn-rematch').textContent = 'Siguiente carrera';
    const order = [1, 0, 2]; // 2º · 1º · 3º
    const heights = ['100%', '72%', '52%'];
    $('#podium-steps').innerHTML = order
      .filter((k) => ranking[k])
      .map((k) => {
        const r = ranking[k];
        return `<div class="step" style="--c:${r.color};height:${heights[k]};animation-delay:${0.15 * (2 - k)}s">
          <div class="car"></div><div class="pos">${k + 1}</div><div class="nm">Pantalla ${r.index + 1}</div></div>`;
      }).join('');
    $('#podium-list').innerHTML = ranking.map((r, k) =>
      `<li style="--c:${r.color}"><span>${k + 1}. <b>${r.colorName}</b> · Pantalla ${r.index + 1}</span>
       <span>${r.finished ? fmtTime(r.time) : `${r.laps}/${room.laps} vueltas`}</span></li>`).join('');
    $('#podium').classList.remove('hidden');
    Sound.fanfare(meRank === 1);
  });

  // ---------------- Sonido (Web Audio, todo sintetizado) ----------------
  const Sound = {
    ctx: null, master: null, engines: [],
    unlock() {
      if (!this.ctx) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        this.ctx = new AC();
        this.master = this.ctx.createGain();
        this.master.gain.value = 0.8;
        const comp = this.ctx.createDynamicsCompressor();
        this.master.connect(comp);
        comp.connect(this.ctx.destination);
      }
      if (this.ctx.state === 'suspended') this.ctx.resume();
    },
    makeEngine() {
      const c = this.ctx;
      const o1 = c.createOscillator(), o2 = c.createOscillator();
      o1.type = 'sawtooth'; o2.type = 'square';
      const f = c.createBiquadFilter();
      f.type = 'lowpass'; f.Q.value = 5; f.frequency.value = 300;
      const g = c.createGain(); g.gain.value = 0;
      const g2 = c.createGain(); g2.gain.value = 0.5;
      o1.connect(f); o2.connect(g2); g2.connect(f); f.connect(g); g.connect(this.master);
      o1.frequency.value = 50; o2.frequency.value = 25;
      o1.start(); o2.start();
      return { o1, o2, f, g };
    },
    engine(i, ratio, gain) {
      if (!this.ctx) return;
      while (this.engines.length <= i) this.engines.push(this.makeEngine());
      const e = this.engines[i], t = this.ctx.currentTime;
      const freq = 45 + ratio * 250 + (i * 3);
      e.o1.frequency.setTargetAtTime(freq, t, 0.06);
      e.o2.frequency.setTargetAtTime(freq * 0.502, t, 0.06);
      e.f.frequency.setTargetAtTime(250 + ratio * 2600, t, 0.08);
      e.g.gain.setTargetAtTime(gain * (0.35 + 0.65 * Math.min(1, ratio * 3)), t, 0.08);
    },
    silence() {
      if (!this.ctx) return;
      const t = this.ctx.currentTime;
      for (const e of this.engines) e.g.gain.setTargetAtTime(0, t, 0.05);
    },
    beep(freq, dur) {
      if (!this.ctx) return;
      const c = this.ctx, t = c.currentTime;
      const o = c.createOscillator(), g = c.createGain();
      o.type = 'square'; o.frequency.value = freq;
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(0.15, t + 0.01);
      g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
      o.connect(g); g.connect(this.master);
      o.start(t); o.stop(t + dur + 0.05);
    },
    crash(vol) {
      if (!this.ctx) return;
      const c = this.ctx, t = c.currentTime, len = 0.6;
      const buf = c.createBuffer(1, c.sampleRate * len, c.sampleRate);
      const d = buf.getChannelData(0);
      for (let i = 0; i < d.length; i++) d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / d.length, 2);
      const src = c.createBufferSource(); src.buffer = buf;
      const bp = c.createBiquadFilter(); bp.type = 'bandpass'; bp.frequency.value = 2400; bp.Q.value = 0.8;
      bp.frequency.exponentialRampToValueAtTime(400, t + len);
      const g = c.createGain(); g.gain.value = 0.35 * vol;
      src.connect(bp); bp.connect(g); g.connect(this.master);
      src.start(t);
    },
    fanfare(win) {
      if (!this.ctx) return;
      const notes = win ? [523, 659, 784, 1047] : [440, 392, 330];
      notes.forEach((n, k) => setTimeout(() => this.beep(n, 0.22), k * 150));
    },
  };
})();
