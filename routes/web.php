<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AcuerdoController;
use App\Http\Controllers\AlianzaController;
use App\Http\Controllers\ArchivoPrivadoController;
use App\Http\Controllers\AsesoriaController;
use App\Http\Controllers\Auth\CarnetLoginController;
use App\Http\Controllers\Auth\LoginCodeController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\ContenidoController;
use App\Http\Controllers\EnlaceCortoController;
use App\Http\Controllers\EspacioController;
use App\Http\Controllers\Galeria3dController;
use App\Http\Controllers\Galeria3dPanelController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LoteCompartidoController;
use App\Http\Controllers\PaginaPublicaController;
use App\Http\Controllers\PerfilesController;
use App\Http\Controllers\PracticasController;
use App\Http\Controllers\PreguntaController;
use App\Http\Controllers\PreinscripcionController;
use App\Http\Controllers\PrestamoDeHerramientasController;
use App\Http\Controllers\ProjectBoardController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SolicitudDeProyectoController;
use App\Http\Controllers\TiendaPublicaController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TraspasoController;
use App\Http\Controllers\VerificationController;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
 * Las zonas de conocimiento por su subdominio: robotica.fablabean.com.
 *
 * Van ANTES que todo lo demás: una ruta sin dominio responde a cualquier host,
 * y la portada del sitio se comería la de cada zona. «www» no es una zona.
 * Lo que pide cuenta no se abre aquí sino en el dominio principal, donde vive
 * la sesión: el controlador lo manda allá.
 */
Route::domain('{zona}.' . config('fabos.zonas.dominio'))
    ->where(['zona' => '(?!www\.)[a-z0-9][a-z0-9-]{0,39}'])
    ->middleware(\App\Http\Middleware\EnlacesAlSitioPrincipal::class)
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\ZonaController::class, 'subInicio'])->name('zonas.sub.inicio');
        Route::get('/{modulo}', [\App\Http\Controllers\ZonaController::class, 'subModulo'])
            ->where('modulo', '[a-z0-9][a-z0-9-]{0,79}')
            ->name('zonas.sub.modulo');
    });

// Y por el dominio principal, que funciona siempre, con o sin subdominios.
Route::get('/zonas', [\App\Http\Controllers\ZonaController::class, 'lista'])->name('zonas.lista');
Route::get('/zonas/{zona}', [\App\Http\Controllers\ZonaController::class, 'inicio'])->name('zonas.inicio');
Route::get('/zonas/{zona}/{modulo}', [\App\Http\Controllers\ZonaController::class, 'modulo'])
    ->where('modulo', '[a-z0-9][a-z0-9-]{0,79}')
    ->name('zonas.modulo');

// Cara publica: no exige sesion (§3, portal publico).
Route::get('/', [PublicSiteController::class, 'home'])->name('publico.home');
Route::get('/ahora/clima', [PublicSiteController::class, 'clima'])->name('publico.clima');

