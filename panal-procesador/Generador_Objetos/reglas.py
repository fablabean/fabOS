"""
reglas.py - Panal Rítmico (generador de objetos): reglas de comodidad para jugar con las manos en VR.

Las usan el generador, el importador de charts y la página de rutas (a través del nivel, que guarda
los valores en "reglas"). `validar(nivel)` revisa un nivel ya hecho y devuelve la lista de problemas:
si está vacía, el nivel cumple todas las reglas.

Todos los tiempos están en segundos.
"""
N_CARRILES = 3
MARGEN = 0.01        # holgura: los tiempos se guardan redondeados a 1 ms

# Los tres patrones de bomba del juego. Las bombas vuelan a la altura de la cabeza:
#   centro      -> una bomba en el carril central: se esquiva inclinándose a la izquierda O a la derecha
#   izq_centro  -> dos bombas (izquierda y centro): solo queda libre la derecha -> inclinarse a la derecha
#   der_centro  -> dos bombas (derecha y centro): solo queda libre la izquierda -> inclinarse a la izquierda
PATRONES_BOMBA = {
    "centro": dict(carriles=[1], direccion="cualquiera", simbolo="o"),
    "izq_centro": dict(carriles=[0, 1], direccion="derecha", simbolo=">"),
    "der_centro": dict(carriles=[1, 2], direccion="izquierda", simbolo="<"),
}

REGLAS = {
    # Normal ~ Medium de Guitar Hero, con menos densidad porque se juega con las manos
    "normal": dict(
        mismo=0.45,          # entre dos abejas del MISMO carril (sacar la mano y volver a bajarla)
        cualquier=0.22,      # entre dos abejas cualquiera (nunca dos acciones a la vez)
        salto=0.40,          # para pasar de un extremo al otro (izquierda <-> derecha)
        ventana=2.0, max_ventana=5,      # como máximo 5 abejas en 2 s
        nps=1.9,             # abejas por segundo en las partes fuertes (en las suaves baja sola)
        umbral_carril=2.0,   # semitonos que debe moverse la melodía para cambiar de carril (un semitono no la mueve)
        salto_melodia=None,  # Normal: siempre de a un carril (recorridos graduales)
        larga_min=0.5, larga_max=3.0, frac_largas=0.08, descanso_larga=0.30,
        seg_por_bonus=16.0,
        frac_espinas=0.05, espina_nota=0.30, espina_mismo=0.70, entre_espinas=1.5,
        seg_por_bomba=26.0, entre_bombas=12.0, bomba_antes=0.90, bomba_despues=0.60, frac_bomba_doble=0.35,
        velocidad=1.0, puntos=1.0),
    # Difícil ~ Hard: más eventos de la música y más decisiones de carril, mismas garantías de comodidad
    "dificil": dict(
        mismo=0.32, cualquier=0.15, salto=0.28,
        ventana=2.0, max_ventana=7, nps=2.8,
        umbral_carril=1.5,
        salto_melodia=8.0,   # Difícil: un salto grande de la melodía (8 semitonos o más) cruza dos carriles
        larga_min=0.5, larga_max=3.0, frac_largas=0.07, descanso_larga=0.30,
        seg_por_bonus=14.0,
        frac_espinas=0.09, espina_nota=0.24, espina_mismo=0.55, entre_espinas=1.0,
        seg_por_bomba=16.0, entre_bombas=8.0, bomba_antes=0.70, bomba_despues=0.50, frac_bomba_doble=0.60,
        velocidad=1.25, puntos=1.25),
}
CLAVES_NIVEL = ("mismo", "cualquier", "salto", "ventana", "max_ventana", "espina_nota", "espina_mismo",
                "entre_espinas", "entre_bombas", "bomba_antes", "bomba_despues")


def reglas_para_nivel(dif):
    """Lo que se guarda dentro del nivel (para que la página pueda revisar una ruta editada)."""
    return {k: REGLAS[dif][k] for k in CLAVES_NIVEL}


def zona_bomba(t, bombas, r):
    """¿El instante t cae en la zona despejada de alguna bomba? (tiempo para verla y moverse)"""
    return any(b - r["bomba_antes"] < t < b + r["bomba_despues"] for b in bombas)


class Carriles:
    """Lleva la cuenta de qué carril está libre al ir colocando abejas en orden de tiempo."""

    def __init__(self, r):
        self.r = r
        self.fin = [-1e9] * N_CARRILES      # cuándo queda libre cada carril (fin de la abeja o de la larga)
        self.ultimo_t, self.ultimo_c = -1e9, None

    def cabe(self, t, c):
        r = self.r
        if not 0 <= c < N_CARRILES or t - self.fin[c] < r["mismo"] + MARGEN:
            return False
        if self.ultimo_c is not None and abs(c - self.ultimo_c) == 2 and t - self.ultimo_t < r["salto"] + MARGEN:
            return False                    # de un extremo al otro sin tiempo: incómodo
        return True

    def colocar(self, t, deseado, hacia=0):
        """Carril para una abeja en t que quiere ir a `deseado`. Si no cabe, el vecino (primero hacia
        donde va la melodía: hacia = +1 sube, -1 baja). None si no cabe en ninguno."""
        orden = [deseado]
        lados = [deseado + 1, deseado - 1] if hacia >= 0 else [deseado - 1, deseado + 1]
        orden += lados + [deseado + 2, deseado - 2]
        for c in orden:
            if self.cabe(t, c):
                return c
        return None

    def ocupar(self, t, c, dur=0.0):
        self.fin[c] = t + max(0.0, dur)
        self.ultimo_t, self.ultimo_c = t, c


