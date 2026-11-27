"""
analisis.py - Panal Rítmico (generador de objetos): qué suena en la canción y cuándo.

Parte 1 (igual que el generador por ritmo v8, para que los modelos de modelos_gh sigan sirviendo):
  - ataques afinados a ~1 ms en cada pista (ataques.py), solo los que se OYEN en la mezcla
  - eventos (ataques simultáneos de varias pistas = un solo sonido) y sus rasgos para el modelo

Parte 2 (nueva): la ESTRUCTURA de la música, que el generador usa para decidir con criterio:
  - compases (dónde cae el "1"), secciones y cuáles se repiten
  - frases de la melodía (dónde empiezan y dónde terminan)
  - silencios y pasajes de poca actividad
  - compases que repiten a otro anterior (para repetir también el patrón de abejas)
"""
import os
import sys

import numpy as np
from scipy.ndimage import uniform_filter1d

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
import ataques as A          # noqa: E402
import percepcion as PE      # noqa: E402

PISTAS = ("drums", "bass", "guitar", "vocals", "piano", "other")
MELODIA = ("guitar", "vocals", "piano", "other")       # la línea que siguen las abejas, en este orden
PESO_PISTA = {"drums": 1.0, "bass": 0.55, "guitar": 1.0, "vocals": 0.9, "piano": 0.8, "other": 0.7, "mezcla": 1.0}
JUNTAR = 0.030               # s: ataques más cercanos que esto se oyen como uno solo
AUDIBLE_DB = -14.0           # un ataque de una pista cuenta si su pista está a menos de esto (dB) de la mezcla
MIN_MEZCLA = 0.12            # ...y si en la MEZCLA también hay un cambio claro en ese instante
CORREGIR_SI = 0.008          # s: si el ataque de la pista y el de la mezcla difieren más que esto, va donde se oye (mezcla)
CARPETA_MODELOS = os.path.join(AQUI, "modelos_gh")
REDUCCION_GH = {"normal": "medium", "dificil": "hard"}
NOMBRE_PISTA = {"drums": "Batería", "bass": "Bajo", "guitar": "Guitarra", "vocals": "Voz", "piano": "Piano",
                "other": "Otros instrumentos", "mezcla": "Mezcla"}


# --------------------------------------------------------------------------
# Parte 1: ataques y eventos (compatible con los modelos de la versión 8)
# --------------------------------------------------------------------------
def cargar_pistas(carpeta, n):
    out = {}
    if not carpeta or not os.path.isdir(carpeta):
        return out
    for k in PISTAS:
        for ext in (".wav", ".ogg", ".mp3", ".flac"):
            r = os.path.join(carpeta, k + ext)
            if os.path.exists(r):
                y = A.cargar_audio(r)[:n]
                out[k] = np.pad(y, (0, n - len(y)))
                break
    return out


def nivel_db(y, t, largo=0.06):
    """Energía (dB) de la señal justo después del ataque."""
    a, b = int(t * A.SR), int((t + largo) * A.SR)
    seg = y[max(0, a):max(a + 1, b)]
    if len(seg) == 0:
        return -120.0
    return 10 * np.log10(np.mean(seg * seg) + 1e-12)


def _encaje(b, on, w, tol=0.025):
    """Qué tanto caen los ataques en la rejilla de semicorcheas de estos beats (0 = como al azar, 1 = todos)."""
    sub = (b[:-1, None] + np.diff(b)[:, None] * np.arange(4) / 4).ravel()
    m = (on > b[0]) & (on < b[-1])
    if not m.any():
        return 0.0
    d = np.abs(on[m][:, None] - sub[None, :]).min(1)
    encaje = np.sum(w[m] * (d <= tol)) / (np.sum(w[m]) + 1e-9)
    azar = min(0.99, 2 * tol / (np.median(np.diff(b)) / 4))
    return float((encaje - azar) / (1 - azar))


