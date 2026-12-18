#!/usr/bin/env python3
"""
generador_objetos.py - Panal Rítmico: generador automático de objetos (versión 9).

De una canción saca un nivel de 3 carriles en el que CADA objeto está ahí por una razón musical:

  abejas normales   un golpe o una nota que se oye (prioridad: guitarra / melodía)
  abejas largas     una nota que se sostiene (duran lo que dura el sonido)
  bonus             acentos y finales de frase
  espinas           sonidos suaves que NO se tocan, puestas en el carril que la melodía acaba de dejar
  bombas            golpes fuertes y evidentes; se esquivan con el cuerpo, en 3 patrones:
                      centro (izquierda o derecha) · izq+centro (a la derecha) · der+centro (a la izquierda)

Orden de prioridades (el mismo del documento de diseño):
  1. Sincronía: un objeto solo puede caer en un ataque real de la canción (afinado a ~1 ms).
     Si no hay un sonido claro, el espacio queda vacío.
  2. Comodidad en VR: reglas.py (tiempo para repetir carril, nunca dos acciones a la vez, saltos,
     densidad, zona despejada alrededor de cada bomba). Lo que no cabe, se quita.
  3. Coherencia: frases de la melodía, carriles que siguen la altura (sube -> derecha) y compases
     repetidos que repiten su patrón.
  4. Variedad: bonus, espinas y bombas, solo donde la música los justifica.

Cada objeto guarda su tiempo, su carril, su duración (largas) y su "motivo" musical, y el nivel guarda
secciones, frases y los sonidos que quedaron libres, para revisarlo y ajustarlo en la página de rutas.

Uso
    python generador_objetos.py cancion.mp3 --separar          # separa con Demucs y genera
    python generador_objetos.py cancion.mp3 --pistas carpeta   # pistas ya separadas
    python generador_objetos.py cancion.mp3 --clics            # además, audio con un clic por abeja
"""
import argparse
import bisect
import hashlib
import json
import os
import sys

import numpy as np

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
import ataques as A                      # noqa: E402
import analisis as AN                    # noqa: E402
import reglas as R                       # noqa: E402
import percepcion as PE                  # noqa: E402
from analisis import analizar            # noqa: E402,F401  (lo usa el servidor: gen.analizar)

VERSION = 10
SEGUIR = "auto"              # (compatibilidad con el servidor)
# MODO "gh": entre los ataques reales, un modelo aprendido de charts hechos a mano elige los que un
# charter de Guitar Hero convertiría en nota (necesita pistas separadas y la carpeta modelos_gh).
# Sin pistas o sin modelos se usa "ritmo": fuerza con que se oye x tiempo del compás x instrumento.
MODO = "gh"
UMBRAL_GH = {"normal": 0.25, "dificil": 0.20}
PISO_ADAPTATIVO = 0.5      # v10: con timbres desconocidos el umbral puede bajar, hasta esta fracción
CLARO_MEZCLA, CLARO_FUERZA = 0.30, 0.20     # un sonido "claro": se nota en la mezcla y en su pista (espinas y sonidos libres)
PRIORIDAD = {"guitar": 1.25, "vocals": 1.05, "piano": 0.95, "other": 0.85, "drums": 0.9, "bass": 0.6, "mezcla": 1.0}
N_CARRILES = R.N_CARRILES
NOMBRES_CARRIL = ["Izq", "Centro", "Der"]
DIFICULTADES = R.REGLAS      # el servidor recorre sus claves: normal, dificil
SIMBOLO = {"vacio": "_", "normal": "A", "larga": "L", "sostener": "=", "bonus": "X", "espinosa": "E"}
GOLPES = ["bombo", "caja", "platillo"]
REGISTRO = ["grave", "medio", "agudo"]


# --------------------------------------------------------------------------
# Preparación (una vez por canción; sirve para las dos dificultades)
# --------------------------------------------------------------------------
def preparar(an):
    if "_prep" in an:
        return an["_prep"]
    evs = AN.eventos(an)
    if not evs:
        raise SystemExit("No se encontraron ataques en la canción.")
    est = AN.estructura(an, evs)
    T = np.array([e["t"] for e in evs])
    rms = an["rms"]
    ref = np.percentile(rms, 90) + 1e-9
    energia = np.array([rms[min(len(rms) - 1, int(t * A.SR / A.HOP))] / ref for t in T])
    sil = [(a, b) for a, b, tipo in est["silencios"] if tipo == "silencio"]
    en_silencio = np.array([any(a <= t <= b for a, b in sil) for t in T])
    mezcla = np.array([max(x["mezcla"] for x in e["partes"]) for e in evs])
    # se puede poner un objeto solo donde hay un sonido claro: nada en silencios, y en pasajes muy
    # suaves solo si el ataque se nota de verdad en la mezcla
    activos = ~en_silencio & (energia > 0.08) & ((energia > 0.2) | (mezcla >= 0.25))
    # v10: solo donde la MEZCLA tiene un ataque que se oye claro (no basta con la pista separada)
    perc = np.array([e.get("perc", 0.0) for e in evs])
    activos &= perc >= PE.CLARO
    P = dict(evs=evs, est=est, T=T, energia=energia, activos=activos, perc=perc,
             imp=np.array([e["importancia"] for e in evs]),
             met=np.array([AN.posicion_metrica(an["beats"], e["t"])[2] for e in evs]),
             clase=AN.clases_sonido(evs), mezcla=mezcla)
    an["_prep"] = P
    return P


