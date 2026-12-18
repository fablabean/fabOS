#!/usr/bin/env python3
"""
importador_clonehero.py - convierte niveles de Clone Hero / Guitar Hero (hechos a mano por la
comunidad) al formato del Proyecto Musical: de 5 botones a 3 carriles.

    python importador_clonehero.py carpeta_de_la_cancion/            # busca notes.chart o notes.mid
    python importador_clonehero.py notes.chart --nombre welcome_to_the_jungle --salida niveles/
    python importador_clonehero.py notes.mid --normal Hard --dificil Expert

Lee:
  - notes.chart (texto, Moonscraper / Feedback): [Song] Resolution/Offset, [SyncTrack] tempos,
    [ExpertSingle] [HardSingle] [MediumSingle] [EasySingle]
  - notes.mid (MIDI de Rock Band / GH): pista "PART GUITAR", notas 96-100 (Expert), 84-88 (Hard),
    72-76 (Medium), 60-64 (Easy), mapa de tempo de la primera pista
  - song.ini (opcional): "delay" en milisegundos
  - paquetes .sng (formato nuevo de Clone Hero): se desempacan solos; con --audio se une su audio

Conversión 5 -> 3: verde -> izquierda, amarillo -> centro, naranja -> derecha; rojo y azul van al
carril de al lado según de dónde venga la melodía, para que la subida o bajada se conserve. Acordes: como hay dos manos, se dejan como máximo dos carriles
(el más bajo y el más alto). Notas sostenidas de 1 beat o más -> abeja larga (una a la vez).
Notas "open" (sin botón) se omiten.

OJO: estos niveles son de terceros. Úsalos para pruebas internas y para medir el generador,
no los publiques dentro del juego sin permiso de sus autores.
"""
import argparse
import json
import os
import re
import struct
import subprocess
import sys

SUBDIV = 2
N_CARRILES = 3
DIFS_CH = ["Easy", "Medium", "Hard", "Expert"]
MIDI_BASE = {"Easy": 60, "Medium": 72, "Hard": 84, "Expert": 96}
VERDE, ROJO, AMARILLO, AZUL, NARANJA = range(5)


# ---------------------------------------------------------------- lectura .chart
def leer_chart(ruta):
    with open(ruta, encoding="utf-8-sig", errors="replace") as f:
        texto = f.read()
    secciones = {}
    for m in re.finditer(r"\[([^\]]+)\]\s*\{([^}]*)\}", texto):
        secciones[m.group(1).strip()] = [l.strip() for l in m.group(2).splitlines() if l.strip()]
    song = {}
    for l in secciones.get("Song", []):
        k, _, v = l.partition("=")
        song[k.strip()] = v.strip().strip('"')
    res = int(float(song.get("Resolution", 192)))
    offset = float(song.get("Offset", 0) or 0)
    tempos = []
    for l in secciones.get("SyncTrack", []):
        m = re.match(r"(\d+)\s*=\s*B\s+(\d+)", l)
        if m:
            tempos.append((int(m.group(1)), int(m.group(2)) / 1000.0))
    tempos = sorted(tempos) or [(0, 120.0)]
    pistas = {}
    for dif in DIFS_CH:
        notas = []
        for l in secciones.get(dif + "Single", []):
            m = re.match(r"(\d+)\s*=\s*N\s+(\d+)\s+(\d+)", l)
            if m:
                tick, boton, largo = map(int, m.groups())
                if boton <= 4 or boton == 7:          # 5 = forzada, 6 = tap: no son notas
                    notas.append((tick, -1 if boton == 7 else boton, largo))
        if notas:
            pistas[dif] = notas
    return dict(res=res, offset=offset, tempos=tempos, pistas=pistas,
                titulo=song.get("Name", ""), artista=song.get("Artist", ""))


# ---------------------------------------------------------------- lectura .mid
def _vlq(d, i):
    v = 0
    while True:
        b = d[i]
        i += 1
        v = (v << 7) | (b & 0x7F)
        if not b & 0x80:
            return v, i


