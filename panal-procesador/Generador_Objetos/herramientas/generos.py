#!/usr/bin/env python3
"""
generos.py - canciones de prueba de 8 GÉNEROS con la verdad exacta (versión 10).

Cada golpe y cada nota se coloca en una muestra conocida. Cada género trae sus trampas, las que hacen
fallar a un generador en canciones reales:
  rock         guitarra distorsionada con palm mute (ataques que se funden), voz ligada
  reggaeton    dembow, bajo 808 largo con glissando, voz de ataque suave, platillo de transición
  cumbia       güiro (raspado de ruido sin ataque marcado), congas, acordeón, bajo tumbao
  electronica  bombo en cada tiempo, pad con "sidechain" (sube después de cada bombo: subidas FALSAS),
               subidas de ruido (riser), lead supersierra, mucha reverberación
  balada       piano y cuerdas de ataque lentísimo (150-300 ms), escobillas suaves
  jazz         swing, ride, contrabajo caminante, piano de acompañamiento, saxo ligado con aire
  hiphop       bombo y caja secos, crujido de vinilo (clics FALSOS), voz rapeada (sílabas cortas)
  salsa        clave, timbales, campana, piano montuno sincopado, bronces

Pistas como las deja Demucs: drums (toda la percusión), bass (bajo/808), guitar, vocals, piano,
other (cuerdas, pads, sintetizadores, bronces, acordeón, saxo), cada una con algo de "sangrado" de
las demás. verdad.json: ataques musicales (t, pista, instrumento, fuerza) y ataques FALSOS (sonidos
que no son notas: clics de vinilo, subidas del sidechain).

    python generos.py salida/                 # los 8 géneros
    python generos.py salida/ --generos jazz salsa
"""
import argparse
import json
import os
import subprocess

import numpy as np
from scipy.signal import fftconvolve, butter, sosfilt

SR = 44100
PISTAS = ("drums", "bass", "guitar", "vocals", "piano", "other")


def hz(m):
    return 440.0 * 2 ** ((m - 69) / 12)


def ts(d):
    return np.arange(int(d * SR)) / SR


def filtro(x, tipo, f, orden=2):
    return sosfilt(butter(orden, f, btype=tipo, fs=SR, output="sos"), x)


def env(n, ataque, caida, sost=0.0):
    t = np.arange(n) / SR
    a = np.minimum(1.0, t / max(ataque, 1e-4))
    return a * (sost + (1 - sost) * np.exp(-t / max(caida, 1e-4)))


def fin_suave(x, ms=10):
    k = min(len(x), int(ms / 1000 * SR))
    x[-k:] *= np.linspace(1, 0, k)
    return x


