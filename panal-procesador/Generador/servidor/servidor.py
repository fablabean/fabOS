#!/usr/bin/env python3
"""
servidor.py - servicio de canciones del Proyecto Musical (para integrarlo con FabOS).

El usuario sube una canción -> el servidor la separa en pistas con Demucs -> genera los
niveles Normal y Difícil -> el Quest descarga el JSON y el audio.

Arrancar:
    pip install -r requirements.txt
    uvicorn servidor:app --host 0.0.0.0 --port 8000
    (documentación interactiva en http://<servidor>:8000/docs)

Variables de entorno:
    PANAL_DATOS     carpeta donde se guardan canciones y niveles (por defecto ./datos)
    PANAL_TOKEN     si se define, todas las rutas piden  Authorization: Bearer <token>
    PANAL_SEPARAR   1 (por defecto) usa Demucs si está instalado; 0 lo desactiva
    PANAL_MAX_MB    tamaño máximo por archivo (por defecto 40)
    PANAL_GENERADOR clasico (por defecto) | ritmo (Generador_Ritmo) | objetos (Generador_Objetos, v9)
    PANAL_DISPOSITIVO auto (por defecto) | cuda | xpu | cpu   dónde corre Demucs (ver gpu_panal.py)

Rutas:
    POST   /canciones                     subir (multipart: archivo, titulo?, usuario?)
    GET    /canciones?usuario=            listar
    GET    /canciones/{id}                estado: en_cola | separando | generando | listo | error
    GET    /canciones/{id}/nivel/{dif}    JSON del nivel (normal | dificil)
    GET    /canciones/{id}/audio          audio OGG listo para Unity
    DELETE /canciones/{id}
    GET    /salud
    GET    /rutas                         página para ver, comparar, editar y guardar rutas de niveles
    (las rutas guardadas: ver Generador_Objetos/rutas_api.py)

Descubrimiento en la red: el Quest envía "PANAL?" por UDP (broadcast, puerto 47777) y el servidor
responde con su puerto, así el juego encuentra el PC sin escribir la IP.
"""
import json
import os
import queue
import socket
import re
import shutil
import subprocess
import sys
import threading
import time
import traceback
import uuid

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import FileResponse

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.dirname(AQUI))          # generador_niveles.py y separar_pistas.py
# PANAL_GENERADOR=ritmo usa el generador por ritmo (Generador_Ritmo/generador_ritmo.py, v7);
# por defecto, el clásico (generador_niveles.py). Cada uno guarda sus canciones aparte.
GENERADOR = os.environ.get("PANAL_GENERADOR", "clasico")
# carpeta del generador por ritmo (también lee los charts .zip de Tensor Hero / .sng de Clone Hero)
CARPETA_RITMO = next((c for c in (os.path.dirname(AQUI), os.path.join(os.path.dirname(os.path.dirname(AQUI)), "Generador_Ritmo"))
                      if os.path.exists(os.path.join(c, "generador_ritmo.py"))), None)
if CARPETA_RITMO:
    sys.path.append(CARPETA_RITMO)
# PANAL_GENERADOR=objetos usa el generador de objetos (Generador_Objetos/generador_objetos.py, v9):
# abejas, largas, bonus, espinas y bombas por carril, cada una con su motivo musical. Esa carpeta trae
# también la página de rutas (/rutas), que queda disponible con cualquier generador.
CARPETA_OBJETOS = next((c for c in (os.path.join(os.path.dirname(os.path.dirname(AQUI)), "Generador_Objetos"), os.path.dirname(AQUI))
                        if os.path.exists(os.path.join(c, "generador_objetos.py"))), None)
if GENERADOR == "objetos":
    if not CARPETA_OBJETOS:
        raise RuntimeError("PANAL_GENERADOR=objetos, pero no encuentro la carpeta Generador_Objetos junto a Generador.")
    sys.path[:0] = [CARPETA_OBJETOS, os.path.join(CARPETA_OBJETOS, "herramientas")]   # sus módulos van primero
    import generador_objetos as gen                 # noqa: E402
elif GENERADOR == "ritmo":
    import generador_ritmo as gen                   # noqa: E402
else:
    import generador_niveles as gen                 # noqa: E402

