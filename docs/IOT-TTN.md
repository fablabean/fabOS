# Sensores LoRaWAN por The Things Network (TTN)

fabOS recibe los datos de los nodos LoRaWAN de una aplicación de TTN por un **webhook**, y los muestra en vivo en el panel: **Dispositivos IoT → Sensores LoRaWAN**. El primero es un **Milesight AM107** (temperatura, humedad, CO₂, TVOC, presión, luz, movimiento y batería).

## El webhook

En la consola de TTN: la aplicación → **Integrations → Webhooks → Add webhook → Custom webhook**.

| Campo | Valor |
|---|---|
| Webhook ID | `fabos` (cualquiera) |
| Webhook format | `JSON` |
| Base URL | `https://fablabean.com/api/iot/ttn/uplink` |
| Additional headers | `Authorization` = `Bearer <TTN_WEBHOOK_CLAVE>` |
| Enabled event types | Solo **Uplink message**, con la ruta vacía |

La clave vive en el `.env` del servidor (`TTN_WEBHOOK_CLAVE`); el superadmin la ve en el panel con **Conectar con TTN**. Sin ella el webhook responde `503`; con una clave mala, `401`.

## Qué hace fabOS con cada dato

- **Un nodo nuevo aparece solo** con su primer dato, reconocido por su **DevEUI**. Se le pone nombre y lugar en el panel; renombrarlo en TTN no lo duplica.
- **Decodificación:** si la aplicación de TTN ya decodifica (`decoded_payload`; el AM107 trae su formateador desde el repositorio de dispositivos de LoRaWAN), se usa eso, así que sirve para cualquier sensor con formateador. Si no, fabOS entiende el formato de Milesight por sí mismo. Si no reconoce los bytes, guarda la lectura sin medidas (con los bytes en `crudo`) y no inventa nada.
- **Reintentos:** si TTN manda dos veces el mismo dato (mismo `f_cnt` y hora), se guarda una vez.
- **Datos atrasados** se guardan en el historial, pero no pisan el último valor.
- Un sensor **apagado** en el panel se ignora: TTN recibe `202`.
- Del radio se guarda el gateway que mejor lo oyó (RSSI y SNR).

Respuestas: `200 {"estado":"guardada"|"repetida"}`, `202 {"estado":"ignorada"}` (no es un uplink, o el sensor está apagado), `422` si falta el `dev_eui`.

## En el panel

La lista se refresca cada 10 s, con el último dato, la batería y si está recibiendo (sin datos en 30 min, o en tres intervalos suyos si reporta más espaciado, pasa a «Sin señal»). **En vivo** muestra el último valor de cada medida y su gráfica de las últimas 6 horas, 24 horas o 7 días, también refrescada cada 10 s, y las últimas lecturas en tabla.

El AM107 reporta cada **10 minutos** de fábrica. Para verlo más seguido se cambia el intervalo con la app **Milesight ToolBox** (por NFC), a costa de la batería.

## Probarlo sin el nodo

```bash
curl -X POST https://fablabean.com/api/iot/ttn/uplink \
  -H "Authorization: Bearer $TTN_WEBHOOK_CLAVE" -H "Content-Type: application/json" \
  -d '{"end_device_ids":{"device_id":"prueba","dev_eui":"0000000000000001"},
       "uplink_message":{"f_port":85,"f_cnt":1,"frm_payload":"A2cQAQRoaA=="}}'
```

Eso crea el sensor «prueba» con 27,2 °C y 52 % de humedad. Después se borra desde el panel.