# ---------------------------------------------------------------- percusión
class Perc:
    def __init__(self, rng):
        self.r = rng

    def ruido(self, d):
        return self.r.standard_normal(int(d * SR))

    def bombo(self, f=1.0):
        t = ts(.4)
        fr = 48 + 90 * np.exp(-t / .03)
        return f * (np.sin(2 * np.pi * np.cumsum(fr) / SR) * env(len(t), .001, .12) + self.ruido(.4) * np.exp(-t / .004) * .3)

    def bombo808(self, f=1.0, m=36):
        t = ts(.9)
        fr = hz(m) + 60 * np.exp(-t / .02)
        return f * np.tanh(1.5 * np.sin(2 * np.pi * np.cumsum(fr) / SR)) * env(len(t), .002, .35)

    def caja(self, f=1.0):
        t = ts(.25)
        return f * (.6 * filtro(self.ruido(.25), "highpass", 900) * env(len(t), .0007, .06) + .5 * np.sin(2 * np.pi * 190 * t) * np.exp(-t / .04))

    def palmas(self, f=1.0):
        x = np.zeros(int(.25 * SR))
        for k, dt in enumerate((0, .008, .017)):              # 3 palmas casi juntas: el ataque es el primero
            i = int(dt * SR)
            y = filtro(self.ruido(.2), "bandpass", [900, 3500]) * env(int(.2 * SR), .0005, .03 if k < 2 else .08)
            x[i:i + len(y)] += y[:len(x) - i] * (.7 if k < 2 else 1)
        return f * x

    def hihat(self, f=1.0, abierto=False):
        d = .3 if abierto else .06
        return f * .3 * filtro(self.ruido(d), "highpass", 6500) * env(int(d * SR), .0005, .09 if abierto else .015)

    def platillo(self, f=1.0):
        return f * .45 * filtro(self.ruido(1.6), "highpass", 4000) * env(int(1.6 * SR), .001, .5)

    def ride(self, f=1.0):
        t = ts(.8)
        tono = sum(np.sin(2 * np.pi * fr * t) for fr in (3150, 4870, 6230)) / 3
        return f * .3 * (tono * .6 + filtro(self.ruido(.8), "highpass", 5000) * .5) * env(len(t), .0008, .25)

    def escobilla(self, f=1.0):
        return f * .35 * filtro(self.ruido(.18), "bandpass", [1500, 8000]) * env(int(.18 * SR), .012, .05)

    def conga(self, f=1.0, tono=220):
        t = ts(.3)
        fr = tono * (1 + .25 * np.exp(-t / .01))
        return f * (np.sin(2 * np.pi * np.cumsum(fr) / SR) * env(len(t), .0008, .09) + filtro(self.ruido(.3), "bandpass", [600, 3000]) * np.exp(-t / .006) * .4)

    def timbal(self, f=1.0):
        t = ts(.4)
        return f * (np.sin(2 * np.pi * 420 * t) * .6 + np.sin(2 * np.pi * 690 * t) * .3 + filtro(self.ruido(.4), "highpass", 2000) * .4) * env(len(t), .0006, .08)

    def campana(self, f=1.0):
        t = ts(.35)
        return f * .5 * (np.sin(2 * np.pi * 835 * t) + .6 * np.sin(2 * np.pi * 1240 * t)) * env(len(t), .0005, .07)

    def clave(self, f=1.0):
        t = ts(.12)
        return f * .7 * np.sin(2 * np.pi * 2500 * t) * env(len(t), .0003, .018)

    def guiro(self, f=1.0, d=.18):
        """raspado: ráfaga de micro-clics con subida de 25 ms (sin un ataque marcado)"""
        n = int(d * SR)
        t = np.arange(n) / SR
        dientes = (np.sin(2 * np.pi * 110 * t) > .7).astype(float)
        return f * .5 * filtro(self.ruido(d) * (.3 + dientes), "bandpass", [2000, 7000]) * env(n, .025, d * .6, .3)

    def shaker(self, f=1.0):
        return f * .2 * filtro(self.ruido(.09), "highpass", 5000) * env(int(.09 * SR), .006, .03)

    def clic_vinilo(self, f=1.0):
        x = self.ruido(.004) * np.exp(-ts(.004) / .0008)
        return f * .25 * x


# ---------------------------------------------------------------- notas
def nota(m, d, f, timbre, rng):
    n = int(d * SR)
    t = np.arange(n) / SR
    f0 = hz(m)
    vib = 0.0
    if timbre == "bajo":
        arm, at, ca, so = [1, .5, .3, .15], .004, d * .8, 0
    elif timbre == "bajo808":
        arm, at, ca, so = [1, .15], .003, d * 1.5, .5
    elif timbre == "contrabajo":
        arm, at, ca, so = [1, .6, .3, .2], .006, .35, 0
    elif timbre == "guitarra":
        arm, at, ca, so = [1, .7, .6, .4, .35, .25, .2], .003, d * 1.2, .3
    elif timbre == "palm":                                 # guitarra apagada con la palma: corta y grave
        arm, at, ca, so = [1, .8, .5, .3], .002, .07, 0
    elif timbre == "piano":
        arm, at, ca, so = [1, .4, .25, .1], .002, .5, 0
    elif timbre == "voz":
        arm, at, ca, so = [1, .3, .15], .04, d * 3, .6
        vib = .25
    elif timbre == "rap":
        arm, at, ca, so = [1, .5, .3, .2], .012, .09, 0
    elif timbre == "cuerdas":
        arm, at, ca, so = [1, .5, .35, .25, .15], rng.uniform(.15, .3), d * 3, .8
        vib = .12
    elif timbre == "pad":
        arm, at, ca, so = [1, .5, .3], .3, d * 4, .9
    elif timbre == "pluck":
        arm, at, ca, so = [1, .6, .4, .3, .2], .001, .12, 0
    elif timbre == "lead":
        arm, at, ca, so = [1, .5, .33, .25, .2, .16], .005, d * 2, .7
    elif timbre == "metal":                                # bronces
        arm, at, ca, so = [1, .8, .7, .55, .4, .3], .025, d * 2, .6
    elif timbre == "acordeon":
        arm, at, ca, so = [1, .1, .5, .1, .3], .015, d * 3, .8
        vib = .08
    elif timbre == "saxo":
        arm, at, ca, so = [1, .6, .4, .3, .2], .035, d * 2, .7
        vib = .2
    else:
        raise ValueError(timbre)
    v = vib * np.sin(2 * np.pi * 5.5 * t) * np.minimum(1, t / .25)
    if timbre == "bajo808":
        v = v + np.where(t > d * .6, -2 * (t - d * .6) / (d * .4), 0)     # glissando hacia abajo al final
    fase = 2 * np.pi * np.cumsum(f0 * 2 ** (v / 12)) / SR
    y = sum(a * np.sin(k * fase) for k, a in enumerate(arm, 1))
    if timbre in ("guitarra", "palm"):
        y = np.tanh(2.2 * y)
    if timbre == "saxo":
        y = y + .15 * rng.standard_normal(n) * env(n, .02, .08)          # aire
    return fin_suave(f * .3 * y * env(n, at, ca, so))


