# Convertidor de modelos 3D del Panal Rítmico: Blender (módulo bpy) + un servicio FastAPI.
# Recibe FBX, OBJ, .blend, STL, DAE, PLY, glTF, USD o un .zip y devuelve un .glb para el Quest.
# Solo para la red interna de Docker (FabOS le habla desde ConvertirModeloPanal).
#
# No usa tarjeta gráfica: Blender convierte con el CPU. Por eso es una imagen aparte de
# panal-procesador (que se reconstruye por tipo de tarjeta) y se construye una sola vez.
FROM python:3.11-slim-bookworm

# Librerías del sistema que necesita el módulo bpy aunque no abra ninguna ventana.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
         libvulkan1 libx11-6 libxi6 libxrender1 libxfixes3 libxxf86vm1 libxkbcommon0 \
         libgl1 libegl1 libsm6 libgomp1 \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --uid 1000 panal

WORKDIR /app
COPY requisitos.txt .
RUN pip install --no-cache-dir -r requisitos.txt

# Si falta alguna librería del sistema, la construcción falla aquí y no al convertir el primer modelo.
RUN python -c "import bpy; print('Blender', bpy.app.version_string)"

COPY --chown=panal:panal servidor.py convertir_blender.py probar.py ./

USER panal
ENV HOME=/home/panal \
    PYTHONUNBUFFERED=1
EXPOSE 8000

HEALTHCHECK --interval=60s --timeout=5s --start-period=20s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://localhost:8000/salud', timeout=4)"

CMD ["uvicorn", "servidor:app", "--host", "0.0.0.0", "--port", "8000"]
