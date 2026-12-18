"""
Convierte un modelo 3D a .glb con Blender (módulo bpy), sin pantalla.

Lo lanza servidor.py como un proceso aparte por cada modelo: así un archivo que
cuelgue o gaste memoria no tumba el servicio, y se le puede poner un tiempo máximo.

    python convertir_blender.py <entrada> <salida.glb> <max_triangulos> <max_textura>

Termina escribiendo una última línea:
    PANAL_RESULTADO {"ok": true, "triangulos": N, "avisos": [...]}
    PANAL_RESULTADO {"ok": false, "mensaje": "..."}      (mensaje para la persona)

Lo que hace, en orden:
  1. importa el archivo (con la ejecución automática de scripts APAGADA: un .blend
     puede traer código);
  2. se queda solo con las mallas (fuera cámaras, luces, esqueletos y animaciones:
     los objetos de la pista son estáticos);
  3. si pasa del límite de triángulos, lo simplifica (Decimate) hasta quedar debajo;
  4. reduce las texturas enormes;
  5. exporta .glb sin compresión Draco, con las texturas dentro (PNG o JPG).
"""
import json
import os
import sys

import bpy

TIPOS_DE_MALLA = {"MESH", "CURVE", "SURFACE", "FONT", "META"}


class ModeloNoSirve(Exception):
    """Algo del archivo que la persona puede arreglar; el mensaje se le muestra tal cual."""


def resultado(**datos):
    print("PANAL_RESULTADO " + json.dumps(datos, ensure_ascii=False), flush=True)


# ----------------------------------------------------------------- importar

def importar(ruta: str) -> None:
    ext = os.path.splitext(ruta)[1].lower()

    # Un .blend o un archivo con scripts no debe ejecutar nada por su cuenta.
    bpy.context.preferences.filepaths.use_scripts_auto_execute = False

    if ext == ".blend":
        bpy.ops.wm.open_mainfile(filepath=ruta, load_ui=False)
        bpy.context.preferences.filepaths.use_scripts_auto_execute = False
        return

    importadores = {
        ".fbx": lambda: bpy.ops.import_scene.fbx(filepath=ruta),
        ".obj": lambda: bpy.ops.wm.obj_import(filepath=ruta),
        ".stl": lambda: bpy.ops.wm.stl_import(filepath=ruta),
        ".ply": lambda: bpy.ops.wm.ply_import(filepath=ruta),
        ".dae": lambda: bpy.ops.wm.collada_import(filepath=ruta),
        ".gltf": lambda: bpy.ops.import_scene.gltf(filepath=ruta),
        ".glb": lambda: bpy.ops.import_scene.gltf(filepath=ruta),
        ".usd": lambda: bpy.ops.wm.usd_import(filepath=ruta),
        ".usda": lambda: bpy.ops.wm.usd_import(filepath=ruta),
        ".usdc": lambda: bpy.ops.wm.usd_import(filepath=ruta),
        ".usdz": lambda: bpy.ops.wm.usd_import(filepath=ruta),
    }
    if ext not in importadores:
        raise ModeloNoSirve(f"El formato «{ext or 'sin extensión'}» no se puede convertir.")

    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.context.preferences.filepaths.use_scripts_auto_execute = False
    try:
        importadores[ext]()
    except Exception as e:  # los importadores lanzan RuntimeError con el motivo
        raise ModeloNoSirve(
            f"No se pudo leer el archivo {ext}: parece dañado o de una versión que no se entiende. ({str(e).strip()[:120]})"
        )


# ------------------------------------------------------------------- limpiar