# ---------------------------------------------------------------- canción
class Cancion:
    def __init__(self, genero, bpm, compases, semilla, swing=0.0):
        self.g, self.bpm, self.swing = genero, bpm, swing
        self.rng = np.random.default_rng(semilla)
        self.p = Perc(self.rng)
        self.t0 = 0.6
        self.dur = self.t0 + compases * 4 * 60 / bpm + 3
        self.n = int(self.dur * SR)
        self.pistas = {k: np.zeros(self.n) for k in PISTAS}
        self.verdad, self.falsos = [], []

    def t(self, beat):
        b = int(np.floor(beat + 1e-9))
        fr = beat - b
        if self.swing and abs(fr - .5) < 1e-6:
            fr = .5 + self.swing / 2
        return self.t0 + (b + fr) * 60 / self.bpm

    def poner(self, pista, x, t, instr, fuerza, falso=False):
        i = int(round(t * SR))
        if i >= self.n:
            return
        j = min(self.n, i + len(x))
        self.pistas[pista][i:j] += x[:j - i]
        (self.falsos if falso else self.verdad).append(dict(t=round(i / SR, 5), pista=pista, instrumento=instr, fuerza=round(float(fuerza), 3)))

    def golpe(self, pista, instr, beat, f=1.0, **kw):
        self.poner(pista, getattr(self.p, instr)(f, **kw), self.t(beat), instr, f)

    def nota(self, pista, timbre, beat, m, dur_beats, f=1.0):
        self.poner(pista, nota(m, dur_beats * 60 / self.bpm, f, timbre, self.rng), self.t(beat), timbre, f)

    def terminar(self, salida, reverb=.25, sangrado=.04):
        rng = self.rng
        ir = rng.standard_normal(int(1.2 * SR)) * np.exp(-np.arange(int(1.2 * SR)) / (.35 * SR))
        ir /= np.sqrt(np.sum(ir ** 2))
        for k in self.pistas:
            if k != "bass":
                self.pistas[k] = self.pistas[k] + fftconvolve(self.pistas[k], ir)[:self.n] * reverb
        mezcla = sum(self.pistas.values())
        mezcla = np.tanh(mezcla / (np.percentile(np.abs(mezcla), 99.9) + 1e-9)) * .9     # "masterización"
        pico = np.abs(mezcla).max() + 1e-9
        crudo = sum(self.pistas.values())
        escala = .9 / (np.abs(crudo).max() + 1e-9)
        d = os.path.join(salida, self.g)
        os.makedirs(os.path.join(d, "pistas"), exist_ok=True)
        escribir(os.path.join(d, "mezcla.wav"), mezcla / pico * .9)
        for k, v in self.pistas.items():
            # sangrado como el de Demucs: algo de todo lo demás, más fuerte en las frecuencias de esa pista
            resto = crudo - v
            banda = {"bass": ("lowpass", 250), "drums": None, "guitar": ("bandpass", [200, 4000]), "vocals": ("bandpass", [250, 5000]),
                     "piano": ("bandpass", [150, 4000]), "other": ("bandpass", [150, 6000])}[k]
            s = filtro(resto, banda[0], banda[1]) if banda else resto
            escribir(os.path.join(d, "pistas", k + ".wav"), (v + sangrado * resto + 2 * sangrado * s) * escala)
        with open(os.path.join(d, "verdad.json"), "w") as f:
            json.dump(dict(genero=self.g, bpm=self.bpm, swing=self.swing,
                           ataques=sorted(self.verdad, key=lambda x: x["t"]),
                           falsos=sorted(self.falsos, key=lambda x: x["t"])), f)
        return d


