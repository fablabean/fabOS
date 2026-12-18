"""Reconstruye en líneas el render isométrico de un piso.

    python3 lineas.py entrada.png salida.png

El render tiene sombras y texturas (ladrillo, alfombra); un filtro de lápiz las
conserva. Aquí se busca lo contrario, el dibujo del modelo: primero se aplanan
las superficies (mean shift, que respeta los bordes), después se buscan los
cambios de superficie con Canny en cada canal Lab, se descartan los trazos
sueltos que deja la textura y se dibujan en tinta, a doble resolución para que
salgan suaves. El edificio queda en blanco y el fondo transparente.

Lo usa App\\Services\\Planos\\ProcesadorDePlano; si falta OpenCV, se queda con
el boceto a lápiz de Imagick.
"""
import sys

import cv2
import numpy as np

ANCHO = 1920
CANNY = (40, 100)        # umbrales bajo y alto
TRAZO_MINIMO = 70        # pixeles: menos que esto es textura
MEAN_SHIFT = (14, 40)    # radio espacial y de color
TINTA = (40, 42, 43)     # BGR


def lineas(entrada: str, salida: str) -> None:
    im = cv2.imread(entrada, cv2.IMREAD_UNCHANGED)
    if im is None:
        raise SystemExit('No se pudo leer la imagen')
    if im.ndim == 2:
        im = cv2.cvtColor(im, cv2.COLOR_GRAY2BGRA)
    elif im.shape[2] == 3:
        im = cv2.cvtColor(im, cv2.COLOR_BGR2BGRA)

    h, w = im.shape[:2]
    alfa = im[:, :, 3]
    a = alfa[:, :, None].astype(np.float32) / 255
    color = (im[:, :, :3].astype(np.float32) * a + 255 * (1 - a)).astype(np.uint8)

    W = min(ANCHO, w)
    H = round(h * W / w)
    color = cv2.resize(color, (W, H), interpolation=cv2.INTER_AREA)
    alfa = cv2.resize(alfa, (W, H), interpolation=cv2.INTER_AREA)

    plano = cv2.pyrMeanShiftFiltering(color, *MEAN_SHIFT)
    lab = cv2.cvtColor(plano, cv2.COLOR_BGR2LAB)
    bordes = np.zeros((H, W), np.uint8)
    for c in range(3):
        bordes |= cv2.Canny(cv2.GaussianBlur(lab[:, :, c], (3, 3), 0), *CANNY, L2gradient=True)
    bordes |= cv2.Canny((alfa > 127).astype(np.uint8) * 255, 50, 150)

    n, etiquetas, datos, _ = cv2.connectedComponentsWithStats(bordes, connectivity=8)
    vale = np.zeros(n, bool)
    vale[1:] = datos[1:, cv2.CC_STAT_AREA] >= TRAZO_MINIMO
    bordes = (vale[etiquetas] * 255).astype(np.uint8)

    doble = cv2.resize(bordes, (W * 2, H * 2), interpolation=cv2.INTER_NEAREST)
    doble = cv2.dilate(doble, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (3, 3)))
    doble = cv2.GaussianBlur(doble, (3, 3), 0)
    tinta = cv2.resize(doble, (W, H), interpolation=cv2.INTER_AREA)

    k = tinta[:, :, None].astype(np.float32) / 255
    out = np.empty((H, W, 4), np.uint8)
    out[:, :, :3] = (255 * (1 - k) + np.array(TINTA, np.float32) * k).astype(np.uint8)
    out[:, :, 3] = np.maximum(alfa, tinta)
    if not cv2.imwrite(salida, out):
        raise SystemExit('No se pudo escribir la salida')


if __name__ == '__main__':
    if len(sys.argv) != 3:
        raise SystemExit(__doc__)
    lineas(sys.argv[1], sys.argv[2])
