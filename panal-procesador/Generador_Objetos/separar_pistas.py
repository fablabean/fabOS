#!/usr/bin/env python3
"""
separar_pistas.py - separa una canción en pistas con Demucs (Meta AI).

    python separar_pistas.py cancion.mp3 --salida pistas/
    -> pistas/cancion/drums.wav, bass.wav, vocals.wav, guitar.wav, piano.wav, other.wav

Instalación (en el servidor, no en el Quest):
    pip install demucs            # instala también PyTorch
La primera vez descarga el modelo (~80 MB por modelo) desde dl.fbaipublicfiles.com.

Modelos:
    htdemucs_6s  (por defecto) 6 pistas: batería, bajo, voz, guitarra, piano, otros
    htdemucs                   4 pistas: batería, bajo, voz, otros (más rápido)
Tiempo aproximado: con GPU unos 10-20 s por canción; solo CPU, 1-3 min por canción.
"""
import argparse
import os
import shutil
import subprocess
import sys

PISTAS = ("drums", "bass", "vocals", "guitar", "piano", "other")


def separar(ruta, salida, modelo="htdemucs_6s", dispositivo=None):
    """Separa `ruta` y devuelve la carpeta con drums.wav, vocals.wav, etc.
    Si ya estaba separada, no la vuelve a procesar."""
    nombre = os.path.splitext(os.path.basename(ruta))[0]
    destino = os.path.join(salida, nombre)
    if os.path.isdir(destino) and any(os.path.exists(os.path.join(destino, p + ".wav")) for p in PISTAS):
        return destino
    os.makedirs(salida, exist_ok=True)
    tmp = os.path.join(salida, "_demucs")
    os.makedirs(tmp, exist_ok=True)
    # se pasa primero a WAV: así Demucs no depende de ffprobe (en Windows a veces no está)
    wav = os.path.join(tmp, nombre + ".wav")
    subprocess.run([shutil.which("ffmpeg") or "ffmpeg", "-v", "error", "-y", "-i", ruta, "-ac", "2", "-ar", "44100", wav], check=True)
    if os.environ.get("PANAL_SEPARADOR_PRUEBA") == "1":     # solo para probar el flujo sin Demucs
        os.makedirs(destino, exist_ok=True)
        fuente = os.environ.get("PANAL_PISTAS_PRUEBA")     # carpeta con pistas ya separadas
        if fuente:
            for f in os.listdir(fuente):
                shutil.copy(os.path.join(fuente, f), os.path.join(destino, f))
        else:
            for p_ in ("drums", "other"):
                shutil.copy(wav, os.path.join(destino, p_ + ".wav"))
        shutil.rmtree(tmp, ignore_errors=True)
        return destino
    # dispositivo: el pedido, o el que eligió el servidor al arrancar (gpu_panal.py: cuda, xpu o cpu)
    dispositivo = dispositivo or os.environ.get("PANAL_DISPOSITIVO_EN_USO")
    cmd = [sys.executable, "-m", "demucs", "-n", modelo, "-o", tmp, "--filename", "{track}/{stem}.{ext}", wav]
    try:
        subprocess.run(cmd + (["-d", dispositivo] if dispositivo else []), check=True)
    except FileNotFoundError:
        raise RuntimeError("No se encontró Python/Demucs. Instala con: pip install demucs")
    except subprocess.CalledProcessError as e:
        if not dispositivo or dispositivo == "cpu":
            raise RuntimeError(f"Demucs falló ({e.returncode}). ¿Está instalado? pip install demucs")
        # la tarjeta falló a mitad de camino (memoria llena, driver...): se intenta de nuevo con el CPU
        print(f"[panal] Demucs falló en '{dispositivo}' ({e.returncode}); se repite con el CPU", flush=True)
        shutil.rmtree(os.path.join(tmp, modelo), ignore_errors=True)
        try:
            subprocess.run(cmd + ["-d", "cpu"], check=True)
        except subprocess.CalledProcessError as e2:
            raise RuntimeError(f"Demucs falló ({e2.returncode}) con la tarjeta y con el CPU.")
    generada = os.path.join(tmp, modelo, nombre)
    os.makedirs(destino, exist_ok=True)
    for f in os.listdir(generada):
        shutil.move(os.path.join(generada, f), os.path.join(destino, f))
    shutil.rmtree(tmp, ignore_errors=True)
    return destino


def main():
    p = argparse.ArgumentParser(description="Separa canciones en pistas con Demucs.")
    p.add_argument("canciones", nargs="+")
    p.add_argument("--salida", default="pistas")
    p.add_argument("--modelo", default="htdemucs_6s", choices=["htdemucs_6s", "htdemucs", "htdemucs_ft"])
    p.add_argument("--dispositivo", default=None, help="cuda, xpu o cpu (por defecto, el que haya)")
    a = p.parse_args()
    for ruta in a.canciones:
        print(f"== {ruta}")
        print("   ->", separar(ruta, a.salida, a.modelo, a.dispositivo))


if __name__ == "__main__":
    main()
