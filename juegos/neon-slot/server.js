// NEON SLOT — servidor autoritativo (Express + Socket.io, física a 60 Hz)
const express = require('express');
const http = require('http');
const os = require('os');
const dgram = require('dgram');
const path = require('path');
const fs = require('fs');
const { Server } = require('socket.io');
const Track = require('./public/shared/track.js');

const PORT = Number(process.env.PORT) || 3000;
const HOST = process.env.HOST || '0.0.0.0'; // con túnel: HOST=127.0.0.1
const TICK_HZ = 60;
const MAX_SCREENS = 5;
const LAPS = Number(process.env.VUELTAS) || 3;
const CRASH_TIME = 1.5;        // penalización por descarrilar (s)
const COUNTDOWN = 3;           // segundos de semáforo
const FINISH_GRACE = 15;       // s tras el ganador antes de cerrar la carrera
const MAX_ROOMS = Number(process.env.MAX_SALAS) || 200;

// Dónde vive el juego dentro del sitio. En fabOS, nginx reenvía
// /juegos/neon-slot/ a este proceso sin quitar el prefijo, así que el juego
// tiene que saber que está ahí: los archivos y el socket cuelgan de esa ruta.
// Vacío = en la raíz, como al correrlo suelto en un computador.
const BASE = ('/' + (process.env.BASE_PATH || '').replace(/^\/+|\/+$/g, '')).replace(/^\/$/, '');

// Física del slot car (unidades de mundo / s)
const PHYS = {
  VMAX: 950,    // velocidad punta
  ACCEL: 1150,  // empuje del motor a velocidad 0
  BRAKE: 1400,  // frenada al soltar
  GRIP: 1500,   // aceleración lateral máxima (v² · curvatura) antes de salirse
  GRACE: 0.05,  // segundos tolerados por encima del límite
};

const COLORS = [
  { hex: '#00f0ff', name: 'Cian' },
  { hex: '#ff2bd6', name: 'Magenta' },
  { hex: '#9dff00', name: 'Lima' },
  { hex: '#ff8a00', name: 'Naranja' },
  { hex: '#fff200', name: 'Amarillo' },
];

const app = express();
app.disable('x-powered-by');
// Para que nginx (o quien mire) sepa si el juego está vivo.
app.get(BASE + '/salud', (req, res) => res.json({ ok: true, salas: rooms.size }));
// /juegos/neon-slot sin barra: los archivos se piden en relativo y sin la
// barra el navegador los buscaría un nivel más arriba.
// Comparación exacta: Express no distingue la barra final y una ruta
// app.get(BASE) también atraparía BASE + '/', redirigiendo en bucle.
if (BASE) app.use((req, res, next) => {
  const i = req.originalUrl.indexOf('?');
  const ruta = i < 0 ? req.originalUrl : req.originalUrl.slice(0, i);
  if (ruta !== BASE) return next();
  res.redirect(301, BASE + '/' + (i < 0 ? '' : req.originalUrl.slice(i)));
});
// La página, con la versión en la dirección de cada archivo. Cloudflare deja
// los .js cuatro horas en el navegador: sin esto, tras actualizar el juego un
// celular podía dibujar la pista vieja mientras el servidor corría la nueva.
const PUBLIC = path.join(__dirname, 'public');
const ASSETS = ['style.css', 'shared/track.js', 'app.js'];
const VERSION = require('crypto').createHash('sha1')
  .update(ASSETS.map((f) => fs.readFileSync(path.join(PUBLIC, f))).join('\n'))
  .digest('hex').slice(0, 10);
const INDEX = ASSETS.reduce(
  (html, f) => html.replace(new RegExp(`(href|src)="${f.replace('.', '\\.')}"`), `$1="${f}?v=${VERSION}"`),
  fs.readFileSync(path.join(PUBLIC, 'index.html'), 'utf8'),
);
app.get([BASE + '/', BASE + '/index.html'], (req, res) => {
  res.set('Cache-Control', 'no-cache').type('html').send(INDEX);
});
app.use(BASE || '/', express.static(PUBLIC, { index: false }));
const server = http.createServer(app);
// Mensajes diminutos: el cliente solo manda «acelero / suelto» y códigos de sala.
const io = new Server(server, { path: BASE + '/socket.io', maxHttpBufferSize: 1e4 });

