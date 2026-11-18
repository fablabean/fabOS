# panal-procesador

El procesador de canciones del Panal Rítmico: recibe una canción, separa sus
pistas con Demucs y genera los niveles Normal y Difícil con el generador de
objetos (v9). Es un servicio FastAPI que corre como un contenedor más de fabOS.

- Se levanta con `compose.panal.yaml` (ver ese archivo). Necesita
  `PANAL_PROCESADOR_TOKEN` en el `.env`.
- No publica puertos: fabOS le habla en `http://panal-procesador:8000`.
- Sin GPU funciona, más lento. Con GPU NVIDIA: `compose.panal-gpu.yaml`.
- Las canciones y los niveles se guardan en el volumen `panal-datos`; fabOS se
  lleva el resultado y pide borrar la copia.

## De dónde salen estos archivos

Son una copia de `Generador/servidor/servidor.py` y de `Generador_Objetos/` del
repositorio del juego (`Proyecto_PanalRitmico`), con la misma distribución de
carpetas para que sea fácil actualizarlos. Cuando el generador cambie en el
juego, se copian aquí de nuevo y se vuelve a construir la imagen
(`docker compose ... up -d --build panal-procesador`).