def leer_mid(ruta):
    with open(ruta, "rb") as f:
        d = f.read()
    if d[:4] != b"MThd":
        raise ValueError("No es un archivo MIDI.")
    _, ntracks, division = struct.unpack(">HHH", d[8:14])
    if division & 0x8000:
        raise ValueError("MIDI con tiempo SMPTE: no soportado.")
    i, tracks = 8 + struct.unpack(">I", d[4:8])[0], []
    for _ in range(ntracks):
        if d[i:i + 4] != b"MTrk":
            break
        largo = struct.unpack(">I", d[i + 4:i + 8])[0]
        tracks.append(d[i + 8:i + 8 + largo])
        i += 8 + largo
    tempos, pistas = [], {}
    for n_track, tr in enumerate(tracks):
        j, tick, estado, nombre, eventos = 0, 0, 0, "", []
        while j < len(tr):
            delta, j = _vlq(tr, j)
            tick += delta
            b = tr[j]
            if b == 0xFF:
                tipo, (ln, j) = tr[j + 1], _vlq(tr, j + 2)
                datos = tr[j:j + ln]
                j += ln
                if tipo == 0x51 and ln == 3:
                    tempos.append((tick, 60e6 / int.from_bytes(datos, "big")))
                elif tipo == 0x03:
                    nombre = datos.decode("latin-1").strip()
                continue
            if b in (0xF0, 0xF7):
                ln, j = _vlq(tr, j + 1)
                j += ln
                continue
            if b & 0x80:
                estado = b
                j += 1
            tipo, n_datos = estado & 0xF0, (1 if estado & 0xF0 in (0xC0, 0xD0) else 2)
            datos = tr[j:j + n_datos]
            j += n_datos
            if tipo in (0x80, 0x90):
                eventos.append((tick, datos[0], tipo == 0x90 and datos[1] > 0))
        if nombre.upper() in ("PART GUITAR", "T1 GEMS"):
            abiertas = {}
            for tick, nota, on in eventos:
                for dif, base in MIDI_BASE.items():
                    if base <= nota <= base + 4:
                        clave = (dif, nota)
                        if on:
                            abiertas[clave] = tick
                        elif clave in abiertas:
                            t0 = abiertas.pop(clave)
                            pistas.setdefault(dif, []).append((t0, nota - base, tick - t0))
    for dif in pistas:
        pistas[dif].sort()
    if not pistas:
        raise ValueError("El MIDI no tiene pista 'PART GUITAR'.")
    return dict(res=division, offset=0.0, tempos=sorted(tempos) or [(0, 120.0)], pistas=pistas,
                titulo="", artista="")


def leer_ini(carpeta):
    ini = {}
    ruta = os.path.join(carpeta, "song.ini")
    if os.path.exists(ruta):
        with open(ruta, encoding="utf-8-sig", errors="replace") as f:
            for l in f:
                k, sep, v = l.partition("=")
                if sep:
                    ini[k.strip().lower()] = v.strip()
    return ini


# ---------------------------------------------------------------- conversión
def reloj(res, tempos):
    """tick -> segundos según el mapa de tempo."""
    marcas, seg = [], 0.0
    for k, (tick, bpm) in enumerate(tempos):
        if k:
            t_ant, bpm_ant = tempos[k - 1]
            seg += (tick - t_ant) * 60.0 / (bpm_ant * res)
        marcas.append((tick, seg, bpm))

    def a_seg(tick):
        tk, s, bpm = marcas[0]
        for m in marcas:
            if m[0] <= tick:
                tk, s, bpm = m
            else:
                break
        return s + (tick - tk) * 60.0 / (bpm * res)
    return a_seg


