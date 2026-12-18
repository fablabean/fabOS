"""
Convertidor de modelos 3D del Panal Rítmico.

Recibe un modelo (FBX, OBJ, .blend, STL, DAE, PLY, glTF, USD o un .zip con el
modelo y sus texturas) y devuelve un .glb listo para el juego. El trabajo lo hace
Blender (convertir_blender.py), un proceso aparte por modelo y de uno en uno.

    POST /convertir   multipart: archivo, max_triangulos, max_textura
                      200 -> el .glb (cabecera X-Panal-Resumen con triángulos y avisos)
                      422 -> {"detail": "..."}  algo del archivo que se puede arreglar
                      413 / 415 / 429 / 504 según el caso
    GET  /salud

Variables de entorno:
    PANAL_TOKEN        obligatorio: todas las rutas (menos /salud) piden  Authorization: Bearer <token>
    PANAL_MAX_MB       tamaño máximo del archivo subido (por defecto 100)
    PANAL_TIEMPO       segundos máximos por modelo (por defecto 150)
    PANAL_MAX_DESCOMPRIMIDO_MB   tope de un .zip ya abierto (por defecto 600)
"""
import json
import os
import shutil
import stat
import subprocess
import sys
import tempfile
import threading
import urllib.parse
import zipfile
from pathlib import Path

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.responses import Response

TOKEN = os.environ.get("PANAL_TOKEN", "")
MAX_MB = float(os.environ.get("PANAL_MAX_MB", "100"))
TIEMPO = int(os.environ.get("PANAL_TIEMPO", "150"))
MAX_DESCOMPRIMIDO = int(float(os.environ.get("PANAL_MAX_DESCOMPRIMIDO_MB", "600")) * 1024 * 1024)
MAX_ARCHIVOS_ZIP = 500
AQUI = Path(__file__).resolve().parent

# Los formatos que se convierten, y el orden en que se elige el modelo dentro de un .zip.
MODELOS = [".blend", ".fbx", ".gltf", ".glb", ".dae", ".usdz", ".usd", ".usdc", ".usda", ".obj", ".ply", ".stl"]
EXTENSIONES = set(MODELOS) | {".zip"}

if not TOKEN:
    raise SystemExit("Falta PANAL_TOKEN: el convertidor no arranca sin token.")

app = FastAPI(title="Convertidor de modelos del Panal Rítmico")

# Blender gasta mucha memoria: un modelo a la vez.
_turno = threading.Lock()


def autorizar(authorization: str = Header(default="")):
    if authorization != f"Bearer {TOKEN}":
        raise HTTPException(401, "Falta el token o no es válido (Authorization: Bearer ...).")


@app.get("/salud")
def salud():
    # Liviano a propósito (Docker lo llama cada minuto): Blender se carga en cada conversión.
    return {"ok": True, "formatos": sorted(EXTENSIONES)}


def abrir_zip(zip_ruta: Path, destino: Path) -> Path:
    """Descomprime con cuidado (rutas, enlaces, tamaño) y devuelve el modelo que hay que convertir."""
    try:
        z = zipfile.ZipFile(zip_ruta)
    except zipfile.BadZipFile:
        raise HTTPException(422, "El .zip está dañado o no es un .zip.")

    with z:
        infos = [i for i in z.infolist() if not i.is_dir()]
        if len(infos) > MAX_ARCHIVOS_ZIP:
            raise HTTPException(422, f"El .zip trae demasiados archivos ({len(infos)}; máximo {MAX_ARCHIVOS_ZIP}).")
        if sum(i.file_size for i in infos) > MAX_DESCOMPRIMIDO:
            raise HTTPException(422, "El .zip, ya abierto, pesa demasiado.")

        raiz = destino.resolve()
        escritos = 0
        for info in infos:
            nombre = info.filename.replace("\\", "/")
            if nombre.startswith("__MACOSX/") or Path(nombre).name.startswith("._"):
                continue
            modo = (info.external_attr >> 16) & 0xFFFF
            if stat.S_ISLNK(modo):
                raise HTTPException(422, "El .zip trae enlaces simbólicos; no se aceptan.")
            meta = (destino / nombre).resolve()
            if nombre.startswith("/") or ".." in Path(nombre).parts or raiz not in meta.parents:
                raise HTTPException(422, "El .zip trae rutas que salen de su carpeta; no se acepta.")
            meta.parent.mkdir(parents=True, exist_ok=True)
            with z.open(info) as origen, open(meta, "wb") as fuera:
                while True:
                    trozo = origen.read(1024 * 1024)
                    if not trozo:
                        break
                    escritos += len(trozo)
                    if escritos > MAX_DESCOMPRIMIDO:
                        raise HTTPException(422, "El .zip, ya abierto, pesa demasiado.")
                    fuera.write(trozo)

    candidatos = [p for p in raiz.rglob("*") if p.is_file() and p.suffix.lower() in MODELOS
                  and "__MACOSX" not in p.parts]
    if not candidatos:
        raise HTTPException(422, "El .zip no trae ningún modelo (.fbx, .obj, .blend, .gltf…).")
    # El de mejor formato; entre iguales, el más grande (suele ser el modelo y no un accesorio).
    candidatos.sort(key=lambda p: (MODELOS.index(p.suffix.lower()), -p.stat().st_size))
    return candidatos[0]


