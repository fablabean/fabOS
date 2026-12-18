<?php

use App\Http\Controllers\PanalEditorNivelesController;
use App\Http\Controllers\PanalModelosController;
use App\Http\Controllers\PanalRitmicoController;
use App\Http\Middleware\SoloAdministradoresPanal;
use Illuminate\Support\Facades\Route;

/*
 * Panal Rítmico: la página donde se suben y administran las canciones.
 * Solo para Administrador y Superadmin (SoloAdministradoresPanal).
 *
 * Se carga desde routes/web.php solo si PANAL_RITMICO_ACTIVO está encendido.
 * No cuelga de ningún menú: se entra escribiendo /panal-ritmico.
 */
Route::middleware(['auth', SoloAdministradoresPanal::class])->prefix('panal-ritmico')->name('panal.')->group(function () {
    Route::get('/', [PanalRitmicoController::class, 'index'])->name('index');

    // «Modelos del mundo»: los .glb que reemplazan a los objetos de la pista y los temas que los agrupan.
    // Van antes que las rutas de canciones para que «modelos» y «temas» no se tomen por el id de una canción.
    Route::post('/modelos', [PanalModelosController::class, 'store'])
        ->middleware('throttle:30,60')->name('modelos.store');
    // Qué modelos siguen convirtiéndose (FBX, OBJ, .blend… → .glb); la página lo consulta sola.
    Route::get('/modelos/estado', [PanalModelosController::class, 'estado'])->name('modelos.estado');
    Route::post('/modelos/{modelo}/reintentar', [PanalModelosController::class, 'reintentar'])
        ->whereNumber('modelo')->middleware('throttle:20,60')->name('modelos.reintentar');
    Route::post('/modelos/{modelo}/texturas', [PanalModelosController::class, 'texturas'])
        ->whereNumber('modelo')->middleware('throttle:20,60')->name('modelos.texturas');
    Route::get('/modelos/{modelo}/archivo', [PanalModelosController::class, 'archivo'])
        ->whereNumber('modelo')->name('modelos.archivo');
    Route::patch('/modelos/{modelo}', [PanalModelosController::class, 'renombrar'])
        ->whereNumber('modelo')->middleware('throttle:60,60')->name('modelos.renombrar');
    Route::delete('/modelos/{modelo}', [PanalModelosController::class, 'destroy'])
        ->whereNumber('modelo')->name('modelos.destroy');
    Route::post('/temas', [PanalModelosController::class, 'crearTema'])
        ->middleware('throttle:30,60')->name('temas.store');
    // Varios escenarios a la vez (ocultar, mostrar, borrar): va antes de las rutas con {tema}.
    Route::post('/temas/lote', [PanalModelosController::class, 'loteTemas'])
        ->middleware('throttle:30,60')->name('temas.lote');
    Route::post('/temas/{tema}/duplicar', [PanalModelosController::class, 'duplicarTema'])
        ->whereNumber('tema')->middleware('throttle:30,60')->name('temas.duplicar');
    Route::put('/temas/{tema}', [PanalModelosController::class, 'guardarTema'])
        ->whereNumber('tema')->middleware('throttle:120,60')->name('temas.guardar');
    Route::post('/temas/{tema}/visibilidad', [PanalModelosController::class, 'visibilidadTema'])
        ->whereNumber('tema')->middleware('throttle:60,60')->name('temas.visibilidad');
    Route::delete('/temas/{tema}', [PanalModelosController::class, 'borrarTema'])
        ->whereNumber('tema')->name('temas.destroy');

    // «Editar niveles»: ver y modificar la ruta de una canción, guardarla con nombre y ponerla en el juego.
    // La pantalla y su API van antes de las rutas con {cancion}. La API responde {"detail": "..."} cuando algo falla.
    Route::get('/editor', [PanalEditorNivelesController::class, 'pagina'])->name('editor');
    Route::prefix('editor/api')->name('editor.')->group(function () {
        $nombre = '[a-z0-9][a-z0-9_\-]{0,39}';

        Route::get('/canciones', [PanalEditorNivelesController::class, 'canciones'])->name('canciones');
        Route::get('/canciones/{cancion}/nivel/{dificultad}', [PanalEditorNivelesController::class, 'nivel'])
            ->whereNumber('cancion')->whereIn('dificultad', ['normal', 'dificil'])->name('nivel');
        Route::post('/canciones/{cancion}/nivel/{dificultad}/restaurar', [PanalEditorNivelesController::class, 'restaurar'])
            ->whereNumber('cancion')->whereIn('dificultad', ['normal', 'dificil'])->middleware('throttle:60,60')->name('restaurar');
        Route::get('/canciones/{cancion}/rutas', [PanalEditorNivelesController::class, 'rutas'])
            ->whereNumber('cancion')->name('rutas');
        Route::get('/canciones/{cancion}/rutas/{nombre}', [PanalEditorNivelesController::class, 'ruta'])
            ->whereNumber('cancion')->where('nombre', $nombre)->name('ruta');
        Route::put('/canciones/{cancion}/rutas/{nombre}', [PanalEditorNivelesController::class, 'guardar'])
            ->whereNumber('cancion')->where('nombre', $nombre)->middleware('throttle:60,60')->name('guardar');
        Route::delete('/canciones/{cancion}/rutas/{nombre}', [PanalEditorNivelesController::class, 'borrar'])
            ->whereNumber('cancion')->where('nombre', $nombre)->middleware('throttle:60,60')->name('borrar');
        Route::post('/canciones/{cancion}/rutas/{nombre}/usar', [PanalEditorNivelesController::class, 'usar'])
            ->whereNumber('cancion')->where('nombre', $nombre)->middleware('throttle:60,60')->name('usar');
    });

    // Buscador de Spotify para rellenar título y artista (no baja audio).
    Route::get('/buscar', [PanalRitmicoController::class, 'buscar'])
        ->middleware('throttle:30,1')->name('buscar');
    Route::post('/', [PanalRitmicoController::class, 'store'])
        ->middleware('throttle:10,60')->name('store');
    // La lista sola, para refrescar los estados sin recargar la página.
    Route::get('/estado', [PanalRitmicoController::class, 'estado'])->name('estado');
    // El audio, para escucharla antes de elegirla.
    Route::get('/{cancion}/audio', [PanalRitmicoController::class, 'audio'])->name('audio');
    // Volver a generar los niveles con el generador actual (una canción o todas las listas).
    Route::post('/regenerar-todas', [PanalRitmicoController::class, 'regenerarTodas'])
        ->middleware('throttle:3,60')->name('regenerar.todas');
    Route::post('/{cancion}/regenerar', [PanalRitmicoController::class, 'regenerar'])
        ->middleware('throttle:30,60')->name('regenerar');
    Route::post('/{cancion}/reintentar', [PanalRitmicoController::class, 'reintentar'])
        ->middleware('throttle:20,60')->name('reintentar');
    // Portada propia: la imagen que sube el equipo (si no, se usa la de Spotify).
    Route::get('/{cancion}/portada', [PanalRitmicoController::class, 'portada'])->name('portada');
    Route::post('/{cancion}/portada', [PanalRitmicoController::class, 'subirPortada'])
        ->middleware('throttle:30,60')->name('portada.subir');
    Route::post('/{cancion}/visibilidad', [PanalRitmicoController::class, 'visibilidad'])
        ->middleware('throttle:60,60')->name('visibilidad');
    Route::patch('/{cancion}', [PanalRitmicoController::class, 'actualizar'])
        ->middleware('throttle:60,60')->name('actualizar');
    Route::delete('/{cancion}', [PanalRitmicoController::class, 'destroy'])->name('destroy');
});
