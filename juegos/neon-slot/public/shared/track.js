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

  function build(n, layout) {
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

    // 3) Línea de salida: recta inferior, en el centro de la Pantalla 1, sentido →
    let best = 0, bestD = Infinity;
    for (let j = 0; j < N; j++) {
      if (ys[j] < cy) continue;
      const d = Math.abs(xs[j] - BASE_W * 0.5);
      if (d < bestD) { bestD = d; best = j; }
    }
    const dir = xs[(best + 1) % N] - xs[best];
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

    return { n, layout, name: L.name, W, H, N, ds: step, length: rawL, xs, ys, tx, ty, nx, ny, ang, curv };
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

  return { BASE_W, BASE_H, LANE_GAP, NAMES, build, laneOffset, curvatureAt, maxCurvAhead, posAt };
});
