#!/usr/bin/env bash
# panal.sh - enciende fabOS con el Panal Rítmico y configura sola la tarjeta gráfica del equipo.
#
#   ./panal.sh encender      detecta la tarjeta, ajusta el .env, construye el procesador si hace falta
#                            y levanta todo (docker compose up -d). Úsalo siempre en vez de `up -d`:
#                            así, al cambiar de equipo, todo se reconfigura solo.
#   ./panal.sh encender --reconstruir   igual, pero vuelve a construir el procesador sí o sí
#   ./panal.sh apagar        docker compose stop (no borra nada)
#   ./panal.sh estado        qué tarjeta hay en el equipo y cuál está usando el procesador
#   ./panal.sh gpu           solo detecta la tarjeta y muestra la configuración que le corresponde
#
# Tarjetas:
#   NVIDIA  CUDA 12.8 (driver 570 o más nuevo; incluye las RTX 50) o CUDA 12.6 (drivers 525-569).
#   AMD     ROCm. En Linux nativo, directo; en Windows (WSL2), experimental: requiere ROCm para WSL.
#   Intel   Arc / Core Ultra (XPU). En Linux nativo, directo; en Windows (WSL2), experimental.
#   Ninguna o no compatible: CPU (funciona igual, más lento).
# El procesador comprueba la tarjeta al arrancar; si no responde, usa el CPU solo y lo dice.
#
# Para forzar algo, en el .env:  PANAL_GPU=auto|nvidia|amd|intel|cpu   (por defecto auto)
set -uo pipefail

cd "$(dirname "$(readlink -f "$0")")" || exit 1
ENV=.env
TORCH_VERSION=2.7.1
BASE_INDICE=https://download.pytorch.org/whl

azul()  { printf '\033[1;34m%s\033[0m\n' "$*"; }
verde() { printf '\033[1;32m%s\033[0m\n' "$*"; }
aviso() { printf '\033[1;33m%s\033[0m\n' "$*"; }
error() { printf '\033[1;31m%s\033[0m\n' "$*" >&2; }

leer_env() { [ -f "$ENV" ] && grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
poner_env() {   # poner_env CLAVE VALOR  (reemplaza la línea o la agrega al final, sin tocar lo demás)
    local clave=$1 valor=$2
    if grep -qE "^$clave=" "$ENV"; then
        local tmp; tmp=$(mktemp)
        awk -v c="$clave" -v v="$valor" 'BEGIN{FS=OFS="="} $1==c{print c"="v; next} {print}' "$ENV" > "$tmp" && cat "$tmp" > "$ENV" && rm -f "$tmp"
    else
        if ! grep -q "^# Panal Rítmico: tarjeta gráfica" "$ENV"; then
            printf '\n# Panal Rítmico: tarjeta gráfica (lo escribe ./panal.sh encender; no editar a mano)\n' >> "$ENV"
        fi
        printf '%s=%s\n' "$clave" "$valor" >> "$ENV"
    fi
}

es_wsl() { grep -qi microsoft /proc/version 2>/dev/null; }

# nombres de las tarjetas que ve Windows (desde WSL)
tarjetas_windows() {
    local ps
    ps=$(command -v powershell.exe || echo /mnt/c/Windows/System32/WindowsPowerShell/v1.0/powershell.exe)
    [ -x "$ps" ] || return 0
    "$ps" -NoProfile -NonInteractive -Command "Get-CimInstance Win32_VideoController | ForEach-Object { \$_.Name }" 2>/dev/null | tr -d '\r' | sed '/^$/d'
}

# nombres de las tarjetas en Linux nativo
tarjetas_linux() {
    if command -v lspci >/dev/null 2>&1; then
        lspci 2>/dev/null | grep -Ei 'vga|3d controller|display' | sed 's/^[^:]*: //'
    else
        for d in /sys/class/drm/card*/device; do
            [ -r "$d/vendor" ] || continue
            case "$(cat "$d/vendor")" in
                0x10de) echo "NVIDIA (sin nombre)";;
                0x1002) echo "AMD Radeon (sin nombre)";;
                0x8086) echo "Intel (sin nombre)";;
            esac
        done
    fi
}