def beats_de(y):
    import librosa
    env = librosa.onset.onset_strength(y=y.astype(np.float32), sr=A.SR, hop_length=512)
    t0, b = librosa.beat.beat_track(onset_envelope=env, sr=A.SR, hop_length=512, units="time", tightness=120)
    b = np.asarray(b, float)
    # v10: librosa se confunde con ritmos sincopados (dembow, clave): da 3/2 o 4/3 del tempo real.
    # Se prueban esas proporciones (no las de octava: esas las decide librosa) y se cambia solo si los
    # ataques caen claramente mejor en la rejilla de semicorcheas.
    if len(b) >= 8:
        on = librosa.onset.onset_detect(onset_envelope=env, sr=A.SR, hop_length=512, units="time")
        w = env[librosa.time_to_frames(on, sr=A.SR, hop_length=512)]
        mejor = (_encaje(b, on, w) + 0.2, None)
        for r in (2 / 3, 3 / 4, 4 / 3, 3 / 2):
            sb = float(np.squeeze(t0)) * r
            if not 55 <= sb <= 215:
                continue
            _, bc = librosa.beat.beat_track(onset_envelope=env, sr=A.SR, hop_length=512, tightness=400, start_bpm=sb, units="time")
            bc = np.asarray(bc, float)
            if len(bc) < 8:
                continue
            oct_ = abs(np.log2(np.median(np.diff(bc)) / np.median(np.diff(b))))
            if min(oct_ % 1, 1 - oct_ % 1) < 0.05:
                continue                                       # misma lectura u octava: eso lo decide librosa
            e = _encaje(bc, on, w)
            if e > mejor[0]:
                mejor = (e, bc)
        if mejor[1] is not None:
            b = mejor[1]
    if len(b) < 8:
        b = np.arange(0, len(y) / A.SR, 0.5)
    p0, p1 = np.median(np.diff(b[:9])), np.median(np.diff(b[-9:]))
    antes = np.arange(b[0] - p0, -1e-9, -p0)[::-1]
    despues = np.arange(b[-1] + p1, len(y) / A.SR + p1, p1)
    return np.concatenate([antes, b, despues])


def _saliencia(y, t):
    """Fuerza de cada nota candidata (MIDI 36..89) en el sonido que empieza en t: suma de armónicos."""
    a = int((t + 0.01) * A.SR)
    seg = y[a:a + 4096]
    if len(seg) < 4096:
        return None
    S = np.abs(np.fft.rfft(seg * np.hanning(4096)))
    f = np.fft.rfftfreq(4096, 1 / A.SR)
    m = (f > 60) & (f < 2000)
    if S[m].max() <= 1e-9:
        return None
    f0s = 440 * 2 ** ((np.arange(36, 90) - 69) / 12)
    return np.array([sum(S[min(len(S) - 1, int(round(k * f0 * 4096 / A.SR)))] / k for k in range(1, 6)) for f0 in f0s])


