# Procesador de canciones del Panal Rítmico: Demucs separa las pistas y el
# generador de objetos (v9) arma el nivel. Servicio FastAPI en el puerto 8000,
# solo para la red interna de Docker (FabOS le habla desde ProcesarCancionPanal).
FROM python:3.12-slim

# PyTorch según la tarjeta gráfica del equipo. No se elige a mano: lo decide panal.sh
# (./panal.sh encender) al detectar la tarjeta, y lo pasa con estas variables:
#   GPU_TIPO     nvidia | amd | intel | cpu
#   TORCH_INDEX  de dónde baja PyTorch: whl/cu128 o cu126 (NVIDIA), whl/rocm6.3 (AMD),
#                whl/xpu (Intel) o whl/cpu
#   TORCH_VERSION  la misma para todas las tarjetas
# Sin panal.sh queda la versión CPU, que funciona en cualquier equipo (más lenta).
# En las tarjetas Intel (Arc), el controlador de cómputo (Level Zero) va dentro del contenedor.
ARG GPU_TIPO=cpu
ARG TORCH_INDEX=https://download.pytorch.org/whl/cpu
ARG TORCH_VERSION=2.7.1
# Huella de los archivos del procesador: panal.sh la usa para saber si hay que reconstruir
ARG FUENTE=sin-huella
LABEL panal.gpu="${GPU_TIPO}" panal.torch="${TORCH_VERSION}" panal.indice="${TORCH_INDEX}" panal.fuente="${FUENTE}"

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg libsndfile1 \
    && if [ "$GPU_TIPO" = "intel" ]; then \
         apt-get install -y --no-install-recommends libze1 libze-intel-gpu1 intel-opencl-icd \
         || echo "AVISO: no se pudo instalar Level Zero; el procesador usará el CPU"; \
       fi \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --uid 1000 panal \
    && mkdir -p /datos /opt/torch \
    && chown panal:panal /datos /opt/torch

WORKDIR /app

COPY requisitos-linux.txt .
RUN pip install --no-cache-dir torch==${TORCH_VERSION} torchaudio==${TORCH_VERSION} --index-url ${TORCH_INDEX} \
    && pip install --no-cache-dir -r requisitos-linux.txt

# El modelo de Demucs (unos 80 MB) se baja al construir la imagen: así el
# servidor no necesita salir a internet cuando está funcionando.
ENV TORCH_HOME=/opt/torch
USER panal
RUN python -c "from demucs.pretrained import get_model; get_model('htdemucs_6s')"

# Misma distribución de carpetas que el repositorio del juego: servidor.py busca
# Generador_Objetos junto a Generador.
COPY --chown=panal:panal Generador ./Generador
COPY --chown=panal:panal Generador_Objetos ./Generador_Objetos

ENV PANAL_GENERADOR=objetos \
    PANAL_GPU_TIPO=${GPU_TIPO} \
    PANAL_DATOS=/datos \
    PANAL_GUARDAR_PISTAS=1 \
    PYTHONUNBUFFERED=1

VOLUME /datos
WORKDIR /app/Generador/servidor
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://localhost:8000/salud', timeout=4)"

CMD ["uvicorn", "servidor:app", "--host", "0.0.0.0", "--port", "8000"]