def validar(nivel, r=None):
    """Lista de problemas de comodidad/seguridad del nivel (vacía = todo bien)."""
    r = r or REGLAS[nivel.get("dificultad", "normal")]
    dur_total = nivel.get("duracion", 1e9)
    problemas = []
    notas = sorted(nivel.get("notas", []), key=lambda x: x["t"])
    abejas = [x for x in notas if x["tipo"] != "espinosa"]
    espinas = [x for x in notas if x["tipo"] == "espinosa"]
    bombas = sorted(nivel.get("esquives", []), key=lambda x: x["t"])
    tol = 0.002
    for x in notas:
        if not 0 <= x["carril"] < N_CARRILES:
            problemas.append(f"{x['t']:.3f}: carril {x['carril']} fuera de los 3 carriles")
        if not 0 <= x["t"] <= dur_total:
            problemas.append(f"{x['t']:.3f}: fuera de la canción")
        if not x.get("motivo"):
            problemas.append(f"{x['t']:.3f}: objeto sin motivo musical")
        if x["tipo"] == "larga" and x.get("dur", 0) <= 0:
            problemas.append(f"{x['t']:.3f}: abeja larga sin duración")
    # abejas: nunca dos a la vez, tiempo para repetir carril, saltos y densidad
    for a, b in zip(abejas[:-1], abejas[1:]):
        if b["t"] - a["t"] < r["cualquier"] - tol:
            problemas.append(f"{b['t']:.3f}: dos abejas a {1000 * (b['t'] - a['t']):.0f} ms (mínimo {1000 * r['cualquier']:.0f})")
        if abs(b["carril"] - a["carril"]) == 2 and b["t"] - a["t"] < r["salto"] - tol:
            problemas.append(f"{b['t']:.3f}: salto de extremo a extremo en {1000 * (b['t'] - a['t']):.0f} ms")
    fin = [-1e9] * N_CARRILES
    for x in abejas:
        c = x["carril"]
        if 0 <= c < N_CARRILES:
            if x["t"] - fin[c] < r["mismo"] - tol:
                problemas.append(f"{x['t']:.3f}: mismo carril a {1000 * (x['t'] - fin[c]):.0f} ms de la anterior (mínimo {1000 * r['mismo']:.0f})")
            fin[c] = x["t"] + (x.get("dur", 0) if x["tipo"] == "larga" else 0)
    for i, x in enumerate(abejas):
        j = i
        while j < len(abejas) and abejas[j]["t"] < x["t"] + r["ventana"]:
            j += 1
        if j - i > r["max_ventana"]:
            problemas.append(f"{x['t']:.3f}: {j - i} abejas en {r['ventana']:.0f} s (máximo {r['max_ventana']})")
    largas = [x for x in abejas if x["tipo"] == "larga"]
    for a, b in zip(largas[:-1], largas[1:]):
        if b["t"] < a["t"] + a["dur"] - tol:
            problemas.append(f"{b['t']:.3f}: dos abejas largas a la vez")
    # espinas: se ven venir y no estorban a ninguna abeja
    for e in espinas:
        for x in abejas:
            d = abs(x["t"] - e["t"])
            if d < r["espina_nota"] - tol:
                problemas.append(f"{e['t']:.3f}: espina a {1000 * d:.0f} ms de una abeja")
            if x["carril"] == e["carril"]:
                if d < r["espina_mismo"] - tol:
                    problemas.append(f"{e['t']:.3f}: espina en el mismo carril que una abeja a {1000 * d:.0f} ms")
                if x["tipo"] == "larga" and x["t"] <= e["t"] <= x["t"] + x["dur"]:
                    problemas.append(f"{e['t']:.3f}: espina sobre una abeja larga que se está sosteniendo")
    for a, b in zip(espinas[:-1], espinas[1:]):
        if b["t"] - a["t"] < r["entre_espinas"] - tol:
            problemas.append(f"{b['t']:.3f}: dos espinas muy seguidas")
    # bombas: solo los 3 patrones, con la zona despejada y separadas entre sí
    validos = {tuple(p["carriles"]): p["direccion"] for p in PATRONES_BOMBA.values()}
    for b in bombas:
        car = tuple(sorted(b.get("carriles") or [1]))
        if car not in validos:
            problemas.append(f"{b['t']:.3f}: patrón de bombas no permitido {list(car)}")
        elif b.get("direccion") != validos[car]:
            problemas.append(f"{b['t']:.3f}: la dirección de esquive no corresponde a las bombas {list(car)}")
        if len(car) >= N_CARRILES:
            problemas.append(f"{b['t']:.3f}: las bombas bloquean todos los carriles")
        if not b.get("motivo"):
            problemas.append(f"{b['t']:.3f}: bomba sin motivo musical")
        for x in notas:
            fin_x = x["t"] + (x.get("dur", 0) if x["tipo"] == "larga" else 0)
            if x["t"] < b["t"] + r["bomba_despues"] - tol and fin_x > b["t"] - r["bomba_antes"] + tol:
                problemas.append(f"{b['t']:.3f}: hay un objeto ({x['tipo']}, {x['t']:.3f}) en la zona de la bomba")
    for a, b in zip(bombas[:-1], bombas[1:]):
        if b["t"] - a["t"] < r["entre_bombas"] - tol:
            problemas.append(f"{b['t']:.3f}: dos bombas a {b['t'] - a['t']:.1f} s (mínimo {r['entre_bombas']:.0f})")
    return problemas