def analizar(ruta, bpm_forzado=None, carpeta_pistas=None):
    """Devuelve el análisis completo de la canción (ataques, beats y estructura).
    bpm_forzado se ignora (está por compatibilidad con el servidor): el ritmo sale de los ataques."""
    y = A.cargar_audio(ruta)
    n = len(y)
    pistas = cargar_pistas(carpeta_pistas, n)
    fuentes = pistas if pistas else {"mezcla": y}
    beats = beats_de(pistas.get("drums", y) if pistas and np.abs(pistas.get("drums", 0)).max() > 0.02 else y)
    Lm = A.espectro(y)
    bandas_mezcla = A.bandas_flux(Lm)
    curva_mezcla = A.flux(Lm)
    curva_mezcla = curva_mezcla / (np.percentile(curva_mezcla, 99) + 1e-9)
    ataques = []
    for k, ys in fuentes.items():
        if np.sqrt(np.mean(ys ** 2)) < 1e-4:
            continue
        d = A.detectar(ys)
        for i, t in enumerate(d["t"]):
            rel = nivel_db(ys, t) - nivel_db(y, t) if k != "mezcla" else 0.0
            if rel < AUDIBLE_DB:                                  # tapado por la mezcla: no se oye
                continue
            fr = min(len(curva_mezcla) - 1, int(round(t * A.SR / A.HOP)))
            en_mezcla = float(curva_mezcla[max(0, fr - 3):fr + 4].max())
            if en_mezcla < MIN_MEZCLA:                            # sangrado o cola de reverberación
                continue
            if k == "vocals" and d["fuerza"][i] < 0.3:            # el vibrato de la voz no es una sílaba
                continue
            ataques.append(dict(t=float(t), pista=k, fuerza=float(d["fuerza"][i]), rel_db=float(rel),
                                mezcla=en_mezcla, bandas=d["bandas"][i] / (d["bandas"][i].sum() + 1e-9)))
    # v10: ¿se OYE en la mezcla? y ¿dónde se oye exactamente? (las pistas de Demucs traen restos y notas
    # tapadas; el jugador oye la mezcla). Si la pista y la mezcla no coinciden, manda la mezcla.
    perc = PE.Percepcion(y, A.SR)
    for a in ataques:
        sal, t_m = perc.ataque(a["t"])
        a["perc"] = sal
        if sal >= PE.CLARO and abs(t_m - a["t"]) > CORREGIR_SI:
            a["t_pista"], a["t"] = a["t"], t_m
    ataques.sort(key=lambda a: a["t"])
    for a in ataques:
        if a["pista"] in ("guitar", "vocals", "piano", "other", "bass", "mezcla"):
            ys = fuentes[a["pista"]]
            e0 = nivel_db(ys, a["t"], 0.08)
            dur = 0.0
            for paso in np.arange(0.1, 4.01, 0.1):                # cuánto se sostiene el sonido
                if nivel_db(ys, a["t"] + paso, 0.08) < e0 - 9:
                    break
                dur = paso
            a["sostiene"] = float(min(dur, 2.0))                  # (el modelo se entrenó con tope de 2 s)
            a["sostiene_largo"] = float(dur)
            sal = _saliencia(ys, a["t"]) if a["pista"] != "mezcla" else None
            a["tono"] = None if sal is None else float(36 + int(np.argmax(sal)))
            if sal is not None:                                   # 3 mejores notas candidatas (para corregir octavas)
                top = np.argsort(-sal)[:3]
                a["tonos"] = [(float(36 + int(j)), float(sal[j] / (sal[top[0]] + 1e-12))) for j in top]
        else:
            a["sostiene"], a["sostiene_largo"], a["tono"] = 0.0, 0.0, None
    p = np.diff(beats)
    rms = np.maximum(uniform_filter1d(y ** 2, int(0.4 * A.SR))[::A.HOP], 0) ** 0.5
    an = dict(nombre=os.path.splitext(os.path.basename(ruta))[0], duracion=n / A.SR, beats=beats,
              bpm=float(60 / np.median(p)), confianza=1.0, cv_tempo=float(np.std(p) / np.mean(p)),
              ataques=ataques, con_pistas=bool(pistas),
              origen=("pistas: " + ", ".join(sorted(pistas))) if pistas else "mezcla",
              bandas_mezcla=bandas_mezcla, curva_mezcla=curva_mezcla, rms=rms)
    an["por_beat"] = _rasgos_por_beat(y, Lm, beats)
    return an


def eventos(an):
    """Junta ataques de varias pistas que suenan a la vez. El instante del evento es el del ataque
    que más se nota (en un golpe doble, el oído toma el más fuerte)."""
    evs, grupo = [], []
    for a in an["ataques"] + [None]:
        if a is not None and grupo and a["t"] - grupo[0]["t"] <= JUNTAR:
            grupo.append(a)
            continue
        if grupo:
            peso = lambda x: x["fuerza"] * PESO_PISTA[x["pista"]] * (1 + x["mezcla"])
            p = max(grupo, key=peso)
            # v10: el instante es el de un ataque que se oiga claro en la mezcla (el principal si lo es;
            # si no, el más claro del grupo: a menos de 30 ms se oyen como un solo sonido)
            claro = p if p.get("perc", 0.0) >= PE.CLARO else max(grupo, key=lambda x: x.get("perc", 0.0))
            evs.append(dict(t=claro["t"], principal=p, partes=grupo, pistas={x["pista"] for x in grupo},
                            perc=claro.get("perc", 0.0),
                            importancia=max(peso(x) for x in grupo) + 0.15 * (len({x["pista"] for x in grupo}) - 1)))
        grupo = [a] if a is not None else []
    return evs


