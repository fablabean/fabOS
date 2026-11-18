"""
arboles.py - guarda y evalúa los modelos de "qué casilla elegiría un charter" sin depender de
scikit-learn al generar: los árboles se guardan como arreglos numpy (.npz) y se evalúan aquí.
"""
import numpy as np


def exportar(modelo, ruta, nombres):
    """Guarda un HistGradientBoostingClassifier binario como .npz."""
    nodos = []
    raices = []
    for (pred,) in modelo._predictors:
        nd = pred.nodes
        nodos.append(np.stack([nd["value"], nd["feature_idx"].astype(float), nd["num_threshold"],
                               nd["left"].astype(float), nd["right"].astype(float), nd["is_leaf"].astype(float),
                               nd["missing_go_to_left"].astype(float)], 1))
    # índices locales -> globales
    off, glob = 0, []
    for a in nodos:
        b = a.copy()
        hoja = b[:, 5] == 1
        b[~hoja, 3] += off
        b[~hoja, 4] += off
        glob.append(b)
        raices.append(off)
        off += len(a)
    np.savez_compressed(ruta, nodos=np.concatenate(glob), raices=np.array(raices),
                        base=np.array(float(np.ravel(modelo._baseline_prediction)[0])),
                        nombres=np.array(nombres))


class Modelo:
    def __init__(self, ruta):
        z = np.load(ruta, allow_pickle=False)
        self.n, self.raices, self.base = z["nodos"], z["raices"], float(z["base"])
        self.nombres = list(z["nombres"])

    def probabilidad(self, X):
        X = np.asarray(X, float)
        total = np.full(len(X), self.base)
        val, fi, th = self.n[:, 0], self.n[:, 1].astype(int), self.n[:, 2]
        izq, der, hoja, mis = self.n[:, 3].astype(int), self.n[:, 4].astype(int), self.n[:, 5] == 1, self.n[:, 6] == 1
        filas = np.arange(len(X))
        for r in self.raices:
            nodo = np.full(len(X), r)
            for _ in range(64):
                activo = ~hoja[nodo]
                if not activo.any():
                    break
                nd = nodo[activo]
                x = X[filas[activo], fi[nd]]
                ir_izq = np.where(np.isnan(x), mis[nd], x <= th[nd])
                nodo[activo] = np.where(ir_izq, izq[nd], der[nd])
            total += val[nodo]
        return 1 / (1 + np.exp(-total))
