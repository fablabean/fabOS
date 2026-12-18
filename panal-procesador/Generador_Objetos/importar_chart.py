#!/usr/bin/env python3
"""
importar_chart.py - convierte un chart de Guitar Hero / Clone Hero en niveles de Panal Rítmico
(generador de objetos, versión 9).

Acepta el .zip que descarga Tensor Hero (carpeta con notes.chart + song.mp3), un .sng de Clone Hero,
una carpeta de Clone Hero o un notes.chart / notes.mid suelto junto a su audio.

Qué hace con cada nota del chart:
  1. Carriles: de 5 botones a los 3 carriles fijos (verde -> izquierda, amarillo -> centro,
     naranja -> derecha; rojo y azul según hacia dónde va la melodía). Un acorde es UNA abeja.
  2. Sincronía: la compara con el audio y la mueve al sonido real más cercano (como mucho 60 ms,
     que es lo que pueden venir corridos los charts de Tensor Hero). Primero se mide el corrimiento
     general del chart y luego se afina nota por nota.
  3. Si no hay ningún sonido audible a 60 ms, o el sonido es dudoso (confianza baja), la nota se
     DESCARTA: no queda ninguna abeja sin respaldo musical.
  4. Simplifica para jugar con las manos (las que un charter conservaría en Medium / Hard primero)
     y aplica las mismas reglas de VR, tiempos de reacción y bombas/espinas/bonus que el generador.

    python importar_chart.py "cancion-tensor-hero.zip" --salida niveles --clics
"""
import argparse
import json
import os
import shutil
import sys
import tempfile
import zipfile

import numpy as np

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
sys.path.insert(0, os.path.join(AQUI, "herramientas"))
import importador_clonehero as ic     # noqa: E402
import analisis as AN                 # noqa: E402
import generador_objetos as G         # noqa: E402

AFINAR = 0.060           # s: lo más que se mueve una nota para llevarla a su sonido real
RESTO = 0.025            # s: ...o, descontado el corrimiento general del chart, lo que puede faltarle
CONFIANZA_MIN = 0.35     # por debajo de esto la nota se descarta (0 = sin sonido, 1 = sonido claro justo ahí)


def preparar(ruta, destino):
    """Deja en `destino` una carpeta con el chart y su audio. Devuelve la carpeta del chart."""
    if ruta.lower().endswith(".zip"):
        with zipfile.ZipFile(ruta) as z:
            for m in z.infolist():
                nombre = os.path.normpath(m.filename)
                if nombre.startswith("..") or os.path.isabs(nombre):     # zip malicioso
                    continue
                if not m.is_dir():
                    final = os.path.join(destino, nombre)
                    os.makedirs(os.path.dirname(final), exist_ok=True)
                    with z.open(m) as a, open(final, "wb") as b:
                        shutil.copyfileobj(a, b)
        ruta = destino
    elif ruta.lower().endswith(".sng"):
        return ic.extraer_sng(ruta, destino)
    if os.path.isfile(ruta):
        return os.path.dirname(os.path.abspath(ruta))
    for raiz, _, archivos in os.walk(ruta):
        if any(a.lower() in ("notes.chart", "notes.mid") for a in archivos):
            return raiz
    raise FileNotFoundError("No encontré notes.chart ni notes.mid dentro del archivo.")


def titulo_de(carpeta, ch):
    """Tensor Hero deja datos de plantilla en el [Song] del chart: el título sale del nombre de la
    carpeta del zip. Si el zip no trae carpeta, None (quien llama usa el nombre del archivo)."""
    base = os.path.basename(os.path.normpath(carpeta))
    if not base or base in (".", "chart", "chart_trabajo") or base.startswith(("chart_", "tmp", "sng_")):
        return ic.leer_ini(carpeta).get("name") or None      # un .sng trae su nombre en los metadatos
    return base


def notas_chart(ch, dif_ch):
    """Notas del chart en 3 carriles, una por instante (los acordes se juntan en una sola abeja)."""
    nv = ic.convertir(ch, dif_ch, "x", "dificil", ch.get("delay", 0.0))
    por_t = {}
    for x in nv["notas"]:
        por_t.setdefault(x["t"], []).append(x)
    out = []
    for t in sorted(por_t):
        g = por_t[t]
        x = dict(max(g, key=lambda n: n["dur"]))                     # la larga si hay
        x["carril"] = int(round(np.mean([n["carril"] for n in g])))  # acorde -> carril del medio
        out.append(x)
    return out