def posicion_metrica(beats, t):
    """(índice de beat, fracción dentro del beat) y peso rítmico: tiempo > corchea > semicorchea."""
    i = int(np.clip(np.searchsorted(beats, t) - 1, 0, len(beats) - 2))
    fr = (t - beats[i]) / (beats[i + 1] - beats[i])
    if fr > 0.94:
        i, fr = i + 1, fr - 1
    cerca = lambda x: abs(fr - x) < 0.07
    if cerca(0) or cerca(1):
        w = 1.0
    elif cerca(0.5):
        w = 0.85
    elif cerca(0.25) or cerca(0.75):
        w = 0.7
    elif cerca(1 / 3) or cerca(2 / 3) or cerca(0.6):        # tresillos y swing
        w = 0.75
    else:
        w = 0.5
    return i, fr, w


def kmedias(X, k=3, iters=40):
    """k-means simple (determinista: arranca en los cuantiles del brillo)."""
    brillo = X[:, -1] - X[:, 0]
    C = np.array([X[np.argsort(brillo)[int((q + 0.5) * len(X) / k)]] for q in range(k)])
    for _ in range(iters):
        et = np.argmin(((X[:, None] - C[None]) ** 2).sum(-1), 1)
        C = np.array([X[et == j].mean(0) if (et == j).any() else C[j] for j in range(k)])
    orden = np.argsort(C[:, -1] - C[:, 0])            # de más grave a más agudo
    return np.argsort(orden)[et]


def clases_sonido(evs):
    """Tipo de sonido de cada evento (0 grave, 1 medio, 2 agudo), igual en toda la canción:
    batería -> 3 grupos por bandas (bombo / caja / platillos); bajo -> grave; notas -> por registro."""
    clase = np.ones(len(evs), int)
    tambor = [i for i, e in enumerate(evs) if e["principal"]["pista"] in ("drums", "mezcla")]
    if len(tambor) >= 9:
        X = np.array([evs[i]["principal"]["bandas"] for i in tambor])
        for i, c in zip(tambor, kmedias(X)):
            clase[i] = int(c)
    tonos = [e["principal"]["tono"] for e in evs if e["principal"]["tono"] is not None and e["principal"]["pista"] != "bass"]
    lo, hi = np.percentile(tonos, [33, 67]) if len(tonos) >= 6 else (None, None)
    for i, e in enumerate(evs):
        p = e["principal"]
        if p["pista"] == "bass":
            clase[i] = 0
        elif p["pista"] not in ("drums", "mezcla"):
            clase[i] = 1 if p["tono"] is None or lo is None else 0 if p["tono"] < lo else 2 if p["tono"] > hi else 1
    return clase