# ------------------------------------------------------------------ detección
# Deja en variables: TIPO (nvidia|amd|intel|cpu), NOMBRE, DETALLE, INDICE, COMPOSE_GPU, AVISO_GPU
detectar() {
    TIPO=cpu; NOMBRE="CPU"; DETALLE=""; INDICE="$BASE_INDICE/cpu"; COMPOSE_GPU=""; AVISO_GPU=""
    RENDER_GID=""; ROCDXG=""
    local forzado; forzado=$(leer_env PANAL_GPU); forzado=${forzado:-auto}
    local sistema; sistema=$(uname -s)
    if [ "$sistema" = "Darwin" ]; then
        AVISO_GPU="En Mac, Docker no le pasa la tarjeta a los contenedores: se usa el CPU."
        return
    fi
    [ "$forzado" = "cpu" ] && { DETALLE="forzado con PANAL_GPU=cpu"; return; }

    local nombres
    if es_wsl; then nombres=$(tarjetas_windows); else nombres=$(tarjetas_linux); fi

    # --- NVIDIA (primero: es la que mejor funciona con Demucs)
    local smi; smi=$(command -v nvidia-smi || { [ -x /usr/lib/wsl/lib/nvidia-smi ] && echo /usr/lib/wsl/lib/nvidia-smi; })
    if { [ "$forzado" = "auto" ] || [ "$forzado" = "nvidia" ]; } && [ -n "$smi" ]; then
        local fila; fila=$("$smi" --query-gpu=name,compute_cap,driver_version,memory.total --format=csv,noheader 2>/dev/null | head -1)
        if [ -n "$fila" ]; then
            local nom cc drv mem; IFS=',' read -r nom cc drv mem <<< "$fila"
            nom=$(echo "$nom" | xargs); cc=$(echo "$cc" | xargs); drv=$(echo "$drv" | xargs); mem=$(echo "$mem" | xargs)
            local drv_mayor=${drv%%.*} cc_mayor=${cc%%.*}
            if [ "${cc_mayor:-0}" -lt 5 ]; then
                AVISO_GPU="$nom es demasiado antigua para PyTorch (capacidad $cc): se usa el CPU."
            elif [ "${drv_mayor:-0}" -ge 570 ]; then
                TIPO=nvidia; NOMBRE=$nom; INDICE="$BASE_INDICE/cu128"; COMPOSE_GPU=compose.panal-gpu.yaml
                DETALLE="driver $drv, capacidad $cc, $mem -> CUDA 12.8"
            elif [ "${drv_mayor:-0}" -ge 525 ]; then
                TIPO=nvidia; NOMBRE=$nom; INDICE="$BASE_INDICE/cu126"; COMPOSE_GPU=compose.panal-gpu.yaml
                DETALLE="driver $drv, capacidad $cc, $mem -> CUDA 12.6"
                [ "${cc_mayor:-0}" -ge 10 ] && AVISO_GPU="$nom necesita el driver 570 o más nuevo; actualízalo (ahora: $drv)."
            else
                AVISO_GPU="El driver NVIDIA $drv es muy viejo (hace falta 525 o más nuevo): se usa el CPU. Actualiza el driver."
            fi
            if [ "$TIPO" = nvidia ] && ! es_wsl && ! grep -qiE 'nvidia|cdi' <<< "$(docker info 2>/dev/null)"; then
                AVISO_GPU="Hay tarjeta NVIDIA pero Docker no la puede usar: instala el NVIDIA Container Toolkit (nvidia-ctk). Mientras tanto, CPU."
                TIPO=cpu; NOMBRE="CPU"; INDICE="$BASE_INDICE/cpu"; COMPOSE_GPU=""
            fi
            [ "$TIPO" = nvidia ] && return
        fi
    elif grep -qi nvidia <<< "$nombres" && [ "$forzado" = "auto" ]; then
        AVISO_GPU="Hay una tarjeta NVIDIA pero no encuentro nvidia-smi: instala o actualiza el driver NVIDIA."
    fi

    # --- AMD (Radeon)
    if { [ "$forzado" = "auto" ] || [ "$forzado" = "amd" ]; } && grep -qiE 'amd|radeon|ati ' <<< "$nombres"; then
        local nom; nom=$(echo "$nombres" | grep -iE 'amd|radeon|ati ' | head -1)
        if ! es_wsl && [ -e /dev/kfd ]; then
            TIPO=amd; NOMBRE=$nom; INDICE="$BASE_INDICE/rocm6.3"; COMPOSE_GPU=compose.panal-amd.yaml
            RENDER_GID=$(getent group render | cut -d: -f3); DETALLE="ROCm 6.3"
            return
        elif es_wsl; then
            ROCDXG=$(ls /opt/rocm*/lib/librocdxg.so 2>/dev/null | head -1)
            if [ -n "$ROCDXG" ] && [ -e /dev/dxg ]; then
                TIPO=amd; NOMBRE=$nom; INDICE="$BASE_INDICE/rocm6.3"; COMPOSE_GPU=compose.panal-amd-wsl.yaml
                DETALLE="ROCm 6.3 por WSL (experimental)"
                return
            fi
            AVISO_GPU="$nom: para usarla desde WSL hay que instalar ROCm para WSL (librocdxg) en Ubuntu. Mientras tanto, CPU."
        else
            AVISO_GPU="$nom: falta el controlador ROCm (/dev/kfd no existe). Mientras tanto, CPU."
        fi
    fi

    # --- Intel (Arc / Core Ultra; las gráficas integradas viejas no sirven para PyTorch)
    if { [ "$forzado" = "auto" ] || [ "$forzado" = "intel" ]; } && grep -qiE 'intel.*(arc|core ultra)|arc\(tm\)|arc ' <<< "$nombres"; then
        local nom; nom=$(echo "$nombres" | grep -iE 'arc|core ultra' | head -1)
        if ! es_wsl && ls /dev/dri/renderD* >/dev/null 2>&1; then
            TIPO=intel; NOMBRE=$nom; INDICE="$BASE_INDICE/xpu"; COMPOSE_GPU=compose.panal-intel.yaml
            RENDER_GID=$(getent group render | cut -d: -f3); DETALLE="XPU"
            return
        elif es_wsl && [ -e /dev/dxg ]; then
            TIPO=intel; NOMBRE=$nom; INDICE="$BASE_INDICE/xpu"; COMPOSE_GPU=compose.panal-intel-wsl.yaml
            DETALLE="XPU por WSL (experimental)"
            return
        fi
        AVISO_GPU="$nom: el contenedor no puede verla (falta /dev/dri o /dev/dxg). Mientras tanto, CPU."
    fi

    [ -z "$AVISO_GPU" ] && [ "$forzado" != "auto" ] && AVISO_GPU="PANAL_GPU=$forzado, pero no encontré esa tarjeta: se usa el CPU."
    [ -z "$DETALLE" ] && DETALLE=$( [ -n "$nombres" ] && echo "tarjetas: $(echo "$nombres" | paste -sd ',' -)" || echo "sin tarjeta gráfica compatible")
}