def desfase_global(T_notas, T_ev):
    """Corrimiento general del chart respecto al audio (s). Los charts generados suelen venir todos
    corridos lo mismo: se toma el corrimiento más repetido entre cada nota y su sonido más cercano."""
    if len(T_notas) == 0 or len(T_ev) < 2:
        return 0.0
    j = np.clip(np.searchsorted(T_ev, T_notas), 1, len(T_ev) - 1)
    d = np.where(np.abs(T_ev[j - 1] - T_notas) < np.abs(T_ev[j] - T_notas), T_ev[j - 1] - T_notas, T_ev[j] - T_notas)
    d = d[np.abs(d) <= AFINAR]
    if len(d) < 8:
        return 0.0
    cuenta, bordes = np.histogram(d, bins=np.arange(-AFINAR, AFINAR + 0.0101, 0.010))
    k = int(np.argmax(np.convolve(cuenta, [1, 1, 1], "same")))
    centro = (bordes[k] + bordes[k + 1]) / 2
    cerca = d[np.abs(d - centro) <= 0.015]
    return float(np.median(cerca)) if len(cerca) else 0.0


def afinar(notas, P, desfase):
    """Lleva cada nota del chart a un sonido real. Devuelve ({evento: nota}, estadísticas).
    Solo valen sonidos audibles a <= 60 ms de la nota (o a <= 25 ms de donde debería estar según el
    corrimiento general del chart); se prefiere el que mejor coincide con ese corrimiento. Cada
    sonido respalda a una sola nota."""
    T_ev, activos, mezcla = P["T"], P["activos"], P["mezcla"]
    fuerza = P["imp"] / (np.percentile(P["imp"], 90) + 1e-9)
    propuestas = []
    sin_sonido = 0
    for k, x in enumerate(notas):
        esperado = x["t"] + desfase
        a = np.searchsorted(T_ev, min(x["t"] - AFINAR, esperado - RESTO))
        b = np.searchsorted(T_ev, max(x["t"] + AFINAR, esperado + RESTO), side="right")
        cands = [j for j in range(a, b) if activos[j] and (abs(T_ev[j] - x["t"]) <= AFINAR or abs(T_ev[j] - esperado) <= RESTO)]
        if not cands:
            sin_sonido += 1
            continue
        for j in cands:
            resto = abs(T_ev[j] - esperado)
            conf = 0.6 * max(0.0, 1 - resto / AFINAR) + 0.25 * min(1.0, mezcla[j] / 0.5) + 0.15 * min(1.0, fuerza[j])
            propuestas.append((-conf, resto, k, j))
    propuestas.sort()
    de_nota, de_evento = {}, {}
    for menos_conf, resto, k, j in propuestas:          # de la más segura a la menos
        if k in de_nota or j in de_evento:
            continue
        de_nota[k] = (j, -menos_conf)
        de_evento[j] = k
    dudosas = sum(1 for k, (j, conf) in de_nota.items() if conf < CONFIANZA_MIN)
    repetidas = len(notas) - sin_sonido - len(de_nota)   # su sonido ya respaldaba a otra nota
    salida, movidas = {}, 0
    for k, (j, conf) in de_nota.items():
        if conf < CONFIANZA_MIN:
            continue
        delta = float(T_ev[j] - notas[k]["t"])
        movidas += abs(delta) > 0.002
        salida[int(j)] = dict(notas[k], delta=delta, confianza=round(float(conf), 2))
    return salida, dict(afinadas=int(movidas), sin_sonido=int(sin_sonido), dudosas=int(dudosas), repetidas=int(repetidas))


def puntaje_chart(an, P, dif, respaldadas):
    """Qué notas del chart se conservan primero al simplificar: las que un charter dejaría en
    Medium / Hard (modelo), o sin modelo, las de los tiempos fuertes. Las largas, siempre."""
    evs = P["evs"]
    s = np.full(len(evs), -1.0)                          # lo que no está en el chart no puede ser abeja
    base = P["met"] + 0.2 * P["imp"] / (P["imp"].max() + 1e-9)
    r = os.path.join(AN.CARPETA_MODELOS, f"gh_{AN.REDUCCION_GH[dif]}.npz")
    if os.path.exists(r) and an.get("con_pistas") and len(evs) >= 5:
        from arboles import Modelo
        base = Modelo(r).probabilidad(AN.rasgos_eventos(an, evs)) + 0.05 * P["met"]
    for j, x in respaldadas.items():
        s[j] = 0.05 + base[j] + (1.0 if x["tipo"] == "larga" else 0.0)
    return s