def rasgos_eventos(an, evs):
    """Rasgos de cada evento para el modelo Guitar Hero (NO cambiar: los modelos dependen del orden)."""
    beats = an["beats"]
    T = np.array([e["t"] for e in evs])
    rms = an["rms"]
    ref = np.percentile(rms, 90) + 1e-9
    filas = []
    for e in evs:
        f = []
        for k in PISTAS + ("mezcla",):
            ps = [x for x in e["partes"] if x["pista"] == k]
            f += [max([x["fuerza"] for x in ps] or [0]), max([x["rel_db"] for x in ps] or [-40]),
                  max([x["mezcla"] for x in ps] or [0])]
        p = e["principal"]
        _, fr, w = posicion_metrica(beats, e["t"])
        f += [e["importancia"], len(e["partes"]), w, fr, *[float(abs(fr - q) < 0.07 or abs(fr - q) > 0.93 and q == 0) for q in (0, 0.25, 0.5, 0.75)],
              p["sostiene"], np.nan if p["tono"] is None else p["tono"], *p["bandas"],
              rms[min(len(rms) - 1, int(e["t"] * A.SR / A.HOP))] / ref]
        filas.append(f)
    X = np.array(filas, float)
    imp = X[:, 3 * len(PISTAS) + 3]
    dens = np.array([np.sum(np.abs(T - t) < 1.0) for t in T], float)
    local = np.array([imp[np.abs(T - t) < 2].max() for t in T])
    gap_a = np.r_[9.0, np.diff(T)]
    gap_d = np.r_[np.diff(T), 9.0]
    tempo = np.full(len(T), 60 / np.median(np.diff(beats)))
    X = np.c_[X, dens, imp / (local + 1e-9), gap_a, gap_d, gap_a / (60 / tempo), gap_d / (60 / tempo), tempo]
    base = X[:, :3 * len(PISTAS) + 3]
    ctx = [np.roll(base, k, 0) for k in (-2, -1, 1, 2)]
    return np.concatenate([X] + ctx, 1)


def probabilidad_gh(an, evs, dif):
    """Probabilidad de que un charter de Guitar Hero convierta cada evento en nota (Medium / Hard).
    None si faltan los modelos."""
    r1 = os.path.join(CARPETA_MODELOS, "gh_expert.npz")
    r2 = os.path.join(CARPETA_MODELOS, f"gh_{REDUCCION_GH[dif]}.npz")
    if not (os.path.exists(r1) and os.path.exists(r2)) or len(evs) < 5:
        return None
    from arboles import Modelo
    X = rasgos_eventos(an, evs)
    return Modelo(r1).probabilidad(X) * Modelo(r2).probabilidad(X)


def parte_melodia(ev):
    """El ataque de la línea melódica en este evento: la guitarra si ataca, si no la voz, el piano
    u otros (el bajo y la batería no cuentan). None si aquí no hay melodía."""
    for k in MELODIA:
        ps = [x for x in ev["partes"] if x["pista"] == k]
        if ps:
            return max(ps, key=lambda x: x["fuerza"])
    return None


# --------------------------------------------------------------------------
# Parte 2: estructura de la música
# --------------------------------------------------------------------------
def _rasgos_por_beat(y, Lm, beats):
    """Por cada beat: timbre (32 bandas), armonía (12 notas) y energía. Sirve para encontrar las
    secciones y los compases que se repiten."""
    import librosa
    n_b = len(beats) - 1
    cuadro = lambda t: int(np.clip(round(t * A.SR / A.HOP), 0, Lm.shape[1] - 1))
    mel = Lm.reshape(32, 4, -1).mean(1)
    hop_c = 2048
    cro = librosa.feature.chroma_stft(y=y.astype(np.float32), sr=A.SR, n_fft=4096, hop_length=hop_c)
    timbre, armonia, energia = np.zeros((n_b, 32)), np.zeros((n_b, 12)), np.zeros(n_b)
    for i in range(n_b):
        a, b = cuadro(beats[i]), max(cuadro(beats[i]) + 1, cuadro(beats[i + 1]))
        timbre[i] = mel[:, a:b].mean(1)
        ca = int(np.clip(beats[i] * A.SR / hop_c, 0, cro.shape[1] - 1))
        cb = int(np.clip(beats[i + 1] * A.SR / hop_c, ca + 1, cro.shape[1]))
        armonia[i] = cro[:, ca:cb].mean(1)
        sa, sb = int(max(0, beats[i]) * A.SR), int(max(0, beats[i + 1]) * A.SR)
        seg = y[sa:max(sa + 1, sb)]
        energia[i] = float(np.sqrt(np.mean(seg * seg))) if len(seg) else 0.0
    return dict(timbre=timbre, armonia=armonia, energia=energia)