def escribir(ruta, y):
    pcm = (np.clip(y, -1, 1) * 32767).astype("<i2").tobytes()
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-f", "s16le", "-ar", str(SR), "-ac", "1", "-i", "-", ruta], input=pcm, check=True)


# ---------------------------------------------------------------- géneros
def progresion(rng, raiz, n=4):
    grados = [[0, 3, 7], [5, 8, 12], [7, 10, 14], [3, 7, 10], [8, 12, 15], [10, 14, 17]]
    return [grados[i] for i in [0] + list(rng.choice(range(1, 6), n - 1, replace=False))]


def melodia(rng, n_notas, raiz, escala=(0, 2, 3, 5, 7, 8, 10, 12, 14, 15, 17)):
    i = 4
    out = []
    for _ in range(n_notas):
        i = int(np.clip(i + rng.choice([-2, -1, -1, 0, 1, 1, 2, 3]), 0, len(escala) - 1))
        out.append(raiz + escala[i])
    return out


def rock(s):
    s.g = "rock"
    raiz, rng = 40, s.rng
    prog = progresion(rng, raiz)
    mel = melodia(rng, 16, raiz + 24)
    for c in range(32):
        b0 = c * 4
        acorde = prog[c % 4]
        coro = 16 <= c < 28
        if c % 8 == 0:
            s.golpe("drums", "platillo", b0, .9)
        for b in range(4):
            s.golpe("drums", "bombo" if b % 2 == 0 else "caja", b0 + b, 1.0)
            for h in (0, .5):
                s.golpe("drums", "hihat", b0 + b + h, .5)
        for k in range(8):                                       # guitarra: palm mute en el verso, acordes en el coro
            if coro and k % 4 == 0:
                s.nota("guitar", "guitarra", b0 + k / 2, raiz + 12 + acorde[0], 1.8, 1.0)
            elif not coro:
                s.nota("guitar", "palm", b0 + k / 2, raiz + 12 + acorde[0], .4, .8)
        for q in (0, 1.5, 2, 3):
            s.nota("bass", "bajo", b0 + q, raiz + acorde[0], .4, .8)
        if coro and c % 2 == 0:
            for k, q in enumerate((0, 1, 2, 3.5)):
                s.nota("vocals", "voz", b0 + q, mel[(c * 2 + k) % 16], 1.0, .7)


def reggaeton(s):
    s.g = "reggaeton"
    raiz, rng = 38, s.rng
    mel = melodia(rng, 12, raiz + 26)
    for c in range(36):
        b0 = c * 4
        if c % 8 == 7:
            s.golpe("drums", "platillo", b0 + 3.5, .7)
        for b in range(4):
            s.golpe("drums", "bombo", b0 + b, 1.0)
            s.golpe("drums", "caja", b0 + b + .75, .8)          # dembow: 3+3+2
            if b % 2 == 1:
                s.golpe("drums", "caja", b0 + b + .5, .7)
            s.golpe("drums", "hihat", b0 + b + .5, .35)
        s.nota("bass", "bajo808", b0, raiz, 2.5, 1.0)
        s.nota("bass", "bajo808", b0 + 2.75, raiz + 3, 1.2, .9)
        for k, q in enumerate((.5, 1, 1.75, 2.5, 3)):           # voz cantada suave
            if c >= 4:
                s.nota("vocals", "voz", b0 + q, mel[(c + k) % 12], .45, .6)
        if c % 2 == 0:
            for q in (0, 1.5, 3):
                s.nota("other", "pluck", b0 + q, raiz + 24 + [0, 7, 3][int(q) % 3], .5, .5)


def cumbia(s):
    s.g = "cumbia"
    raiz, rng = 43, s.rng
    mel = melodia(rng, 16, raiz + 24, (0, 2, 4, 5, 7, 9, 11, 12, 14, 16))
    for c in range(36):
        b0 = c * 4
        for b in range(4):
            s.golpe("drums", "guiro", b0 + b, .8, d=.2)
            s.golpe("drums", "guiro", b0 + b + .5, .6, d=.1)
            s.golpe("drums", "conga", b0 + b + .5, .7, tono=330)
            if b % 2 == 1:
                s.golpe("drums", "conga", b0 + b + .75, .6, tono=230)
            s.golpe("drums", "bombo", b0 + b, .5)
        for q, g in ((0, 0), (1.5, 7), (2, 0), (3.5, 7)):
            s.nota("bass", "bajo", b0 + q, raiz - 12 + g + (5 if c % 2 else 0), .45, .9)
        for k, q in enumerate((0, .5, 1, 2, 2.5, 3)):
            if c >= 2:
                s.nota("other", "acordeon", b0 + q, mel[(c * 3 + k) % 16], .45, .7)