/** @type {Map<string, any>} */
const rooms = new Map();

function makeCode() {
  const A = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // sin I ni O para evitar confusiones
  let code;
  do {
    code = Array.from({ length: 4 }, () => A[Math.floor(Math.random() * A.length)]).join('');
  } while (rooms.has(code));
  return code;
}

function freeColor(room) {
  const used = new Set(room.members.map((m) => m.color));
  for (let i = 0; i < COLORS.length; i++) if (!used.has(i)) return i;
  return 0;
}

function publicRoom(room) {
  return {
    code: room.code,
    phase: room.phase,
    n: room.track ? room.track.n : room.members.length,
    formation: room.formation,
    // Lo justo para que cada celular construya la misma pista (ver Track.plan)
    spec: room.track ? room.spec : null,
    layout: room.track ? room.track.layout : null,
    trackName: room.track ? room.track.name : null,
    raceNo: room.raceNo || 0,
    laps: LAPS,
    crashTime: CRASH_TIME,
    phys: { VMAX: PHYS.VMAX, GRIP: PHYS.GRIP },
    screens: room.members.map((m, i) => ({
      id: m.id,
      index: i,
      color: COLORS[m.color].hex,
      colorName: COLORS[m.color].name,
    })),
  };
}

function emitRoom(room) {
  io.to(room.code).emit('room', publicRoom(room));
}

// La siguiente pista de la sala. Una bolsa barajada con los cinco trazados:
// en un torneo (revancha tras revancha) no se repite ninguno hasta haber
// corrido todos, y al rebarajar se evita que el primero de la bolsa nueva sea
// el último que se corrió.
function nextLayout(room) {
  if (!room.bag || room.bag.length === 0) {
    const bag = Track.NAMES.map((_, i) => i);
    for (let i = bag.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [bag[i], bag[j]] = [bag[j], bag[i]];
    }
    if (bag.length > 1 && bag[bag.length - 1] === room.lastLayout) {
      [bag[0], bag[bag.length - 1]] = [bag[bag.length - 1], bag[0]];
    }
    room.bag = bag;
  }
  room.lastLayout = room.bag.pop();
  return room.lastLayout;
}

function startCountdown(room) {
  const n = room.members.length;
  if (n < 1) return;
  // La formación puede haber dejado de valer si alguien se fue: vuelve a la fila.
  if (!Track.allowed(room.formation, n)) room.formation = 'fila';
  room.spec = Track.plan(room.formation, n, nextLayout(room));
  room.track = Track.build(room.spec);
  room.cars = room.members.map((m, i) => ({
    id: m.id, lane: i, u: 0, v: 0, lap: 0, over: 0,
    crash: 0, cu: 0, cv: 0, seq: 0, finished: false, time: null, place: 0,
  }));
  room.members.forEach((m) => (m.down = false));
  room.raceNo = (room.raceNo || 0) + 1;
  room.phase = 'countdown';
  room.phaseT = 0;
  room.raceT = 0;
  room.firstFinish = null;
  room.finishCount = 0;
  emitRoom(room);
}

function toLobby(room, notice) {
  room.phase = 'lobby';
  room.track = null;
  room.cars = [];
  emitRoom(room);
  if (notice) io.to(room.code).emit('notice', notice);
}

function finishRace(room) {
  room.phase = 'results';
  const L = room.track.length;
  const ranking = room.cars
    .map((c, i) => ({ c, i }))
    .sort((A, B) => {
      if (A.c.finished && B.c.finished) return A.c.place - B.c.place;
      if (A.c.finished) return -1;
      if (B.c.finished) return 1;
      return B.c.lap + B.c.u / L - (A.c.lap + A.c.u / L);
    })
    .map(({ c, i }) => {
      const m = room.members[i];
      return {
        index: i,
        color: COLORS[m.color].hex,
        colorName: COLORS[m.color].name,
        finished: c.finished,
        time: c.time,
        laps: c.lap,
      };
    });
  emitRoom(room);
  io.to(room.code).emit('results', ranking);
}