mostrar_deteccion() {
    azul "Tarjeta gráfica del equipo"
    echo "  Tipo:    $TIPO"
    echo "  Nombre:  $NOMBRE"
    [ -n "$DETALLE" ] && echo "  Detalle: $DETALLE"
    echo "  PyTorch: $TORCH_VERSION ($INDICE)"
    [ -n "$COMPOSE_GPU" ] && echo "  Compose: $COMPOSE_GPU"
    [ -n "$AVISO_GPU" ] && aviso "  Aviso:   $AVISO_GPU"
    return 0
}

# huella de los archivos del procesador: si cambian (generador nuevo, Dockerfile), se reconstruye
huella_fuente() {
    find panal-procesador -type f ! -path '*/__pycache__/*' ! -name '*.pyc' -print0 2>/dev/null \
        | sort -z | xargs -0 sha1sum 2>/dev/null | sha1sum | cut -c1-12
}

# arma COMPOSE_FILE: conserva lo que ya había (p. ej. compose.produccion.yaml) y cambia solo el de la tarjeta
armar_compose_file() {
    local actual; actual=$(leer_env COMPOSE_FILE)
    [ -z "$actual" ] && actual="compose.yaml:compose.panal.yaml"
    local partes=() p
    IFS=':' read -ra lista <<< "$actual"
    for p in "${lista[@]}"; do
        case "$p" in compose.panal-gpu.yaml|compose.panal-amd*.yaml|compose.panal-intel*.yaml|"") ;; *) partes+=("$p");; esac
    done
    grep -qx compose.panal.yaml <<< "$(printf '%s\n' "${partes[@]}")" || partes+=(compose.panal.yaml)
    [ -n "$COMPOSE_GPU" ] && partes+=("$COMPOSE_GPU")
    (IFS=:; echo "${partes[*]}")
}

configurar() {
    [ -f "$ENV" ] || { error "No hay .env en $(pwd). Copia .env.example a .env y configúralo primero."; exit 1; }
    detectar
    mostrar_deteccion
    local etiqueta; etiqueta="${TIPO}-$(basename "$INDICE")-torch${TORCH_VERSION}"
    poner_env PANAL_GPU_TIPO "$TIPO"
    poner_env PANAL_GPU_NOMBRE "\"$NOMBRE\""
    poner_env PANAL_TORCH_INDEX "$INDICE"
    poner_env PANAL_TORCH_VERSION "$TORCH_VERSION"
    poner_env PANAL_PROCESADOR_IMAGEN "fabos-panal-procesador:$etiqueta"
    poner_env PANAL_PROCESADOR_FUENTE "$(huella_fuente)"
    poner_env COMPOSE_FILE "$(armar_compose_file)"
    [ -n "$RENDER_GID" ] && poner_env PANAL_RENDER_GID "$RENDER_GID"
    [ -n "$ROCDXG" ] && poner_env PANAL_ROCDXG "$ROCDXG"
    IMAGEN="fabos-panal-procesador:$etiqueta"
}