def electronica(s):
    s.g = "electronica"
    raiz, rng = 41, s.rng
    mel = melodia(rng, 16, raiz + 24)
    pad = np.zeros(s.n)
    for c in range(40):
        b0 = c * 4
        drop = 16 <= c < 32
        for b in range(4):
            s.golpe("drums", "bombo", b0 + b, 1.0)
            s.golpe("drums", "hihat", b0 + b + .5, .6, abierto=True)
            if b % 2 == 1:
                s.golpe("drums", "palmas", b0 + b, .8)
        if c in (14, 15):                                       # subida de ruido antes del drop (sin ataque)
            n = int(4 * 60 / s.bpm * SR)
            r = filtro(s.rng.standard_normal(n), "highpass", 3000) * np.linspace(0, .5, n) ** 2
            i = int(s.t(b0) * SR)
            s.pistas["other"][i:i + n] += r[:s.n - i]
        if drop:
            for k in range(8):
                s.nota("other", "lead", b0 + k / 2, mel[(c * 8 + k) % 16], .45, .7)
        s.nota("bass", "bajo", b0 + .5, raiz, .4, .8)
        s.nota("bass", "bajo", b0 + 2.5, raiz + 3, .4, .8)
        # pad con sidechain: el volumen se hunde en cada bombo y SUBE después (subida falsa, no es una nota)
        x = nota(raiz + 12, 4 * 60 / s.bpm, .5, "pad", s.rng) + nota(raiz + 19, 4 * 60 / s.bpm, .4, "pad", s.rng)
        i = int(s.t(b0) * SR)
        pad[i:i + len(x)] += x[:s.n - i]
    beat_n = 60 / s.bpm
    tt = np.arange(s.n) / SR - s.t0
    fase = (tt % beat_n) / beat_n
    sc = np.clip(fase / .45, 0, 1) ** 1.5                     # sube en 45% del beat
    s.pistas["other"] += pad * (.15 + .85 * sc)
    for b in range(160):
        s.falsos.append(dict(t=round(s.t(b) + .45 * beat_n * .6, 5), pista="other", instrumento="sidechain", fuerza=.5))


def balada(s):
    s.g = "balada"
    raiz, rng = 45, s.rng
    prog = progresion(rng, raiz)
    mel = melodia(rng, 16, raiz + 12)
    for c in range(24):
        b0 = c * 4
        acorde = prog[c % 4]
        for q in (0, 1, 2, 3):                                   # piano: arpegio en negras
            s.nota("piano", "piano", b0 + q, raiz + 12 + acorde[q % 3], 1.0, .7)
        s.nota("other", "cuerdas", b0, raiz + acorde[0], 4.0, .6)       # cuerdas: ataque lentísimo
        s.nota("other", "cuerdas", b0, raiz + 12 + acorde[2], 4.0, .4)
        if c >= 4:
            for k, q in enumerate((0, 1.5, 2, 3)):
                s.nota("vocals", "voz", b0 + q, mel[(c * 4 + k) % 16], 1.4, .7)
        if c >= 8:
            for b in range(4):
                s.golpe("drums", "escobilla", b0 + b, .5 if b % 2 else .3)
            s.nota("bass", "bajo", b0, raiz - 12 + acorde[0], 1.8, .6)


def jazz(s):
    s.g = "jazz"
    raiz, rng = 41, s.rng
    mel = melodia(rng, 20, raiz + 24, (0, 2, 3, 5, 7, 9, 10, 12, 14, 15, 17))
    for c in range(32):
        b0 = c * 4
        for b in range(4):
            s.golpe("drums", "ride", b0 + b, .6)
            if b % 2 == 1:
                s.golpe("drums", "ride", b0 + b + .5, .4)          # swing: la corchea tardía
                s.golpe("drums", "hihat", b0 + b, .3)
            s.nota("bass", "contrabajo", b0 + b, raiz - 12 + [0, 4, 7, 9, 10, 7, 5, 4][(c * 4 + b) % 8], .9, .8)
        for q in (1.5, 3):                                       # piano de acompañamiento
            s.nota("piano", "piano", b0 + q, raiz + 12 + [3, 10][int(q) % 2], .4, .45)
        if c >= 4:
            for k, (q, d) in enumerate(((0, 1), (1, .5), (1.5, .5), (2, 1.5), (3.5, .5))):
                s.nota("other", "saxo", b0 + q, mel[(c * 5 + k) % 20], d, .7)


