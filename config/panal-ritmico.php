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

    // El procesador (Demucs + generador de niveles): un contenedor del propio
    // servidor de fabOS (compose.panal.yaml). En Docker se le habla por su nombre.
    'procesador_url' => env('PANAL_PROCESADOR_URL', 'http://panal-procesador:8000'),
    'procesador_token' => env('PANAL_PROCESADOR_TOKEN'),

    // Sin servicio todavía: el trabajo responde con un nivel vacío de prueba
    // para poder ver los estados de la página. Apagar al conectar el real.
    'simulado' => (bool) env('PANAL_PROCESADOR_SIMULADO', true),

    // Lo que presentan las gafas para ver y descargar el catálogo. Sin él, la API
    // del catálogo responde 401 a todo: nunca queda abierta por olvido.
    'visor_token' => env('PANAL_VISOR_TOKEN'),

    // Spotify, solo para buscar los datos de una canción (título, artista,
    // portada). Hace falta una app gratuita de developer.spotify.com; sin ella
    // el buscador avisa y se escriben los datos a mano.
    'spotify_cliente' => env('PANAL_SPOTIFY_CLIENT_ID'),
    'spotify_secreto' => env('PANAL_SPOTIFY_CLIENT_SECRET'),
    'spotify_mercado' => env('PANAL_SPOTIFY_MERCADO', 'CO'),

    // Cola propia (ver config/queue.php, conexión «panal»).
    'conexion' => 'panal',
    'cola' => 'panal',
    // Las conversiones de modelos van en su propia cola con su propio trabajador (panal-worker-modelos):
    // así una canción de 3 minutos no las detiene, ni ellas a la canción.
    'cola_modelos' => 'panal-modelos',

    // Lo que se acepta al subir.
    'formatos' => ['mp3', 'wav', 'ogg', 'flac', 'm4a'],
    'max_kb' => 51200, // 50 MB; php.ini deja 100M y nginx 96m.

    // Disco privado: nada de esto se sirve directo, se pide por la aplicación.
    'disco' => 'local',
    'carpeta' => 'panal-ritmico',

    // Modelos del mundo: los .glb que reemplazan a las abejas, espinas y bombas de la pista.
    // Límites pensados para el Quest: un objeto de la pista se repite muchas veces en pantalla.
    'modelos_max_kb' => 10240, // 10 MB
    'modelos_max_triangulos' => 20000, // el mismo límite que aplica el juego (TemaPista.maxTriangulos)

    // Otros formatos 3D: se convierten a .glb con el contenedor panal-convertidor (Blender).
    // Un .zip lleva el modelo con sus texturas (y el .mtl o .bin que necesite).
    'modelos_formatos_conversion' => ['fbx', 'obj', 'blend', 'stl', 'dae', 'ply', 'gltf', 'usd', 'usdz', 'zip'],
    'modelos_origen_max_kb' => 102400, // 100 MB del archivo original (php.ini deja 100M y nginx 96m)
    'modelos_max_textura' => 2048,     // las texturas más grandes se reducen a este lado (px)
    'convertidor_url' => env('PANAL_CONVERTIDOR_URL', 'http://panal-convertidor:8000'),
    'convertidor_token' => env('PANAL_CONVERTIDOR_TOKEN') ?: env('PANAL_PROCESADOR_TOKEN'),
];