def _cos(a, b):
    return float(np.dot(a, b) / (np.linalg.norm(a) * np.linalg.norm(b) + 1e-12))


def compases(an, evs):
    """Dónde cae el "1" de cada compás (se asume 4/4). Devuelve los índices de beat que abren compás.
    Pista: el bombo y los cambios de armonía caen en el 1 (y el 3); los cambios de sección, en el 1."""
    beats = an["beats"]
    n_b = len(beats) - 1
    pb = an["por_beat"]
    grave = np.zeros(n_b)
    cuadros = an["bandas_mezcla"].shape[1]
    for i in range(n_b):
        f = int(np.clip(round(beats[i] * A.SR / A.HOP), 0, cuadros - 1))
        grave[i] = an["bandas_mezcla"][0, max(0, f - 12):f + 13].max()
    arm = pb["armonia"]
    cambio = np.r_[0.0, [1 - _cos(arm[i], arm[i - 1]) for i in range(1, n_b)]]
    salto = np.r_[0.0, np.abs(np.diff(np.log(pb["energia"] + 1e-4)))]
    z = lambda x: (x - x.mean()) / (x.std() + 1e-9)
    punt = z(grave) + 0.8 * z(cambio) + 0.6 * z(salto)
    por_fase = np.array([punt[p::4].mean() for p in range(4)])
    # los cambios grandes de la música (entra el coro, vuelve el verso) empiezan en el "1":
    # los picos de novedad (8 beats antes contra 8 después) votan por su fase
    F = np.c_[pb["timbre"], 2.0 * arm, 3.0 * np.log(pb["energia"] + 1e-4)[:, None]]
    F = (F - F.mean(0)) / (F.std(0) + 1e-9)
    nov = np.zeros(n_b)
    for i in range(8, n_b - 8):
        nov[i] = 1 - _cos(F[i - 8:i].mean(0), F[i:i + 8].mean(0))
    votos = np.zeros(4)
    picos = [i for i in range(8, n_b - 8) if nov[i] == nov[max(0, i - 6):i + 7].max() and nov[i] > nov.mean() + nov.std()]
    for i in picos:
        votos[i % 4] += nov[i]
    if votos.sum() > 0:
        por_fase = por_fase / (np.abs(por_fase).max() + 1e-9) + 1.5 * votos / votos.sum()
    fase = int(np.argmax(por_fase))
    return list(range(fase, n_b, 4))


