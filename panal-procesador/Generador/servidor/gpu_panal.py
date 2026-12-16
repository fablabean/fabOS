"""
gpu_panal.py - elige dónde corre Demucs dentro del procesador: la tarjeta gráfica si sirve, o el CPU.

La imagen del procesador se construye con el PyTorch que corresponde a la tarjeta del equipo (lo decide
panal.sh): CUDA para NVIDIA, ROCm para AMD, XPU para Intel, o solo CPU. Aquí, al arrancar, se comprueba
de verdad que la tarjeta responde (una operación pequeña en ella): si algo falla (driver viejo, tarjeta
no soportada, el contenedor no la ve) se usa el CPU, que siempre funciona, y se dice por qué.

Variables de entorno:
    PANAL_GPU_TIPO      lo que detectó panal.sh en el equipo: nvidia | amd | intel | cpu (solo informativo)
    PANAL_DISPOSITIVO   auto (por defecto) | cuda | xpu | cpu   para forzar uno
"""
import os

_cache = None


def _probar(dispositivo):
    import torch
    x = torch.arange(256, dtype=torch.float32, device=dispositivo)
    if float((x * 2).sum().item()) != 65280.0:
        raise RuntimeError("la tarjeta respondió con un resultado incorrecto")


def detectar(forzar=False):
    """Devuelve {dispositivo, tipo, nombre, memoria_gb, torch, backend, motivo}. Se calcula una vez."""
    global _cache
    if _cache is not None and not forzar:
        return _cache
    info = {"dispositivo": "cpu", "tipo": "cpu", "nombre": "CPU", "memoria_gb": None, "torch": None,
            "backend": "cpu", "esperado": os.environ.get("PANAL_GPU_TIPO", "cpu"), "motivo": ""}
    try:
        import torch
    except ImportError:
        info["motivo"] = "PyTorch no está instalado"
        _cache = info
        return info
    info["torch"] = torch.__version__
    pedido = os.environ.get("PANAL_DISPOSITIVO", "auto").strip().lower() or "auto"
    candidatos = ["cuda", "xpu"] if pedido == "auto" else [pedido]
    motivos = []
    for d in candidatos:
        if d == "cpu":
            break
        try:
            if d == "cuda":
                if not torch.cuda.is_available():
                    motivos.append("CUDA/ROCm: el contenedor no ve ninguna tarjeta")
                    continue
                _probar("cuda")
                es_amd = bool(getattr(torch.version, "hip", None))
                props = torch.cuda.get_device_properties(0)
                info.update(dispositivo="cuda", tipo="amd" if es_amd else "nvidia", nombre=torch.cuda.get_device_name(0),
                            memoria_gb=round(props.total_memory / 2**30, 1),
                            backend=f"ROCm {torch.version.hip}" if es_amd else f"CUDA {torch.version.cuda}")
            elif d == "xpu":
                if not (hasattr(torch, "xpu") and torch.xpu.is_available()):
                    motivos.append("XPU (Intel): el contenedor no ve ninguna tarjeta")
                    continue
                _probar("xpu")
                props = torch.xpu.get_device_properties(0)
                info.update(dispositivo="xpu", tipo="intel", nombre=torch.xpu.get_device_name(0),
                            memoria_gb=round(getattr(props, "total_memory", 0) / 2**30, 1) or None, backend="XPU")
            else:
                motivos.append(f"dispositivo desconocido: {d}")
                continue
            info["motivo"] = ""
            break
        except Exception as e:      # noqa: BLE001 - cualquier fallo de la tarjeta => CPU
            motivos.append(f"{d}: {e}".splitlines()[0][:300])
    if info["dispositivo"] == "cpu":
        if pedido == "cpu":
            info["motivo"] = "forzado con PANAL_DISPOSITIVO=cpu"
        elif info["esperado"] != "cpu":
            info["motivo"] = "; ".join(motivos) or "la tarjeta no respondió"
        else:
            info["motivo"] = "el equipo no tiene una tarjeta gráfica compatible (se usa el CPU)"
    os.environ["PANAL_DISPOSITIVO_EN_USO"] = info["dispositivo"]
    _cache = info
    return info


if __name__ == "__main__":
    import json
    print(json.dumps(detectar(), ensure_ascii=False))
