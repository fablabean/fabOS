<?php

use App\Http\Controllers\Api\PanalCatalogoController;
use App\Http\Controllers\Api\PanalTemasController;
use App\Http\Middleware\AutenticarVisorPanal;
use Illuminate\Support\Facades\Route;

/*
 * Panal Rítmico: lo que consultan las gafas Quest.
 *
 * La misma forma que el servidor de canciones del PC (`/canciones`,
 * `/canciones/{id}/nivel/{dificultad}`, `/canciones/{id}/audio`), para que el
 * juego descargue de fabOS casi igual que del PC. Se carga desde routes/api.php
 * solo si PANAL_RITMICO_ACTIVO está encendido; el prefijo /api lo pone Laravel.
 */
Route::prefix('panal')->name('api.panal.')->middleware(['throttle:120,1', AutenticarVisorPanal::class])->group(function () {
    Route::get('/salud', [PanalCatalogoController::class, 'salud'])->name('salud');
    Route::get('/canciones', [PanalCatalogoController::class, 'index'])->name('canciones');
    Route::get('/canciones/{cancion}/nivel/{dificultad}', [PanalCatalogoController::class, 'nivel'])
        ->where('dificultad', 'normal|dificil')->name('nivel');
    Route::get('/canciones/{cancion}/portada', [PanalCatalogoController::class, 'portada'])->name('portada');
    Route::get('/canciones/{cancion}/audio', [PanalCatalogoController::class, 'audio'])->name('audio');

    // Temas de pista: los modelos que reemplazan a abejas, espinas y bombas (el jugador elige en el menú).
    Route::get('/temas', [PanalTemasController::class, 'index'])->name('temas');
    Route::get('/temas/{tema}', [PanalTemasController::class, 'tema'])->name('tema');
    Route::get('/temas/{tema}/modelos/{archivo}', [PanalTemasController::class, 'modelo'])
        ->where('archivo', 'modelo_[0-9]+_[0-9a-f]{8}\\.glb')->name('tema.modelo');
});
