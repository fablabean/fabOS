# ⚡ NEON SLOT: carreras de slot cars multipantalla

Une de 1 a 5 teléfonos lado a lado y forma una sola pista continua.
Hecho con Node.js, Express, Socket.io y Canvas 2D, sin frameworks en el frontend.

## Cómo arrancarlo

```bash
npm install
npm start
```

La consola muestra la IP exacta, por ejemplo `http://192.168.1.23:3000`.
Abre esa dirección en cada celular conectado **al mismo Wi-Fi** que el equipo que corre el servidor.

> ¿No tienes PC a mano? En Android puedes correrlo desde el propio celular con **Termux**:
> `pkg install nodejs`, copia la carpeta y ejecuta `npm install && npm start`.
> Los demás teléfonos se conectan a la IP que se imprime (activa el hotspot si no hay Wi-Fi).

Opcional: `PORT=8080 npm start` cambia el puerto y `VUELTAS=5 npm start` cambia el número de vueltas (por defecto, 3).

## Cómo se juega

1. Un teléfono toca **Crear pista** y obtiene un código de 4 letras.
2. Los demás tocan **Unirse a pista** con ese código. También sirve el enlace `http://IP:3000/?sala=ABCD`.
3. El lobby muestra en qué orden poner los teléfonos, **de izquierda a derecha y en vertical**.
4. Cualquiera toca **¡Arrancar carrera!**. El semáforo se enciende a la vez en todas las pantallas.
5. Mantén presionada la pantalla (o la barra espaciadora) para acelerar y suelta para frenar.
   Si entras demasiado rápido a una curva (las marcadas con bordillo rojo), te sales del carril
   y pierdes 1,5 s. Tu auto parpadea en rojo cuando vas al límite.
6. Gana quien complete primero 3 vueltas.

## Arquitectura

| Archivo | Rol |
|---|---|
| `server.js` | Salas, colores, orden de pantallas y bucle de física **autoritativo a 60 Hz** con paso fijo. Envía las posiciones por WebSocket en cada tick. |
| `public/shared/track.js` | Generador determinista de la pista (lo usan el servidor y el navegador). El ancho total es `numPantallas × 500` unidades. Calcula carriles paralelos y la curvatura de cada punto. |
| `public/app.js` | Cada cliente dibuja solo su ventana `[índice × 500, (índice+1) × 500]` del mundo, así un auto que sale por la derecha de la Pantalla 1 entra por la izquierda de la Pantalla 2. También maneja los controles, la estela, las chispas, el semáforo, el podio y el audio (Web Audio). |

**Física:** con el acelerador presionado, `v += ACCEL·(1 − v/VMAX)·dt`. Al soltar, el auto frena.
Si la aceleración lateral `v²·κ` supera `GRIP`, el auto descarrila.
Todos los autos avanzan sobre la misma línea central, así que ningún carril tiene ventaja.
Para ajustar la dificultad, cambia `PHYS` en `server.js`.

**Audio:** cada auto tiene un oscilador de sierra y uno cuadrado que pasan por un filtro pasa-bajos.
El tono y el brillo del sonido suben con la velocidad.
Oyes fuerte tu motor y más bajo los autos que pasan por tu pantalla.
El semáforo, los choques y la fanfarria también están sintetizados, sin archivos de audio.
