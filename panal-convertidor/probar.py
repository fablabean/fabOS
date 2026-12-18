"""
Prueba de humo del convertidor, dentro del contenedor:

    docker compose exec panal-convertidor python probar.py

Arma modelos de prueba con Blender (OBJ, FBX, STL, PLY, DAE, .blend, un .zip con textura
y un modelo demasiado pesado), los convierte con el servidor de verdad y revisa el .glb
que sale. Termina con código 0 si todo salió bien.
"""
import json
import os
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zipfile

import bpy

TOKEN = "prueba"
PUERTO = 8799
BASE = f"http://127.0.0.1:{PUERTO}"
fallos = []


def arrancar_servidor():
    """El servidor de verdad (uvicorn), en este mismo contenedor y solo para la prueba."""
    env = dict(os.environ, PANAL_TOKEN=TOKEN, PANAL_TIEMPO="120")
    proc = subprocess.Popen(
        [sys.executable, "-m", "uvicorn", "servidor:app", "--host", "127.0.0.1", "--port", str(PUERTO)],
        cwd=os.path.dirname(os.path.abspath(__file__)), env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    for _ in range(60):
        try:
            urllib.request.urlopen(BASE + "/salud", timeout=2)
            return proc
        except Exception:
            time.sleep(0.5)
    proc.kill()
    raise SystemExit("El servidor de prueba no arrancó.")


def enviar(ruta, token=TOKEN, **campos):
    """POST /convertir con multipart armado a mano. Devuelve (estado, cuerpo, cabeceras)."""
    limite = uuid.uuid4().hex
    partes = []
    for k, v in campos.items():
        partes.append(f'--{limite}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
    nombre = os.path.basename(ruta)
    with open(ruta, "rb") as f:
        contenido = f.read()
    partes.append(f'--{limite}\r\nContent-Disposition: form-data; name="archivo"; filename="{nombre}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + contenido + b"\r\n")
    partes.append(f"--{limite}--\r\n".encode())
    req = urllib.request.Request(BASE + "/convertir", data=b"".join(partes), method="POST", headers={
        "Content-Type": f"multipart/form-data; boundary={limite}",
        **({"Authorization": f"Bearer {token}"} if token else {}),
    })
    try:
        with urllib.request.urlopen(req, timeout=180) as r:
            return r.status, r.read(), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read(), e.headers


def esfera(subdivisiones, textura=None):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=subdivisiones)
    o = bpy.context.object
    m = bpy.data.materials.new("Material")
    m.use_nodes = True
    if textura:
        img = bpy.data.images.load(textura)
        t = m.node_tree.nodes.new("ShaderNodeTexImage")
        t.image = img
        m.node_tree.links.new(t.outputs["Color"], m.node_tree.nodes["Principled BSDF"].inputs["Base Color"])
    o.data.materials.append(m)


def glb_info(bytes_):
    if bytes_[:4] != b"glTF":
        return None
    n = int.from_bytes(bytes_[12:16], "little")
    return json.loads(bytes_[20:20 + n])


def caso(nombre, ruta, esperado, **datos):
    estado, cuerpo, cabeceras = enviar(ruta, **datos)
    resumen = json.loads(urllib.parse.unquote(cabeceras["X-Panal-Resumen"])) if cabeceras.get("X-Panal-Resumen") else {}
    bien = estado == esperado
    if bien and esperado == 200:
        j = glb_info(cuerpo)
        bien = j is not None and len(j.get("meshes", [])) >= 1 and not j.get("extensionsRequired")
        bien = bien and resumen.get("triangulos", 0) <= int(datos.get("max_triangulos", 20000))
    detalle = resumen.get("triangulos", "") if estado == 200 else cuerpo[:90].decode("utf-8", "replace")
    print(("  ok   " if bien else "  FALLA"), nombre, "->", estado, detalle, resumen.get("avisos", ""))
    if not bien:
        fallos.append(nombre)


servidor = arrancar_servidor()

tmp = tempfile.mkdtemp(prefix="panal-prueba-")
try:
    # una textura de 2048 px para el .zip
    bpy.ops.wm.read_factory_settings(use_empty=True)
    img = bpy.data.images.new("piel", 2048, 2048)
    img.pixels = [0.2, 0.6, 0.9, 1.0] * (2048 * 2048)
    img.filepath_raw = os.path.join(tmp, "piel.png")
    img.file_format = "PNG"
    img.save()

    esfera(3)
    bpy.ops.wm.obj_export(filepath=os.path.join(tmp, "bola.obj"))
    bpy.ops.wm.stl_export(filepath=os.path.join(tmp, "bola.stl"))
    bpy.ops.wm.ply_export(filepath=os.path.join(tmp, "bola.ply"))
    bpy.ops.wm.collada_export(filepath=os.path.join(tmp, "bola.dae"))
    bpy.ops.export_scene.fbx(filepath=os.path.join(tmp, "bola.fbx"))
    bpy.ops.wm.save_as_mainfile(filepath=os.path.join(tmp, "bola.blend"))

    esfera(7)  # 81.920 triángulos
    bpy.ops.wm.obj_export(filepath=os.path.join(tmp, "pesada.obj"))

    esfera(3, os.path.join(tmp, "piel.png"))
    os.makedirs(os.path.join(tmp, "z"))
    shutil.copy(os.path.join(tmp, "piel.png"), os.path.join(tmp, "z", "piel.png"))
    bpy.ops.wm.obj_export(filepath=os.path.join(tmp, "z", "textura.obj"), path_mode="RELATIVE")
    mtl = os.path.join(tmp, "z", "textura.mtl")
    texto = open(mtl).read().replace("../piel.png", "piel.png")
    open(mtl, "w").write(texto)
    with zipfile.ZipFile(os.path.join(tmp, "textura.zip"), "w") as z:
        for f in ("textura.obj", "textura.mtl", "piel.png"):
            z.write(os.path.join(tmp, "z", f), "modelo/" + f)

    with zipfile.ZipFile(os.path.join(tmp, "trampa.zip"), "w") as z:
        z.writestr("../../fuera.obj", "v 0 0 0")
    open(os.path.join(tmp, "roto.fbx"), "wb").write(b"esto no es un fbx")
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.object.light_add(type="POINT")
    bpy.ops.wm.save_as_mainfile(filepath=os.path.join(tmp, "sinmalla.blend"))

    print("Convirtiendo:")
    for ext in ("obj", "stl", "ply", "dae", "fbx", "blend"):
        caso(f"bola.{ext}", os.path.join(tmp, f"bola.{ext}"), 200)
    caso("pesada.obj (se simplifica a 5000)", os.path.join(tmp, "pesada.obj"), 200, max_triangulos="5000")
    caso("textura.zip (textura a 512 px)", os.path.join(tmp, "textura.zip"), 200, max_textura="512")
    caso("trampa.zip (rutas que escapan)", os.path.join(tmp, "trampa.zip"), 422)
    caso("roto.fbx", os.path.join(tmp, "roto.fbx"), 422)
    caso("sinmalla.blend (solo una luz)", os.path.join(tmp, "sinmalla.blend"), 422)

    estado, _, _ = enviar(os.path.join(tmp, "bola.obj"), token=None)
    print(("  ok   " if estado == 401 else "  FALLA"), "sin token ->", estado)
    if estado != 401:
        fallos.append("sin token")
finally:
    servidor.terminate()
    shutil.rmtree(tmp, ignore_errors=True)

print()
print("TODO BIEN" if not fallos else "FALLARON: " + ", ".join(fallos))
sys.exit(1 if fallos else 0)