def correr_blender(entrada: Path, salida: Path, max_tri: int, max_tex: int) -> dict:
    try:
        proc = subprocess.run(
            [sys.executable, str(AQUI / "convertir_blender.py"), str(entrada), str(salida), str(max_tri), str(max_tex)],
            cwd=str(entrada.parent), capture_output=True, text=True, timeout=TIEMPO,
            env={"PATH": os.environ.get("PATH", ""), "HOME": os.environ.get("HOME", "/tmp"), "LANG": "C.UTF-8"},
        )
    except subprocess.TimeoutExpired:
        raise HTTPException(504, f"El modelo tardó más de {TIEMPO} segundos en convertirse. Simplifícalo o súbelo ya como .glb.")

    linea = next((l for l in reversed(proc.stdout.splitlines()) if l.startswith("PANAL_RESULTADO ")), None)
    if linea is None:
        print("Blender terminó sin resultado:", proc.returncode, proc.stderr[-800:], flush=True)
        raise HTTPException(500, "Blender se cerró sin terminar la conversión (¿poca memoria o archivo muy complejo?).")

    datos = json.loads(linea[len("PANAL_RESULTADO "):])
    if not datos.get("ok"):
        if datos.get("tecnico"):
            print("Fallo inesperado:", datos["tecnico"], flush=True)
            raise HTTPException(500, datos.get("mensaje", "Blender no pudo convertir el modelo."))
        raise HTTPException(422, datos.get("mensaje", "El modelo no se pudo convertir."))
    return datos


@app.post("/convertir", dependencies=[Depends(autorizar)])
def convertir(
    archivo: UploadFile = File(...),
    max_triangulos: int = Form(20000),
    max_textura: int = Form(2048),
):
    ext = Path(archivo.filename or "").suffix.lower()
    if ext not in EXTENSIONES:
        raise HTTPException(415, f"Formato no admitido ({ext or 'sin extensión'}). Usa: {', '.join(sorted(EXTENSIONES))}.")
    max_triangulos = max(100, min(max_triangulos, 200000))
    max_textura = max(64, min(max_textura, 8192))

    if not _turno.acquire(timeout=300):
        raise HTTPException(429, "El convertidor está ocupado con otro modelo. Intenta de nuevo en un momento.")
    try:
        with tempfile.TemporaryDirectory(prefix="panal-") as tmp:
            tmp = Path(tmp)
            carpeta = tmp / "entrada"
            carpeta.mkdir()
            subido = carpeta / ("modelo" + ext)
            tope = int(MAX_MB * 1024 * 1024)
            total = 0
            with open(subido, "wb") as f:
                while True:
                    trozo = archivo.file.read(1024 * 1024)
                    if not trozo:
                        break
                    total += len(trozo)
                    if total > tope:
                        raise HTTPException(413, f"El archivo supera {MAX_MB:.0f} MB.")
                    f.write(trozo)

            avisos_extra = []
            if ext == ".zip":
                abierta = tmp / "zip"
                abierta.mkdir()
                modelo = abrir_zip(subido, abierta)
                otros = [p for p in abierta.rglob("*") if p.is_file() and p.suffix.lower() in MODELOS and p != modelo]
                if any(p.suffix.lower() in {".fbx", ".blend", ".gltf", ".glb", ".dae", ".obj"} for p in otros):
                    avisos_extra.append(f"El .zip traía varios modelos; se usó «{modelo.name}».")
            else:
                modelo = subido

            salida = tmp / "salida.glb"
            datos = correr_blender(modelo, salida, max_triangulos, max_textura)
            glb = salida.read_bytes()

        resumen = {"triangulos": datos.get("triangulos", 0), "avisos": (avisos_extra + datos.get("avisos", []))[:6]}
        return Response(
            content=glb,
            media_type="model/gltf-binary",
            headers={"X-Panal-Resumen": urllib.parse.quote(json.dumps(resumen, ensure_ascii=False))},
        )
    finally:
        _turno.release()