DATOS = os.environ.get("PANAL_DATOS", os.path.join(AQUI, {"ritmo": "datos_ritmo", "objetos": "datos_objetos"}.get(GENERADOR, "datos")))
TOKEN = os.environ.get("PANAL_TOKEN", "")
SEPARAR = os.environ.get("PANAL_SEPARAR", "1") == "1"
MAX_MB = float(os.environ.get("PANAL_MAX_MB", "40"))
GUARDAR_PISTAS = os.environ.get("PANAL_GUARDAR_PISTAS", "0") == "1"   # 1 en el PC: la página local las usa
PAGINA = os.path.join(os.path.dirname(AQUI), "web", "panal_ritmico.html")
PUERTO = int(os.environ.get("PANAL_PUERTO", "8000"))
PUERTO_DESCUBRIR = 47777
EXTENSIONES = {".mp3", ".wav", ".ogg", ".flac", ".m4a", ".aac", ".zip", ".sng"}   # .zip de Tensor Hero, .sng de Clone Hero
CHARTS = {".zip", ".sng"}
os.makedirs(DATOS, exist_ok=True)

app = FastAPI(title="Proyecto Musical - canciones", version="1.0")
app.add_middleware(CORSMiddleware, allow_origins=["*"], allow_methods=["*"], allow_headers=["*"])
cola: "queue.Queue[str]" = queue.Queue()
candado = threading.Lock()


# ---------------------------------------------------------------- utilidades
def autorizar(authorization: str = Header(default="")):
    if TOKEN and authorization != f"Bearer {TOKEN}":
        raise HTTPException(401, "Falta el token o no es válido (Authorization: Bearer ...).")


def carpeta(cid):
    if not re.fullmatch(r"[0-9a-f]{12}", cid):
        raise HTTPException(404, "Canción no encontrada.")
    return os.path.join(DATOS, cid)


def leer_estado(cid):
    ruta = os.path.join(carpeta(cid), "estado.json")
    if not os.path.exists(ruta):
        raise HTTPException(404, "Canción no encontrada.")
    with open(ruta, encoding="utf-8") as f:
        return json.load(f)


def guardar_estado(cid, **cambios):
    with candado:
        ruta = os.path.join(DATOS, cid, "estado.json")
        est = {}
        if os.path.exists(ruta):
            with open(ruta, encoding="utf-8") as f:
                est = json.load(f)
        est.update(cambios, actualizado=time.time())
        with open(ruta + ".tmp", "w", encoding="utf-8") as f:
            json.dump(est, f, ensure_ascii=False, indent=1)
        os.replace(ruta + ".tmp", ruta)
        return est


def demucs_disponible():
    if os.environ.get("PANAL_SEPARADOR_PRUEBA") == "1":
        return True
    try:
        import demucs  # noqa: F401
        return True
    except ImportError:
        return False


# página de rutas y rutas guardadas (Generador_Objetos/rutas_api.py): ver, comparar, editar y guardar
# el recorrido de objetos de cada nivel
RUTAS = False
if CARPETA_OBJETOS:
    try:
        if CARPETA_OBJETOS not in sys.path:
            sys.path.append(CARPETA_OBJETOS)
        import rutas_api                            # noqa: E402
        app.include_router(rutas_api.crear_router(DATOS, autorizar, carpeta))
        RUTAS = True
    except Exception as e:                          # noqa: BLE001
        print(f"[panal] la página de rutas no está disponible: {e}")