def dejar_solo_mallas() -> list:
    """Borra cámaras, luces y demás que no sean geometría; devuelve las mallas que quedan."""
    for obj in list(bpy.data.objects):
        # Los vacíos y los esqueletos se quedan (pueden ser padres de mallas y llevar su
        # transformación); el exportador no los escribe porque solo se exportan las mallas.
        if obj.type not in TIPOS_DE_MALLA and obj.type not in {"EMPTY", "ARMATURE"}:
            bpy.data.objects.remove(obj, do_unlink=True)

    mallas = [o for o in bpy.data.objects if o.type in TIPOS_DE_MALLA]
    if not mallas:
        raise ModeloNoSirve("El archivo no tiene ninguna malla (solo cámaras, luces o esqueletos): no hay nada que mostrar.")

    for o in mallas:
        o.hide_set(False)
        o.hide_viewport = False
        o.hide_render = False
        if o.type == "MESH" and o.data.shape_keys:
            o.shape_key_clear()  # las formas clave impiden aplicar modificadores
    return mallas


def triangulos(mallas) -> int:
    """Triángulos que se dibujan: la malla ya evaluada (con modificadores)."""
    dg = bpy.context.evaluated_depsgraph_get()
    total = 0
    for o in mallas:
        ev = o.evaluated_get(dg)
        try:
            m = ev.to_mesh()
        except RuntimeError:
            continue
        if m is None:
            continue
        m.calc_loop_triangles()
        total += len(m.loop_triangles)
        ev.to_mesh_clear()
    return total


def simplificar(mallas, maximo: int, avisos: list) -> int:
    total = triangulos(mallas)
    if total <= maximo:
        return total

    original = total
    meta = int(maximo * 0.95)
    for _ in range(4):
        razon = max(0.01, min(1.0, meta / max(total, 1)))
        for o in mallas:
            if o.type != "MESH":
                continue
            mod = o.modifiers.get("PANAL_DECIMATE")
            if mod is None:
                mod = o.modifiers.new("PANAL_DECIMATE", "DECIMATE")
                mod.decimate_type = "COLLAPSE"
            mod.ratio = max(0.01, mod.ratio * razon) if mod.ratio < 1.0 else razon
        bpy.context.view_layer.update()
        total = triangulos(mallas)
        if total <= maximo:
            break
    if total > maximo:
        raise ModeloNoSirve(
            f"El modelo tiene {original:,} triángulos y no se pudo simplificar hasta {maximo:,}. "
            "Simplifícalo en tu programa 3D y vuelve a subirlo.".replace(",", ".")
        )
    avisos.append(f"Se simplificó de {original:,} a {total:,} triángulos para el Quest.".replace(",", "."))
    return total


# ------------------------------------------------------ texturas y materiales

def faltantes_de_obj(ruta: str):
    """Un .obj no avisa si le falta su .mtl o una textura: se miran a mano. Devuelve (mtls, texturas)."""
    sin_mtl, sin_textura = [], []
    carpeta = os.path.dirname(ruta)
    try:
        with open(ruta, "r", errors="ignore") as f:
            mtls = [l.split(None, 1)[1].strip() for l in f if l.lower().startswith("mtllib ") and len(l.split(None, 1)) > 1]
    except OSError:
        return sin_mtl, sin_textura
    for mtl in mtls:
        ruta_mtl = os.path.join(carpeta, mtl)
        if not os.path.exists(ruta_mtl):
            sin_mtl.append(os.path.basename(mtl))
            continue
        with open(ruta_mtl, "r", errors="ignore") as f:
            for linea in f:
                partes = linea.strip().split()
                if partes and partes[0].lower().startswith(("map_", "bump", "disp", "decal")):
                    nombre = partes[-1].replace("\\", "/")
                    if not os.path.exists(os.path.normpath(os.path.join(os.path.dirname(ruta_mtl), nombre))):
                        sin_textura.append(os.path.basename(nombre))
    return sin_mtl, sin_textura