def a_carriles(botones, prev_boton, prev_carril):
    """Botones de 5 colores (un acorde o una nota) -> carriles 0..2.
    Verde -> izquierda, amarillo -> centro, naranja -> derecha; rojo y azul van al lado según de
    dónde venga la melodía, para conservar si sube o baja."""
    carriles = set()
    for b in botones:
        if b == VERDE:
            carriles.add(0)
        elif b == AMARILLO:
            carriles.add(1)
        elif b == NARANJA:
            carriles.add(2)
        elif b == ROJO:      # entre verde y amarillo
            carriles.add(0 if (VERDE not in botones and prev_boton is not None and prev_boton > ROJO) or AMARILLO in botones else 1)
        elif b == AZUL:      # entre amarillo y naranja
            carriles.add(2 if (NARANJA not in botones and prev_boton is not None and prev_boton < AZUL) or AMARILLO in botones else 1)
    c = sorted(carriles)
    return [c[0], c[-1]] if len(c) > 2 else c


def convertir(ch, dif_ch, nombre, dificultad, ajuste=0.0):
    notas_ch = ch["pistas"][dif_ch]
    a_seg = reloj(ch["res"], ch["tempos"])
    res, desfase = ch["res"], ch["offset"] + ajuste
    T = lambda tick: round(a_seg(tick) + desfase, 3)
    ultimo = max(t + l for t, _, l in notas_ch)
    beats = [T(k * res) for k in range(int(ultimo / res) + 3)]
    por_tick = {}
    for tick, boton, largo in notas_ch:
        if boton >= 0:
            por_tick.setdefault(tick, []).append((boton, largo))
    notas, prev_b, prev_c, fin_larga = [], None, None, -1.0
    for tick in sorted(por_tick):
        grupo = por_tick[tick]
        botones = sorted({b for b, _ in grupo})
        carriles = a_carriles(botones, prev_b, prev_c)
        largo = max(l for _, l in grupo)
        t = T(tick)
        dur = round(T(tick + largo) - t, 3) if largo >= res else 0.0     # sostenida de 1 beat o más
        slot = int(round(tick * SUBDIV / res))
        for k, c in enumerate(carriles):
            es_larga = dur > 0 and k == 0 and t > fin_larga                # una larga a la vez
            notas.append(dict(t=t, slot=slot, carril=c, tipo="larga" if es_larga else "normal",
                              dur=dur if es_larga else 0.0, capa="clonehero",
                              _fin=int(round((tick + largo) * SUBDIV / res))))
            if es_larga:
                fin_larga = t + dur
        prev_b, prev_c = botones[-1], carriles[-1]
    # filas en la notación de la pizarra (para la vista y el editor)
    n = len(beats) * SUBDIV
    filas = [["_"] * n for _ in range(N_CARRILES)]
    for x in notas:
        if x["slot"] < n:
            filas[x["carril"]][x["slot"]] = "L" if x["tipo"] == "larga" else "A"
            if x["tipo"] == "larga":
                for s in range(x["slot"] + 1, min(n, x["_fin"] + 1)):
                    if filas[x["carril"]][s] == "_":
                        filas[x["carril"]][s] = "="
    for x in notas:
        x.pop("_fin")
    dur_total = beats[-1]
    conteo = {k: sum(1 for x in notas if x["tipo"] == k) for k in ("normal", "larga", "bonus", "espinosa")}
    return {
        "version": 3, "cancion": nombre, "dificultad": dificultad, "origen": f"Clone Hero ({dif_ch})",
        "titulo": ch.get("titulo", ""), "duracion": dur_total, "bpm": round(ch["tempos"][0][1], 2),
        "offset": beats[0], "subdivision": SUBDIV,
        "segPorSlot": round((beats[-1] - beats[0]) / max(1, (len(beats) - 1) * SUBDIV), 5),
        "velocidad": 1.25 if dificultad == "dificil" else 1.0, "multiplicadorPuntos": 1.25 if dificultad == "dificil" else 1.0,
        "carriles": N_CARRILES, "confianza": 1.0, "variacionTempo": 0.0, "aviso": "",
        "notasPorSeg": round(len(notas) / max(1.0, notas[-1]["t"] - notas[0]["t"]), 2) if notas else 0,
        "conteo": conteo, "compasesRepetidos": 0,
        "filas": {"carriles": ["".join(f) for f in filas], "esquivar": "_" * n},
        "beats": beats, "notas": notas, "esquives": [],
    }


