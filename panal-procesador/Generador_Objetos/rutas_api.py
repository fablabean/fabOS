"""
rutas_api.py - Panal Rítmico: guardar y volver a abrir rutas de niveles (para la página web/rutas.html).

Una "ruta" es el recorrido de objetos de un nivel por los 3 carriles: el mismo JSON del nivel, con
los cambios que se le hayan hecho en la página. Se guardan junto a la canción, en
<datos>/<id>/rutas/<nombre>.json, y no cambian lo que juega el Quest hasta que se elige
"Usar en el juego" (el nivel generado queda guardado y se puede restaurar).

El servidor (Generador/servidor/servidor.py) monta estas rutas con crear_router(...):

    GET    /rutas                                   la página
    POST   /rutas/revisar                           (sin guardar) normaliza un nivel y devuelve sus avisos: lo usa fabOS
    GET    /canciones/{id}/rutas                    rutas guardadas de la canción
    GET    /canciones/{id}/rutas/{nombre}           abrir una
    PUT    /canciones/{id}/rutas/{nombre}           guardar (cuerpo: el nivel en JSON)
    DELETE /canciones/{id}/rutas/{nombre}           borrar
    POST   /canciones/{id}/rutas/{nombre}/usar      el Quest descargará esta ruta como nivel
    POST   /canciones/{id}/nivel/{dif}/restaurar    volver al nivel generado
"""
import json
import os
import re
import shutil
import time

import reglas as R

AQUI = os.path.dirname(os.path.abspath(__file__))
PAGINA = os.path.join(AQUI, "web", "rutas.html")
MAX_BYTES = 3 * 1024 * 1024
DIFS = ("normal", "dificil")
SIMBOLO = {"normal": "A", "larga": "L", "bonus": "X", "espinosa": "E"}


def normalizar(nivel):
    """Deja el nivel coherente después de editarlo: orden, casillas, filas, conteos y patrones de bomba."""
    beats = nivel.get("beats") or []
    sub = int(nivel.get("subdivision") or 4)
    rej = []
    for a, b in zip(beats[:-1], beats[1:]):
        rej += [a + (b - a) * k / sub for k in range(sub)]
    if beats:
        rej.append(beats[-1])

    def slot(t):
        if not rej:
            return 0
        lo, hi = 0, len(rej) - 1
        while lo < hi:
            m = (lo + hi) // 2
            if rej[m] < t:
                lo = m + 1
            else:
                hi = m
        return lo - 1 if lo > 0 and abs(rej[lo - 1] - t) <= abs(rej[lo] - t) else lo

    notas = []
    for x in nivel.get("notas", []):
        tipo = x.get("tipo") if x.get("tipo") in SIMBOLO else "normal"
        dur = round(max(0.0, float(x.get("dur") or 0)), 3) if tipo == "larga" else 0.0
        notas.append(dict(x, t=round(float(x["t"]), 3), carril=int(min(2, max(0, int(x["carril"])))), tipo=tipo, dur=dur,
                          slot=slot(float(x["t"])), motivo=str(x.get("motivo") or "Puesta a mano en la página de rutas")))
    notas.sort(key=lambda x: (x["t"], x["carril"]))
    esquives = []
    for b in nivel.get("esquives", []):
        patron = b.get("patron")
        if patron not in R.PATRONES_BOMBA:        # niveles viejos: una bomba al centro con dirección obligada
            patron = {"derecha": "izq_centro", "izquierda": "der_centro"}.get(b.get("direccion"), "centro")
        p = R.PATRONES_BOMBA[patron]
        esquives.append(dict(b, t=round(float(b["t"]), 3), slot=slot(float(b["t"])), patron=patron,
                             carriles=list(p["carriles"]), direccion=p["direccion"],
                             motivo=str(b.get("motivo") or "Puesta a mano en la página de rutas")))
    esquives.sort(key=lambda b: b["t"])
    n = max(1, len(rej))
    filas = [["_"] * n for _ in range(3)]
    for x in notas:
        filas[x["carril"]][x["slot"]] = SIMBOLO[x["tipo"]]
        if x["tipo"] == "larga":
            for s in range(x["slot"] + 1, max(x["slot"] + 1, slot(x["t"] + x["dur"]))):
                if filas[x["carril"]][s] == "_":
                    filas[x["carril"]][s] = "="
    esq = ["_"] * n
    for b in esquives:
        esq[b["slot"]] = R.PATRONES_BOMBA[b["patron"]]["simbolo"]
    abejas = [x for x in notas if x["tipo"] != "espinosa"]
    activo = (abejas[-1]["t"] - abejas[0]["t"]) if len(abejas) > 1 else float(nivel.get("duracion") or 1)
    nivel = dict(nivel, notas=notas, esquives=esquives, carriles=3,
                 filas={"carriles": ["".join(f) for f in filas], "esquivar": "".join(esq)},
                 conteo={k: sum(1 for x in notas if x["tipo"] == k) for k in SIMBOLO},
                 notasPorSeg=round(len(abejas) / max(1.0, activo), 2))
    return nivel


