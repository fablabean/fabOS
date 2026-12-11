<?php

/*
 * Los juegos de /juegos.
 *
 * Una lista en un archivo y no una tabla: un juego trae código (su propio
 * servidor, su contenedor, su ruta en nginx), así que sumarlo ya exige un
 * despliegue, y la ficha viaja con él. Ver docs/JUEGOS.md.
 *
 * La clave es el slug: sale en la dirección del QR (/juegos/qr/{slug}/...).
 */

return [
    'neon-slot' => [
        'nombre'      => 'NEON SLOT',
        'resumen'     => 'Carreras de slot cars en varios celulares a la vez. Pon los teléfonos uno al lado del otro y la pista pasa de una pantalla a la siguiente. Seis formas de colocarlos (en fila, en dos filas, en L, en columna, en escalera o en círculo) y cinco pistas en cada una: en un torneo no se repite ninguna hasta correrlas todas.',
        'jugadores'   => '1 a 5 celulares',
        'como'        => 'Mantén pulsada la pantalla para acelerar y suelta para frenar. Si entras muy rápido a una curva, te sales del carril.',
        // Dónde se abre. En producción lo sirve nginx en esta misma ruta; en
        // desarrollo, el contenedor publica el puerto 3000 (NEON_SLOT_URL).
        'url'         => env('NEON_SLOT_URL', '/juegos/neon-slot/'),
        // Las salas tienen un código de cuatro letras, sin I ni O.
        'sala'        => '[A-HJ-NP-Z]{4}',
    ],
];