# ---------------------------------------------------------------- lectura .sng
AUDIO_EXT = (".ogg", ".opus", ".mp3", ".wav", ".flac", ".m4a")
PISTAS_AUDIO = ("song", "guitar", "rhythm", "bass", "keys", "vocals", "vocals_1", "vocals_2",
                "drums", "drums_1", "drums_2", "drums_3", "drums_4")     # "crowd" (público) se omite


def leer_sng(ruta):
    """Paquete .sng de Clone Hero (formato SNGPKG): devuelve (metadatos, {archivo: bytes})."""
    with open(ruta, "rb") as f:
        d = f.read()
    if d[:6] != b"SNGPKG":
        raise ValueError("No es un archivo .sng de Clone Hero.")
    mascara = d[10:26]
    i = 26
    meta_len, n_meta = struct.unpack_from("<QQ", d, i)
    j, meta = i + 16, {}
    for _ in range(n_meta):
        kl = struct.unpack_from("<i", d, j)[0]
        k = d[j + 4:j + 4 + kl].decode("utf-8", "replace")
        j += 4 + kl
        vl = struct.unpack_from("<i", d, j)[0]
        meta[k.lower()] = d[j + 4:j + 4 + vl].decode("utf-8", "replace")
        j += 4 + vl
    i = i + 8 + meta_len
    idx_len, n_arch = struct.unpack_from("<QQ", d, i)
    j, archivos = i + 16, {}
    clave = bytes(mascara[k % 16] ^ (k & 0xFF) for k in range(256))   # se repite cada 256 bytes
    for _ in range(n_arch):
        nl = d[j]
        nombre = d[j + 1:j + 1 + nl].decode("utf-8", "replace")
        largo, inicio = struct.unpack_from("<QQ", d, j + 1 + nl)
        j += 1 + nl + 16
        datos = d[inicio:inicio + largo]
        rep_clave = (clave * (largo // 256 + 1))[:largo]
        archivos[nombre] = bytes(a ^ b for a, b in zip(datos, rep_clave))
    return meta, archivos


def extraer_sng(ruta, destino):
    """Desempaca un .sng como carpeta normal de Clone Hero (con song.ini a partir de sus metadatos)."""
    meta, archivos = leer_sng(ruta)
    os.makedirs(destino, exist_ok=True)
    for nombre, datos in archivos.items():
        final = os.path.join(destino, os.path.basename(nombre))
        with open(final, "wb") as f:
            f.write(datos)
    with open(os.path.join(destino, "song.ini"), "w", encoding="utf-8") as f:
        f.write("[song]\n" + "".join(f"{k} = {v}\n" for k, v in meta.items()))
    return destino


def mezclar_audio(carpeta, salida):
    """Une las pistas de audio de la canción (song, guitar, drums...) en un solo archivo."""
    pistas = [os.path.join(carpeta, f) for f in sorted(os.listdir(carpeta))
              if os.path.splitext(f)[1].lower() in AUDIO_EXT and os.path.splitext(f)[0].lower() in PISTAS_AUDIO]
    if not pistas:
        raise FileNotFoundError("La canción no trae audio (song.ogg, guitar.ogg...).")
    cmd = ["ffmpeg", "-v", "error", "-y"]
    for x in pistas:
        cmd += ["-i", x]
    if len(pistas) > 1:
        cmd += ["-filter_complex", f"amix=inputs={len(pistas)}:normalize=0:duration=longest"]
    cmd += ["-ac", "2", "-ar", "44100", salida]
    subprocess.run(cmd, check=True)
    return salida, [os.path.basename(x) for x in pistas]


def cargar(ruta):
    """Acepta una carpeta de Clone Hero, un paquete .sng o el archivo notes.chart / notes.mid."""
    if ruta.lower().endswith(".sng"):
        import tempfile
        ruta = extraer_sng(ruta, tempfile.mkdtemp(prefix="sng_"))
    carpeta = ruta if os.path.isdir(ruta) else os.path.dirname(os.path.abspath(ruta))
    if os.path.isdir(ruta):
        for nombre in ("notes.chart", "notes.mid"):
            if os.path.exists(os.path.join(ruta, nombre)):
                ruta = os.path.join(ruta, nombre)
                break
        else:
            raise FileNotFoundError("La carpeta no tiene notes.chart ni notes.mid.")
    ch = leer_mid(ruta) if ruta.lower().endswith((".mid", ".midi")) else leer_chart(ruta)
    ini = leer_ini(carpeta)
    ch["delay"] = float(ini.get("delay", 0) or 0) / 1000.0
    ch["titulo"] = ch["titulo"] or ini.get("name", "")
    ch["carpeta"] = carpeta
    return ch


def main():
    p = argparse.ArgumentParser(description="Importa niveles de Clone Hero al Proyecto Musical.")
    p.add_argument("ruta", help="carpeta de la canción, paquete .sng, o notes.chart / notes.mid")
    p.add_argument("--audio", default=None, metavar="EXT",
                   help="además guarda el audio de la canción en un solo archivo (p. ej. --audio ogg o --audio mp3)")
    p.add_argument("--nombre", default=None, help="nombre de la canción (igual al del audio en Unity)")
    p.add_argument("--salida", default=".")
    p.add_argument("--normal", default="Medium", choices=DIFS_CH, help="dificultad de Clone Hero para Normal")
    p.add_argument("--dificil", default="Hard", choices=DIFS_CH, help="dificultad de Clone Hero para Difícil")
    p.add_argument("--ajuste", type=float, default=0.0, help="segundos a sumar a todas las notas (sincronía)")
    p.add_argument("--sin-delay", action="store_true", help="ignorar el delay de song.ini")
    a = p.parse_args()
    ch = cargar(a.ruta)
    nombre = a.nombre or re.sub(r"\W+", "_", (ch["titulo"] or os.path.basename(os.path.abspath(a.ruta)))).strip("_").lower()
    ajuste = a.ajuste + (0 if a.sin_delay else ch["delay"])
    print(f"== {ch['titulo'] or nombre}: dificultades en el archivo: {', '.join(d for d in DIFS_CH if d in ch['pistas'])}")
    os.makedirs(a.salida, exist_ok=True)
    if a.audio:
        ruta_audio, usadas = mezclar_audio(ch["carpeta"], os.path.join(a.salida, f"{nombre}.{a.audio.lstrip('.')}"))
        print(f"   audio: {', '.join(usadas)} -> {ruta_audio}")
    for dificultad, dif_ch in (("normal", a.normal), ("dificil", a.dificil)):
        if dif_ch not in ch["pistas"]:
            disponibles = [d for d in DIFS_CH if d in ch["pistas"]]
            pedida = dif_ch      # si no está, la más cercana; en empate, la más fácil para Normal y la más difícil para Difícil
            dif_ch = min(disponibles, key=lambda d: (abs(DIFS_CH.index(d) - DIFS_CH.index(pedida)),
                                                     -DIFS_CH.index(d) if dificultad == "dificil" else DIFS_CH.index(d)))
            print(f"   {dificultad}: no hay {pedida}, uso {dif_ch}")
        nivel = convertir(ch, dif_ch, nombre, dificultad, ajuste)
        ruta = os.path.join(a.salida, f"{nombre}_{dificultad}.json")
        with open(ruta, "w", encoding="utf-8") as f:
            json.dump(nivel, f, ensure_ascii=False, indent=1)
        print(f"   {dificultad:8s} <- {dif_ch:6s} {len(nivel['notas'])} abejas ({nivel['notasPorSeg']}/s) -> {ruta}")


if __name__ == "__main__":
    main()