def revisar_texturas(maximo: int, avisos: list, faltan: list) -> None:
    reducidas = 0
    for img in bpy.data.images:
        if img.name in {"Render Result", "Viewer Node"} or img.source not in {"FILE", "GENERATED"}:
            continue
        ancho, alto = img.size  # leer el tamaño obliga a Blender a cargarla
        if img.source == "FILE" and not img.packed_file:
            if ancho == 0 or not os.path.exists(bpy.path.abspath(img.filepath)):
                if img.name not in faltan:
                    faltan.append(img.name)
                continue
        if max(ancho, alto) > maximo:
            f = maximo / max(ancho, alto)
            img.scale(max(1, int(ancho * f)), max(1, int(alto * f)))
            reducidas += 1
    if faltan:
        lista = ", ".join(faltan[:4]) + ("…" if len(faltan) > 4 else "")
        avisos.append(
            f"Faltan {len(faltan)} textura(s) ({lista}): el modelo quedó sin ellas. "
            "Súbelo en un .zip junto con sus texturas."
        )
    if reducidas:
        avisos.append(f"{reducidas} textura(s) pasaban de {maximo} px y se redujeron.")


def revisar_materiales(mallas, avisos: list) -> None:
    raros = []
    for mat in bpy.data.materials:
        if not mat.use_nodes or mat.node_tree is None:
            continue
        if not any(n.type == "BSDF_PRINCIPLED" for n in mat.node_tree.nodes):
            if any(n.type not in {"OUTPUT_MATERIAL", "TEX_COORD", "MAPPING"} for n in mat.node_tree.nodes):
                raros.append(mat.name)
    if raros:
        avisos.append(
            "Materiales que no se pueden convertir (nodos propios de Blender, sin «Principled BSDF»): "
            + ", ".join(raros[:4]) + ("…" if len(raros) > 4 else "") + ". Se verán de un color liso."
        )


# ------------------------------------------------------------------- exportar

def exportar(salida: str, mallas) -> None:
    for o in bpy.data.objects:
        o.select_set(False)
    for o in mallas:
        o.select_set(True)
    bpy.context.view_layer.objects.active = mallas[0]

    opciones = dict(
        filepath=salida,
        export_format="GLB",
        use_selection=True,
        export_apply=True,                       # lo que dejan los modificadores (Decimate incluido)
        export_animations=False,
        export_skins=False,
        export_morph=False,
        export_cameras=False,
        export_lights=False,
        export_draco_mesh_compression_enable=False,
        export_image_format="AUTO",              # PNG o JPG, dentro del .glb
        export_yup=True,
    )
    try:
        bpy.ops.export_scene.gltf(**opciones)
    except TypeError:
        # Otra versión de Blender con opciones renombradas: se prueba lo mínimo que importa.
        for k in ("export_lights", "export_cameras", "export_morph", "export_skins"):
            opciones.pop(k, None)
        bpy.ops.export_scene.gltf(**opciones)


def main() -> None:
    entrada, salida, maximo, tex = sys.argv[1], sys.argv[2], int(sys.argv[3]), int(sys.argv[4])
    avisos: list = []

    sin_mtl, faltan = faltantes_de_obj(entrada) if entrada.lower().endswith(".obj") else ([], [])
    if sin_mtl:
        avisos.append(
            f"No venía el archivo de materiales ({', '.join(sin_mtl[:2])}): el modelo se ve de un solo color. "
            "Para conservar colores y texturas, súbelo en un .zip con el .mtl y las imágenes."
        )
    importar(entrada)
    mallas = dejar_solo_mallas()
    if triangulos(mallas) == 0:
        raise ModeloNoSirve("El modelo no tiene triángulos (¿solo puntos o líneas?).")
    revisar_materiales(mallas, avisos)
    revisar_texturas(tex, avisos, faltan)
    total = simplificar(mallas, maximo, avisos)
    exportar(salida, mallas)

    if not os.path.exists(salida) or os.path.getsize(salida) < 100:
        raise ModeloNoSirve("Blender no pudo escribir el .glb de este modelo.")
    resultado(ok=True, triangulos=total, avisos=avisos)


if __name__ == "__main__":
    try:
        main()
    except ModeloNoSirve as e:
        resultado(ok=False, mensaje=str(e))
        sys.exit(3)
    except Exception as e:  # algo inesperado: se avisa en claro y el detalle queda en el registro
        import traceback
        traceback.print_exc()
        resultado(ok=False, mensaje="Blender no pudo convertir este modelo.", tecnico=f"{type(e).__name__}: {str(e)[:200]}")
        sys.exit(4)