def crear_router(datos, autorizar, carpeta_de):
    """datos: carpeta de canciones del servidor; autorizar: dependencia de FastAPI (token);
    carpeta_de(id): carpeta de una canción (valida el id)."""
    from fastapi import APIRouter, Depends, HTTPException, Request
    from fastapi.responses import FileResponse

    router = APIRouter()
    protegido = [Depends(autorizar)]

    def ruta_de(cid, nombre):
        if not re.fullmatch(r"[a-z0-9][a-z0-9_\-]{0,39}", nombre):
            raise HTTPException(422, "Nombre de ruta no válido: usa letras minúsculas, números, - y _ (máximo 40).")
        d = carpeta_de(cid)
        if not os.path.isdir(d):
            raise HTTPException(404, "Canción no encontrada.")
        return os.path.join(d, "rutas", nombre + ".json")

    def leer(ruta):
        if not os.path.exists(ruta):
            raise HTTPException(404, "Ruta no encontrada.")
        with open(ruta, encoding="utf-8") as f:
            return json.load(f)

    @router.get("/rutas", include_in_schema=False)
    def pagina():
        if not os.path.exists(PAGINA):
            raise HTTPException(404, "No está web/rutas.html en Generador_Objetos.")
        return FileResponse(PAGINA, media_type="text/html")

    @router.post("/rutas/revisar", dependencies=protegido)
    async def revisar(request: Request):
        """Sin guardar nada: deja el nivel coherente (normalizar) y dice qué avisos de comodidad tiene.
        Lo usa fabOS, que guarda las rutas en su propio disco, para no repetir estas reglas en otro lenguaje."""
        cuerpo = await request.body()
        if len(cuerpo) > MAX_BYTES:
            raise HTTPException(413, "La ruta es demasiado grande.")
        try:
            nivel = json.loads(cuerpo)
            if nivel.get("dificultad") not in DIFS or not isinstance(nivel.get("notas"), list):
                raise ValueError("no es un nivel")
            nivel = normalizar(nivel)
        except (ValueError, KeyError, TypeError, AttributeError) as e:
            raise HTTPException(422, f"El cuerpo no es un nivel válido: {e}")
        return {"nivel": nivel, "problemas": R.validar(nivel, dict(R.REGLAS[nivel["dificultad"]], **(nivel.get("reglas") or {})))}

    @router.get("/canciones/{cid}/rutas", dependencies=protegido)
    def listar(cid: str):
        d = os.path.join(carpeta_de(cid), "rutas")
        salida = []
        for f in sorted(os.listdir(d)) if os.path.isdir(d) else []:
            if f.endswith(".json"):
                try:
                    nv = leer(os.path.join(d, f))
                except Exception:                      # noqa: BLE001
                    continue
                salida.append(dict(nombre=f[:-5], dificultad=nv.get("dificultad"), guardada=nv.get("rutaGuardada", 0),
                                   objetos=len(nv.get("notas", [])) + len(nv.get("esquives", [])),
                                   editada=bool(nv.get("rutaEditada")), nota=nv.get("rutaNota", "")))
        return sorted(salida, key=lambda x: -x["guardada"])

    @router.get("/canciones/{cid}/rutas/{nombre}", dependencies=protegido)
    def abrir(cid: str, nombre: str):
        return leer(ruta_de(cid, nombre))

    @router.put("/canciones/{cid}/rutas/{nombre}", dependencies=protegido)
    async def guardar(cid: str, nombre: str, request: Request):
        cuerpo = await request.body()
        if len(cuerpo) > MAX_BYTES:
            raise HTTPException(413, "La ruta es demasiado grande.")
        try:
            nivel = json.loads(cuerpo)
            if nivel.get("dificultad") not in DIFS or not isinstance(nivel.get("notas"), list):
                raise ValueError("no es un nivel")
            nivel = normalizar(nivel)
        except (ValueError, KeyError, TypeError) as e:
            raise HTTPException(422, f"El cuerpo no es un nivel válido: {e}")
        nivel["rutaNombre"], nivel["rutaGuardada"] = nombre, time.time()
        ruta = ruta_de(cid, nombre)
        os.makedirs(os.path.dirname(ruta), exist_ok=True)
        with open(ruta + ".tmp", "w", encoding="utf-8") as f:
            json.dump(nivel, f, ensure_ascii=False)
        os.replace(ruta + ".tmp", ruta)
        return {"guardada": nombre, "problemas": R.validar(nivel, dict(R.REGLAS[nivel["dificultad"]], **(nivel.get("reglas") or {})))}

    @router.delete("/canciones/{cid}/rutas/{nombre}", dependencies=protegido)
    def borrar(cid: str, nombre: str):
        ruta = ruta_de(cid, nombre)
        if not os.path.exists(ruta):
            raise HTTPException(404, "Ruta no encontrada.")
        os.remove(ruta)
        return {"borrada": nombre}

    def archivos_nivel(d, dif):
        """Los archivos del nivel que sirve el servidor (el automático y sus variantes) y su respaldo."""
        nombres = [f"nivel_{dif}", f"nivel_{dif}_melodia", f"nivel_{dif}_ritmo"]
        return [(os.path.join(d, n + ".json"), os.path.join(d, n + "_generado.json")) for n in nombres]

    @router.post("/canciones/{cid}/rutas/{nombre}/usar", dependencies=protegido)
    def usar(cid: str, nombre: str):
        """Esta ruta pasa a ser el nivel que descarga el Quest (el generado queda guardado)."""
        nivel = normalizar(leer(ruta_de(cid, nombre)))
        dif = nivel["dificultad"]
        d = carpeta_de(cid)
        if not os.path.exists(os.path.join(d, f"nivel_{dif}.json")):
            raise HTTPException(409, "La canción todavía no está lista.")
        nivel["rutaEnUso"] = nombre
        for actual, respaldo in archivos_nivel(d, dif):
            if os.path.exists(actual) and not os.path.exists(respaldo):
                shutil.copy(actual, respaldo)
            with open(actual + ".tmp", "w", encoding="utf-8") as f:
                json.dump(nivel, f, ensure_ascii=False)
            os.replace(actual + ".tmp", actual)
        return {"enUso": nombre, "dificultad": dif, "problemas": R.validar(nivel, dict(R.REGLAS[dif], **(nivel.get("reglas") or {})))}

    @router.post("/canciones/{cid}/nivel/{dif}/restaurar", dependencies=protegido)
    def restaurar(cid: str, dif: str):
        if dif not in DIFS:
            raise HTTPException(404, "Dificultad no válida: usa normal o dificil.")
        hechos = 0
        for actual, respaldo in archivos_nivel(carpeta_de(cid), dif):
            if os.path.exists(respaldo):
                os.replace(respaldo, actual)
                hechos += 1
        return {"restaurado": hechos > 0, "mensaje": "" if hechos else "El nivel en uso ya es el generado."}

    return router
