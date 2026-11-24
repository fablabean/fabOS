#!/usr/bin/env python3
"""
Panal Rítmico: busca música libre en Jamendo y descarga los MP3.

Solo baja canciones que Jamendo marca como descargables (licencias Creative
Commons) y guarda sus créditos en creditos.json, para citar al artista. No usa
ninguna otra fuente: la música comercial no se puede obtener así.

Uso (desde la carpeta de FabOS):
    export JAMENDO_CLIENT_ID=tu_client_id        # gratis en developer.jamendo.com
    python3 herramientas-panal/jamendo_descargar.py "rock" --max 5
    python3 herramientas-panal/jamendo_descargar.py --genero metal --max 5

Después, para mandarlas a la cola de FabOS:
    docker compose exec laravel.test php artisan panal:importar --usuario=tu@correo

Solo usa la biblioteca estándar de Python (no hay que instalar nada).
"""
import argparse
import json
import os
import re
import sys
import urllib.parse
import urllib.request

API = "https://api.jamendo.com/v3.0/tracks/"
SALIDA = os.path.join("storage", "panal-importar")


def pedir(url):
    req = urllib.request.Request(url, headers={"User-Agent": "PanalRitmico/1.0 (proyecto educativo)"})
    return urllib.request.urlopen(req, timeout=60)


def buscar(client_id, texto, genero, maximo):
    params = {
        "client_id": client_id,
        "format": "json",
        "limit": maximo,
        "audiodownload_allowed": "true",  # solo las descargables
        "order": "popularity_total",
    }
    if texto:
        params["search"] = texto
    if genero:
        params["tags"] = genero
    with pedir(API + "?" + urllib.parse.urlencode(params)) as r:
        datos = json.load(r)
    return datos.get("results", [])


def limpio(nombre):
    return re.sub(r"[^A-Za-z0-9._-]+", "_", nombre).strip("_")[:80] or "cancion"


def main():
    ap = argparse.ArgumentParser(description="Descarga música libre de Jamendo para Panal Rítmico.")
    ap.add_argument("texto", nargs="?", default="", help="título o artista a buscar")
    ap.add_argument("--genero", default="", help="etiqueta o género: rock, metal, electronic, pop...")
    ap.add_argument("--max", type=int, default=5, help="cuántas canciones (por defecto 5)")
    ap.add_argument("--salida", default=SALIDA, help="carpeta de destino (por defecto %s)" % SALIDA)
    a = ap.parse_args()

    client_id = os.environ.get("JAMENDO_CLIENT_ID", "").strip()
    if not client_id:
        sys.exit("Falta JAMENDO_CLIENT_ID. Créalo gratis en developer.jamendo.com y haz:\n"
                 "  export JAMENDO_CLIENT_ID=tu_client_id")
    if not a.texto and not a.genero:
        sys.exit("Escribe qué buscar, por ejemplo:  jamendo_descargar.py \"rock\"  o  --genero metal")

    os.makedirs(a.salida, exist_ok=True)
    ruta_creditos = os.path.join(a.salida, "creditos.json")
    creditos = []
    if os.path.exists(ruta_creditos):
        with open(ruta_creditos, encoding="utf-8") as f:
            creditos = json.load(f)
    ya = {c["archivo"] for c in creditos}

    resultados = buscar(client_id, a.texto, a.genero, a.max)
    if not resultados:
        sys.exit("Jamendo no devolvió canciones con ese criterio.")

    for t in resultados:
        if not t.get("audiodownload_allowed") or not t.get("audiodownload"):
            continue
        archivo = "jamendo_%s_%s.mp3" % (t["id"], limpio(t.get("name", "")))
        destino = os.path.join(a.salida, archivo)
        if archivo in ya and os.path.exists(destino):
            print("Ya estaba:", t.get("name"))
            continue
        print("Bajando:", t.get("artist_name"), "-", t.get("name"))
        try:
            with pedir(t["audiodownload"]) as r, open(destino + ".tmp", "wb") as f:
                while True:
                    trozo = r.read(1024 * 256)
                    if not trozo:
                        break
                    f.write(trozo)
            os.replace(destino + ".tmp", destino)
        except Exception as e:  # una que falle no detiene las demás
            print("  No se pudo bajar:", e)
            if os.path.exists(destino + ".tmp"):
                os.remove(destino + ".tmp")
            continue
        creditos.append({
            "archivo": archivo,
            "titulo": t.get("name", ""),
            "artista": t.get("artist_name", ""),
            "licencia": t.get("license_ccurl", ""),
            "origen": t.get("shareurl", ""),
        })
        with open(ruta_creditos, "w", encoding="utf-8") as f:
            json.dump(creditos, f, ensure_ascii=False, indent=2)

    print("Listo. Canciones y créditos en:", a.salida)


if __name__ == "__main__":
    main()