function stepRoom(room, dt) {
  if (room.phase === 'countdown') {
    room.phaseT += dt;
    if (room.phaseT >= COUNTDOWN) {
      room.phase = 'race';
      room.phaseT = 0;
      emitRoom(room);
    }
    return;
  }
  if (room.phase !== 'race') return;

  room.phaseT += dt;
  room.raceT += dt;
  const track = room.track;
  const L = track.length;

  room.cars.forEach((car, i) => {
    const member = room.members[i];
    if (car.finished) { // vuelta de honor: se detiene suavemente
      car.v = Math.max(0, car.v - 500 * dt);
      car.u = (car.u + car.v * dt) % L;
      return;
    }
    if (car.crash > 0) {
      car.crash -= dt;
      if (car.crash <= 0) { car.crash = 0; car.v = 0; car.over = 0; }
      return;
    }
    if (member && member.down) car.v += PHYS.ACCEL * (1 - car.v / PHYS.VMAX) * dt;
    else car.v = Math.max(0, car.v - PHYS.BRAKE * dt);

    const lateral = car.v * car.v * Math.abs(Track.curvatureAt(track, car.u));
    if (lateral > PHYS.GRIP) {
      car.over += dt;
      if (car.over > PHYS.GRACE) {
        car.crash = CRASH_TIME;
        car.cu = car.u;
        car.cv = car.v;
        car.seq++;
        car.v = 0;
        return;
      }
    } else car.over = 0;

    car.u += car.v * dt;
    if (car.u >= L) {
      car.u -= L;
      car.lap++;
      if (car.lap >= LAPS) {
        car.finished = true;
        car.time = room.raceT;
        car.place = ++room.finishCount;
        if (room.firstFinish === null) room.firstFinish = room.raceT;
      }
    }
  });

  const allDone = room.cars.every((c) => c.finished);
  if (allDone || (room.firstFinish !== null && room.raceT - room.firstFinish > FINISH_GRACE)) {
    finishRace(room);
  }
}

function snapshot(room) {
  return {
    ph: room.phase,
    pt: +room.phaseT.toFixed(3),
    rt: +room.raceT.toFixed(2),
    // [u, v, vuelta, tiempoDesdeChoque(-1 si no), uChoque, vChoque, seqChoque, puesto]
    c: room.cars.map((c) => [
      +c.u.toFixed(1), +c.v.toFixed(1), c.lap,
      c.crash > 0 ? +(CRASH_TIME - c.crash).toFixed(3) : -1,
      +c.cu.toFixed(1), +c.cv.toFixed(1), c.seq, c.place,
    ]),
  };
}

// Bucle de física a 60 Hz con paso fijo
let last = process.hrtime.bigint();
let acc = 0;
const STEP = 1 / TICK_HZ;
setInterval(() => {
  const now = process.hrtime.bigint();
  acc += Number(now - last) / 1e9;
  last = now;
  if (acc > 0.25) acc = 0.25;
  let stepped = false;
  while (acc >= STEP) {
    for (const room of rooms.values()) stepRoom(room, STEP);
    acc -= STEP;
    stepped = true;
  }
  if (!stepped) return;
  for (const room of rooms.values()) {
    if (room.phase === 'countdown' || room.phase === 'race') {
      io.to(room.code).volatile.emit('t', snapshot(room));
    }
  }
}, 1000 / TICK_HZ / 2);