# ---------------------------------------------------------------- trabajo en segundo plano
def procesar_chart(cid, d, est, original):
    """Un chart ya hecho (zip de Tensor Hero, .sng de Clone Hero): las notas salen del chart, afinadas a
    los ataques reales de la canción; espinas y bombas se agregan con la música."""
    if not (CARPETA_RITMO or GENERADOR == "objetos"):
        raise RuntimeError("Falta generador_ritmo.py / importar_chart.py junto al servidor.")
    import importar_chart as imp
    import importador_clonehero as ic
    guardar_estado(cid, estado="generando", mensaje="Leyendo el chart")
    trabajo = os.path.join(d, "chart")
    shutil.rmtree(trabajo, ignore_errors=True)
    os.makedirs(trabajo)
    carpeta = imp.preparar(original, trabajo)
    mezcla = os.path.join(d, "mezcla.wav")
    ic.mezclar_audio(carpeta, mezcla)
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", mezcla, "-ac", "2", "-ar", "44100",
                    "-c:a", "libvorbis", "-q:a", "5", os.path.join(d, "audio.ogg")], check=True)
    carpeta_pistas = None
    if SEPARAR and demucs_disponible():
        guardar_estado(cid, estado="separando", mensaje="Separando batería, voz, guitarra... (Demucs)")
        from separar_pistas import separar
        carpeta_pistas = separar(mezcla, os.path.join(d, "pistas"))
    guardar_estado(cid, estado="generando", mensaje="Pasando el chart a 3 carriles y afinándolo al audio")
    niveles, _, info = imp.importar(carpeta, os.path.join(d, "chart_trabajo"), carpeta_pistas, nombre=cid,
                                    titulo_archivo=est["titulo"])
    titulo = info["titulo"] or est["titulo"]          # nombre de la carpeta del chart (Tensor Hero deja ahí el título)
    resumen = {}
    for dif, nivel in niveles.items():
        nivel["titulo"] = titulo
        for seguir in ("auto", "melodia", "ritmo"):        # la página pide las 3 variantes: son iguales
            nivel["seguir"] = seguir
            nombre = f"nivel_{dif}.json" if seguir == "auto" else f"nivel_{dif}_{seguir}.json"
            with open(os.path.join(d, nombre), "w", encoding="utf-8") as f:
                json.dump(nivel, f, ensure_ascii=False)
        resumen[dif] = {"abejas": sum(nivel["conteo"].values()), "notasPorSeg": nivel["notasPorSeg"]}
    an = info["an"]
    shutil.rmtree(os.path.join(d, "pistas"), ignore_errors=True)
    shutil.rmtree(os.path.join(d, "chart_trabajo"), ignore_errors=True)
    shutil.rmtree(trabajo, ignore_errors=True)            # el chart descomprimido (queda el .zip original)
    for f in ("mezcla.wav",):
        if os.path.exists(os.path.join(d, f)):
            os.remove(os.path.join(d, f))
    afin = info["afinadas"]["dificil"]
    guardar_estado(cid, estado="listo", mensaje="", titulo=titulo, bpm=round(an["bpm"], 1), duracion=round(an["duracion"], 1),
                   confianza=1.0, origen=f"chart ({', '.join(info['dificultades_chart'])})", niveles=resumen,
                   aviso=f"Chart importado: {afin['afinadas']} notas afinadas a su sonido, {afin['sin_sonido']} quitadas sin sonido"
                         + (f", {afin['dudosas']} descartadas por dudosas" if afin.get("dudosas") else "")
                         + (f", {afin['simplificadas']} simplificadas para VR" if afin["simplificadas"] else "") + ".")


def procesar(cid):
    d = os.path.join(DATOS, cid)
    est = leer_estado(cid)
    original = os.path.join(d, est["archivo"])
    if os.path.splitext(original)[1].lower() in CHARTS:
        try:
            procesar_chart(cid, d, est, original)
        except Exception as e:                  # noqa: BLE001
            traceback.print_exc()
            guardar_estado(cid, estado="error", mensaje=f"No se pudo leer el chart: {e}")
        return
    try:
        # audio para Unity: OGG Vorbis 44.1 kHz estéreo
        subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", original, "-ac", "2", "-ar", "44100",
                        "-c:a", "libvorbis", "-q:a", "5", os.path.join(d, "audio.ogg")], check=True)
        carpeta_pistas = None
        if SEPARAR and demucs_disponible():
            guardar_estado(cid, estado="separando", mensaje="Separando batería, voz, guitarra... (Demucs)")
            from separar_pistas import separar
            carpeta_pistas = separar(original, os.path.join(d, "pistas"))
        guardar_estado(cid, estado="generando", mensaje="Generando los niveles")
        an = gen.analizar(original, None, carpeta_pistas)
        an["nombre"] = cid
        semilla = int(cid[:8], 16)
        resumen, aviso = {}, ""
        # nivel_<dif>.json = automático (lo que descarga el Quest); además las variantes que la
        # página permite elegir: seguir la melodía o seguir el ritmo
        for seguir in ("auto", "melodia", "ritmo"):
            gen.SEGUIR = seguir
            for dif in gen.DIFICULTADES:
                nivel = gen.generar_nivel(an, dif, semilla)
                nivel["titulo"] = est["titulo"]
                nivel["seguir"] = seguir
                nombre = f"nivel_{dif}.json" if seguir == "auto" else f"nivel_{dif}_{seguir}.json"
                with open(os.path.join(d, nombre), "w", encoding="utf-8") as f:
                    json.dump(nivel, f, ensure_ascii=False)
                if seguir == "auto":
                    resumen[dif] = {"abejas": sum(nivel["conteo"].values()), "notasPorSeg": nivel["notasPorSeg"]}
                    aviso = nivel["aviso"]
        gen.SEGUIR = "auto"
        if carpeta_pistas and GUARDAR_PISTAS:  # se guardan comprimidas (OGG) para la página local
            destino = os.path.join(d, "pistas_ogg")
            os.makedirs(destino, exist_ok=True)
            for f in os.listdir(carpeta_pistas):
                base, ext = os.path.splitext(f)
                if ext.lower() == ".wav":
                    subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", os.path.join(carpeta_pistas, f),
                                    "-c:a", "libvorbis", "-q:a", "4", os.path.join(destino, base + ".ogg")], check=True)
        if carpeta_pistas:                     # los WAV pesan mucho: no se guardan
            shutil.rmtree(os.path.join(d, "pistas"), ignore_errors=True)
        guardar_estado(cid, estado="listo", mensaje="", bpm=round(an["bpm"], 1), duracion=round(an["duracion"], 1),
                       confianza=round(an["confianza"], 2), origen=an["origen"], niveles=resumen,
                       aviso=aviso)
    except Exception as e:                      # noqa: BLE001
        traceback.print_exc()
        guardar_estado(cid, estado="error", mensaje=f"No se pudo procesar la canción: {e}")


