<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Red de seguridad para las reservas a las que nadie llegó (§10).
Schedule::command('fabos:liberar-ausencias')->everyFifteenMinutes();

// Las pausas que esperan a quien pidió el proyecto: se le recuerda, y si pasa
// el plazo sin respuesta el proyecto se cierra y se archiva (§11). A media
// mañana, que es cuando un correo así se lee.
Schedule::command('fabos:pausas-sin-respuesta')
    ->dailyAt('09:00')
    ->timezone(config('fabos.lab.timezone'));

// Los festivos que vienen quedan bloqueados para reservas, con tiempo para
// avisarse en el sitio y para levantar el que sí se abra.
Schedule::command('fabos:bloquear-festivos')
    ->dailyAt('00:10')
    ->timezone(config('fabos.lab.timezone'));

// Los planes preventivos se vuelven órdenes reales cada madrugada (§8).
Schedule::command('fabos:generar-preventivas')->dailyAt('05:00');

// Recordatorio de las reservas del día siguiente. Corre cada hora, pero cada
// reserva se recuerda una sola vez: de eso se encarga la bitácora (§15).
Schedule::command('fabos:recordatorios')->hourly();

// Cierra las esperas cuya ventana ya pasó: nadie quiere ese aviso (§10).
Schedule::call(fn () => app(App\Services\Booking\WaitlistService::class)->vencerAntiguas())
    ->dailyAt('04:30')
    ->name('fabos:vencer-esperas');

/*
 * El beneficio semanal de FabCoins (§12): cada lunes a primera hora, a quien
 * tiene correo aliado se le completa el saldo hasta el tope. Se programa
 * porque no crea saldo a discrecion sino que aplica una regla escrita —el
 * tope y los dominios se
 * administran en Finanzas → Beneficio semanal, y ahi mismo se apaga—. Cada
 * asiento dice la semana y la regla, y correrlo dos veces no abona dos veces.
 */
Schedule::command('fabos:beneficio-semanal')
    ->weeklyOn(1, '00:10')
    ->timezone(config('fabos.lab.timezone'));

// Respaldo diario. Lo que hay dentro de fabOS no se puede volver a teclear:
// el histórico de uso, las habilitaciones y un libro contable encadenado por
// hash. Se conservan 30 días (§18).
Schedule::command('fabos:respaldar')->dailyAt('03:00');

// La analítica cruda vive 13 meses (§20): comparar un mes con el del año
// anterior, y nada más.
Schedule::command('fabos:limpiar-analitica')->dailyAt('03:30');

// Los escaneos y documentos de impresión se borran al cumplir su plazo
// (IMPRESORA_HORAS_ARCHIVOS): el laboratorio no se queda con ellos.
Schedule::command('fabos:limpiar-impresion')->hourly()->withoutOverlapping();

/*
 * La dotación mensual por categoría ya no existe (§12). La reemplazaron el
 * beneficio semanal de arriba —hasta 8 cada lunes, sin acumular— y el saldo
 * de bienvenida de cada categoría. Los asientos que emitió siguen en el libro.
 */

// Las cámaras cuentan personas cada minuto. De noche se borran las huellas y
// los recortes de antes de ayer: ayer se puede revisar todo hoy, y luego solo
// quedan los totales.
// Lo normal es que las cuente fabos:escuchar-camaras cuando la cámara avisa
// que ve personas; el conteo por minuto queda para CONTEO_DISPARO=minuto.
Schedule::command('fabos:contar-personas')->everyMinute()->withoutOverlapping(2)->runInBackground()
    ->when(fn () => config('fabos.conteo.disparo') === 'minuto');
// De noche se olvida a quien no ha venido en 30 días (CONTEO_DIAS_DE_PERSONAS),
// con sus huellas y sus fotos.
Schedule::command('fabos:contar-personas --cerrar-dia')->dailyAt('00:05');

// El latido del propio planificador. Sin esto, `fabos:revisar` solo puede
// buscar rastro de tareas ya ejecutadas, y entonces no distingue «nadie
// arrancó el cron» de «el cron corre pero aún no vencía ninguna tarea» — que
// es justo el estado de un servidor recién desplegado. Un aviso que grita
// cuando todo está bien enseña a ignorar los avisos.
Schedule::call(fn () => Cache::put('fabos:planificador', now()->toIso8601String(), now()->addDays(7)))
    ->everyMinute()
    ->name('fabos:latido');