io.on('connection', (socket) => {
  let room = null;
  // Un cliente cualquiera puede mandar lo que quiera en lugar de la función de
  // respuesta; llamarla sin comprobar lanzaba una excepción que tumbaba el
  // proceso y, con él, todas las salas de todos.
  const reply = (cb, data) => { if (typeof cb === 'function') cb(data); };

  function joinRoom(r) {
    room = r;
    socket.join(r.code);
    r.members.push({ id: socket.id, color: freeColor(r), down: false });
    emitRoom(r);
  }

  socket.on('create', (cb) => {
    if (room) return reply(cb, { ok: false, error: 'Ya estás en una pista' });
    if (rooms.size >= MAX_ROOMS) return reply(cb, { ok: false, error: 'Hay demasiadas pistas abiertas, prueba en un momento' });
    const r = { code: makeCode(), formation: 'fila', members: [], phase: 'lobby', track: null, cars: [], phaseT: 0, raceT: 0 };
    rooms.set(r.code, r);
    joinRoom(r);
    reply(cb, { ok: true, code: r.code });
  });

  socket.on('join', (code, cb) => {
    code = String(code || '').trim().toUpperCase().slice(0, 4);
    const r = rooms.get(code);
    if (room) return reply(cb, { ok: false, error: 'Ya estás en una pista' });
    if (!r) return reply(cb, { ok: false, error: 'No existe una pista con ese código' });
    if (r.members.length >= MAX_SCREENS) return reply(cb, { ok: false, error: 'La pista ya tiene 5 pantallas' });
    if (r.phase !== 'lobby') return reply(cb, { ok: false, error: 'Hay una carrera en curso, espera a que termine' });
    joinRoom(r);
    reply(cb, { ok: true, code: r.code });
  });

  // Cómo se colocan los celulares. Cualquiera de la sala puede cambiarla en el
  // lobby; solo se aceptan las que admiten el número de pantallas actual.
  socket.on('formation', (id) => {
    if (!room || room.phase !== 'lobby') return;
    id = String(id || '');
    if (!Track.allowed(id, room.members.length)) return;
    room.formation = id;
    emitRoom(room);
  });

  socket.on('start', () => {
    if (!room || room.phase !== 'lobby') return;
    const f = Track.formation(room.formation);
    if (!Track.allowed(room.formation, room.members.length)) {
      const need = f.min === f.max ? f.min : `${f.min} a ${f.max}`;
      socket.emit('notice', `${f.name} necesita ${need} celulares. Elige otra formación o suma pantallas.`);
      return;
    }
    startCountdown(room);
  });

  socket.on('rematch', () => {
    if (room && room.phase === 'results') startCountdown(room);
  });

  socket.on('lobby', () => {
    if (room && room.phase === 'results') toLobby(room);
  });

  socket.on('input', (down) => {
    if (!room) return;
    const m = room.members.find((x) => x.id === socket.id);
    if (m) m.down = !!down;
  });

  socket.on('disconnect', () => {
    if (!room) return;
    const r = room;
    r.members = r.members.filter((m) => m.id !== socket.id);
    if (r.members.length === 0) { rooms.delete(r.code); return; }
    if (r.phase === 'lobby') emitRoom(r);
    else toLobby(r, 'Una pantalla se desconectó. La pista se reorganizó: revisa el nuevo orden.');
  });
});

function localIPs() {
  // En Android/Termux recientes os.networkInterfaces() puede lanzar EACCES
  try {
    const out = [];
    for (const list of Object.values(os.networkInterfaces())) {
      for (const ni of list || []) {
        if ((ni.family === 'IPv4' || ni.family === 4) && !ni.internal) out.push(ni.address);
      }
    }
    return out;
  } catch (e) {
    return [];
  }
}

// Plan B: preguntar al sistema qué IP usaría para salir a la red (no envía datos)
function guessIP(cb) {
  let done = false;
  const finish = (ip) => { if (!done) { done = true; cb(ip); } };
  try {
    const s = dgram.createSocket('udp4');
    s.on('error', () => { try { s.close(); } catch (e) {} finish(null); });
    s.connect(80, '10.255.255.255', () => {
      let ip = null;
      try { ip = s.address().address; } catch (e) {}
      try { s.close(); } catch (e) {}
      finish(ip && ip !== '0.0.0.0' ? ip : null);
    });
    setTimeout(() => finish(null), 1500);
  } catch (e) {
    finish(null);
  }
}

server.listen(PORT, HOST, () => {
  const print = (ips) => {
    console.log('\n  ⚡ NEON SLOT listo\n');
    console.log(`  En este equipo:   http://localhost:${PORT}${BASE}/`);
    if (ips.length) {
      for (const ip of ips) console.log(`  Desde tu Wi-Fi:   http://${ip}:${PORT}${BASE}/`);
    } else {
      console.log('  No pude leer la IP automáticamente.');
      console.log('  Búscala en Ajustes > Wi-Fi (o Zona Wi-Fi) > Detalles, y usa http://ESA-IP:' + PORT);
    }
    console.log('\n  Abre esa dirección en cada celular conectado a la misma red.\n');
  };
  const ips = localIPs();
  if (ips.length) print(ips);
  else guessIP((ip) => print(ip ? [ip] : []));
});