def puntajes(an, P, dif):
    """Qué tanto merece cada evento ser una abeja. Devuelve (puntaje, modo, umbral)."""
    evs, est, T = P["evs"], P["est"], P["T"]
    prob = AN.probabilidad_gh(an, evs, dif) if MODO == "gh" and an.get("con_pistas") else None
    if prob is not None:
        s, modo, umbral = prob.astype(float).copy(), "gh", UMBRAL_GH[dif]
    else:
        base = P["imp"] * P["met"]
        izq = np.searchsorted(T, T - 2)
        der = np.searchsorted(T, T + 2)
        local = np.array([base[a:b].max() for a, b in zip(izq, der)])
        s = base * (0.5 + 0.5 * base / (local + 1e-9)) * np.clip(P["energia"], 0.25, 1.0) ** 0.5
        # prioridad a la guitarra / melodía
        s = s * np.array([PRIORIDAD[(AN.parte_melodia(e) or e["principal"])["pista"]] for e in evs])
        modo, umbral = "ritmo", 0.02
    # frases: la nota que abre y la que cierra una frase son las que le dan forma
    for f in est["frases"]:
        if f["notas"] >= 3:
            s[f["primero"]] *= 1.25
            s[f["ultimo"]] *= 1.15
    # repeticiones: en compases que repiten la misma música, cada casilla vale lo mismo en todos
    # (así el patrón de abejas se repite cuando la música se repite)
    modelo, comp, cas = est["compas_modelo"], est["compas_ev"], est["casilla_ev"]
    familia = {}
    for k in range(len(modelo)):
        familia.setdefault(int(modelo[k]) if modelo[k] >= 0 else k, []).append(k)
    de_compas = {}
    for i in range(len(evs)):
        if comp[i] >= 0 and cas[i] >= 0:
            de_compas.setdefault((int(comp[i]), int(cas[i])), []).append(i)
    s2 = s.copy()
    for compases_f in familia.values():
        if len(compases_f) < 2:
            continue
        for c in range(16):
            grupos = [de_compas.get((k, c), []) for k in compases_f]
            if not any(grupos):
                continue
            media = float(np.mean([max(s[g]) if g else 0.0 for g in grupos]))
            for g in grupos:
                for i in g:
                    s2[i] = 0.25 * s[i] + 0.75 * media
    return s2, modo, umbral


# --------------------------------------------------------------------------
# Bombas: dónde (los patrones se deciden después, cuando ya se sabe por dónde va la melodía)
# --------------------------------------------------------------------------
def elegir_bombas(an, P, dif):
    r = R.REGLAS[dif]
    evs, est, T, energia, imp, met = P["evs"], P["est"], P["T"], P["energia"], P["imp"], P["met"]
    dur_total = an["duracion"]
    acum = np.r_[0.0, np.cumsum(energia)]
    media = lambda a, b, vacio: (acum[b] - acum[a]) / (b - a) if b > a else vacio
    i_m4, i_0, i_p4 = np.searchsorted(T, T - 4, side="right"), np.searchsorted(T, T), np.searchsorted(T, T + 4)
    inicios = np.array([s["t0"] for s in est["secciones"][1:]])
    beat = float(np.median(np.diff(an["beats"])))
    fuerte = np.percentile(imp, 70)
    nov = np.zeros(len(evs))
    for i, e in enumerate(evs):
        antes, despues = media(i_m4[i], i_0[i], 1.0), media(i_0[i], i_p4[i], 0.0)
        agudo = e["principal"]["bandas"][2] if e["principal"]["pista"] in ("drums", "mezcla") else 0
        nov[i] = (despues / (antes + 0.05)) * (0.6 + agudo) * met[i] * imp[i]
        if len(inicios) and np.min(np.abs(inicios - e["t"])) < 0.5 * beat:
            nov[i] *= 1.5                                   # justo al entrar una sección
    bombas = []
    separacion = max(r["entre_bombas"], 0.6 * r["seg_por_bomba"])
    for i in np.argsort(-nov, kind="stable"):
        if len(bombas) >= int(dur_total / r["seg_por_bomba"]):
            break
        t = T[i]
        # un golpe fuerte y evidente: en el tiempo, entre los más fuertes de la canción y con música sonando
        if t < 8 or t > dur_total - 4 or met[i] < 1.0 or imp[i] < fuerte or not P["activos"][i] or energia[i] < 0.4:
            continue
        if all(abs(t - T[b]) >= separacion for b in bombas):
            bombas.append(int(i))
    return sorted(bombas, key=lambda i: T[i]), nov