hay_que_construir() {
    [ "${RECONSTRUIR:-0}" = 1 ] && return 0
    docker image inspect "$IMAGEN" >/dev/null 2>&1 || return 0
    local hecha; hecha=$(docker image inspect -f '{{ index .Config.Labels "panal.fuente" }}' "$IMAGEN" 2>/dev/null)
    [ "$hecha" != "$(leer_env PANAL_PROCESADOR_FUENTE)" ]
}

estado_procesador() {
    local salida
    salida=$(docker compose exec -T panal-procesador python gpu_panal.py 2>/dev/null | tail -1)
    if [ -z "$salida" ]; then aviso "  El procesador no responde todavía (docker compose logs panal-procesador)."; return 1; fi
    python3 - "$salida" <<'PY' 2>/dev/null || echo "  $salida"
import json, sys
g = json.loads(sys.argv[1])
print(f"  Usando:  {g.get('nombre')} ({g.get('dispositivo')}, {g.get('backend')}, PyTorch {g.get('torch')})")
if g.get("memoria_gb"): print(f"  Memoria: {g['memoria_gb']} GB")
if g.get("motivo"): print(f"\033[1;33m  Nota:    {g['motivo']}\033[0m")
PY
}

encender() {
    configurar
    echo
    if hay_que_construir; then
        azul "Construyendo el procesador para esta tarjeta (la primera vez tarda unos minutos)..."
        docker compose build panal-procesador || { error "Falló la construcción del procesador."; exit 1; }
    else
        verde "El procesador para esta tarjeta ya está construido ($IMAGEN)."
    fi
    # El convertidor de modelos 3D no depende de la tarjeta: Docker lo reconstruye solo si cambió.
    azul "Preparando el convertidor de modelos 3D (la primera vez tarda unos minutos)..."
    docker compose build panal-convertidor || { error "Falló la construcción del convertidor de modelos."; exit 1; }
    azul "Encendiendo fabOS y el Panal Rítmico..."
    docker compose up -d || { error "docker compose up falló."; exit 1; }
    echo
    azul "Comprobando la tarjeta dentro del procesador..."
    local _
    for _ in $(seq 1 30); do
        if estado_procesador 2>/dev/null; then break; fi
        sleep 4
    done
    echo
    local url; url=$(leer_env APP_URL); url=${url:-http://localhost}
    verde "Listo. fabOS: $url  ·  Panal Rítmico: $url/panal-ritmico"
}

# En WSL, si Docker Desktop no tiene activada la integración con esta distribución, «docker» es el
# docker.exe de Windows: no entiende las rutas de Linux ni el «:» de COMPOSE_FILE y falla con
# «GetFileAttributesEx ... cannot find the file specified». Mejor avisarlo claro antes de empezar.
revisar_docker() {
    local ruta; ruta=$(command -v docker 2>/dev/null || true)
    if [ -z "$ruta" ]; then
        error "No encuentro el comando docker. Abre Docker Desktop y vuelve a intentarlo."; exit 1
    fi
    if es_wsl && { [[ "$ruta" == /mnt/* ]] || [[ "$ruta" == *.exe ]]; }; then
        error "Se está usando el Docker de Windows ($ruta) en vez del de Ubuntu."
        echo "Arreglo: abre Docker Desktop → Settings → Resources → WSL integration,"
        echo "activa la distribución «${WSL_DISTRO_NAME:-Ubuntu}», pulsa «Apply & restart»,"
        echo "cierra y vuelve a abrir esta terminal, y repite ./panal.sh encender"
        exit 1
    fi
    if ! docker info >/dev/null 2>&1; then
        error "Docker no responde. Abre Docker Desktop, espera a que diga «Engine running» y repite."; exit 1
    fi
}

case "${1:-}" in
    encender|up|iniciar)
        revisar_docker
        [ "${2:-}" = "--reconstruir" ] && RECONSTRUIR=1
        encender;;
    apagar|stop|detener)
        docker compose stop;;
    estado|status)
        detectar; mostrar_deteccion; echo; azul "Procesador"; estado_procesador;;
    gpu|detectar)
        detectar; mostrar_deteccion;;
    *)
        sed -n '2,20p' "$0" | sed 's/^# \{0,1\}//'; exit 1;;
esac
