# Panel de LEDs

El panel de LEDs del laboratorio (cuatro paneles de 64×64, con su propio servidor web) vive en la
red local, y fabOS está en internet: no pueden hablarse de frente. Un programa pequeño en la
Raspberry del panel, el **puente**, pregunta a fabOS qué debe mostrarse y lo aplica. Solo salen
conexiones desde la Raspberry; no se abre nada.

```
fabOS (internet)  ←── el puente pregunta cada 30 s ──  Raspberry  ──►  panel (http://127.0.0.1)
```

## En fabOS

*Dispositivos IoT → Paneles de LEDs*: crear el panel, **Generar la clave** (se ve una sola vez) y
agregar elementos: textos (con color y fondo) o imágenes (PNG, JPG o GIF), cada uno con segundos en
pantalla, orden y, si se quiere, «Desde» y «Hasta» en la hora del laboratorio.

Al editar el panel también se ve y se controla lo que tiene el panel nativo (el de su IP):

- **Vista en vivo**: una foto del panel que se renueva sola, qué se muestra ahora, la lista completa
  (la de fabOS y la que ya tenía) y su biblioteca de imágenes.
- **Pantalla**: brillo general, brillo de cada uno de los 4 paneles y «solo el panel N / los 4».
  Vacío = no tocar. Se aplican una vez al guardar; si luego alguien los cambia a mano en el panel,
  fabOS no los pisa hasta que él cambie algo.
- **Reproducir ahora** (botón del panel y de cada elemento): muestra ese elemento ya.
- Elementos de tipo **Reloj y fecha**, imágenes **GIF/WEBP/BMP**, y la opción de **usar una imagen que
  ya está en la biblioteca del panel** (sin subirla otra vez).

- **Orden de la lista**: arrastrar para ordenar todo lo del panel, también lo que ya tenía, y la papelera
  para quitar algo de la lista (lo de fabOS se borra; lo que el panel ya tenía se le pide quitar al
  puente; el archivo de la biblioteca no se borra).
- **Biblioteca del panel**: miniaturas de sus archivos (las manda el puente; con Pillow en la
  Raspberry salen reducidas, sin él solo las de menos de 1 MB), «+ A la lista» y **Borrar** (no
  borra lo que la lista usa).
- **Subir imágenes o GIFs** (botón del panel): van a la biblioteca del panel y, si se quiere, a la lista.

Todo llega con el ritmo del puente (cada 30 s): lo que se pide aquí tarda hasta ese tiempo en verse.
Apagar elementos que el panel ya tenía, y los ajustes de calidad, se siguen haciendo en su IP.

La lista del panel muestra si está **Al día**, **Actualizándose**, **Sin señal** (5 minutos sin
noticias del puente) o **Con error** (con el motivo).

## Instalar el puente (en la Raspberry del panel)

Solo Python 3; no hay nada que instalar con pip.

```bash
sudo mkdir -p /opt/fabos-led && sudo cp agente.py /opt/fabos-led/
sudo cp fabos-led.ejemplo.json /etc/fabos-led.json   # y poner la clave
sudo chmod 600 /etc/fabos-led.json
sudo cp fabos-led.service /etc/systemd/system/
sudo systemctl enable --now fabos-led
journalctl -u fabos-led -f                            # ver qué hace
```

`panel_url` es la dirección del panel *desde la Raspberry*: `http://127.0.0.1` si el servidor del
panel corre en ella misma.

## Qué toca y qué no

- **Solo lo de fabOS.** Sus elementos de la lista tienen un id que empieza por `fabos-` y sus
  imágenes se llaman `fabos-<n>.<ext>`. Todo lo demás (el logo, un texto puesto a mano) se deja
  como está y en su sitio; lo de fabOS va al final de la lista.
- **Si fabOS no responde, el panel se queda como está.**
- **Solo se escribe en el panel cuando algo cambió.**
- Las imágenes se bajan solo si cambió su `md5`. Una imagen incompleta no entra.

## API (para el puente)

Con `Authorization: Bearer <clave>`.

- `GET /api/iot/led/estado[?huella=…&error=…]`: lo que debe mostrarse ahora, ya decidido
  (`elementos`, cada uno con `id`, `tipo`, `duracion` y `texto/color/fondo` o `archivo/md5/bytes`) y
  la `huella` de la lista. Cada pregunta es la señal de vida; con `huella` el puente cuenta lo que
  dejó puesto, y con `error`, por qué no pudo.
  Trae además `ajustes` (brillo, brillos, solo_panel y su `huella`; null si fabOS no maneja ninguno) y
  `reproducir` (`id` y `n`, un número que sube con cada orden).
- `POST /api/iot/led/reporte`: el puente cuenta qué se ve (`ahora`, `actual`, `lista`, `medios`,
  `brillo`, `brillos`, `solo_panel`) y una foto PNG en base64 (`vista`).
  También `orden` (`ids`, `huella`), `quitar` (ids a quitar de la lista), `borrar` (nombres) y `subir` (`nombre`, `md5`).
- `GET /api/iot/led/subida?nombre=…`: el archivo que fabOS quiere pasar a la biblioteca.
- `POST /api/iot/led/medio?nombre=…&mtime=…`: la miniatura de un archivo de la biblioteca (cuerpo: la imagen).
- `GET /api/iot/led/imagen/{n}`: los bytes de la imagen del elemento `n`.

## Probar el puente sin el panel

```bash
cd herramientas/panel-led && python prueba_agente.py
```

Usa un panel y un fabOS de mentira.
