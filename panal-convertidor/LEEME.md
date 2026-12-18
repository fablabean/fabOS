# panal-convertidor

Convierte modelos 3D a `.glb` para el Panal Rítmico. Es un servicio FastAPI que usa
Blender como módulo de Python (`bpy`, rama 4.5 LTS) y corre como un contenedor más de fabOS.

## Qué acepta

`.fbx`, `.obj`, `.blend`, `.stl`, `.dae`, `.ply`, `.gltf`, `.usd`, `.usda`, `.usdc`, `.usdz`
y `.zip` (un modelo con sus texturas y su `.mtl`/`.bin`). Dentro de un `.zip` se elige el
modelo de mejor formato (`.blend`, luego `.fbx`, `.gltf`…); si trae varios, avisa cuál usó.

## Qué hace con cada modelo

1. Lo importa con la ejecución automática de scripts **apagada** (un `.blend` puede traer código).
2. Quita cámaras, luces, esqueletos y animaciones: los objetos de la pista son estáticos.
3. Si pasa del máximo de triángulos (20.000 en fabOS), lo simplifica con *Decimate* hasta quedar debajo.
4. Reduce las texturas que pasan de 2048 px.
5. Exporta `.glb` sin Draco, con las texturas dentro.

Luego fabOS lo pasa por su propio `ValidadorGlb`, igual que cualquier `.glb` subido a mano.

## Lo que NO se convierte bien (se avisa en la página)

- Materiales hechos solo con nodos de Blender (sin «Principled BSDF»): quedan de un color liso.
- Texturas que no vienen en el archivo (un `.obj` suelto sin su `.mtl`/imágenes): usar un `.zip`.
- Animaciones, esqueletos y formas clave: se descartan.

## Seguridad

- Sin puertos publicados y en una red de Docker **sin salida a internet** (`panal-interna`).
- Token obligatorio (`PANAL_CONVERTIDOR_TOKEN`, o el del procesador si no se pone).
- Un modelo a la vez; Blender corre en un proceso aparte con tiempo máximo (150 s).
- El `.zip` se revisa: rutas que salen de la carpeta, enlaces, demasiados archivos o demasiado pesado.
- Límites del contenedor: 4 GB de memoria, 256 procesos, sin privilegios.

## Probarlo

```bash
./panal.sh encender
docker compose exec panal-convertidor python probar.py
```

`probar.py` genera modelos de prueba con Blender, los convierte de verdad y termina con
`TODO BIEN` si todo salió como se espera.

## Si falla la construcción

La imagen instala `bpy` desde PyPI (necesita internet **solo al construir**). Si `pip` falla
por la red, reintenta `docker compose build panal-convertidor`.
