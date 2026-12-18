# panal-procesador

El procesador de canciones del Panal Rítmico: recibe una canción, separa sus
pistas con Demucs y genera los niveles Normal y Difícil con el generador de
objetos (v9). Es un servicio FastAPI que corre como un contenedor más de fabOS.

- Se levanta con `compose.panal.yaml` (ver ese archivo). Necesita
  `PANAL_PROCESADOR_TOKEN` en el `.env`.
- No publica puertos: fabOS le habla en `http://panal-procesador:8000`.
- La tarjeta gráfica se configura sola con `./panal.sh encender` (en la raíz del repositorio),
  ver abajo. Sin tarjeta compatible funciona con el CPU, más lento.
- Las canciones y los niveles se guardan en el volumen `panal-datos`; fabOS se
  lleva el resultado y pide borrar la copia.

## De dónde salen estos archivos

Son una copia de `Generador/servidor/servidor.py` y de `Generador_Objetos/` del
repositorio del juego (`Proyecto_PanalRitmico`), con la misma distribución de
carpetas para que sea fácil actualizarlos. Cuando el generador cambie en el
juego, se copian aquí de nuevo y se vuelve a construir la imagen
(`docker compose ... up -d --build panal-procesador`).

## Tarjeta gráfica (automático)

Encender siempre con `./panal.sh encender` desde la raíz del repositorio (en lugar de
`docker compose up -d`). En cada encendido:

1. Detecta la tarjeta del equipo: NVIDIA (con `nvidia-smi`), AMD (Radeon), Intel (Arc / Core Ultra)
   o ninguna. En Windows (WSL2) pregunta a Windows qué tarjetas hay.
2. Elige el PyTorch que le sirve y lo deja en el `.env` (sección «tarjeta gráfica», no editar a mano):

   | Tarjeta | PyTorch 2.7.1 | Compose que suma |
   |---|---|---|
   | NVIDIA, driver 570 o más nuevo (incluye RTX 50) | CUDA 12.8 | `compose.panal-gpu.yaml` |
   | NVIDIA, driver 525 a 569 | CUDA 12.6 | `compose.panal-gpu.yaml` |
   | AMD en Linux nativo | ROCm 6.3 | `compose.panal-amd.yaml` |
   | AMD en Windows/WSL2 (experimental, requiere ROCm para WSL) | ROCm 6.3 | `compose.panal-amd-wsl.yaml` |
   | Intel en Linux nativo | XPU | `compose.panal-intel.yaml` |
   | Intel en Windows/WSL2 (experimental) | XPU | `compose.panal-intel-wsl.yaml` |
   | Ninguna, Mac o no compatible | CPU | — |

3. Construye la imagen del procesador solo si no existe para esa tarjeta o si cambiaron sus
   archivos. Hay una imagen por tipo (`fabos-panal-procesador:<tipo>-<índice>-torch<versión>`), así
   que al volver a un equipo ya usado no se reconstruye.
4. Levanta todo y comprueba la tarjeta dentro del procesador.

Dentro del contenedor, `gpu_panal.py` prueba la tarjeta al arrancar (una operación pequeña). Si no
responde, Demucs usa el CPU y el motivo queda en `GET /salud` (campo `gpu`) y en
`./panal.sh estado`. Si la tarjeta falla en medio de una canción (por ejemplo, sin memoria), esa
canción se repite con el CPU.

Para forzar algo, en el `.env`: `PANAL_GPU=auto|nvidia|amd|intel|cpu` (lo que se detecta) y
`PANAL_DISPOSITIVO=auto|cuda|xpu|cpu` (lo que usa el procesador por dentro).

Otros comandos: `./panal.sh apagar`, `./panal.sh estado`, `./panal.sh gpu` (solo detectar) y
`./panal.sh encender --reconstruir`.

`gpu_panal.py` y los cambios de `separar_pistas.py` (elegir el dispositivo y repetir con el CPU si
la tarjeta falla) son propios de este repositorio: al copiar de nuevo el generador desde el juego,
hay que conservarlos.