// Lo que leen los buscadores y los asistentes de IA antes que nada (§20).
Route::get('/robots.txt', [\App\Http\Controllers\BuscadoresController::class, 'robots'])->name('buscadores.robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\BuscadoresController::class, 'sitemap'])->name('buscadores.sitemap');
Route::get('/llms.txt', [\App\Http\Controllers\BuscadoresController::class, 'llms'])->name('buscadores.llms');

// La analítica propia: el aviso de cada página vista, sin cookies (§20).
Route::post('/a/v', [\App\Http\Controllers\AnaliticaController::class, 'registrar'])
    ->middleware('throttle:120,1')
    ->name('analitica.registrar');
// Preguntas del laboratorio: leer es publico, preguntar exige cuenta (§20).
Route::get('/preguntas', [PreguntaController::class, 'index'])->name('preguntas.index');

/*
 * La marca, para pasarla por un enlace (§3).
 *
 * Publica y sin enlace secreto: un logo se publica en cuanto sale en la
 * portada, y una descarga detras de una contraseña acaba en alguien mandando
 * una captura de pantalla, que es lo que esto viene a evitar.
 */
Route::get('/marca', [\App\Http\Controllers\MarcaPublicaController::class, 'show'])->name('marca.publica');
Route::get('/marca/descargar', [\App\Http\Controllers\MarcaPublicaController::class, 'zip'])->name('marca.publica.zip');

/*
 * Las paginas que se escriben en el panel (§3).
 *
 * Bajo `/p/` y no en la raiz: en la raiz, el slug seria un comodin compitiendo
 * con todas las rutas de aqui abajo, y una pagina llamada «tienda» o «equipos»
 * romperia el sitio en silencio. Con el prefijo, quien comunica elige el nombre
 * que quiera sin tener que saber que direcciones existen ya.
 */
Route::get('/p/{slug}', PaginaPublicaController::class)
    ->where('slug', '[a-z0-9-]+')
    ->name('publico.pagina');

// El HTML de un bloque «Animación», aislado: lo pinta un iframe de la página.
Route::get('/p/{slug}/animacion/{archivo}', [PaginaPublicaController::class, 'animacion'])
    ->where(['slug' => '[a-z0-9-]+', 'archivo' => '[A-Za-z0-9_-]+\.html'])
    ->name('publico.pagina.animacion');

// El asistente del Bootcamp AGENTIC (trabajo autónomo), en el servidor de IA del FabLab.
Route::get('/asistente/agentic', [\App\Http\Controllers\AsistenteAgenticController::class, 'pagina'])
    ->name('asistente.agentic');
Route::post('/asistente/agentic/entrar', [\App\Http\Controllers\AsistenteAgenticController::class, 'entrar'])
    ->middleware('throttle:90,1') // toda la sala entra por la misma IP de la U
    ->name('asistente.agentic.entrar');
Route::post('/asistente/agentic/salir', [\App\Http\Controllers\AsistenteAgenticController::class, 'salir'])
    ->name('asistente.agentic.salir');
Route::post('/asistente/agentic/mensaje', [\App\Http\Controllers\AsistenteAgenticController::class, 'mensaje'])
    ->middleware('throttle:asistente-agentic')
    ->name('asistente.agentic.mensaje');

// La evaluación del Bootcamp AGENTIC: enlace libre, sin cuenta.
Route::get('/evaluacion/agentic', [\App\Http\Controllers\EvaluacionAgenticController::class, 'pagina'])
    ->name('evaluacion.agentic');
Route::post('/evaluacion/agentic', [\App\Http\Controllers\EvaluacionAgenticController::class, 'responder'])
    ->middleware('throttle:90,1') // toda la sala responde desde la misma IP de la U
    ->name('evaluacion.agentic.responder');

// La carpeta multimedia: lo que las animaciones cargan por su dirección.
Route::get('/multimedia/{codigo}/{nombre?}', \App\Http\Controllers\MultimediaController::class)
    ->where(['codigo' => '[a-z0-9]{10}', 'nombre' => '[A-Za-z0-9._-]+'])
    ->name('publico.multimedia');

/*
 * Reservas: la direccion dice lo que es.
 *
 * Se llamaba «equipos» de cuando la pagina era un catalogo. Ahora pregunta
 * primero COMO se quiere usar el laboratorio, y una direccion que no coincide
 * con el nombre de la seccion se pega en un chat y confunde.
 */
Route::get('/reservas', [PublicSiteController::class, 'equipos'])->name('publico.reservas');

// «Escribe que necesitas y te digo por donde»: una pregunta, una respuesta,
// uno de los cuatro caminos (§10). Sin sesion, con captcha y limite porque
// cada pregunta cuesta dinero.
Route::post('/reservas/guia', [PublicSiteController::class, 'guia'])
    ->middleware(['throttle:10,1', 'captcha:necesidad'])
    ->name('publico.reservas.guia');

// La direccion vieja sigue viva: esta pegada en chats y en marcadores, y una
// pagina que deja de existir sin avisar es una promesa rota.
Route::get('/equipos', fn (Request $r) => redirect()->route('publico.reservas', $r->query()));
Route::get('/equipos/{asset}', [PublicSiteController::class, 'equipo'])->name('publico.equipo');

/*
 * Enlaces cortos con QR (§7).
 *
 * Sin sesion y lo mas arriba posible: se abre desde un cartel, con el telefono
 * en la mano. El codigo impreso no cambia nunca; a donde apunta se edita
 * cuando haga falta, que es justo lo que evita que un cartel quede mintiendo.
 */
Route::get('/qr/{codigo}', EnlaceCortoController::class)
    ->where('codigo', '[A-Za-z0-9-]{2,32}')
    ->middleware('throttle:120,1')
    ->name('qr');

/*
 * La presentacion del laboratorio para quienes hablan con los aspirantes
 * (centro de contacto, admisiones). Es una pagina hecha a mano, sin layout del
 * sitio: se comparte por enlace y se proyecta a pantalla completa.
 */
// Desde que hay zonas, es un módulo de «Conocimiento general» y se cambia desde
// el panel. El enlace de siempre sigue sirviendo: ya circula por WhatsApp.
Route::get('/conoce-el-fablab', [\App\Http\Controllers\ZonaController::class, 'conoceElFablab'])->name('conoce-el-fablab');

// La presentación para la auditoría de calidad (INV-200). Es del equipo; se
// abre al público solo mientras esté encendida en Documentación → Auditorías.
Route::get('/calidad/inv-200', [\App\Http\Controllers\CalidadController::class, 'caracterizacion'])->name('calidad.caracterizacion');
// La versión interna, con ajustes y hallazgos: solo el equipo, aunque la otra esté abierta.
// El PDF aprobado de cada procedimiento, para el modal de la presentación.
Route::get('/calidad/inv-200/documento/{codigo}', [\App\Http\Controllers\CalidadController::class, 'documento'])
    ->where('codigo', 'INV-(11[3-8]|200)')->name('calidad.documento');
Route::get('/calidad/inv-200/interna', [\App\Http\Controllers\CalidadController::class, 'caracterizacionInterna'])->name('calidad.caracterizacion.interna');

// Catalogo de formacion: publico, porque es la vitrina de lo que se ensena (§9).
Route::get('/formacion', [TrainingController::class, 'index'])->name('formacion');

/*
 * Preinscribirse a una cohorte que todavia no se sabe si abre (§9).
 *
 * Sin sesion, como postularse a una practica: decir «me interesa» no deberia
 * costar un registro. Con captcha porque guarda datos y manda correo.
 *
 * `/fab-academy` es la direccion que se dice en voz alta y cabe en un afiche;
 * la otra es la que sirve para cualquier curso que entre por preinscripcion.
 */
Route::get('/fab-academy', [PreinscripcionController::class, 'fabAcademy'])->name('fab-academy');
// Con la cohorte abierta, el correo dice si ya toca el registro oficial.
Route::post('/fab-academy/correo', [PreinscripcionController::class, 'correo'])
    ->middleware('throttle:30,60')
    ->name('fab-academy.correo');
Route::get('/preinscripcion/{course:slug}', [PreinscripcionController::class, 'show'])->name('preinscripcion');
Route::post('/preinscripcion/{course:slug}', [PreinscripcionController::class, 'store'])
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('preinscripcion.store');
Route::get('/preinscripcion/{course:slug}/gracias', [PreinscripcionController::class, 'gracias'])
    ->name('preinscripcion.gracias');

/*
 * Cursos, talleres y eventos: la página de cada uno y su inscripción (§9).
 *
 * Sin sesión, como la preinscripción: el formulario crea la cuenta si hace
 * falta. Con captcha porque guarda datos y archivos y manda correo.
 */
Route::get('/actividad/{edition:code}', [\App\Http\Controllers\ActividadController::class, 'show'])->name('actividad');
Route::post('/actividad/{edition:code}', [\App\Http\Controllers\ActividadController::class, 'store'])
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('actividad.inscribir');
Route::get('/actividad/{edition:code}/listo', [\App\Http\Controllers\ActividadController::class, 'listo'])
    ->name('actividad.listo');

// Cancelar la propia inscripción desde el enlace firmado del correo.
Route::get('/inscripcion/{enrollment}/cancelar', [\App\Http\Controllers\ActividadController::class, 'cancelar'])
    ->middleware('signed')
    ->name('inscripcion.cancelar');
Route::post('/inscripcion/{enrollment}/cancelar', [\App\Http\Controllers\ActividadController::class, 'confirmarCancelacion'])
    ->middleware(['signed', 'throttle:20,60'])
    ->name('inscripcion.cancelar.confirmar');

// La asistencia por QR: una dirección por sesión, sin sesión iniciada.
Route::get('/asistencia/{token}', [\App\Http\Controllers\AsistenciaController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,40}')
    ->middleware('throttle:120,1')
    ->name('asistencia');
Route::post('/asistencia/{token}', [\App\Http\Controllers\AsistenciaController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{20,40}')
    ->middleware('throttle:30,1')
    ->name('asistencia.registrar');

// La encuesta de después, con el enlace firmado que llega por correo.
Route::get('/encuesta/{enrollment}', [\App\Http\Controllers\EncuestaController::class, 'show'])
    ->middleware('signed')
    ->name('encuesta');
Route::post('/encuesta/{enrollment}', [\App\Http\Controllers\EncuestaController::class, 'store'])
    ->middleware(['signed', 'throttle:20,60'])
    ->name('encuesta.responder');

// Open Badges: las credenciales en formato estandar, legibles por cualquier
// lector del estandar y no solo por este sitio (§19). Publicas por definicion:
// la verificacion consiste en que el documento viva en la URL del emisor.
Route::prefix('badges')->name('badges.')->group(function () {
    Route::get('/emisor', [BadgeController::class, 'emisor'])->name('emisor');
    Route::get('/{tipo}/{clave}/clase', [BadgeController::class, 'clase'])->name('clase');
    Route::get('/{tipo}/{clave}', [BadgeController::class, 'asercion'])->name('asercion');
});

// La tienda (§14). Se mira sin entrar: obligar a identificarse para ver precios
// es la forma mas rapida de que nadie los vea. El carrito vive en la sesion, y
// la cuenta solo hace falta al final, para pagar o para que el pedido tenga
// donde seguirse.
Route::get('/tienda', [TiendaPublicaController::class, 'index'])->name('tienda.publica');
Route::post('/tienda/carrito', [TiendaPublicaController::class, 'agregar'])->name('tienda.carrito.agregar');
Route::post('/tienda/carrito/cantidad', [TiendaPublicaController::class, 'actualizar'])->name('tienda.carrito.actualizar');
Route::post('/tienda/carrito/vaciar', [TiendaPublicaController::class, 'vaciar'])->name('tienda.carrito.vaciar');

// Pedir cotizacion no exige cuenta: se crea al vuelo, como en el formulario de
// proyectos. Pagar si, porque el saldo es de alguien.
Route::post('/tienda/cotizar', [TiendaPublicaController::class, 'cotizar'])
    // Por IP, y el campus entero comparte una: ver el formulario de proyectos.
    // Con captcha porque tambien crea cuenta al vuelo y manda correo.
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('tienda.cotizar');
/*
 * «Tengo una idea»: fabricar algo que no esta en el catalogo (§11, §14).
 *
 * El camino existia escondido —la cotizacion a medida vivia dentro del carrito,
 * y cotizar rechaza el carrito vacio—, asi que para pedir algo que no esta en la
 * tienda habia que meter antes algo que si esta. Esta es la puerta que faltaba,
 * y es la peticion mas valiosa que le puede llegar a un fablab.
 *
 * Crea cuenta al vuelo y manda correo, asi que lleva captcha como las demas.
 */
Route::post('/tienda/idea', [TiendaPublicaController::class, 'idea'])
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('tienda.idea');

Route::post('/tienda/pagar', [TiendaPublicaController::class, 'pagar'])
    ->middleware('auth')
    ->name('tienda.pagar');

// Pedir un proyecto desde la web (§11). Sin sesion: lo que se pierde hoy son
// las ideas que llegan un domingo y nunca se anotan. El limite de intentos es
// lo unico que separa un formulario abierto de un buzon de spam.
//
// Pero el limite cuenta por direccion IP, y TODA la universidad sale a
// internet con la misma; ademas cuenta los intentos que fallan la validacion.
// Con seis por hora, dos personas corrigiendo un archivo rechazado dejaban al
// campus entero con un 429 hasta la hora siguiente. Contra el spam ya esta la
// trampa para robots del formulario; esto solo tiene que frenar a un script.
Route::get('/proyectos/solicitar', [SolicitudDeProyectoController::class, 'create'])->name('proyectos.solicitar');
// La confirmación, en su propia página: arriba del formulario, en el teléfono
// no se veía y se volvía a enviar.
Route::get('/proyectos/solicitud-recibida', [SolicitudDeProyectoController::class, 'recibida'])->name('proyectos.recibida');

// Tomar la otra opción que la coordinación propuso para una solicitud. Por el
// enlace firmado del correo, sin iniciar sesión; abrirlo no reserva, el botón sí.
Route::get('/reservas/{reservation}/otra-opcion/{opcion}', [\App\Http\Controllers\OtraOpcionController::class, 'show'])
    ->middleware('signed')->whereNumber('opcion')->name('reservas.otra-opcion');
Route::post('/reservas/{reservation}/otra-opcion/{opcion}', [\App\Http\Controllers\OtraOpcionController::class, 'store'])
    ->middleware(['signed', 'throttle:20,60'])->whereNumber('opcion')->name('reservas.otra-opcion.tomar');
Route::post('/proyectos/solicitar', [SolicitudDeProyectoController::class, 'store'])
    ->middleware(['throttle:40,60', 'captcha:correo,diferido'])
    ->name('proyectos.solicitar.store');

// Postularse a una practica. Sin cuenta a proposito: pedirle a quien quiere
// dejar su hoja de vida que primero se registre es la forma mas segura de que
// no lo haga. El limite es el mismo que el de solicitar un proyecto, y por la
// misma razon: toda la universidad sale a internet con una sola IP.
Route::get('/practicas', [PracticasController::class, 'index'])->name('practicas.index');
Route::get('/practicas/{call:slug}', [PracticasController::class, 'create'])->name('practicas.postular');
Route::post('/practicas/{call:slug}', [PracticasController::class, 'store'])
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('practicas.postular.store');
Route::get('/practicas/{call:slug}/gracias', [PracticasController::class, 'gracias'])
    ->name('practicas.gracias');

/*
 * La Galería 3D: modelos para girar en el navegador y ver en realidad
 * aumentada. Pública, como el resto de lo que se enseña. Cada modelo tiene su
 * dirección para compartirla y para el QR que la abre en el teléfono.
 */
Route::get('/galeria-3d', [Galeria3dController::class, 'index'])->name('galeria.index');
// El túnel del celular, encendido desde la ficha (solo en el computador de
// desarrollo y pedido desde él mismo: lo comprueba el controlador). Antes que
// la ficha, para que «tunel-celular» no se tome por el nombre de una figura.
Route::get('/galeria-3d/tunel-celular', [Galeria3dController::class, 'estadoTunel'])->name('galeria.tunel');
Route::post('/galeria-3d/tunel-celular', [Galeria3dController::class, 'encenderTunel'])
    ->middleware('throttle:6,1')
    ->name('galeria.tunel.encender');
Route::get('/galeria-3d/{modelo}', [Galeria3dController::class, 'show'])
    ->where('modelo', '[a-z0-9-]+')
    ->name('galeria.show');
Route::get('/galeria-3d/{modelo}/qr.svg', [Galeria3dController::class, 'qr'])
    ->where('modelo', '[a-z0-9-]+')
    ->name('galeria.qr');
// Vistas, «me gusta» y descargas de cada figura (sin cuenta: por sesión).
Route::post('/galeria-3d/{modelo}/contar', [Galeria3dController::class, 'contar'])
    ->where('modelo', '[a-z0-9-]+')
    ->middleware('throttle:60,1')
    ->name('galeria.contar');
// La experiencia de realidad aumentada de cada figura: a donde lleva su QR.
Route::get('/galeria-3d/{modelo}/ra', [Galeria3dController::class, 'ra'])
    ->where('modelo', '[a-z0-9-]+')
    ->name('galeria.ra');
// Lo que sube el panel (Galería 3D → Subir modelo): llega ya convertido y
// optimizado por el navegador. Con la misma puerta que el panel: sesión y
// segundo factor; el permiso de la sección lo mira el controlador.
Route::post('/panel/galeria-3d/modelos', [Galeria3dPanelController::class, 'guardar'])
    ->middleware(['auth', \App\Http\Middleware\RequiereSegundoFactor::class, 'throttle:30,1'])
    ->name('galeria.panel.guardar');
// La hoja con el QR de cada figura, para imprimir y poner junto a la pieza.
Route::get('/panel/galeria-3d/codigos-qr', [Galeria3dPanelController::class, 'codigosQr'])
    ->middleware(['auth', \App\Http\Middleware\RequiereSegundoFactor::class])
    ->name('galeria.panel.qr');

/*
 * Las alianzas abiertas (§11): lo que el laboratorio esta construyendo con
 * otros, y a lo que cualquiera puede pedir unirse. Sin sesion, con captcha
 * en la puerta que guarda datos y manda correo, como las demas. Por codigo
 * de proyecto en la direccion: PRY-2026-0058 se dice en voz alta.
 */
/*
 * Juegos (/juegos): cada uno corre en su propio contenedor y nginx lo sirve
 * bajo /juegos/{slug}/ (docs/JUEGOS.md). Aquí solo la portada y el QR que el
 * lobby de un juego pide para invitar a otro celular a su sala.
 */
Route::get('/juegos', [\App\Http\Controllers\JuegosController::class, 'index'])->name('juegos.index');
Route::get('/juegos/qr/{juego}/{sala}', [\App\Http\Controllers\JuegosController::class, 'qrDeSala'])
    ->where(['juego' => '[a-z0-9-]+', 'sala' => '[A-Z]{4}'])
    ->middleware('throttle:120,1')
    ->name('juegos.qr');

Route::get('/alianzas', [AlianzaController::class, 'index'])->name('alianzas.index');
Route::get('/alianzas/{project:code}', [AlianzaController::class, 'show'])->name('alianzas.show');
Route::post('/alianzas/{project:code}', [AlianzaController::class, 'store'])
    ->middleware(['throttle:40,60', 'captcha:correo'])
    ->name('alianzas.unirme');
Route::get('/alianzas/{project:code}/gracias', [AlianzaController::class, 'gracias'])->name('alianzas.gracias');

// La propuesta con que se responde. Se entra por el enlace firmado del correo o
// con la sesion de quien la pidio: la comprobacion vive en el controlador
// porque las dos puertas tienen que valer.
Route::get('/proyectos/{project}/propuesta', [SolicitudDeProyectoController::class, 'propuesta'])
    ->name('proyectos.propuesta');
// El PDF va por su propia direccion y no con un «?pdf=1» sobre la anterior: la
// firma cubre la URL entera, y anadirle un parametro la romperia.
Route::get('/proyectos/{project}/propuesta.pdf', [SolicitudDeProyectoController::class, 'propuestaEnPdf'])
    ->name('proyectos.propuesta.pdf');
Route::post('/proyectos/{project}/aceptar', [SolicitudDeProyectoController::class, 'aceptar'])
    ->name('proyectos.aceptar');
Route::get('/proyectos/{project}/imagen', [SolicitudDeProyectoController::class, 'imagen'])
    ->name('proyectos.imagen');
// El contrato y demas documentos del proyecto, con el enlace firmado del
// correo o con la sesion de quien lo pidio. Fuera del grupo con sesion: el
// enlace del correo llega sin haber entrado.
Route::get('/proyectos/{project}/documentos/{document}', [SolicitudDeProyectoController::class, 'documento'])
    ->name('proyectos.documento');

// La evaluacion de un lote de candidatos, para quien no entra al panel: con
// el enlace firmado del laboratorio o con la sesion del backoffice. Fuera del
// grupo con sesion: el enlace llega a gente sin cuenta.
Route::get('/lotes/{batch}/evaluacion', [LoteCompartidoController::class, 'ver'])
    ->name('lotes.compartido');
Route::get('/lotes/{batch}/evaluacion.csv', [LoteCompartidoController::class, 'csv'])
    ->name('lotes.compartido.csv');

// La evidencia vive en el disco privado y comprueba ella misma quien pide: la
// sesion del backoffice, la de quien lo pidio, o el enlace firmado del correo.
// Fuera del grupo con sesion a proposito, o el enlace del correo redirigiria al
// ingreso y la propuesta llegaria con las imagenes rotas.
Route::get('/proyectos/evidencia/{evidencia}', [ProjectBoardController::class, 'evidencia'])
    ->name('proyectos.evidencia');
Route::post('/proyectos/{project}/comentar', [SolicitudDeProyectoController::class, 'comentar'])
    // Por IP, y el campus entero comparte una: ver el formulario de proyectos.
    ->middleware('throttle:60,60')
    ->name('proyectos.comentar');

// El comprobante de un pago pedido (§11), por el mismo camino que una respuesta.
Route::post('/proyectos/{project}/pagos/{payment}', [SolicitudDeProyectoController::class, 'pagar'])
    ->middleware('throttle:30,60')
    ->name('proyectos.pagar');

// El QR del banco: es para pagar, asi que se ve sin sesion. Se sirve desde el
// disco privado para que el mismo archivo vaya adjunto en los correos.
Route::get('/pagos/qr', function () {
    $ruta = Settings::qrDePagos();
    abort_unless($ruta, 404);

    return Storage::disk('local')->response($ruta, 'qr-de-pago', ['Cache-Control' => 'public, max-age=3600']);
})->name('pagos.qr');

// Verificacion publica de una habilitacion o un certificado. Sin sesion, a proposito.
Route::get('/verificar/{codigo}', [VerificationController::class, 'show'])->name('publico.verificar');

// Ingreso por codigo de un solo uso (§5). Sin contrasenas.
Route::middleware('guest')->group(function () {
    Route::get('/ingresar', [LoginCodeController::class, 'showEmailForm'])->name('login');
    /*
     * El captcha va en las tres puertas que MANDAN correo, y en la que
     * comprueba el codigo (§5).
     *
     * El limite por correo y por IP que ya habia frena a una persona
     * insistiendo; no frena a mil direcciones pidiendo cada una su primer
     * codigo, y el dano de eso no es que alguien entre —el codigo va al buzon
     * de su dueño— sino que el laboratorio manda miles de correos que nadie
     * pidio y quema su reputacion de envio.
     */
    Route::post('/ingresar', [LoginCodeController::class, 'sendCode'])
        ->middleware('captcha')
        ->name('login.send');
    Route::get('/ingresar/codigo', [LoginCodeController::class, 'showCodeForm'])->name('login.code');
    // Y aqui porque es donde se prueban codigos: seis digitos son un millon
    // de combinaciones, que para un script no es ningun numero.
    Route::post('/ingresar/codigo', [LoginCodeController::class, 'verifyCode'])
        ->middleware('captcha')
        ->name('login.verify');

    // Forzar el envio al correo aunque la cuenta use app: es la salida cuando
    // alguien pierde el telefono, y sin ella la app seria una trampa.
    Route::post('/ingresar/codigo/enviar', [LoginCodeController::class, 'reenviarPorCorreo'])
        ->middleware('captcha')
        ->name('login.code.enviar');

    // Ingreso por QR del carne digital. Se apaga desde el backoffice (§5).
    Route::get('/ingresar/carnet', [CarnetLoginController::class, 'show'])->name('carnet');
    Route::post('/ingresar/carnet', [CarnetLoginController::class, 'login'])
        ->middleware('captcha:carnet')
        ->name('carnet.login');
});

/*
 * El calendario suscribible de una persona (§8).
 *
 * Sin sesion a proposito: quien pide esta direccion es Outlook cada pocas
 * horas, y no hay donde escribir una contrasena. La direccion ES el secreto
 * —48 caracteres aleatorios— y se revoca generando otra.
 */
Route::get('/calendario/{token}.ics', [CalendarioController::class, 'suscripcion'])
    ->middleware('throttle:60,60')
    ->name('calendario.suscripcion');

Route::middleware('auth')->group(function () {
    // Panel de la persona: certifabs, reservas y carne.
    Route::get('/mi-cuenta', [AccountController::class, 'show'])->name('home');

    // Impresión y escaneo en la multifuncional del laboratorio. La misma pieza
    // que en el panel; la descarga, solo para el dueño de la solicitud.
    Route::get('/impresion', [\App\Http\Controllers\ImpresionController::class, 'index'])
        ->name('impresion');
    Route::get('/impresion/{trabajo}/descargar/{indice}', [\App\Http\Controllers\ImpresionController::class, 'descargar'])
        ->whereNumber('indice')
        ->middleware('throttle:60,1')
        ->name('impresion.descargar');

    // Lo del disco privado que el panel enseña como vista previa (§11).
    // Con sesion del backoffice, y solo de los directorios de proyectos.
    //
    // La ruta va como parametro de consulta y no en la direccion a proposito:
    // nginx sirve por su cuenta todo lo que termine en .webp, .jpg o .png, y
    // una direccion que acabara en el nombre del archivo nunca llegaria aqui.
    Route::get('/panel/archivo', [ArchivoPrivadoController::class, 'ver'])
        ->name('panel.archivo');

    // El cuadro más reciente de una cámara, para la pantalla Cámaras.
    Route::get('/panel/camaras/{numero}/foto', [\App\Http\Controllers\CamaraController::class, 'foto'])
        ->whereNumber('numero')->name('panel.camara.foto');
    Route::get('/panel/camaras/visitas/{id}', [\App\Http\Controllers\CamaraController::class, 'visita'])
        ->whereNumber('id')->name('panel.camara.visita');
    Route::get('/panel/camaras/huellas/{id}', [\App\Http\Controllers\CamaraController::class, 'huella'])
        ->whereNumber('id')->name('panel.camara.huella');

    // Los beneficios para Educación Continua, en pantalla o en PDF para enviar.
    Route::get('/panel/beneficios-educacion-continua', \App\Http\Controllers\BeneficiosEducacionContinuaController::class)
        ->name('beneficios.educacion-continua');

    // El QR de asistencia de una sesión, en una hoja para imprimir o proyectar.
    Route::get('/panel/asistencia/{session}/qr', [\App\Http\Controllers\AsistenciaController::class, 'imprimir'])
        ->name('asistencia.qr');

    // La vista previa del acuerdo de servicio, con lo escrito en el formulario.
    Route::get('/panel/acuerdo/{project}/{token}', [AcuerdoController::class, 'vista'])
        ->name('panel.acuerdo');
    // Y la del acuerdo de alianza, por el mismo camino.
    Route::get('/panel/alianza/{project}/{token}', [AcuerdoController::class, 'alianza'])
        ->name('panel.alianza');

    // La hoja de un perfil profesional, para mandarla a compras de la
    // Universidad. Con sesion y no con enlace firmado: aqui hay cedulas y
    // certificaciones bancarias, y un enlace se reenvia solo.
    Route::get('/panel/perfiles/{profile}/hoja', [PerfilesController::class, 'hoja'])
        ->name('perfiles.hoja');

    // La vista previa de un cobro: el correo con el QR, y la seccion de pago.
    Route::get('/panel/cobro/{project}/{token}', [AcuerdoController::class, 'pago'])
        ->name('panel.cobro');

    Route::post('/salir', [LoginCodeController::class, 'logout'])->name('logout');

    // Que avisos quiere recibir cada persona (§15).
    Route::post('/cuenta/avisos', [AccountController::class, 'preferencias'])->name('cuenta.avisos');

    // Quien llego a una asesoria, y quien no (§10). Sin QR: lo dice quien
    // atiende desde su cuenta, y quien pidio puede decir que no lo atendieron.
    Route::post('/asesorias/{reservation}/llego', [AsesoriaController::class, 'llego'])->name('asesoria.llego');
    Route::post('/asesorias/{reservation}/no-vino', [AsesoriaController::class, 'noVino'])->name('asesoria.no_vino');
    Route::post('/asesorias/{reservation}/no-me-atendieron', [AsesoriaController::class, 'noMeAtendieron'])->name('asesoria.no_me_atendieron');

    // Pasarle a otra persona del equipo lo que a uno le toca atender (§10).
    // Proponer no cambia nada: la reserva cambia de manos solo cuando la otra
    // persona acepta.
    Route::post('/atencion/{reservation}/pasar', [TraspasoController::class, 'proponer'])->name('traspaso.proponer');
    Route::post('/traspasos/{transfer}/aceptar', [TraspasoController::class, 'aceptar'])->name('traspaso.aceptar');
    Route::post('/traspasos/{transfer}/rechazar', [TraspasoController::class, 'rechazar'])->name('traspaso.rechazar');
    Route::post('/traspasos/{transfer}/retirar', [TraspasoController::class, 'retirar'])->name('traspaso.retirar');

    // Vincular el carne a la cuenta: se hace una vez, ya autenticado.
    Route::post('/cuenta/carnet', [CarnetLoginController::class, 'link'])->name('carnet.link');

    // La foto de la persona: la sube y la quita cada quien desde Mi cuenta.
    Route::post('/cuenta/foto', [AccountController::class, 'foto'])->name('cuenta.foto');
    Route::post('/cuenta/foto/quitar', [AccountController::class, 'quitarFoto'])->name('cuenta.foto.quitar');
    // Editar perfil: la foto, el nombre, el calendario, como entra, los avisos y el carne.
    Route::get('/cuenta/perfil', [AccountController::class, 'perfil'])->name('cuenta.perfil');
    Route::post('/cuenta/perfil', [AccountController::class, 'guardarPerfil'])->name('cuenta.perfil.guardar');

    // La app de autenticacion, para cualquiera: deja de depender del correo.
    Route::get('/cuenta/app', [TwoFactorController::class, 'miApp'])->name('cuenta.app');
    Route::post('/cuenta/app/activar', [TwoFactorController::class, 'activarMiApp'])->name('cuenta.app.activar');
    Route::post('/cuenta/app/desactivar', [TwoFactorController::class, 'desactivarMiApp'])->name('cuenta.app.desactivar');

    // Segundo factor para el backoffice (§16).
    Route::get('/segundo-factor/configurar', [TwoFactorController::class, 'configurar'])->name('dosfactores.configurar');
    Route::post('/segundo-factor/activar', [TwoFactorController::class, 'activar'])->name('dosfactores.activar');
    Route::get('/segundo-factor', [TwoFactorController::class, 'verificar'])->name('dosfactores.verificar');
    Route::post('/segundo-factor', [TwoFactorController::class, 'comprobar'])->name('dosfactores.comprobar');

    // Reservas (§10)
    // El catálogo viejo ya no existe: Reservas, en el sitio, es por donde se
    // entra a reservar. La dirección se queda para los enlaces guardados.
    Route::redirect('/reservar', '/reservas')->name('reservas.index');
    // Varias herramientas de una vez. Antes que /reservar/{asset}, o
    // «herramientas» se leeria como el id de un equipo.
    Route::get('/reservar/herramientas', [PrestamoDeHerramientasController::class, 'create'])->middleware(\App\Http\Middleware\ReservasAbiertas::class)->name('reservas.herramientas');
    Route::post('/reservar/herramientas', [PrestamoDeHerramientasController::class, 'store'])->name('reservas.herramientas.store');
    Route::get('/reservar/{asset}', [ReservationController::class, 'show'])->middleware(\App\Http\Middleware\ReservasAbiertas::class)->name('reservas.show');
    Route::get('/reservar/{asset}/cotizar', [ReservationController::class, 'cotizar'])->name('reservas.cotizar');
    Route::post('/reservar/{asset}', [ReservationController::class, 'store'])->name('reservas.store');
    Route::post('/reservas/{reservation}/cancelar', [ReservationController::class, 'cancel'])->name('reservas.cancel');
    // Cambiar cuantas personas van a un espacio, sin cancelar y volver a pedir.
    Route::post('/reservas/{reservation}/personas', [ReservationController::class, 'personas'])->name('reservas.personas');

    // Llevarse una reserva al calendario propio: un archivo suelto, que es una
    // foto. Para que se mantenga al dia esta la suscripcion.
    Route::get('/reservas/{reservation}/calendario.ics', [CalendarioController::class, 'reserva'])
        ->name('calendario.reserva');
    Route::post('/calendario/suscribirme', [CalendarioController::class, 'suscribirme'])
        ->name('calendario.suscribirme');

    // El calendario de fuera: lo que ya tiene esa persona y no puede chocar
    // con una asesoria.
    Route::post('/calendario/mi-agenda', [CalendarioController::class, 'agendaExterna'])
        ->name('calendario.agenda');
    Route::post('/calendario/comprobar', [CalendarioController::class, 'comprobar'])
        ->middleware('throttle:10,1')
        ->name('calendario.comprobar');

    // Lista de espera: apuntarse a un equipo lleno y salirse (§10).
    Route::post('/reservar/{asset}/esperar', [ReservationController::class, 'esperar'])->name('reservas.esperar');

    // Preguntar y responder (§20).
    Route::get('/preguntas/nueva', [PreguntaController::class, 'create'])->name('preguntas.create');
    Route::post('/preguntas', [PreguntaController::class, 'store'])->name('preguntas.store');
    Route::post('/preguntas/{question}/responder', [PreguntaController::class, 'responder'])->name('preguntas.responder');
    Route::post('/preguntas/{question}/sugerir', [PreguntaController::class, 'sugerir'])->name('preguntas.sugerir');

    // Espacios: se reserva la sala y dentro se toman las herramientas (§7).
    Route::get('/espacios', [EspacioController::class, 'index'])->name('espacios.index');
    Route::get('/espacios/{space}', [EspacioController::class, 'show'])->middleware(\App\Http\Middleware\ReservasAbiertas::class)->name('espacios.show');
    // Lo que le espera a la reserva antes de enviarla: la pantalla lo pregunta
    // mientras se elige la hora, para advertir antes y no despues.
    Route::get('/espacios/{space}/jornada', [EspacioController::class, 'jornada'])->name('espacios.jornada');
    Route::post('/espacios/{space}', [EspacioController::class, 'store'])->name('espacios.store');

    // Asesoria: la salida para quien todavia no tiene el certifab (§10).
    //
    // Y la general de un area, para quien llega con «quiero imprimir esto en
    // 3D» y todavia no sabe si le toca la Prusa o la de resina: elegir la
    // maquina es parte de lo que viene a consultar. Va antes que la de {asset}
    // para que «area» no se lea como el codigo de un equipo.
    Route::get('/asesoria/area/{area}', [AsesoriaController::class, 'showArea'])->middleware(\App\Http\Middleware\ReservasAbiertas::class)->name('asesoria.area.show');
    Route::post('/asesoria/area/{area}', [AsesoriaController::class, 'storeArea'])->name('asesoria.area.store');

    Route::get('/asesoria/{asset}', [AsesoriaController::class, 'show'])->middleware(\App\Http\Middleware\ReservasAbiertas::class)->name('asesoria.show');
    Route::post('/asesoria/{asset}', [AsesoriaController::class, 'store'])->name('asesoria.store');
    Route::post('/espera/{entry}/salir', [ReservationController::class, 'salirDeEspera'])->name('reservas.espera.salir');

    // Escaneo del QR pegado en la maquina. La ruta es corta a proposito: cabe
    // en una etiqueta pequena y se lee bien desde el telefono.
    // Abrir la camara desde la propia reserva, sin salir de la aplicacion.
    // El QR sigue siendo la prueba de que se esta delante de la maquina; lo
    // unico que cambia es que no hay que ir a buscar la camara del telefono.
    Route::get('/escanear', [ScanController::class, 'camara'])->name('escaneo.camara');

    Route::get('/e/{token}', [ScanController::class, 'show'])->name('escaneo.equipo');
    Route::post('/e/reserva/{reservation}/llegada', [ScanController::class, 'checkIn'])->name('escaneo.checkin');
    Route::post('/e/reserva/{reservation}/salida', [ScanController::class, 'checkOut'])->name('escaneo.checkout');
    Route::post('/e/{token}/falla', [ScanController::class, 'reportarFalla'])->name('escaneo.falla');
    Route::post('/e/{token}/mantenimiento', [ScanController::class, 'mandarAMantenimiento'])->name('escaneo.mantenimiento');

    // Inventario ciclico: se escanea el QR de una ubicacion (§7).
    Route::get('/u/{token}', [InventoryController::class, 'show'])->name('inventario.ubicacion');
    Route::post('/u/equipo/{asset}', [InventoryController::class, 'registrar'])->name('inventario.registrar');

    // Inscribirse exige sesion: un cupo se le asigna a alguien concreto (§9).
    // El curso, paso a paso: la teoria se lee, el examen se corrige solo, y la
    // practica la firma alguien delante de la maquina desde el backoffice.
    Route::get('/formacion/mi/{enrollment}/teoria/{numero?}', [TrainingController::class, 'teoria'])->name('formacion.teoria');
    Route::get('/formacion/mi/{enrollment}/examen', [TrainingController::class, 'examen'])->name('formacion.examen');
    Route::post('/formacion/mi/{enrollment}/examen', [TrainingController::class, 'calificar'])
        ->middleware('throttle:20,60')
        ->name('formacion.calificar');

    // La prueba practica se pide como una asesoria: las horas en que alguien
    // del area puede verla, y el sistema elige a quien le toca (§9).
    Route::get('/formacion/mi/{enrollment}/practica', [TrainingController::class, 'practica'])->name('formacion.practica');
    Route::post('/formacion/mi/{enrollment}/practica', [TrainingController::class, 'agendarPractica'])->name('formacion.practica.agendar');

    Route::post('/formacion/{edition}/inscribirme', [TrainingController::class, 'inscribir'])->name('formacion.inscribir');
    Route::post('/formacion/inscripcion/{enrollment}/retirar', [TrainingController::class, 'retirar'])->name('formacion.retirar');

    // Encargos: pedir un trabajo hecho por el equipo y aceptar su cotizacion (§14).

    // Banco de contenido (§21): se graba con el telefono y se sube en el mismo
    // minuto. Exige cuenta -el material queda atribuido a quien lo grabo- pero
    // no rol de backoffice: documentar lo hace quien esta delante de la maquina.
    Route::get('/contenido', [ContenidoController::class, 'index'])->name('contenido.index');
    // Una petición por archivo: un lote de cien fotos son cien peticiones.
    Route::post('/contenido', [ContenidoController::class, 'store'])
        ->middleware('throttle:300,60')
        ->name('contenido.store');
    Route::get('/contenido/{contenido}/archivo', [ContenidoController::class, 'archivo'])->name('contenido.archivo');

    // El QR de un enlace corto, en vectorial y para descargar.
    //
    // La direccion no acaba en «.svg» a proposito: nginx sirve lo que acabe en
    // extension de estatico desde el disco, sin despertar a PHP, y el archivo
    // no llegaria nunca. El nombre del fichero lo pone la cabecera.
    Route::get('/enlaces/{shortLink}/codigo', [EnlaceCortoController::class, 'descargar'])
        ->name('enlaces.codigo');

    // El plano de un piso, en boceto o tal cual, para ubicar las pantallas.
    Route::get('/pisos/{piso}/plano-{version}.webp', \App\Http\Controllers\PlanoController::class)
        ->whereNumber('piso')->whereIn('version', ['boceto', 'foto'])->name('pisos.plano');

    // La foto del panel de LEDs para su vista en vivo (sin caché).
    Route::get('/paneles-led/{panel}/vista.png', [\App\Http\Controllers\Api\PanelLedController::class, 'foto'])
        ->whereNumber('panel')->name('paneles-led.foto');

    // Hoja de etiquetas QR para imprimir (§7).
    Route::get('/etiquetas', [LabelController::class, 'index'])->name('etiquetas');

    // Tablero de un proyecto: Kanban y Gantt sobre la misma tabla (§11).
    // El cronograma general: todos los proyectos superpuestos (§11).
    Route::get('/proyectos/cronograma', [ProjectBoardController::class, 'cronogramaGeneral'])->name('proyectos.cronograma');
    Route::get('/proyectos/{project}/tablero', [ProjectBoardController::class, 'show'])->name('proyectos.tablero');
    Route::post('/proyectos/tarea/{task}/mover', [ProjectBoardController::class, 'moverTarea'])->name('proyectos.tarea.mover');

    // El informe de cierre que se le entrega a la Universidad (§17).
    Route::get('/informes/cierre', [ReportController::class, 'cierre'])->name('informes.cierre');

    // El ADF-404-f4 de horas extras, tal como se generó (§5).
    Route::get('/nomina/reportes/{reporte}/descargar', [\App\Http\Controllers\ReporteDeExtrasController::class, 'descargar'])
        ->name('nomina.reporte.descargar');

    // La requisición que se le entrega al área de compras de la Universidad (§13).
    Route::get('/compras/{purchaseRequest}/requisicion', [PurchaseRequestController::class, 'show'])
        ->name('compras.requisicion');
    Route::get('/compras/{purchaseRequest}/requisicion.pdf', [PurchaseRequestController::class, 'pdf'])
        ->name('compras.requisicion.pdf');
    Route::get('/compras/{purchaseRequest}/requisicion.xlsx', [PurchaseRequestController::class, 'excel'])
        ->name('compras.requisicion.excel');
    Route::get('/compras/{purchaseRequest}/cotizacion', [PurchaseRequestController::class, 'cotizacion'])
        ->name('compras.cotizacion');
    Route::post('/compras/{purchaseRequest}/firmar', [PurchaseRequestController::class, 'firmar'])
        ->name('compras.firmar');

    // Spotify como música de fondo del Parlante: conectar la cuenta y el acceso del reproductor.
    Route::get('/parlante/spotify/conectar', [\App\Http\Controllers\SpotifyDelParlanteController::class, 'conectar'])->name('parlante.spotify.conectar');
    Route::get('/parlante/spotify/vuelta', [\App\Http\Controllers\SpotifyDelParlanteController::class, 'vuelta'])->name('parlante.spotify.vuelta');
    Route::get('/parlante/spotify/acceso', [\App\Http\Controllers\SpotifyDelParlanteController::class, 'acceso'])->name('parlante.spotify.acceso');

    // Las cifras de una página del sitio, para el cliente que la pidió.
    Route::get('/paginas/{pagina}/metricas', [\App\Http\Controllers\MetricasDePaginaController::class, 'ver'])->name('paginas.metricas');
    Route::get('/paginas/{pagina}/metricas.pdf', [\App\Http\Controllers\MetricasDePaginaController::class, 'pdf'])->name('paginas.metricas.pdf');

    // La rocola: cualquiera con FabCoins pone una canción en el Parlante.
    Route::get('/rocola', [\App\Http\Controllers\RocolaController::class, 'show'])->name('rocola');
    Route::get('/rocola/estado', [\App\Http\Controllers\RocolaController::class, 'estado'])->name('rocola.estado');
    Route::post('/rocola', [\App\Http\Controllers\RocolaController::class, 'pedir'])->middleware('throttle:20,1')->name('rocola.pedir');

    // Los formatos del sistema de calidad (ISO 9001, proceso INV-200), para el equipo.
    Route::get('/activos/{asset}/hoja-de-vida', [\App\Http\Controllers\CalidadController::class, 'hojaDeVida'])->name('activos.hoja-de-vida');
    Route::get('/actas/{acta}/baja', [\App\Http\Controllers\CalidadController::class, 'actaDeBaja'])->name('actas.baja');
    Route::get('/ordenes/{orden}/informe.pdf', [\App\Http\Controllers\CalidadController::class, 'informeDeRevision'])->name('ordenes.informe');

    // El acta de movimiento de activos (formato FRF-207-f7), para el equipo (§8).
    Route::get('/actas/{acta}/formato', [\App\Http\Controllers\ActaController::class, 'ver'])->name('actas.ver');
    Route::get('/actas/{acta}/formato.pdf', [\App\Http\Controllers\ActaController::class, 'pdf'])->name('actas.pdf');

    // Y su devolución: lo que volvió, en qué estado, firmado por quien lo recibe.
    Route::get('/actas/{acta}/devolucion', [\App\Http\Controllers\ActaController::class, 'devolver'])->name('actas.devolver');
    Route::post('/actas/{acta}/devolucion', [\App\Http\Controllers\ActaController::class, 'guardarDevolucion'])->name('actas.devolver.guardar');
    Route::get('/actas/devoluciones/{devolucion}', [\App\Http\Controllers\ActaController::class, 'verDevolucion'])->name('actas.devolucion.ver');
    Route::get('/actas/devoluciones/{devolucion}/pdf', [\App\Http\Controllers\ActaController::class, 'pdfDevolucion'])->name('actas.devolucion.pdf');
    Route::post('/actas/devoluciones/{devolucion}/enviar', [\App\Http\Controllers\ActaController::class, 'enviarDevolucion'])->name('actas.devolucion.enviar');
});

/*
 * Firmar un acta de movimiento de activos (§8).
 *
 * Sin sesión: el enlace le llega por correo a quien entrega y a quien recibe.
 * Es largo, aleatorio y de un solo uso práctico: abre esa acta y deja firmarla
 * una vez. Quien recibe un equipo no debería tener que entrar al sistema para
 * firmar que lo recibió.
 */
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/actas/firmar/{token}', [\App\Http\Controllers\ActaController::class, 'firmar'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('actas.firmar');
    Route::post('/actas/firmar/{token}', [\App\Http\Controllers\ActaController::class, 'guardarFirma'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('actas.firmar.guardar');

    // Lo mismo para el reporte de horas extras: quien lo genera y quien coordina (§5).
    Route::get('/nomina/firmar/{token}', [\App\Http\Controllers\ReporteDeExtrasController::class, 'firmar'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('nomina.firmar');
    Route::post('/nomina/firmar/{token}', [\App\Http\Controllers\ReporteDeExtrasController::class, 'guardarFirma'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('nomina.firmar.guardar');
    Route::get('/nomina/firmar/{token}/archivo', [\App\Http\Controllers\ReporteDeExtrasController::class, 'archivo'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('nomina.firmar.archivo');
});

/*
 * La requisición compartida con compras (§13).
 *
 * Sin sesión: quien la recibe en el área de compras no tiene cuenta en fabOS.
 * Lleva proveedores y precios, así que no es pública por defecto: el enlace
 * existe solo cuando alguien decidió compartir esa solicitud, es largo y
 * aleatorio, y se revoca desde el panel. El mismo enlace deja bajar el PDF.
 */
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/compras/compartida/{token}', [PurchaseRequestController::class, 'compartida'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('compras.compartida');
    Route::get('/compras/compartida/{token}/pdf', [PurchaseRequestController::class, 'compartidaPdf'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('compras.compartida.pdf');
    Route::get('/compras/compartida/{token}/excel', [PurchaseRequestController::class, 'compartidaExcel'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('compras.compartida.excel');
    Route::get('/compras/compartida/{token}/cotizacion', [PurchaseRequestController::class, 'compartidaCotizacion'])
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('compras.compartida.cotizacion');
});

/*
 * Recorridos gamificados (§7): el celular del equipo, los QR de las estaciones
 * y el tablero. Sin sesión: los visitantes juegan sin cuenta, y el celular se
 * identifica con el enlace de su equipo.
 */
Route::middleware('throttle:120,1')->prefix('juego')->name('juego.')->group(function () {
    Route::get('/', [\App\Http\Controllers\JuegoController::class, 'unirse'])->name('unirse');
    Route::post('/', [\App\Http\Controllers\JuegoController::class, 'entrar'])->name('entrar');
    Route::get('/e/{token}', [\App\Http\Controllers\JuegoController::class, 'equipo'])
        ->where('token', '[A-Za-z0-9]{40}')->name('equipo');
    Route::get('/q/{codigo}', [\App\Http\Controllers\JuegoController::class, 'qr'])
        ->where('codigo', '[a-z0-9]{6,12}')->name('qr');
    Route::get('/inscribir/{codigo}', [\App\Http\Controllers\JuegoController::class, 'inscripcion'])
        ->where('codigo', '[a-z0-9]{6,12}')->name('inscribir');
    Route::post('/inscribir/{codigo}', [\App\Http\Controllers\JuegoController::class, 'inscribir'])
        ->where('codigo', '[a-z0-9]{6,12}')->middleware('throttle:30,1')->name('inscribirse');
    Route::get('/tablero/{codigo}', [\App\Http\Controllers\JuegoController::class, 'tablero'])
        ->where('codigo', '[a-z0-9]{6,12}')->name('tablero');
    Route::get('/visor/{equipo}', [\App\Http\Controllers\JuegoController::class, 'visor'])
        ->middleware('auth')->name('visor');
});

// El reporte del recorrido, para quien lo solicitó: sin sesión, con su enlace.
Route::get('/recorridos/reporte/{token}', [\App\Http\Controllers\JuegoController::class, 'reporte'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('recorridos.reporte');

// Lo que se imprime para un recorrido: los QR de las estaciones y los equipos.
Route::middleware('auth')->prefix('recorridos')->name('recorridos.')->group(function () {
    Route::get('/circuitos/{circuito}/qr', [\App\Http\Controllers\RecorridoImpresionController::class, 'qr'])->name('qr');
    Route::get('/partidas/{partida}/equipos', [\App\Http\Controllers\RecorridoImpresionController::class, 'equipos'])->name('equipos');
});

// Las miniaturas de Activo IA: con sesión y con el enlace firmado que arma la
// página, y solo de su carpeta. Antes iban en base64 dentro de la página.
Route::get('/activo-ia/foto/{ruta}', function (string $ruta) {
    abort_unless(str_starts_with($ruta, 'activo-ia/') && ! str_contains($ruta, '..')
        && Storage::disk('local')->exists($ruta), 404);

    return Storage::disk('local')->response($ruta, null, ['Cache-Control' => 'private, max-age=86400']);
})->where('ruta', '.*')->middleware(['auth', 'signed:relative'])->name('activo-ia.foto');

// Los salones con pantalla e-paper: a esto lleva el QR de la pantalla. Marcar
// llegada pide la cuenta (nadie marca por otro); una novedad la reporta
// cualquiera, con captcha porque manda correo.
Route::prefix('salon/{codigo}')->name('salon.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SalonController::class, 'show'])->name('show');
    Route::middleware('auth')->group(function () {
        Route::get('/llegada', [\App\Http\Controllers\SalonController::class, 'llegada'])->name('llegada');
        Route::post('/llegada', [\App\Http\Controllers\SalonController::class, 'marcarLlegada'])
            ->middleware('throttle:60,60')->name('llegada.store');
    });
    Route::post('/novedad', [\App\Http\Controllers\SalonController::class, 'novedad'])
        ->middleware(['throttle:40,60', 'captcha:descripcion'])->name('novedad');
});

// La ficha de una pregunta va al final: si fuera antes, /preguntas/nueva
// se interpretaria como el slug de una pregunta llamada «nueva».
Route::get('/preguntas/{question:slug}', [PreguntaController::class, 'show'])->name('preguntas.show');

// Panal Rítmico (juego de ritmo para las Quest): rutas propias, apagadas por defecto.
if (config('panal-ritmico.activo')) {
    require __DIR__ . '/panal-ritmico.php';
}

// Las versiones de firmware subidas desde el panel: misma dirección que las
// compiladas (que están en public/ y las sirve el servidor web sin llegar aquí).
Route::get('/firmware/pantalla/{version}/{archivo}', function (string $version, string $archivo) {
    $carpeta = \App\Models\Iot\Pantalla::carpetaDeFirmware($version);

    abort_unless($carpeta && is_file("$carpeta/$archivo"), 404);

    return response()->file("$carpeta/$archivo", ['Content-Type' => 'application/octet-stream']);
})->where(['version' => '\d+(\.\d+)+', 'archivo' => '(programa|bootloader|particiones|boot_app0)\.bin']);