# --------------------------------------------------------------------------
# Selección de abejas
# --------------------------------------------------------------------------
def seleccionar(an, P, dif, s, umbral, t_bombas):
    """Los eventos que se vuelven abeja: de mayor a menor puntaje, mientras quepan con las reglas
    de VR (tiempo entre abejas, densidad) y fuera de las zonas de las bombas."""
    r = R.REGLAS[dif]
    T, energia = P["T"], P["energia"]
    dur_total = an["duracion"]
    ventana = 8.0
    cupo = {}
    for w0 in np.arange(0, dur_total, ventana):
        m = (T >= w0) & (T < w0 + ventana)
        nivel_sec = float(np.clip(np.mean(energia[m]) if m.any() else 0, 0, 1))
        cupo[int(w0 // ventana)] = int(round(r["nps"] * ventana * (0.35 + 0.65 * nivel_sec)))
    # v10: el modelo GH aprendió de charts de rock; con timbres que no conoce (jazz, reggaetón...) sus
    # puntajes salen bajos y un umbral fijo deja el nivel vacío. Si no alcanza para llenar el cupo, se
    # aceptan eventos por debajo del umbral, pero solo si en la mezcla se oyen MUY claros (un ataque
    # dudoso con puntaje bajo suele ser sangrado de otra pista o una cuerda que crece despacio).
    fijo = umbral
    extra = P["activos"] & (P["perc"] >= PE.MUY_CLARO) & (s >= PISO_ADAPTATIVO * fijo)
    objetivo = int(1.6 * sum(cupo.values()))
    if (P["activos"] & (s >= fijo)).sum() < objetivo and extra.any():
        sa = np.sort(s[extra])[::-1]
        umbral = min(fijo, float(sa[min(objetivo, len(sa)) - 1]))
    usados = {}
    tiempos, elegidos = [], []
    for i in np.argsort(-s, kind="stable"):
        if s[i] < umbral:
            break
        t = float(T[i])
        w = int(t // ventana)
        if not P["activos"][i] or (s[i] < fijo and not extra[i]) or usados.get(w, 0) >= cupo.get(w, 0) or R.zona_bomba(t, t_bombas, r):
            continue
        j = bisect.bisect_left(tiempos, t)
        if (j > 0 and t - tiempos[j - 1] < r["cualquier"] + R.MARGEN) or \
           (j < len(tiempos) and tiempos[j] - t < r["cualquier"] + R.MARGEN):
            continue
        # densidad: nunca más de max_ventana abejas en `ventana` segundos
        a = bisect.bisect_right(tiempos, t - r["ventana"])
        b = bisect.bisect_left(tiempos, t + r["ventana"])
        cerca = tiempos[a:j] + [t] + tiempos[j:b]
        lleno = False
        for k in range(len(cerca) - r["max_ventana"]):
            if cerca[k + r["max_ventana"]] - cerca[k] < r["ventana"]:
                lleno = True
                break
        if lleno:
            continue
        tiempos.insert(j, t)
        elegidos.append(int(i))
        usados[w] = usados.get(w, 0) + 1
    return sorted(elegidos, key=lambda i: T[i])


# --------------------------------------------------------------------------
# Carriles, tipos, espinas, bombas y motivos
# --------------------------------------------------------------------------
def tono_fino(parte, previo):
    """Nota (MIDI) del ataque. La detección puede confundir la octava: entre las candidatas casi
    igual de fuertes se prefiere la más cercana a la nota anterior de la frase."""
    if parte is None or parte.get("tono") is None:
        return None
    cands = parte.get("tonos") or [(parte["tono"], 1.0)]
    if previo is None:
        return cands[0][0]
    buenos = [x for x, fuerza in cands if fuerza >= 0.8]
    return min(buenos, key=lambda x: abs(x - previo))


def describir(e, clase, con_pistas):
    """Texto corto de qué suena en el evento y nombre del instrumento principal."""
    mel = AN.parte_melodia(e) if con_pistas else None
    p = mel or e["principal"]
    k = p["pista"]
    if k == "drums":
        txt = f"Batería: golpe de {GOLPES[clase]}"
    elif k == "mezcla":
        txt = f"Golpe claro de la mezcla ({REGISTRO[clase]})"
    elif k == "vocals":
        txt = "Voz: sílaba fuerte"
    else:
        txt = f"{AN.NOMBRE_PISTA[k]}: nota"
    otros = sorted({x["pista"] for x in e["partes"]} - {k})
    if otros:
        txt += " con " + ", ".join(AN.NOMBRE_PISTA[o].lower() for o in otros)
    return txt, k


def construir(an, dif, elegidos, bombas, nov, modo, s, origen=None, de_chart=None):
    """Arma el nivel a partir de los eventos elegidos: carriles, largas, bonus, espinas, bombas,
    motivos y salida. `de_chart` (opcional): {evento: dict(carril, dur, texto)} cuando las notas vienen
    de un chart importado (el carril lo pone el chart; lo demás sigue las mismas reglas)."""
    r = R.REGLAS[dif]
    P = preparar(an)
    evs, est, T, clase = P["evs"], P["est"], P["T"], P["clase"]
    beats, dur_total, con_pistas = an["beats"], an["duracion"], bool(an.get("con_pistas"))
    frases, frase_ev, seccion_ev = est["frases"], est["frase_ev"], est["seccion_ev"]
    modelo, comp, cas = est["compas_modelo"], est["compas_ev"], est["casilla_ev"]
    t_bombas = [float(T[b]) for b in bombas]
    elegidos = sorted((i for i in elegidos if not R.zona_bomba(float(T[i]), t_bombas, r)), key=lambda i: T[i])

    # ---- 1. carriles: la melodía sube -> derecha, baja -> izquierda (con calma: solo cuando se
    #         mueve de verdad), compases repetidos repiten carriles, y siempre con las reglas de VR
    tonos, previo, frase_prev = {}, None, None
    for i in elegidos:
        if frase_ev[i] != frase_prev and frase_ev[i] >= 0:
            previo, frase_prev = None, frase_ev[i]
        x = tono_fino(AN.parte_melodia(evs[i]) if con_pistas else None, previo)
        tonos[i] = x
        previo = x if x is not None else previo
    validos = np.array([x for x in tonos.values() if x is not None], float)
    cortes = np.percentile(validos, [33, 67]) if len(validos) >= 6 else None
    # cuánto debe moverse la melodía para cambiar de carril: en una frase de recorrido amplio, el
    # umbral de la dificultad; en una frase que se mueve poco, un tercio de su recorrido (mínimo
    # 1.5 semitonos: un tono mueve la mano, un semitono no)
    rango = {}
    for i, x in tonos.items():
        if x is not None and frase_ev[i] >= 0:
            lo, hi = rango.get(int(frase_ev[i]), (x, x))
            rango[int(frase_ev[i])] = (min(lo, x), max(hi, x))
    umbral_frase = {f: float(np.clip((hi - lo) / 3.0, 1.5, r["umbral_carril"])) for f, (lo, hi) in rango.items()}
    C = R.Carriles(r)
    carril, nota_carril, puestos = {}, {}, []
    c, ancla, frase_prev, t_mel, fin_frase = 1, None, None, -1e9, -1e9
    carril_de_casilla = {}
    quitadas_vr = 0
    for i in elegidos:
        t, x = float(T[i]), tonos[i]
        hacia, por = 0, ""
        if de_chart is not None:
            d = int(de_chart[i]["carril"])
            por = "chart"
        elif not con_pistas:
            d = int(clase[i])                     # sin pistas no hay melodía que seguir: carril = tipo de sonido
            por = "tipo"
        else:
            nueva = (frase_ev[i] >= 0 and frase_ev[i] != frase_prev) or (x is not None and t - t_mel > 1.6)
            copia = None
            m = int(modelo[comp[i]]) if comp[i] >= 0 else -1
            if m >= 0 and cas[i] >= 0 and (m, int(cas[i])) in carril_de_casilla:
                L, xm = carril_de_casilla[(m, int(cas[i]))]
                if (x is None) == (xm is None) and (x is None or abs(x - xm) < 1.5):
                    copia = L
            if copia is not None:
                d, por = copia, "repite"
                if x is not None:
                    ancla = x
            elif x is None:
                d = c if t <= fin_frase + 0.05 else int(clase[i])      # golpe dentro de la frase: no mueve la mano
                por = "frase" if t <= fin_frase + 0.05 else "tipo"
            elif nueva or ancla is None:
                d = int(np.searchsorted(cortes, x)) if cortes is not None else 1
                ancla, por = x, "registro"
            else:
                dd = x - ancla
                um = umbral_frase.get(int(frase_ev[i]), r["umbral_carril"])
                paso = 2 if r["salto_melodia"] and abs(dd) >= r["salto_melodia"] else 1
                if dd >= um:
                    d, hacia, ancla, por = min(N_CARRILES - 1, c + paso), 1, x, "sube"
                elif dd <= -um:
                    d, hacia, ancla, por = max(0, c - paso), -1, x, "baja"
                else:
                    d, por = c, "igual"
                if (d == N_CARRILES - 1 and x > ancla) or (d == 0 and x < ancla):
                    ancla = x                      # en el borde: sigue a la nota para notar cuando gira
        final = C.colocar(t, d, hacia)
        if final is None:
            quitadas_vr += 1
            continue
        C.ocupar(t, final)
        carril[i], nota_carril[i] = final, (por if final == d else "vecino")
        puestos.append(i)
        if comp[i] >= 0 and cas[i] >= 0 and modelo[comp[i]] < 0:
            carril_de_casilla[(int(comp[i]), int(cas[i]))] = (final, x)
        if x is not None or de_chart is not None:
            c, t_mel = final, t
            if frase_ev[i] >= 0:
                frase_prev = frase_ev[i]
                fin_frase = frases[frase_ev[i]]["t1"]
    elegidos = puestos
    todos = [float(T[i]) for i in elegidos]

    # ---- 2. abejas largas: notas que se sostienen (una a la vez; duran lo que dura el sonido)
    tipo = {i: "normal" for i in elegidos}
    dur = {i: 0.0 for i in elegidos}
    cand = []
    for k, i in enumerate(elegidos):
        mel = AN.parte_melodia(evs[i]) if con_pistas else None
        sost = (mel or evs[i]["principal"]).get("sostiene_largo", 0.0)
        forzada = de_chart is not None and de_chart[i].get("dur", 0) > 0
        if forzada:
            sost = max(float(de_chart[i]["dur"]), 0.0)
        if sost < 0.6 and not forzada:
            continue
        sig_mismo = min([T[j] for j in elegidos[k + 1:] if carril[j] == carril[i]] or [1e9])
        sig_bomba = min([b - r["bomba_antes"] for b in t_bombas if b > T[i]] or [1e9])
        d = min(sost, sig_mismo - T[i] - r["mismo"] - 2 * R.MARGEN, sig_bomba - T[i] - 0.05, r["larga_max"],
                dur_total - T[i] - 0.1)
        if d >= r["larga_min"]:
            cierra = frase_ev[i] >= 0 and frases[frase_ev[i]]["ultimo"] == i
            cand.append(((2 if forzada else 0) + (1 if cierra else 0), sost * s[i], i, d))
    cand.sort(key=lambda x: (-x[0], -x[1]))
    tramos = []
    max_largas = max(1, int(r["frac_largas"] * len(elegidos)))
    for prioridad, _, i, d in cand:
        if len(tramos) >= max_largas and prioridad < 2:
            continue
        if any(T[i] < b + r["descanso_larga"] and a < T[i] + d + r["descanso_larga"] for a, b in tramos):
            continue
        tipo[i], dur[i] = "larga", round(float(d), 3)
        tramos.append((T[i], T[i] + d))

    # ---- 3. bonus: finales de frase y acentos (como mucho uno por tramo)
    motivo_bonus = {}
    acento = {}
    for k, i in enumerate(elegidos):
        a, b = bisect.bisect_left(todos, T[i] - 4), bisect.bisect_right(todos, T[i] + 4)
        vecinos = [P["imp"][elegidos[j]] for j in range(a, b)]
        acento[i] = P["imp"][i] >= max(vecinos) - 1e-9 and P["met"][i] >= 0.85
    for w0 in np.arange(0, dur_total, r["seg_por_bonus"]):
        g = [i for i in elegidos if w0 <= T[i] < w0 + r["seg_por_bonus"] and tipo[i] == "normal"]
        if not g:
            continue
        def valor(i):
            cierra = frase_ev[i] >= 0 and frases[frase_ev[i]]["ultimo"] == i and frases[frase_ev[i]]["notas"] >= 4
            return (2.0 if cierra and acento[i] else 1.5 if cierra else 1.2 if acento[i] else 0.0) * (0.5 + P["imp"][i])
        mejor = max(g, key=valor)
        if valor(mejor) <= 0:
            continue                                # en este tramo no hay ni final de frase ni acento: sin bonus
        cierra = frase_ev[mejor] >= 0 and frases[frase_ev[mejor]]["ultimo"] == mejor and frases[frase_ev[mejor]]["notas"] >= 4
        tipo[mejor] = "bonus"
        motivo_bonus[mejor] = ("final de frase" + (" con acento" if acento[mejor] else "")) if cierra else "el acento más fuerte del tramo"

    # ---- 4. espinas: sonidos suaves que no se tocan, en el carril que la melodía acaba de dejar
    por_carril = [[(float(T[i]), float(T[i] + dur[i])) for i in elegidos if carril[i] == cc] for cc in range(N_CARRILES)]

    def carril_libre(cc, t):
        return all(not (a - r["espina_mismo"] - R.MARGEN < t < b + r["espina_mismo"] + R.MARGEN) for a, b in por_carril[cc])

    usados = set(elegidos) | set(bombas)
    n_esp = int(r["frac_espinas"] * len(elegidos))
    cand_e = []
    for i in range(len(evs)):
        if i in usados or not P["activos"][i] or P["energia"][i] < 0.3 or R.zona_bomba(float(T[i]), t_bombas, r):
            continue
        j = bisect.bisect_left(todos, T[i])
        d_izq = T[i] - todos[j - 1] if j > 0 else 9.0
        d_der = todos[j] - T[i] if j < len(todos) else 9.0
        if min(d_izq, d_der) < r["espina_nota"] + R.MARGEN or j == 0 or j >= len(todos):
            continue
        if max(d_izq, d_der) > 2.5:
            continue                                # lejos de la acción: una espina suelta no dice nada
        # una espina también debe caer en un sonido que se oye de verdad (nada de ecos ni colas):
        # solo ataques bien marcados en la mezcla, y primero los más claros
        if P["mezcla"][i] < CLARO_MEZCLA or evs[i]["principal"]["fuerza"] < CLARO_FUERZA:
            continue
        cand_e.append((-P["mezcla"][i], i, j))
    cand_e.sort()
    espinas = []                                     # (t, carril, evento, texto)
    for _, i, j in cand_e:
        if len(espinas) >= n_esp:
            break
        t = float(T[i])
        if any(abs(t - e[0]) < r["entre_espinas"] + R.MARGEN for e in espinas):
            continue
        ant, sig = carril[elegidos[j - 1]], carril[elegidos[j]]
        if ant != sig and carril_libre(ant, t):
            cc, texto = ant, "ocupa el carril que la melodía acaba de dejar"
        else:
            lejos = [cc for cc in sorted(range(N_CARRILES), key=lambda cc: -abs(cc - sig)) if cc != sig and carril_libre(cc, t)]
            if not lejos:
                continue
            cc, texto = lejos[0], "pasa por el carril más lejano a la siguiente abeja"
        espinas.append((t, cc, i, texto))
    espinas.sort()

    # ---- 5. bombas: patrón según la fuerza del golpe y hacia dónde sigue la melodía
    n_dobles = int(round(r["frac_bomba_doble"] * len(bombas)))
    dobles = set(sorted(bombas, key=lambda b: -nov[b])[:n_dobles])
    lista_bombas, ultimo_lado = [], "izquierda"
    inicios = [(sx["t0"], k) for k, sx in enumerate(est["secciones"])][1:]
    beat = float(np.median(np.diff(beats)))
    for b in bombas:
        t = float(T[b])
        if b in dobles:
            j = bisect.bisect_right(todos, t)
            sig = carril[elegidos[j]] if j < len(elegidos) and todos[j] - t < 2.5 else 1
            lado = "derecha" if sig == 2 else "izquierda" if sig == 0 else ("derecha" if ultimo_lado == "izquierda" else "izquierda")
            ultimo_lado = lado
            patron = "izq_centro" if lado == "derecha" else "der_centro"
            por = ("la melodía sigue por ese lado" if sig != 1 else "alterna con la anterior")
        else:
            patron, por = "centro", "esquive libre"
        txt, inst = describir(evs[b], int(clase[b]), con_pistas)
        entra = next((k for t0, k in inicios if abs(t0 - t) < 0.5 * beat), None)
        donde = f"al entrar la sección {est['secciones'][entra]['etiqueta']}" if entra is not None else "en tiempo fuerte"
        pb = R.PATRONES_BOMBA[patron]
        lista_bombas.append(dict(t=t, patron=patron, carriles=list(pb["carriles"]), direccion=pb["direccion"],
                                 motivo=f"Golpe fuerte {donde} · {txt} · {por}", instrumento=inst,
                                 seccion=int(entra if entra is not None else seccion_ev[b])))

    # ---- 6. salida
    sub = 4
    rej_t = (beats[:-1, None] + np.diff(beats)[:, None] * (np.arange(sub) / sub)[None]).ravel()
    rej_t = np.append(rej_t, beats[-1])
    slot = lambda t: int(np.argmin(np.abs(rej_t - t)))
    r3 = lambda x: round(float(x), 3)
    texto_carril = {"sube": "la melodía sube → derecha", "baja": "la melodía baja → izquierda", "igual": "misma altura, mismo carril",
                    "registro": "carril según el registro de la nota", "repite": "repite el patrón del compás",
                    "frase": "dentro de la frase, mismo carril", "tipo": "carril según el tipo de sonido",
                    "vecino": "carril vecino para dar tiempo a la mano", "chart": "carril del chart"}
    notas = []
    for i in elegidos:
        e = evs[i]
        txt, inst = describir(e, int(clase[i]), con_pistas)
        partes = [txt]
        if de_chart is not None and de_chart[i].get("texto"):
            partes.insert(0, de_chart[i]["texto"])
        f = int(frase_ev[i])
        if f >= 0 and frases[f]["notas"] >= 3:
            if frases[f]["primero"] == i:
                partes.append("abre la frase")
            elif frases[f]["ultimo"] == i:
                partes.append("cierra la frase")
        if nota_carril[i] == "repite" and comp[i] >= 0:
            tm = float(beats[est["inicio_compas"][int(modelo[comp[i]])]])
            partes.append(f"repite el patrón del compás de {int(tm // 60)}:{tm % 60:04.1f}")
        else:
            partes.append(texto_carril[nota_carril[i]])
        if tipo[i] == "larga":
            partes.append(f"se sostiene {dur[i]:.1f} s")
        if tipo[i] == "bonus":
            partes.append("BONUS: " + motivo_bonus[i])
        notas.append(dict(t=r3(T[i]), slot=slot(T[i]), carril=int(carril[i]), tipo=tipo[i], dur=dur[i],
                          capa="golpe" if inst in ("drums", "mezcla") else "nota", instrumento=inst,
                          motivo=" · ".join(partes), frase=f, seccion=int(seccion_ev[i]),
                          fuerza=round(float(min(1.0, P["imp"][i] / (np.percentile(P["imp"], 95) + 1e-9))), 2)))
    for t, cc, i, texto in espinas:
        txt, inst = describir(evs[i], int(clase[i]), con_pistas)
        notas.append(dict(t=r3(t), slot=slot(t), carril=int(cc), tipo="espinosa", dur=0.0, capa="", instrumento=inst,
                          motivo=f"Espina (no tocar): {txt}, sonido que no se eligió como abeja · {texto}",
                          frase=int(frase_ev[i]), seccion=int(seccion_ev[i]), fuerza=0.0))
    notas.sort(key=lambda x: (x["t"], x["carril"]))
    n = len(rej_t)
    rej = np.full((N_CARRILES, n), SIMBOLO["vacio"], dtype="<U1")
    for x in notas:
        rej[x["carril"], x["slot"]] = SIMBOLO[x["tipo"]]
        if x["tipo"] == "larga":
            fin = slot(x["t"] + x["dur"])
            rej[x["carril"], x["slot"] + 1:max(x["slot"] + 1, fin)] = SIMBOLO["sostener"]
    fila_esq = np.full(n, SIMBOLO["vacio"], dtype="<U1")
    esquives = []
    for b in lista_bombas:
        fila_esq[slot(b["t"])] = R.PATRONES_BOMBA[b["patron"]]["simbolo"]
        esquives.append(dict(t=r3(b["t"]), slot=slot(b["t"]), direccion=b["direccion"], patron=b["patron"],
                             carriles=b["carriles"], motivo=b["motivo"], instrumento=b["instrumento"], seccion=b["seccion"]))
    # sonidos reales que quedaron libres: la página de rutas solo deja agregar objetos sobre ellos
    en_espina = {e[2] for e in espinas}
    libres = [i for i in range(len(evs)) if P["activos"][i] and i not in usados and i not in en_espina
              and P["mezcla"][i] >= CLARO_MEZCLA and evs[i]["principal"]["fuerza"] >= CLARO_FUERZA]
    candidatos = dict(t=[r3(T[i]) for i in libres], carril=[int(clase[i]) for i in libres],
                      instrumento=[(AN.parte_melodia(evs[i]) or evs[i]["principal"])["pista"] if con_pistas else "mezcla" for i in libres])
    abejas = [x for x in notas if x["tipo"] != "espinosa"]
    activos_s = (abejas[-1]["t"] - abejas[0]["t"]) if len(abejas) > 1 else dur_total
    conteo = {k: sum(1 for x in notas if x["tipo"] == k) for k in ("normal", "larga", "bonus", "espinosa")}
    nivel = {
        "version": VERSION, "generador": "objetos", "modo": modo, "cancion": an["nombre"], "dificultad": dif,
        "duracion": r3(dur_total), "bpm": round(60 / float(np.median(np.diff(beats))), 2), "offset": r3(rej_t[0]),
        "subdivision": sub, "segPorSlot": round(float(np.median(np.diff(rej_t))), 5),
        "velocidad": r["velocidad"], "multiplicadorPuntos": r["puntos"],
        "confianza": 1.0, "variacionTempo": round(float(np.std(np.diff(beats)) / np.mean(np.diff(beats))), 3),
        "aviso": "" if con_pistas else "Sin pistas separadas: usa --separar para seguir la guitarra y la melodía.",
        "notasPorSeg": round(len(abejas) / max(1.0, activos_s), 2), "conteo": conteo,
        "compasesRepetidos": int((modelo >= 0).sum()), "carriles": N_CARRILES,
        "filas": {"carriles": ["".join(rej[cc]) for cc in range(N_CARRILES)], "esquivar": "".join(fila_esq)},
        "beats": [r3(b) for b in beats],
        "notas": notas,
        "esquives": esquives,
        # --- para revisar y ajustar el nivel (página de rutas)
        "reglas": R.reglas_para_nivel(dif),
        "secciones": [dict(t0=r3(sx["t0"]), t1=r3(sx["t1"]), etiqueta=sx["etiqueta"], energia=round(sx["energia"], 2),
                           repite=int(sx["repite"])) for sx in est["secciones"]],
        "frases": [dict(t0=f["t0"], t1=f["t1"], notas=int(f["notas"])) for f in frases],
        "silencios": [dict(t0=a, t1=b, tipo=tp) for a, b, tp in est["silencios"]],
        "candidatos": candidatos,
        "quitadasPorVR": int(quitadas_vr),
    }
    if origen:
        nivel["origen"] = origen
    problemas = R.validar(nivel, r)
    if problemas:                                    # no debería pasar: mejor avisar que entregar algo incómodo
        nivel["aviso"] = (nivel["aviso"] + " " if nivel["aviso"] else "") + f"Revisar: {len(problemas)} avisos de comodidad ({problemas[0]})."
    return nivel


def generar_nivel(an, dif, semilla=1):
    """Nivel completo de una dificultad. (semilla está por compatibilidad: el resultado es determinista.)"""
    P = preparar(an)
    s, modo, umbral = puntajes(an, P, dif)
    bombas, nov = elegir_bombas(an, P, dif)
    elegidos = seleccionar(an, P, dif, s, umbral, [float(P["T"][b]) for b in bombas])
    return construir(an, dif, elegidos, bombas, nov, modo, s)


# --------------------------------------------------------------------------
# Salidas
# --------------------------------------------------------------------------
def texto_legible(nivel, compases_por_linea=4):
    f = nivel["filas"]
    filas = [(f"{NOMBRES_CARRIL[c]:6s}", fila) for c, fila in enumerate(f["carriles"])] + [("Bomba", f["esquivar"])]
    ancho = 4 * nivel["subdivision"] * compases_por_linea
    out = [f"# {nivel['cancion']} | {nivel['dificultad']} | ~{nivel['bpm']} BPM | {nivel['notasPorSeg']} abejas/s",
           "# A normal  L= larga  X bonus  E espina (no tocar)  _ nada",
           "# Bombas (esquivar): o centro (a cualquier lado)  > izq+centro (a la derecha)  < der+centro (a la izquierda)", ""]
    for i in range(0, len(f["esquivar"]), ancho):
        b = i // (4 * nivel["subdivision"])
        tb = nivel["beats"][min(len(nivel["beats"]) - 1, i // nivel["subdivision"])]
        out.append(f"compás {b + 1:4d}   {int(tb // 60)}:{tb % 60:05.2f}")
        for nom, fila in filas:
            tr = fila[i:i + ancho]
            out.append(f"  {nom} |" + "|".join(tr[j:j + 4 * nivel["subdivision"]] for j in range(0, len(tr), 4 * nivel["subdivision"])) + "|")
        out.append("")
    return "\n".join(out)


def texto_motivos(nivel):
    """Lista de objetos con su motivo musical (para leer el porqué de cada uno)."""
    filas = [dict(x, clase=x["tipo"]) for x in nivel["notas"]] + \
            [dict(t=b["t"], carril="+".join(NOMBRES_CARRIL[c] for c in b["carriles"]), clase="bomba", motivo=b["motivo"], dur=0)
             for b in nivel["esquives"]]
    out = [f"# {nivel['cancion']} | {nivel['dificultad']} | cada objeto y su motivo musical"]
    for x in sorted(filas, key=lambda x: x["t"]):
        car = NOMBRES_CARRIL[x["carril"]] if isinstance(x["carril"], int) else x["carril"]
        out.append(f"{int(x['t'] // 60)}:{x['t'] % 60:06.3f}  {car:11s} {x['clase']:9s} {x['motivo']}")
    return "\n".join(out)


def pista_clics(ruta_audio, nivel, salida):
    """La canción con un clic en cada abeja (tono según el carril) y un golpe grave en cada bomba:
    sirve para comprobar de oído que cada objeto cae justo en su sonido."""
    import subprocess
    y = A.cargar_audio(ruta_audio)
    out = y * 0.6
    n = int(0.03 * A.SR)
    t = np.arange(n) / A.SR
    tonos = [1200, 1800, 2600]
    for x in nivel["notas"]:
        if x["tipo"] == "espinosa":
            continue
        clic = np.sin(2 * np.pi * tonos[x["carril"]] * t) * np.exp(-t / 0.006) * 0.5
        i = int(x["t"] * A.SR)
        out[i:i + n] += clic[:max(0, min(n, len(out) - i))]
    for b in nivel["esquives"]:
        m = int(0.12 * A.SR)
        tt = np.arange(m) / A.SR
        i = int(b["t"] * A.SR)
        out[i:i + m] += (np.sin(2 * np.pi * 300 * tt) * np.exp(-tt / 0.03) * 0.6)[:max(0, min(m, len(out) - i))]
    out /= max(1.0, np.abs(out).max() / 0.95)
    pcm = (out * 32767).astype("<i2").tobytes()
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-f", "s16le", "-ar", str(A.SR), "-ac", "1", "-i", "-",
                    "-q:a", "4", salida], input=pcm, check=True)


def resumen(nivel):
    pat = {p: sum(1 for b in nivel["esquives"] if b["patron"] == p) for p in R.PATRONES_BOMBA}
    return (f"{nivel['notasPorSeg']} abejas/s {nivel['conteo']} | bombas {len(nivel['esquives'])} "
            f"(centro {pat['centro']}, izq+centro {pat['izq_centro']}, der+centro {pat['der_centro']}) | "
            f"secciones {len(nivel['secciones'])}, frases {len(nivel['frases'])}, compases repetidos {nivel['compasesRepetidos']}")


def main():
    p = argparse.ArgumentParser(description="Genera niveles de 3 carriles con abejas, largas, bonus, espinas y bombas.")
    p.add_argument("canciones", nargs="+")
    p.add_argument("--salida", default=None)
    p.add_argument("--pistas", default=None, help="carpeta con drums/bass/guitar/vocals/piano/other (.wav/.ogg)")
    p.add_argument("--separar", action="store_true", help="separar primero con Demucs (separar_pistas.py)")
    p.add_argument("--dificultades", nargs="+", default=list(DIFICULTADES), choices=list(DIFICULTADES))
    p.add_argument("--clics", action="store_true", help="guardar la canción con un clic por abeja (.ogg)")
    a = p.parse_args()
    for ruta in a.canciones:
        print(f"\n== {ruta}")
        carpeta = a.salida or os.path.dirname(os.path.abspath(ruta))
        os.makedirs(carpeta, exist_ok=True)
        pistas = a.pistas
        if a.separar:
            from separar_pistas import separar
            pistas = separar(ruta, os.path.join(carpeta, "pistas"))
        elif pistas:
            sub = os.path.join(pistas, os.path.splitext(os.path.basename(ruta))[0])
            pistas = sub if os.path.isdir(sub) else pistas
        an = analizar(ruta, None, pistas)
        print(f"   {an['origen']} | {len(an['ataques'])} ataques que se oyen | ~{an['bpm']:.1f} BPM")
        semilla = int(hashlib.md5(an["nombre"].encode()).hexdigest()[:8], 16)
        for dif in a.dificultades:
            nivel = generar_nivel(an, dif, semilla)
            base = os.path.join(carpeta, f"{an['nombre']}_{dif}")
            with open(base + ".json", "w", encoding="utf-8") as f:
                json.dump(nivel, f, ensure_ascii=False, indent=1)
            with open(base + ".txt", "w", encoding="utf-8") as f:
                f.write(texto_legible(nivel))
            with open(base + "_motivos.txt", "w", encoding="utf-8") as f:
                f.write(texto_motivos(nivel))
            print(f"   {dif:8s} -> {resumen(nivel)}")
            if nivel["aviso"]:
                print(f"            aviso: {nivel['aviso']}")
            if a.clics:
                pista_clics(ruta, nivel, base + "_clics.ogg")


if __name__ == "__main__":
    main()