def hiphop(s):
    s.g = "hiphop"
    raiz, rng = 38, s.rng
    for c in range(32):
        b0 = c * 4
        for q in (0, 1.75, 2.5):
            s.golpe("drums", "bombo", b0 + q, 1.0)
        for b in (1, 3):
            s.golpe("drums", "caja", b0 + b, 1.0)
        for k in range(8):
            s.golpe("drums", "hihat", b0 + k / 2, .4)
        s.nota("bass", "bajo", b0, raiz, 1.6, .8)
        s.nota("bass", "bajo", b0 + 2.5, raiz + 5, 1.2, .8)
        s.nota("piano", "piano", b0, raiz + 15, 2, .35)
        if c >= 2:                                                 # rap: sílabas cortas en semicorcheas sueltas
            for q in rng.choice(np.arange(0, 4, .25), 9, replace=False):
                s.nota("vocals", "rap", b0 + q, raiz + 22 + int(rng.integers(0, 4)), .22, .7)
    # crujido de vinilo: clics FALSOS por toda la canción
    for t in s.rng.uniform(s.t0, s.dur - 3, 300):
        x = s.p.clic_vinilo(s.rng.uniform(.3, 1.0))
        i = int(t * SR)
        s.pistas["other"][i:i + len(x)] += x
        s.falsos.append(dict(t=round(i / SR, 5), pista="other", instrumento="vinilo", fuerza=.5))


def salsa(s):
    s.g = "salsa"
    raiz, rng = 43, s.rng
    clave = (0, 1.5, 3, 5, 6)                                        # clave 3-2 en 2 compases
    for c in range(36):
        b0 = c * 4
        for q in clave:
            if b0 % 8 <= q < b0 % 8 + 4 or True:
                pass
        for q in (x for x in clave if c % 2 == (0 if x < 4 else 1)):
            s.golpe("drums", "clave", b0 + q % 4, .7)
        for b in range(4):
            s.golpe("drums", "campana", b0 + b, .6)
            s.golpe("drums", "conga", b0 + b + .5, .6, tono=300)
        if c % 4 == 3:
            for q in (2, 2.5, 3, 3.5):
                s.golpe("drums", "timbal", b0 + q, .8)
        for k, q in enumerate((.5, 1, 1.75, 2.5, 3, 3.75)):        # montuno sincopado
            s.nota("piano", "piano", b0 + q, raiz + 12 + [0, 4, 7, 12, 7, 4][k], .4, .6)
        for q in (1.5, 3.5):                                        # bajo tumbao (anticipado)
            s.nota("bass", "bajo", b0 + q, raiz - 12 + (0 if q < 2 else 7), .8, .9)
        if c % 4 in (1, 3):                                         # bronces: golpes
            for q in (0, .75, 2):
                s.nota("other", "metal", b0 + q, raiz + 19, .3, .8)


GENEROS = dict(rock=(rock, 132, 32, 0.0), reggaeton=(reggaeton, 92, 36, 0.0), cumbia=(cumbia, 96, 36, 0.0),
               electronica=(electronica, 126, 40, 0.0), balada=(balada, 72, 24, 0.0), jazz=(jazz, 140, 32, 0.34),
               hiphop=(hiphop, 90, 32, 0.0), salsa=(salsa, 180, 36, 0.0))


def crear(genero, salida, semilla=3, reverb=.25, sangrado=.04):
    f, bpm, compases, swing = GENEROS[genero]
    s = Cancion(genero, bpm, compases, semilla, swing)
    f(s)
    return s.terminar(salida, reverb, sangrado)


if __name__ == "__main__":
    p = argparse.ArgumentParser()
    p.add_argument("salida")
    p.add_argument("--generos", nargs="+", default=list(GENEROS))
    p.add_argument("--reverb", type=float, default=.25)
    p.add_argument("--sangrado", type=float, default=.04, help="cuánto de las otras pistas se cuela en cada una (Demucs real: 0.03-0.15)")
    p.add_argument("--semilla", type=int, default=3)
    a = p.parse_args()
    for g in a.generos:
        print(crear(g, a.salida, a.semilla, a.reverb, a.sangrado))