def secciones(an, inicio_compas):
    """Parte la canción en secciones (cambios de timbre, armonía y energía entre compases) y marca
    cuáles son la misma música (misma letra: A, B, C...)."""
    beats, pb = an["beats"], an["por_beat"]
    n_b = len(beats) - 1
    ic = list(inicio_compas)
    if len(ic) < 6:
        return [dict(t0=0.0, t1=an["duracion"], etiqueta="A", energia=1.0, repite=-1, compas0=0, compas1=len(ic))]
    F = []
    for k, b0 in enumerate(ic):
        b1 = min(n_b, b0 + 4)
        F.append(np.r_[pb["timbre"][b0:b1].mean(0), 2.0 * pb["armonia"][b0:b1].mean(0),
                       3.0 * np.log(pb["energia"][b0:b1].mean() + 1e-4)])
    F = np.array(F)
    F = (F - F.mean(0)) / (F.std(0) + 1e-9)
    n = len(F)
    S = np.array([[_cos(F[i], F[j]) for j in range(n)] for i in range(n)])
    # novedad de Foote: núcleo de tablero de ajedrez de 4 compases a cada lado
    w = 4
    nov = np.zeros(n)
    for i in range(1, n):
        a0, a1, b1 = max(0, i - w), i, min(n, i + w)
        if a1 - a0 < 2 or b1 - a1 < 2:
            continue
        dentro = (S[a0:a1, a0:a1].mean() + S[a1:b1, a1:b1].mean()) / 2
        nov[i] = dentro - S[a0:a1, a1:b1].mean()
    umbral = max(0.25, float(np.mean(nov) + 0.6 * np.std(nov)))
    cortes = [0]
    for i in np.argsort(-nov):
        if nov[i] < umbral:
            break
        if all(abs(int(i) - c) >= 4 for c in cortes) and n - i >= 2:
            cortes.append(int(i))
    cortes = sorted(cortes) + [n]
    e_ref = np.percentile(pb["energia"], 90) + 1e-9
    secs = []
    for a, b in zip(cortes[:-1], cortes[1:]):
        b0 = ic[a]
        b1 = ic[b] if b < n else n_b
        secs.append(dict(t0=float(beats[b0]) if a else 0.0, t1=float(beats[b1]) if b < n else float(an["duracion"]),
                         compas0=a, compas1=b, energia=float(np.clip(pb["energia"][b0:b1].mean() / e_ref, 0, 1.5)),
                         _f=F[a:b].mean(0)))
    # misma música = mismo timbre/armonía/energía (se agrupan de la más parecida a la menos)
    letras, protos = [], []
    for s in secs:
        mejor, sim = -1, 0.60
        for j, p in enumerate(protos):
            c = _cos(s["_f"], p)
            if c > sim:
                mejor, sim = j, c
        if mejor < 0:
            protos.append(s["_f"])
            mejor = len(protos) - 1
        letras.append(mejor)
    for k, s in enumerate(secs):
        s["etiqueta"] = chr(ord("A") + letras[k] % 26)
        s["repite"] = next((j for j in range(k) if letras[j] == letras[k]), -1)
        del s["_f"]
    return secs


def silencios(an, minimo=0.6):
    """Tramos casi sin sonido (silencio) y tramos de poca actividad. [(t0, t1, tipo)]"""
    rms = an["rms"]
    ref = np.percentile(rms, 90) + 1e-9
    paso = A.HOP / A.SR
    out = []
    for tipo, umbral in (("silencio", 0.04), ("poca_actividad", 0.15)):
        bajo = rms < umbral * ref
        i = 0
        while i < len(bajo):
            if bajo[i]:
                j = i
                while j < len(bajo) and bajo[j]:
                    j += 1
                if (j - i) * paso >= minimo:
                    out.append((round(i * paso, 3), round(min(an["duracion"], j * paso), 3), tipo))
                i = j
            else:
                i += 1
    return sorted(out)


def frases(an, evs, secs):
    """Frases de la melodía: grupos de notas seguidas, separados por un respiro (silencio de la línea
    de más de ~1 tiempo) o por un cambio de sección. Con pistas, la línea es la guitarra (o la voz,
    el piano u otros); sin pistas, todos los golpes claros de la mezcla.
    Devuelve (lista de frases, índice de frase de cada evento o -1)."""
    beat = float(np.median(np.diff(an["beats"])))
    con_pistas = an.get("con_pistas")
    linea = []
    for i, e in enumerate(evs):
        p = parte_melodia(e) if con_pistas else e["principal"]
        if p is not None:
            linea.append((i, e["t"], p.get("sostiene_largo", 0.0)))
    de_evento = np.full(len(evs), -1, int)
    if not linea:
        return [], de_evento
    cortes_sec = [s["t0"] for s in secs[1:]]
    respiro = max(0.45, 1.0 * beat)
    grupos, g = [], [linea[0]]
    for ant, act in zip(linea[:-1], linea[1:]):
        fin_ant = ant[1] + min(ant[2], 0.75 * (act[1] - ant[1]))
        cruza = any(ant[1] < c - 0.05 <= act[1] for c in cortes_sec) and act[1] - ant[1] > 0.6 * beat
        if act[1] - fin_ant > respiro or act[1] - ant[1] > 2.5 * beat or cruza:
            grupos.append(g)
            g = []
        g.append(act)
    grupos.append(g)
    # frases muy largas (más de ~8 compases) se parten en su respiro más grande
    final = []
    pila = grupos[::-1]
    while pila:
        g = pila.pop()
        if g[-1][1] - g[0][1] > 32 * beat and len(g) >= 8:
            huecos = [g[k + 1][1] - g[k][1] for k in range(len(g) - 1)]
            centro = [h if 2 <= k < len(huecos) - 2 else -1 for k, h in enumerate(huecos)]
            k = int(np.argmax(centro))
            pila.append(g[k + 1:])
            pila.append(g[:k + 1])
        else:
            final.append(g)
    out = []
    for k, g in enumerate(final):
        for i, _, _ in g:
            de_evento[i] = k
        out.append(dict(t0=round(g[0][1], 3), t1=round(g[-1][1] + g[-1][2], 3), notas=len(g),
                        primero=g[0][0], ultimo=g[-1][0]))
    return out, de_evento