def trabajador():
    while True:
        cid = cola.get()
        try:
            procesar(cid)
        finally:
            cola.task_done()


def responder_descubrimiento():
    """Responde a los Quest que buscan el servidor en la red local."""
    try:
        s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        s.bind(("0.0.0.0", PUERTO_DESCUBRIR))
    except OSError as e:
        print(f"[panal] descubrimiento UDP no disponible: {e}")
        return
    respuesta = json.dumps({"servicio": "panal", "puerto": PUERTO, "nombre": socket.gethostname()}).encode()
    while True:
        try:
            datos, origen = s.recvfrom(256)
            if datos.startswith(b"PANAL?"):
                s.sendto(respuesta, origen)
        except Exception:
            time.sleep(0.5)


@app.on_event("startup")
def arrancar():
    # tarjeta gráfica: se prueba una vez al arrancar; si no responde, Demucs usa el CPU
    try:
        import gpu_panal
        g = gpu_panal.detectar()
        print(f"[panal] Demucs usará: {g['nombre']} ({g['dispositivo']}, {g['backend']})"
              + (f" - {g['motivo']}" if g["motivo"] else ""), flush=True)
    except Exception as e:      # noqa: BLE001
        print(f"[panal] no pude revisar la tarjeta gráfica ({e}); se usa el CPU", flush=True)
    threading.Thread(target=trabajador, daemon=True).start()
    threading.Thread(target=responder_descubrimiento, daemon=True).start()
    # canciones que quedaron a medias si el servidor se reinició
    for cid in sorted(os.listdir(DATOS)):
        ruta = os.path.join(DATOS, cid, "estado.json")
        if os.path.exists(ruta):
            with open(ruta, encoding="utf-8") as f:
                if json.load(f).get("estado") in ("en_cola", "separando", "generando"):
                    cola.put(cid)


# ---------------------------------------------------------------- rutas
@app.get("/salud")
def salud():
    try:
        import gpu_panal
        gpu = gpu_panal.detectar()
    except Exception as e:      # noqa: BLE001
        gpu = {"dispositivo": "cpu", "motivo": str(e)}
    return {"ok": True, "servicio": "panal", "demucs": SEPARAR and demucs_disponible(), "gpu": gpu,
            "guardaPistas": GUARDAR_PISTAS, "en_cola": cola.qsize(), "generador": GENERADOR, "rutas": RUTAS}


@app.get("/", include_in_schema=False)
def pagina():
    """La página de prueba, servida por el mismo programa (modo local en el PC)."""
    if not os.path.exists(PAGINA):
        raise HTTPException(404, "No está web/panal_ritmico.html junto al servidor.")
    return FileResponse(PAGINA, media_type="text/html")


