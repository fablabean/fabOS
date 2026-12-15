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
- `GET /api/iot/led/imagen/{n}`: los bytes de la imagen del elemento `n`.

## Probar el puente sin el panel

```bash
cd herramientas/panel-led && python prueba_agente.py
```

Usa un panel y un fabOS de mentira.