def repeticiones(an, evs, inicio_compas, secs):
    """Para cada compás: ¿repite a uno anterior? (mismo patrón de ataques y misma música). Devuelve
    (compás modelo de cada compás, o -1) y la casilla (semicorchea 0..15) de cada evento en su compás."""
    beats, pb = an["beats"], an["por_beat"]
    n_b = len(beats) - 1
    ic = list(inicio_compas)
    n = len(ic)
    compas_ev = np.full(len(evs), -1, int)
    casilla_ev = np.full(len(evs), -1, int)
    firma = np.zeros((n, 32))
    ic_arr = np.array(ic)
    for i, e in enumerate(evs):
        b, fr, _ = posicion_metrica(beats, e["t"])
        k = int(np.searchsorted(ic_arr, b, side="right") - 1)
        if k < 0:
            continue
        pos = (b - ic[k]) + fr
        s = int(round(pos * 4))
        if s >= 16:
            k, s = k + 1, s - 16
            if k >= n:
                continue
        if abs(pos * 4 - round(pos * 4)) > 0.34:          # fuera de la rejilla (tresillo, adorno): sin casilla
            compas_ev[i] = k
            continue
        compas_ev[i], casilla_ev[i] = k, s
        mel = parte_melodia(e) is not None or not an.get("con_pistas")
        firma[k, s + (0 if mel else 16)] = max(firma[k, s + (0 if mel else 16)], e["importancia"])
    F = np.array([np.r_[pb["timbre"][b0:min(n_b, b0 + 4)].mean(0), 2.0 * pb["armonia"][b0:min(n_b, b0 + 4)].mean(0)] for b0 in ic])
    F = (F - F.mean(0)) / (F.std(0) + 1e-9)
    modelo = np.full(n, -1, int)
    for k in range(n):
        if firma[k].sum() <= 0:
            continue
        mejor, sim = -1, 0.80
        for j in range(k):
            if modelo[j] >= 0 or firma[j].sum() <= 0:
                continue                                    # solo contra compases "modelo" (los primeros de su tipo)
            c = 0.6 * _cos(firma[k], firma[j]) + 0.4 * max(0.0, _cos(F[k], F[j]))
            if c > sim:
                mejor, sim = j, c
        modelo[k] = mejor
    return modelo, compas_ev, casilla_ev


def estructura(an, evs):
    """Todo lo que el generador necesita saber de la forma de la canción."""
    ic = compases(an, evs)
    secs = secciones(an, ic)
    fr, frase_ev = frases(an, evs, secs)
    modelo, compas_ev, casilla_ev = repeticiones(an, evs, ic, secs)
    T = np.array([e["t"] for e in evs])
    seccion_ev = np.array([next((j for j, s in enumerate(secs) if s["t0"] <= t < s["t1"]), len(secs) - 1) for t in T], int) \
        if len(T) else np.zeros(0, int)
    return dict(inicio_compas=ic, secciones=secs, frases=fr, frase_ev=frase_ev, silencios=silencios(an),
                compas_modelo=modelo, compas_ev=compas_ev, casilla_ev=casilla_ev, seccion_ev=seccion_ev)
