# Juegos (/juegos)

La sección pública `/juegos` lista los juegos del laboratorio. Cada juego que
necesita su propio servidor corre en **su contenedor**, dentro de la misma red
que fabOS, y nginx lo sirve bajo `/juegos/{slug}/`. No hay subdominios ni
cambios en el túnel de Cloudflare: todo entra por fablabean.com.

```
celular ──► Cloudflare ──► túnel ──► laravel.test (nginx)
                                        ├─ /juegos            → Laravel (la portada)
                                        ├─ /juegos/qr/...     → Laravel (QR de una sala)
                                        └─ /juegos/neon-slot/ → contenedor neon-slot:3000 (con WebSockets)
```

## NEON SLOT

Carreras de slot cars en 1 a 5 celulares. Código en `juegos/neon-slot/`
(Node + Express + Socket.io, sin base de datos).

- **Una sola copia.** Las salas viven en la memoria del proceso: dos copias no
  se verían entre sí. Reiniciar el contenedor cierra las partidas en curso.
- **Ruta base.** `BASE_PATH=/juegos/neon-slot` (en `compose.yaml`): los
  archivos y el socket cuelgan de esa ruta, porque nginx la reenvía sin quitar
  el prefijo.
- **Cinco pistas** (Óvalo, Riñón, Hueso, Serpiente, Escalón), en
  `public/shared/track.js`. Cada carrera saca la siguiente de una bolsa
  barajada: en un torneo no se repite ninguna hasta haber corrido las cinco, y
  nunca la misma dos veces seguidas. Todas deforman el óvalo hacia dentro, así
  que funcionan con 1 a 5 pantallas; al tocar una, comprobar las 25
  combinaciones (radio mínimo y que los carriles no se monten).
- **Seis formaciones** de celulares: fila, dos filas, en L, columna,
  escalera y círculo (este con las pantallas giradas). Se elige en el lobby;
  cada formación admite un rango de celulares (`Track.FORMATIONS`). Cada
  celular es una ventana del mundo con su posición y su giro
  (`Track.screens`). En la fila están los cinco trazados de siempre; en las
  demás, la pista sigue el contorno de la figura (o un anillo) con cinco
  variantes. El servidor elige la amplitud de cada variante con `Track.plan`
  —la baja hasta que la pista queda dentro de las pantallas, sin codos y sin
  montarse— y manda ese plan: los celulares no repiten la revisión, para que
  un motor de JavaScript distinto no decida otra pista.
- **Vueltas.** `NEON_SLOT_VUELTAS` en el `.env` (por defecto 3).
- **QR de sala.** El lobby pide a fabOS `/juegos/qr/neon-slot/ABCD`. Solo
  acepta juegos de `config/juegos.php` y códigos con la forma de sus salas.
- **Cortes del túnel.** Si se corta la conexión, el celular reconecta solo y
  vuelve a su sala si sigue existiendo.

Desarrollo: `docker compose up -d neon-slot` y abrir
http://localhost:3000/juegos/neon-slot/ (el botón «Jugar» de `/juegos` usa
`NEON_SLOT_URL`; en desarrollo ponerlo en `http://localhost:3000/juegos/neon-slot/`).

Producción: lo levanta `desplegar.sh` con lo demás (`up -d --build`).
Comprobar: `curl https://fablabean.com/juegos/neon-slot/salud` y
`docker compose -f compose.yaml -f compose.produccion.yaml logs -f neon-slot`.

## Sumar otro juego

1. El código en `juegos/{slug}/` con su `Dockerfile`, escuchando en una ruta
   base `/juegos/{slug}`.
2. El servicio en `compose.yaml` (red `sail`) y su ajuste en
   `compose.produccion.yaml` (sin puertos, `restart: unless-stopped`).
3. Un bloque `location ^~ /juegos/{slug}` en `docker/aplicacion/nginx.conf`,
   copiando el de NEON SLOT (el destino en una variable con `resolver`, para
   que nginx arranque aunque el juego no esté).
4. Su ficha en `config/juegos.php`.

Un juego que es solo HTML y JavaScript no necesita contenedor: basta ponerlo
en `public/juegos/{slug}/` y su ficha.