def importar(ruta, carpeta_trabajo, carpeta_pistas=None, nombre=None, titulo_archivo=None):
    """Devuelve (niveles {normal, dificil}, ruta del audio mezclado, info)."""
    os.makedirs(carpeta_trabajo, exist_ok=True)
    carpeta = preparar(ruta, carpeta_trabajo)
    ch = ic.cargar(carpeta)
    if not ch["pistas"]:
        raise ValueError("El chart no trae notas de guitarra (secciones ...Single).")
    mezcla = os.path.join(carpeta_trabajo, "mezcla.wav")
    ic.mezclar_audio(carpeta, mezcla)
    titulo = titulo_de(carpeta, ch) or titulo_archivo or "cancion"
    nombre = nombre or titulo
    an = AN.analizar(mezcla, None, carpeta_pistas)
    an["nombre"] = nombre
    P = G.preparar(an)
    disp = [d for d in ic.DIFS_CH if d in ch["pistas"]]
    src = {"dificil": "Hard" if "Hard" in disp else disp[-1], "normal": "Medium" if "Medium" in disp else None}
    niveles, info = {}, {"titulo": titulo, "dificultades_chart": disp, "afinadas": {}}
    for dif in ("normal", "dificil"):
        dch = src[dif] or src["dificil"]
        notas = notas_chart(ch, dch)
        desfase = desfase_global(np.array([x["t"] for x in notas]), P["T"][P["activos"]])
        respaldadas, est = afinar(notas, P, desfase)
        de_chart = {j: dict(carril=x["carril"], dur=x["dur"] if x["tipo"] == "larga" else 0.0,
                            texto=f"Chart {dch}: nota afinada {1000 * x['delta']:+.0f} ms a su sonido")
                    for j, x in respaldadas.items()}
        bombas, nov = G.elegir_bombas(an, P, dif)
        s = puntaje_chart(an, P, dif, respaldadas)
        elegidos = G.seleccionar(an, P, dif, s, 0.0, [float(P["T"][b]) for b in bombas])
        simplificadas = len(respaldadas) - len(elegidos)
        origen = f"Chart ({dch}{', simplificado' if simplificadas else ''})"
        nivel = G.construir(an, dif, elegidos, bombas, nov, "chart", np.maximum(s, 0.0), origen=origen, de_chart=de_chart)
        nivel["titulo"] = titulo
        nivel["generador"] = "chart"
        nivel["desfaseChart"] = round(desfase, 3)
        niveles[dif] = nivel
        info["afinadas"][dif] = dict(est, notas_chart=len(notas), desfase_ms=round(1000 * desfase, 1),
                                     simplificadas=int(simplificadas + nivel["quitadasPorVR"]))
    info["an"] = an
    return niveles, mezcla, info


def main():
    p = argparse.ArgumentParser(description="Convierte un chart (zip de Tensor Hero, .sng o carpeta de Clone Hero) en niveles.")
    p.add_argument("chart")
    p.add_argument("--salida", default=None)
    p.add_argument("--pistas", default=None, help="carpeta con las pistas ya separadas (opcional)")
    p.add_argument("--separar", action="store_true", help="separar el audio con Demucs antes (más precisión)")
    p.add_argument("--clics", action="store_true", help="también la canción con un clic por abeja")
    a = p.parse_args()
    trabajo = tempfile.mkdtemp(prefix="chart_")
    pistas = a.pistas
    nombre_archivo = os.path.splitext(os.path.basename(os.path.normpath(a.chart)))[0]
    if a.separar:
        from separar_pistas import separar
        carpeta = preparar(a.chart, trabajo)
        mezcla_tmp = os.path.join(trabajo, "para_separar.wav")
        ic.mezclar_audio(carpeta, mezcla_tmp)
        pistas = separar(mezcla_tmp, os.path.join(trabajo, "pistas"))
        a.chart = carpeta
    niveles, mezcla, info = importar(a.chart, trabajo, pistas, titulo_archivo=nombre_archivo)
    salida = a.salida or os.path.dirname(os.path.abspath(a.chart))
    os.makedirs(salida, exist_ok=True)
    base = "".join(c if c.isalnum() else "_" for c in info["titulo"]).strip("_").lower() or "cancion"
    print(f"{info['titulo']}: dificultades en el chart {info['dificultades_chart']}")
    for dif, nv in niveles.items():
        ruta = os.path.join(salida, f"{base}_{dif}.json")
        with open(ruta, "w", encoding="utf-8") as f:
            json.dump(nv, f, ensure_ascii=False, indent=1)
        with open(os.path.join(salida, f"{base}_{dif}_motivos.txt"), "w", encoding="utf-8") as f:
            f.write(G.texto_motivos(nv))
        print(f"  {dif:8s} {nv['origen']}: {G.resumen(nv)}\n           {info['afinadas'][dif]} -> {ruta}")
        if a.clics:
            G.pista_clics(mezcla, nv, os.path.join(salida, f"{base}_{dif}_clics.ogg"))
    if a.clics:
        shutil.copy(mezcla, os.path.join(salida, base + ".wav"))


if __name__ == "__main__":
    main()
