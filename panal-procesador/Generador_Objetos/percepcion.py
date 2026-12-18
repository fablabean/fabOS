"""
percepcion.py - ¿se OYE un ataque en la mezcla en este instante? (versión 10)

Las pistas separadas (Demucs) traen restos de otros instrumentos y notas que en la mezcla quedan
tapadas: un ataque claro en la pista de la guitarra puede no oírse en la canción. El jugador oye la
MEZCLA, así que una abeja solo se pone donde la mezcla tiene un ataque que sobresale de lo que suena
alrededor:

  novedad    subida de energía (dB) en 24 bandas de 40 Hz a 10 kHz, ventana de 23 ms cada 1.45 ms,
             comparada con hace 12 ms (máximo entre bandas vecinas: el vibrato no cuenta)
  saliencia  (pico - mediana de los 2 s alrededor) / (percentil 95 de los 2 s - mediana)
             >= 1.0: ataque claro (en canciones de prueba con la verdad exacta, el 99.6% de los ataques
             reales pasa y solo el 8% de los instantes sin nota, casi todos ecos que también se oyen)

También da el instante del pico en la mezcla: cuando la pista y la mezcla no coinciden (sangrado,
dos instrumentos casi juntos), la abeja va donde se oye.
"""
import numpy as np
from scipy.ndimage import maximum_filter1d, median_filter

NFFT = 1024                 # 23 ms a 44.1 kHz
HOP = 64                    # 1.45 ms
LAG = 8                     # ~12 ms
CLARO = 1.0                 # saliencia mínima de un ataque que se oye claro
MUY_CLARO = 2.0             # claro sin dudas (para eventos que el modelo puntúa bajo: timbres que no conoce)
RETRASO_PICO = 0.002        # el pico de la novedad llega ~2 ms después del ataque real (medido)


class Percepcion:
    def __init__(self, y, sr):
        self.sr = sr
        n = max(0, (len(y) - NFFT) // HOP)
        f = np.fft.rfftfreq(NFFT, 1 / sr)
        bordes = np.geomspace(40, 10000, 25)
        mascaras = [(f >= a) & (f < b) for a, b in zip(bordes[:-1], bordes[1:])]
        w = np.hanning(NFFT)
        L = np.empty((n, 24), np.float32)
        for c0 in range(0, n, 8192):                     # por trozos: no cabe todo en memoria
            c1 = min(n, c0 + 8192)
            idx = np.arange(NFFT)[None] + HOP * np.arange(c0, c1)[:, None]
            S = np.abs(np.fft.rfft(y[idx] * w, axis=1)) ** 2
            L[c0:c1] = 10 * np.log10(np.stack([S[:, m].sum(1) for m in mascaras], 1) + 1e-10)
        L = np.maximum(L, L.max() - 80)
        ref = maximum_filter1d(L, 3, axis=1)
        d = np.zeros(n)
        d[LAG:] = np.maximum(0, L[LAG:] - ref[:-LAG]).sum(1)
        self.t = (np.arange(n) * HOP + NFFT / 2) / sr
        self.d = d
        sub = 16
        ds = d[::sub]
        k = max(3, int(2.0 / (HOP * sub / sr))) | 1
        med = median_filter(ds, k, mode="nearest")
        from numpy.lib.stride_tricks import sliding_window_view
        pad = np.pad(ds, (k // 2, k // 2), mode="edge")
        p95 = np.percentile(sliding_window_view(pad, k), 95, axis=1)
        self.med = np.repeat(med, sub)[:n]
        self.p95 = np.repeat(p95, sub)[:n]

    def ataque(self, t, ventana=0.020):
        """(saliencia, instante del ataque en la mezcla) del pico más saliente a menos de `ventana` de t."""
        i0 = int(np.searchsorted(self.t, t - ventana))
        i1 = int(np.searchsorted(self.t, t + ventana))
        if i1 <= i0:
            return 0.0, t
        sal = (self.d[i0:i1] - self.med[i0:i1]) / (self.p95[i0:i1] - self.med[i0:i1] + 1e-9)
        j = int(np.argmax(sal))
        return float(sal[j]), float(self.t[i0 + j] - RETRASO_PICO)
