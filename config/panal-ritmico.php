<?php

/*
 * Panal Rítmico: subir una canción, generar su nivel y llevarlo a las gafas.
 *
 * Todo esto vive aparte del resto de fabOS. Mientras `activo` sea falso, las
 * rutas ni siquiera se registran: la página no existe para nadie.
 */
return [

    // Enciende la sección. Apagada por defecto: se prende en el .env propio.
    'activo' => (bool) env('PANAL_RITMICO_ACTIVO', false),

    // Dónde corre Demucs + el generador de niveles (servicio aparte, con GPU).
    'procesador_url' => env('PANAL_PROCESADOR_URL'),

    // Sin servicio todavía: el trabajo responde con un nivel vacío de prueba
    // para poder ver los estados de la página. Apagar al conectar el real.
    'simulado' => (bool) env('PANAL_PROCESADOR_SIMULADO', true),

    // Cola propia (ver config/queue.php, conexión «panal»).
    'conexion' => 'panal',
    'cola' => 'panal',

    // Lo que se acepta al subir.
    'formatos' => ['mp3', 'wav', 'ogg', 'flac', 'm4a'],
    'max_kb' => 51200, // 50 MB; php.ini deja 100M y nginx 96m.

    // Disco privado: nada de esto se sirve directo, se pide por la aplicación.
    'disco' => 'local',
    'carpeta' => 'panal-ritmico',
];
