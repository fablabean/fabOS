/*
 * Geometría de pista compartida (servidor + navegador).
 * El circuito se genera de forma determinista a partir del número de pantallas
 * y del trazado elegido, así el servidor y todos los clientes calculan
 * exactamente la misma pista.
 *
 * Los cinco trazados parten del mismo óvalo («squircle») y solo deforman sus
 * rectas de arriba y de abajo, siempre HACIA DENTRO: así ninguno se sale de la
 * pantalla, ninguno se cruza consigo mismo, todos recorren todas las pantallas
 * y la salida queda siempre en la recta de abajo de la Pantalla 1.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.Track = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  const BASE_W = 500;   // ancho lógico de una pantalla (unidades de mundo)
  const BASE_H = 900;   // alto lógico de una pantalla
  const LANE_GAP = 22;  // separación entre carriles
  const DS = 2;         // resolución de muestreo de la pista

  const smoothstep = (e0, e1, x) => {
    const t = Math.min(1, Math.max(0, (x - e0) / (e1 - e0)));
    return t * t * (3 - 2 * t);
  };

  // Cuánto se hunde hacia dentro cada recta en el punto x (0 = nada).
  // `u` va de 0 (extremo izquierdo) a 1 (derecho); `b` es el semialto.
  const LAYOUTS = [
    {
      name: 'Óvalo',      // el clásico: rectas con ondulación suave
      top: (u, x, g) => g.n === 1 ? 0 : 80 * (0.5 - 0.5 * Math.cos((x / (BASE_W * 2)) * 2 * Math.PI)),
      bot: (u, x, g) => g.n === 1 ? 0 : 80 * (0.5 - 0.5 * Math.cos((x / (BASE_W * 2)) * 2 * Math.PI + Math.PI)),
    },
    // Los demás comprimen en vertical toda la mitad de arriba o de abajo
    // (`squash`): del todo en la recta, nada en la línea del centro. Así las
    // curvas de los extremos se estiran con la recta en vez de quedar con un
    // codo donde termina la deformación. Con una sola pantalla (310 de ancho)
    // todo se suaviza (`g.k`), o las curvas serían imposibles de tomar.
    {
      name: 'Riñón',      // la recta de arriba se hunde en el medio
      squash: true,
      top: (u, x, g) => (g.n === 1 ? 0.5 : 0.8) * g.k * g.b * Math.pow(Math.sin(Math.PI * u), 2),
      bot: () => 0,
    },
    {
      name: 'Hueso',      // estrangulada por arriba y por abajo
      squash: true,
      top: (u, x, g) => (g.n === 1 ? 0.32 : 0.48) * g.k * g.b * Math.pow(Math.sin(Math.PI * u), 2),
      bot: (u, x, g) => (g.n === 1 ? 0.32 : 0.48) * g.k * g.b * Math.pow(Math.sin(Math.PI * u), 2),
    },
    {
      name: 'Serpiente',  // un lomo por pantalla, arriba y abajo desfasados
      squash: true,
      top: (u, x, g) => g.amp * (0.5 - 0.5 * Math.cos(2 * Math.PI * u * g.waves)),
      bot: (u, x, g) => g.amp * (0.5 - 0.5 * Math.cos(2 * Math.PI * u * g.waves + Math.PI)),
    },
    {
      name: 'Escalón',    // la pista baja en diagonal de izquierda a derecha
      squash: true,
      round: 0.8,         // dos esquinas quedan aplastadas: van más redondas
      // Con 4 o 5 pantallas el óvalo es tan alargado que aplastar media punta
      // la afila: ahí el escalón es algo más bajo.
      top: (u, x, g) => 0.42 * g.k * (g.n >= 4 ? 0.7 : 1) * g.b * smoothstep(0.2, 0.8, u),
      bot: (u, x, g) => 0.42 * g.k * (g.n >= 4 ? 0.7 : 1) * g.b * (1 - smoothstep(0.2, 0.8, u)),
    },
  ];

  function buildFila(n, layout) {
    n = Math.max(1, Math.min(5, n | 0));
    layout = ((layout | 0) % LAYOUTS.length + LAYOUTS.length) % LAYOUTS.length;
    const L = LAYOUTS[layout];
    const W = n * BASE_W, H = BASE_H, cx = W / 2, cy = H / 2;
    const a = W / 2 - 95, b = H / 2 - 120;
    // "squircle": más cuadrado con más pantallas. Los trazados que comprimen
    // llevan las esquinas más redondas: al aplastarlas se cierran.
    const e = L.squash ? (n === 1 ? 0.8 : (L.round || 0.62)) : 2 / (n === 1 ? 3 : 4);
    // Serpiente: un lomo por pantalla (dos con una sola), sin curvas imposibles
    const g = { n, b, k: n === 1 ? 0.45 : 1, waves: n, amp: n === 1 ? 55 : 90 };
    // Las curvas de los extremos no se deforman: así no se cierran de más
    const EDGE = Math.min(BASE_W * 0.75, a * 0.6);

    // 1) Curva paramétrica densa
    const M = 40000;
    const rx = new Float64Array(M), ry = new Float64Array(M);
    for (let i = 0; i < M; i++) {
      const t = (i / M) * Math.PI * 2, c = Math.cos(t), s = Math.sin(t);
      const x = cx + a * Math.sign(c) * Math.pow(Math.abs(c), e);
      let y = cy + b * Math.sign(s) * Math.pow(Math.abs(s), e);
      if (L.squash) {
        const u = (x - (cx - a)) / (2 * a);
        const w = Math.abs(y - cy) / b;
        const dip = s > 0 ? L.bot(u, x - (cx - a), g) : L.top(u, x - (cx - a), g);
        y -= Math.sign(s) * dip * w; // siempre hacia dentro
      }
      const side = L.squash ? 0 : smoothstep(b * 0.8, b * 0.97, Math.abs(y - cy));
      if (side > 0) {
        const edge = smoothstep(0, EDGE, Math.min(x - (cx - a), cx + a - x));
        const u = (x - (cx - a)) / (2 * a);
        const dip = s > 0 ? L.bot(u, x - (cx - a), g) : L.top(u, x - (cx - a), g);
        y -= Math.sign(s) * dip * side * edge; // siempre hacia dentro
      }
      rx[i] = x; ry[i] = y;
    }

    return Object.assign(finalize(rx, ry, M, (xs, ys, N) => {
      // Línea de salida: recta inferior, en el centro de la Pantalla 1, sentido →
      let best = 0, bestD = Infinity;
      for (let j = 0; j < N; j++) {
        if (ys[j] < cy) continue;
        const d = Math.abs(xs[j] - BASE_W * 0.5);
        if (d < bestD) { bestD = d; best = j; }
      }
      const dir = xs[(best + 1) % N] - xs[best];
      return { best, forward: dir >= 0 };
    }), { f: 'fila', n, layout, amp: 0, name: L.name, W, H });
  }

  // Pasos comunes a todas las formaciones: re-muestreo uniforme por longitud
  // de arco, salida, tangentes, normales y curvatura suavizada. `pick` elige
  // el punto de salida y el sentido de la carrera.
  function finalize(rx, ry, M, pick) {
    // 2) Re-muestreo uniforme por longitud de arco
    const cum = new Float64Array(M + 1);
    for (let i = 0; i < M; i++) {
      const j = (i + 1) % M;
      cum[i + 1] = cum[i] + Math.hypot(rx[j] - rx[i], ry[j] - ry[i]);
    }
    const rawL = cum[M];
    const N = Math.round(rawL / DS);
    const step = rawL / N;
    let xs = new Float64Array(N), ys = new Float64Array(N);
    let k = 0;
    for (let j = 0; j < N; j++) {
      const d = j * step;
      while (cum[k + 1] < d) k++;
      const f = (d - cum[k]) / (cum[k + 1] - cum[k] || 1);
      const k2 = (k + 1) % M;
      xs[j] = rx[k] + (rx[k2] - rx[k]) * f;
      ys[j] = ry[k] + (ry[k2] - ry[k]) * f;
    }

    // 3) Dónde arranca y en qué sentido: lo decide quien llama
    const { best, forward } = pick(xs, ys, N);
    const dir = forward ? 1 : -1;
    const ox = new Float64Array(N), oy = new Float64Array(N);
    for (let j = 0; j < N; j++) {
      const src = dir >= 0 ? (best + j) % N : (best - j + N) % N;
      ox[j] = xs[src]; oy[j] = ys[src];
    }
    xs = ox; ys = oy;

    // 4) Tangentes, normales, curvatura (suavizada)
    const tx = new Float64Array(N), ty = new Float64Array(N);
    const nx = new Float64Array(N), ny = new Float64Array(N);
    const ang = new Float64Array(N);
    for (let j = 0; j < N; j++) {
      const p = (j - 1 + N) % N, q = (j + 1) % N;
      let dx = xs[q] - xs[p], dy = ys[q] - ys[p];
      const l = Math.hypot(dx, dy) || 1;
      dx /= l; dy /= l;
      tx[j] = dx; ty[j] = dy; nx[j] = -dy; ny[j] = dx;
      ang[j] = Math.atan2(dy, dx);
    }
    let curv = new Float64Array(N);
    for (let j = 0; j < N; j++) {
      const p = (j - 1 + N) % N, q = (j + 1) % N;
      let d = ang[q] - ang[p];
      while (d > Math.PI) d -= 2 * Math.PI;
      while (d < -Math.PI) d += 2 * Math.PI;
      curv[j] = d / (2 * step);
    }
    for (let pass = 0; pass < 3; pass++) {
      const out = new Float64Array(N), R = 6;
      for (let j = 0; j < N; j++) {
        let s = 0;
        for (let o = -R; o <= R; o++) s += curv[(j + o + N) % N];
        out[j] = s / (2 * R + 1);
      }
      curv = out;
    }

    return { N, ds: step, length: rawL, xs, ys, tx, ty, nx, ny, ang, curv };
  }


  // ===================== Formaciones de celulares =====================
  //
  // Cada celular es una ventana de 500 × 900 del mundo, con su centro y su
  // giro (`rot`). En la fila están lado a lado y sin girar; en el círculo,
  // girados con la parte de arriba hacia el centro. El servidor manda a cada
  // celular su ventana y la misma pista, y cada uno dibuja solo lo suyo.

  const FORMATIONS = [
    { id: 'fila', name: 'Fila', min: 1, max: 5,
      hint: 'En fila, de izquierda a derecha, en vertical. Que se toquen los bordes.' },
    { id: 'filas', name: 'Dos filas', min: 4, max: 5,
      hint: 'Dos filas, una sobre la otra: abajo de izquierda a derecha y arriba de derecha a izquierda.' },
    { id: 'L', name: 'En L', min: 3, max: 5,
      hint: 'Una fila abajo y, encima del 1, una columna hacia arriba.' },
    { id: 'columna', name: 'Columna', min: 2, max: 5,
      hint: 'Uno encima del otro, el 1 abajo. Sirve en una mesa larga o contra una pared.' },
    { id: 'escalera', name: 'Escalera', min: 2, max: 5,
      hint: 'De izquierda a derecha, cada uno un tercio de pantalla más arriba que el anterior.' },
    { id: 'circulo', name: 'Círculo', min: 3, max: 5,
      hint: 'En círculo, con la parte de arriba de cada pantalla hacia el centro, en el orden de los números.' },
  ];
  const RISE = 300;     // escalera: cuánto sube cada pantalla respecto a la anterior

  function formation(id) {
    return FORMATIONS.find((f) => f.id === id) || null;
  }
  function allowed(id, n) {
    const f = formation(id);
    return !!f && n >= f.min && n <= f.max;
  }

  // Radio del borde interior del círculo: lo justo para que las esquinas de
  // dos pantallas vecinas no se monten.
  function ringInner(n) {
    return BASE_W / 2 / Math.tan(Math.PI / n) + 30;
  }

  // La ventana de cada pantalla, en el orden de los jugadores.
  function screens(fid, n) {
    const out = [];
    const P = (x, y, rot) => out.push({ x, y, rot: rot || 0 });
    if (fid === 'columna') {
      for (let i = 0; i < n; i++) P(250, 450 + 900 * (n - 1 - i));
    } else if (fid === 'filas') {
      const k = Math.ceil(n / 2), m = n - k, off = 0;
      for (let i = 0; i < k; i++) P(250 + 500 * i, 1350);
      for (let j = m - 1; j >= 0; j--) P(off + 250 + 500 * j, 450);
    } else if (fid === 'L') {
      const b = Math.ceil((n + 1) / 2), a = n - b;
      for (let i = 0; i < b; i++) P(250 + 500 * i, 450 + 900 * a);
      for (let j = 0; j < a; j++) P(250, 450 + 900 * (a - 1 - j));
    } else if (fid === 'escalera') {
      for (let i = 0; i < n; i++) P(250 + 500 * i, 450 + RISE * (n - 1 - i));
    } else if (fid === 'circulo') {
      const Rc = ringInner(n) + 450;
      // El 1 abajo; los demás siguen en el sentido de la carrera.
      for (let i = 0; i < n; i++) {
        const f = Math.PI / 2 - (2 * Math.PI * i) / n;
        P(Rc * Math.cos(f), Rc * Math.sin(f), f - Math.PI / 2);
      }
    } else {
      for (let i = 0; i < n; i++) P(250 + 500 * i, 450);
    }
    return out;
  }

  // ¿El punto cae dentro de alguna pantalla, con `pad` de margen hacia dentro?
  function inScreens(sc, x, y, pad) {
    for (const p of sc) {
      const dx = x - p.x, dy = y - p.y, c = Math.cos(p.rot), s = Math.sin(p.rot);
      const lx = c * dx + s * dy, ly = -s * dx + c * dy;
      if (Math.abs(lx) <= BASE_W / 2 - pad && Math.abs(ly) <= BASE_H / 2 - pad) return true;
    }
    return false;
  }

  // Contorno de la figura que forman las pantallas (todas sin girar).
  function outline(fid, n) {
    let v;
    if (fid === 'columna') v = [[0, 0], [500, 0], [500, 900 * n], [0, 900 * n]];
    else if (fid === 'filas') {
      const k = Math.ceil(n / 2), m = n - k, off = 0;
      v = [[0, 900], [off, 900], [off, 0], [off + 500 * m, 0], [off + 500 * m, 900],
        [500 * k, 900], [500 * k, 1800], [0, 1800]];
    } else if (fid === 'L') {
      const b = Math.ceil((n + 1) / 2), a = n - b;
      v = [[0, 0], [500, 0], [500, 900 * a], [500 * b, 900 * a], [500 * b, 900 * a + 900], [0, 900 * a + 900]];
    } else { // escalera
      v = [];
      for (let i = 0; i < n; i++) v.push([500 * i, RISE * (n - 1 - i)], [500 * (i + 1), RISE * (n - 1 - i)]);
      for (let i = n - 1; i >= 0; i--) v.push([500 * (i + 1), RISE * (n - 1 - i) + 900], [500 * i, RISE * (n - 1 - i) + 900]);
    }
    // Sin vértices repetidos ni alineados
    let changed = true;
    while (changed) {
      changed = false;
      for (let i = 0; i < v.length; i++) {
        const p = v[(i - 1 + v.length) % v.length], c = v[i], q = v[(i + 1) % v.length];
        const same = c[0] === q[0] && c[1] === q[1];
        const line = (p[0] === c[0] && c[0] === q[0]) || (p[1] === c[1] && c[1] === q[1]);
        if (same || line) { v.splice(i, 1); changed = true; break; }
      }
    }
    return v;
  }

  function signedArea(xs, ys) {
    let a = 0;
    for (let i = 0, N = xs.length; i < N; i++) {
      const j = (i + 1) % N;
      a += xs[i] * ys[j] - xs[j] * ys[i];
    }
    return a / 2;
  }

  // Mete hacia dentro un polígono de lados horizontales y verticales.
  function inset(v, m) {
    const sg = Math.sign(signedArea(v.map((p) => p[0]), v.map((p) => p[1])));
    return v.map((c, i) => {
      const p = v[(i - 1 + v.length) % v.length], q = v[(i + 1) % v.length];
      const e1 = [c[0] - p[0], c[1] - p[1]], e2 = [q[0] - c[0], q[1] - c[1]];
      const l1 = Math.hypot(e1[0], e1[1]), l2 = Math.hypot(e2[0], e2[1]);
      const n1 = [-e1[1] / l1 * sg, e1[0] / l1 * sg], n2 = [-e2[1] / l2 * sg, e2[0] / l2 * sg];
      return [c[0] + m * (n1[0] + n2[0]), c[1] + m * (n1[1] + n2[1])];
    });
  }

  // Recorre el polígono con las esquinas redondeadas (curvas de Bézier).
  function roundLoop(v, c) {
    const rx = [], ry = [], K = v.length;
    const T = v.map((cv, i) => {
      const p = v[(i - 1 + K) % K], q = v[(i + 1) % K];
      const l1 = Math.hypot(cv[0] - p[0], cv[1] - p[1]), l2 = Math.hypot(q[0] - cv[0], q[1] - cv[1]);
      const ci = Math.min(c, 0.45 * l1, 0.45 * l2);
      return {
        a: [cv[0] - (cv[0] - p[0]) / l1 * ci, cv[1] - (cv[1] - p[1]) / l1 * ci],
        v: cv,
        b: [cv[0] + (q[0] - cv[0]) / l2 * ci, cv[1] + (q[1] - cv[1]) / l2 * ci],
      };
    });
    for (let i = 0; i < K; i++) {
      const { a, v: cv, b } = T[i];
      for (let k = 0; k < 160; k++) {
        const t = k / 160, u = 1 - t;
        rx.push(u * u * a[0] + 2 * t * u * cv[0] + t * t * b[0]);
        ry.push(u * u * a[1] + 2 * t * u * cv[1] + t * t * b[1]);
      }
      const nb = T[(i + 1) % K].a, len = Math.hypot(nb[0] - b[0], nb[1] - b[1]);
      const steps = Math.max(1, Math.ceil(len));
      for (let k = 0; k < steps; k++) {
        rx.push(b[0] + (nb[0] - b[0]) * k / steps);
        ry.push(b[1] + (nb[1] - b[1]) * k / steps);
      }
    }
    return { rx, ry };
  }

  // Salida en la Pantalla 1, en el punto de la pista más cercano a `S`,
  // corriendo hacia la derecha de esa pantalla.
  function pickNear(S, scr) {
    const ex = Math.cos(scr.rot), ey = Math.sin(scr.rot);
    return (xs, ys, N) => {
      let best = 0, bestD = Infinity;
      for (let j = 0; j < N; j++) {
        const d = Math.hypot(xs[j] - S[0], ys[j] - S[1]);
        if (d < bestD) { bestD = d; best = j; }
      }
      const q = (best + 1) % N;
      return { best, forward: (xs[q] - xs[best]) * ex + (ys[q] - ys[best]) * ey >= 0 };
    };
  }

  // Promedio móvil circular de `R` muestras a cada lado, `passes` veces.
  function smoothLoop(a, R, passes) {
    let cur = Float64Array.from(a);
    const N = cur.length;
    for (let p = 0; p < passes; p++) {
      const out = new Float64Array(N);
      let sum = 0;
      for (let o = -R; o <= R; o++) sum += cur[(o + N) % N];
      for (let j = 0; j < N; j++) {
        out[j] = sum / (2 * R + 1);
        sum += cur[(j + R + 1) % N] - cur[(j - R + N) % N];
      }
      cur = out;
    }
    return cur;
  }

  const bump = (s, c, w) => {
    let d = Math.abs(s - c);
    d = Math.min(d, 1 - d);
    return Math.exp(-(d / w) * (d / w));
  };

  // Cinco variantes por formación, como los cinco trazados de la fila. `max`
  // es la amplitud que se intenta primero; el servidor la baja hasta que la
  // pista pasa la revisión (ver plan()) y manda la que quedó.
  const CONTOUR_VARIANTS = [
    { name: 'Contorno', max: 0, f: () => 0 },
    { name: 'Ondas', max: 110, f: (s, g) => 0.5 - 0.5 * Math.cos(2 * Math.PI * g.waves * s) },
    { name: 'Muesca', max: 320, at: true, f: (s, g) => bump(s, g.c, 0.09) },
    { name: 'Pellizco', max: 240, at: true, f: (s, g) => bump(s, g.c - 0.25, 0.06) + bump(s, g.c + 0.25, 0.06) },
    { name: 'Chicana', max: 80, f: (s, g) => (bump(s, 0.35, 0.05) + bump(s, 0.85, 0.05)) * (0.5 - 0.5 * Math.cos(2 * Math.PI * g.fine * s)) },
  ];
  // En el círculo se deforma el radio; `th` es el ángulo desde la Pantalla 1.
  const RING_VARIANTS = [
    { name: 'Anillo', max: 0, f: () => 0 },
    { name: 'Flor', max: 380, f: (th, n) => 0.5 + 0.5 * Math.cos(n * th) },
    { name: 'Ondas', max: 160, f: (th, n) => 0.5 + 0.5 * Math.cos(2 * n * th) },
    { name: 'Excéntrico', max: 320, f: (th) => 0.5 + 0.5 * Math.cos(th) },
    { name: 'Chicana', max: 60, f: (th, n) => 0.5 + 0.5 * Math.cos(3 * n * th) },
  ];

  function halfBand(n) {
    return (n * LANE_GAP + 22) / 2;
  }

  function buildFormation(fid, n, layout, amp, at) {
    const sc = screens(fid, n);
    const half = halfBand(n);
    let t;
    if (fid === 'circulo') {
      const V = RING_VARIANTS[layout];
      const rt = ringInner(n) + 170;   // por la parte de arriba de cada pantalla
      const M = 20000, rx = new Float64Array(M), ry = new Float64Array(M);
      for (let k = 0; k < M; k++) {
        const th = (2 * Math.PI * k) / M, f = Math.PI / 2 - th;
        const r = rt + amp * V.f(th, n);
        rx[k] = r * Math.cos(f); ry[k] = r * Math.sin(f);
      }
      const s0 = sc[0];
      t = finalize(rx, ry, M, pickNear([s0.x, s0.y - 280], s0));
      t.name = V.name;
      t.ring = { inner: ringInner(n), rt };
    } else {
      const V = CONTOUR_VARIANTS[layout];
      const poly = inset(outline(fid, n), half + 70);
      const { rx, ry } = roundLoop(poly, 200);
      const s0 = sc[0];
      t = finalize(rx, ry, rx.length, pickNear([s0.x, s0.y + 250], s0));
      // Suavizado: los peldaños de la escalera y las esquinas cortas quedaban
      // como codos al límite de lo tomable; promediados se vuelven curvas
      // amplias y dejan margen para las variantes.
      t = finalize(smoothLoop(t.xs, 35, 3), smoothLoop(t.ys, 35, 3), t.N, () => ({ best: 0, forward: true }));
      if (amp) {
        // Siempre hacia dentro de la figura: hacia fuera se saldría de las pantallas
        const sg = Math.sign(signedArea(t.xs, t.ys));
        const g = { waves: Math.max(3, Math.round(t.length / 650)), fine: Math.round(t.length / 220), c: at == null ? 0.5 : at };
        const dx = new Float64Array(t.N), dy = new Float64Array(t.N);
        for (let j = 0; j < t.N; j++) {
          const d = amp * V.f(j / t.N, g) * sg;
          dx[j] = t.xs[j] + t.nx[j] * d;
          dy[j] = t.ys[j] + t.ny[j] * d;
        }
        // Donde la deformación es mayor que el radio de una curva quedaría un
        // codo: se suaviza de nuevo, y valid() descarta lo que no se arregle.
        t = finalize(smoothLoop(dx, 18, 2), smoothLoop(dy, 18, 2), t.N, () => ({ best: 0, forward: true }));
      }
      t.name = V.name;
    }
    return Object.assign(t, { f: fid, n, layout, amp, at: at == null ? 0.5 : at, screens: sc });
  }

  // ¿Se puede correr? Curvas tomables por el carril de dentro, la pista sin
  // montarse sobre sí misma y dentro de las pantallas.
  function valid(t) {
    const half = halfBand(t.n);
    let kmax = 0;
    for (let j = 0; j < t.N; j++) kmax = Math.max(kmax, Math.abs(t.curv[j]));
    if (1 / kmax - half < 12) return false;
    // También la geometría tal cual se dibuja: la curvatura suavizada de la
    // física puede esconder un codo que en la pantalla se ve.
    for (let j = 0; j < t.N; j++) {
      const p = (j - 2 + t.N) % t.N, q = (j + 2) % t.N;
      let d = Math.atan2(t.ys[q] - t.ys[j], t.xs[q] - t.xs[j]) - Math.atan2(t.ys[j] - t.ys[p], t.xs[j] - t.xs[p]);
      while (d > Math.PI) d -= 2 * Math.PI;
      while (d < -Math.PI) d += 2 * Math.PI;
      if (2 * t.ds / Math.max(1e-9, Math.abs(d)) - half < 8) return false;
    }
    const st = 8, near = 4 * half + 200;
    for (let i = 0; i < t.N; i += st) {
      for (let j = i + st; j < t.N; j += st) {
        const arc = Math.min(j - i, t.N - (j - i)) * t.ds;
        if (arc < near) continue;
        if (Math.hypot(t.xs[i] - t.xs[j], t.ys[i] - t.ys[j]) < 2 * half + 20) return false;
      }
    }
    if (t.f === 'circulo') {
      // En el círculo la pista cruza por fuerza los huecos entre pantallas:
      // se pide que la mayor parte se vea y que no se salga por fuera.
      let seen = 0;
      const outer = t.ring.inner + BASE_H - half - 20;
      for (let j = 0; j < t.N; j++) {
        if (inScreens(t.screens, t.xs[j], t.ys[j], 20)) seen++;
        if (Math.hypot(t.xs[j], t.ys[j]) > outer) return false;
      }
      return seen / t.N >= 0.6;
    }
    for (let j = 0; j < t.N; j += 3) {
      for (const side of [-1, 1]) {
        const x = t.xs[j] + t.nx[j] * side * (half + 6), y = t.ys[j] + t.ny[j] * side * (half + 6);
        if (!inScreens(t.screens, x, y, 0)) return false;
      }
    }
    return true;
  }

  // Lo que el servidor decide y manda a los celulares: formación, pantallas,
  // trazado y amplitud. Con eso todos construyen exactamente la misma pista
  // sin repetir la revisión (que en otro motor podría decidir distinto).
  function plan(fid, n, layout) {
    layout = ((layout | 0) % 5 + 5) % 5;
    if (!allowed(fid, n) || fid === 'fila') return { f: 'fila', n, layout, amp: 0 };
    const V = (fid === 'circulo' ? RING_VARIANTS : CONTOUR_VARIANTS)[layout];
    // La muesca y el pellizco pueden caer donde no hay sitio (la curva de
    // vuelta de una columna): si no entran en el medio, se prueban más allá.
    const spots = V.at ? [0.5, 0.25, 0.75, 0.4, 0.6] : [0.5];
    for (let k = 0; V.max && k < 12; k++) {
      const amp = Math.round(V.max * Math.pow(0.82, k));
      for (const at of spots) {
        if (valid(buildFormation(fid, n, layout, amp, at))) return { f: fid, n, layout, amp, at };
      }
    }
    return { f: fid, n, layout, amp: 0 };
  }

  function build(spec, layout) {
    if (typeof spec === 'number') spec = { f: 'fila', n: spec, layout };
    if (spec.f && spec.f !== 'fila' && allowed(spec.f, spec.n)) {
      return buildFormation(spec.f, spec.n, ((spec.layout | 0) % 5 + 5) % 5, +spec.amp || 0, spec.at == null ? 0.5 : +spec.at);
    }
    const t = buildFila(spec.n, spec.layout);
    t.screens = screens('fila', t.n);
    return t;
  }

  function laneOffset(lane, lanes) {
    return (lane - (lanes - 1) / 2) * LANE_GAP;
  }

  function idx(track, u) {
    let f = (u / track.ds) % track.N;
    if (f < 0) f += track.N;
    const i0 = Math.floor(f);
    return [i0, (i0 + 1) % track.N, f - i0];
  }

  function curvatureAt(track, u) {
    const [i0, i1, f] = idx(track, u);
    return track.curv[i0] + (track.curv[i1] - track.curv[i0]) * f;
  }

  // Curvatura máxima en |k| dentro de los próximos `dist` unidades
  function maxCurvAhead(track, u, dist) {
    let m = 0;
    for (let d = 0; d <= dist; d += 4) m = Math.max(m, Math.abs(curvatureAt(track, u + d)));
    return m;
  }

  function posAt(track, u, off) {
    const [i0, i1, f] = idx(track, u);
    const L = (A) => A[i0] + (A[i1] - A[i0]) * f;
    const nxv = L(track.nx), nyv = L(track.ny);
    return {
      x: L(track.xs) + nxv * off,
      y: L(track.ys) + nyv * off,
      a: Math.atan2(L(track.ty), L(track.tx)),
      tx: L(track.tx), ty: L(track.ty), nx: nxv, ny: nyv,
    };
  }

  const NAMES = LAYOUTS.map((l) => l.name);

  return { BASE_W, BASE_H, LANE_GAP, NAMES, FORMATIONS, formation, allowed, screens, plan, valid, inScreens, build, laneOffset, curvatureAt, maxCurvAhead, posAt };
});