@app.get("/canciones/{cid}/pistas", dependencies=[Depends(autorizar)])
def pistas(cid: str):
    d = os.path.join(carpeta(cid), "pistas_ogg")
    return sorted(f for f in os.listdir(d) if f.endswith(".ogg")) if os.path.isdir(d) else []


@app.get("/canciones/{cid}/pistas/{nombre}", dependencies=[Depends(autorizar)])
def pista(cid: str, nombre: str):
    if not re.fullmatch(r"[a-z_0-9]+\.ogg", nombre):
        raise HTTPException(404, "Pista no encontrada.")
    ruta = os.path.join(carpeta(cid), "pistas_ogg", nombre)
    if not os.path.exists(ruta):
        raise HTTPException(404, "Pista no encontrada.")
    return FileResponse(ruta, media_type="audio/ogg")


@app.post("/canciones", dependencies=[Depends(autorizar)], status_code=202)
async def subir(archivo: UploadFile = File(...), titulo: str = Form(""), usuario: str = Form("")):
    ext = os.path.splitext(archivo.filename or "")[1].lower()
    if ext not in EXTENSIONES:
        raise HTTPException(415, f"Formato no admitido ({ext or 'sin extensión'}). Usa: {', '.join(sorted(EXTENSIONES))}.")
    cid = uuid.uuid4().hex[:12]
    d = os.path.join(DATOS, cid)
    os.makedirs(d)
    destino, total = os.path.join(d, "original" + ext), 0
    with open(destino, "wb") as f:
        while bloque := await archivo.read(1 << 20):
            total += len(bloque)
            if total > MAX_MB * 1024 * 1024:
                f.close()
                shutil.rmtree(d, ignore_errors=True)
                raise HTTPException(413, f"El archivo supera {MAX_MB:.0f} MB.")
            f.write(bloque)
    titulo = titulo.strip() or os.path.splitext(archivo.filename)[0]
    est = guardar_estado(cid, id=cid, titulo=titulo, usuario=usuario.strip(), archivo="original" + ext,
                         creado=time.time(), estado="en_cola", mensaje="Esperando turno")
    cola.put(cid)
    return est


@app.get("/canciones", dependencies=[Depends(autorizar)])
def listar(usuario: str = ""):
    salida = []
    for cid in sorted(os.listdir(DATOS)):
        ruta = os.path.join(DATOS, cid, "estado.json")
        if os.path.exists(ruta):
            with open(ruta, encoding="utf-8") as f:
                est = json.load(f)
            if not usuario or est.get("usuario") == usuario:
                salida.append(est)
    return sorted(salida, key=lambda e: -e.get("creado", 0))


@app.get("/canciones/{cid}", dependencies=[Depends(autorizar)])
def estado(cid: str):
    return leer_estado(cid)


@app.get("/canciones/{cid}/nivel/{dificultad}", dependencies=[Depends(autorizar)])
def nivel(cid: str, dificultad: str, seguir: str = "auto"):
    if dificultad not in gen.DIFICULTADES:
        raise HTTPException(404, "Dificultad no válida: usa normal o dificil.")
    if seguir not in ("auto", "melodia", "ritmo"):
        raise HTTPException(404, "seguir debe ser auto, melodia o ritmo.")
    ruta = os.path.join(carpeta(cid), f"nivel_{dificultad}.json" if seguir == "auto" else f"nivel_{dificultad}_{seguir}.json")
    if not os.path.exists(ruta):
        raise HTTPException(409, f"La canción todavía no está lista (estado: {leer_estado(cid)['estado']}).")
    return FileResponse(ruta, media_type="application/json")


@app.get("/canciones/{cid}/audio", dependencies=[Depends(autorizar)])
def audio(cid: str):
    ruta = os.path.join(carpeta(cid), "audio.ogg")
    if not os.path.exists(ruta):
        raise HTTPException(409, "El audio todavía no está listo.")
    return FileResponse(ruta, media_type="audio/ogg", filename=f"{cid}.ogg")


@app.delete("/canciones/{cid}", dependencies=[Depends(autorizar)])
def borrar(cid: str):
    d = carpeta(cid)
    if not os.path.isdir(d):
        raise HTTPException(404, "Canción no encontrada.")
    if leer_estado(cid)["estado"] in ("separando", "generando"):
        raise HTTPException(409, "La canción se está procesando; inténtalo cuando termine.")
    shutil.rmtree(d)
    return {"borrada": cid}
