<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Laboratorio
    |--------------------------------------------------------------------------
    | fabOS esta pensado para poder desplegarse en otros Fab Labs (§3). Nada
    | especifico de la EAN va incrustado en el codigo: vive aqui.
    */
    /*
    | A dónde llega lo que se responde a un aviso cuando no hay nadie asignado,
    | y en copia cuando sí. Los avisos salen de una dirección que nadie lee.
    */
    'correo' => [
        'responder_a' => env('FABOS_RESPONDER_A', 'os@fablabean.com'),
    ],

    'lab' => [
        // En versales porque así está dibujado el logo: el nombre escrito y la
        // marca contando cosas distintas en la misma pantalla es lo que hace
        // que una marca se vea descuidada sin que nadie sepa señalar por qué.
        'name' => env('LAB_NAME', 'FABLAB EAN'),
        'short_name' => env('LAB_SHORT_NAME', 'FABLAB EAN'),

        // A quien pertenece y donde queda. Aparecen en la portada, en el pie y
        // en los documentos que salen del sistema. Otro laboratorio de la red
        // cambia estas tres lineas y el sitio deja de hablar de la EAN.
        'institution' => env('LAB_INSTITUTION', 'Universidad EAN'),
        'city' => env('LAB_CITY', 'Bogotá, Colombia'),
        'tagline' => env('LAB_TAGLINE', 'Laboratorio de fabricación digital'),

        // Red a la que pertenece. Vacio si no pertenece a ninguna.
        'network' => env('LAB_NETWORK', 'Fab Foundation'),

        // De quien depende dentro de la institucion, dicho como sigue al nombre
        // en el pie: «FABLAB EAN, una Coordinacion de la Gerencia de ...».
        // Vacio si no hace falta decirlo.
        'affiliation' => env('LAB_AFFILIATION'),

        // Zona horaria de operacion. La app guarda todo en UTC y muestra en esta.
        'timezone' => env('LAB_TIMEZONE', 'America/Bogota'),

        // Marca. Por defecto se usa el SVG de fabOS, que hereda el color del
        // tema. Para poner el logo del laboratorio basta reemplazar el archivo
        // o apuntar LAB_LOGO a otra ruta dentro de public/.
        'logo' => env('LAB_LOGO', 'img/fablabean.png'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Vitrina publica
    |--------------------------------------------------------------------------
    | Una cifra pequena resta en vez de sumar: «1 persona habilitada» comunica
    | lo contrario de lo que se quiere. El dato aparece solo cuando ya cuenta
    | una historia, y hasta entonces se calla.
    */
    'showcase' => [
        'min_personas' => (int) env('PUBLIC_MIN_PERSONAS', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Banner de la portada
    |--------------------------------------------------------------------------
    | SEMILLA, no la fuente. El banner se edita desde el panel, en
    | *Comunicaciones -> Banner de la portada*: estas laminas se copian a la
    | tabla `banners` al migrar, y desde entonces manda lo que se edite alli.
    |
    | Se conservan por dos razones: una instalacion nueva arranca con una
    | portada que ya dice algo, y si algun dia no queda ninguna lamina vigente
    | -todas caducadas, todas apagadas- se vuelven a enseñar estas. Una portada
    | que de pronto no dice que es este sitio seria peor que una lamina vieja.
    |
    | `titulo` admite <em> para resaltar; en el editor eso se escribe con
    | *asteriscos*, y al sembrar se convierte.
    */
    'hero' => [
        [
            // Sin rotulo: la primera lamina se presenta con la identidad del
            // laboratorio, que se lee de fabos.lab al dibujar la pagina.
            'rotulo' => null,
            'titulo' => 'Aquí se fabrica lo que <em>todavía no existe</em>',
            'texto' => 'Impresión 3D, corte láser, fresado CNC, electrónica, taller, robótica y realidad virtual. Abierto a estudiantes, docentes y empresas.',
            'imagen' => 'img/hero/fabricacion.svg',
        ],
        [
            'rotulo' => 'Reservas',
            'titulo' => 'Cada máquina, <em>con su agenda</em>',
            'texto' => 'Mira qué está libre ahora mismo, reserva desde el teléfono y registra tu llegada escaneando el QR de la máquina.',
            'imagen' => 'img/hero/reservas.svg',
        ],
        [
            'rotulo' => 'Formación',
            'titulo' => 'De <em>bit</em> a <em>tera</em>, hasta Fab Academy',
            'texto' => 'Los cursos habilitan las máquinas que enseñan y dejan un certificado que cualquiera puede verificar. Somos el único laboratorio acreditado en Colombia.',
            'imagen' => 'img/hero/formacion.svg',
        ],
        [
            'rotulo' => 'Habilitaciones',
            'titulo' => 'Nadie usa una máquina <em>sin saber usarla</em>',
            'texto' => 'Los certifabs dicen quién puede operar qué y en qué condiciones. Si aún no puedes, el sistema te dice exactamente qué te falta.',
            'imagen' => 'img/hero/comunidad.svg',
        ],
        [
            'rotulo' => 'Tienda y encargos',
            'titulo' => 'Insumos, y trabajos <em>hechos por el equipo</em>',
            'texto' => 'Compra material al detal o encarga un trabajo: lo cotizamos antes de producir y te avisamos cuando esté listo.',
            'imagen' => 'img/hero/tienda.svg',
        ],
        [
            'rotulo' => 'Proyectos',
            'titulo' => 'De la idea <em>al acta de cierre</em>',
            'texto' => 'Acompañamos proyectos de la Universidad y de empresas, con cronograma, equipo a cargo y todo lo acordado por escrito.',
            'imagen' => 'img/hero/proyectos.svg',
        ],
    ],

    'currency' => [
        'code' => env('LAB_CURRENCY_CODE', 'FBC'),
        'name' => env('LAB_CURRENCY_NAME', 'FabCoin'),
        // 1 FabCoin = 100 unidades menores. Todo el libro contable usa enteros.
        'minor_units' => 100,

        // Cuantos pesos vale un FabCoin. Es un SUPUESTO administrable, y hace
        // falta para dos cosas: convertir una recarga en dinero real a saldo, y
        // ponerle precio en la tienda a un insumo del que solo se conoce su
        // costo de compra. Sin una tasa, cada insumo habria que tarifarlo a mano.
        'peso_rate' => (int) env('LAB_FABCOIN_PESOS', 1000),

        // Margen sobre el costo con el que se vende un insumo en la tienda.
        // Cubre desperdicio, manejo y el hecho de que se vende al detal lo que
        // se compra al por mayor.
        'retail_margin' => (float) env('LAB_RETAIL_MARGIN', 0.30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dinero real
    |--------------------------------------------------------------------------
    | El presupuesto y las compras NO se manejan en FabCoins: se hablan con el
    | area de compras de la Universidad, en pesos. Se guardan en pesos enteros
    | porque en Colombia los centavos no se usan y arrastrarlos solo produce
    | totales que no cuadran con la orden de compra real.
    */
    'money' => [
        'code' => env('LAB_MONEY_CODE', 'COP'),
        'symbol' => env('LAB_MONEY_SYMBOL', '$'),
        // Impuesto sobre las compras, para estimar el total con el que compras
        // trabaja. Es un supuesto administrable, no una verdad del sistema.
        'tax_rate' => (float) env('LAB_TAX_RATE', 0.19),

        // Pesos por dolar que se propone al abrir una compra en dolares. Es
        // un SUPUESTO: la TRM cambia a diario y quien pide la corrige. Sirve
        // para no dejar el campo en blanco.
        'usd_rate' => (float) env('LAB_USD_RATE', 4100),

        // Costo por hora de trabajo del equipo, para costear proyectos. NO es
        // el sueldo de nadie: es una tarifa de referencia del laboratorio, que
        // se congela en cada registro para que subirla no reescriba el costo de
        // los proyectos ya cerrados. Es un SUPUESTO pendiente de decision.
        'hourly_cost' => (int) env('LAB_HOURLY_COST', 45000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Identidad
    |--------------------------------------------------------------------------
    | El dominio de identidad NO es el dominio de envio: los usuarios se
    | identifican con su correo institucional aunque el correo salga por
    | del laboratorio (§5).
    */
    'identity' => [
        'institutional_domain' => env('INSTITUTIONAL_EMAIL_DOMAIN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuanto dura lo que se demostro al entrar
    |--------------------------------------------------------------------------
    |
    | La sesion dura lo que diga SESSION_LIFETIME (un mes). El codigo de la
    | app de autenticacion, que el panel exige a quien administra, se
    | recuerda estos dias en el navegador: se pide como mucho una vez por
    | semana, o antes si la persona sale.
    */
    'sesion' => [
        'dias_segundo_factor' => (int) env('SEGUNDO_FACTOR_DIAS', 7),

        // Solo para probar en el propio computador (APP_ENV=local): con
        // SEGUNDO_FACTOR_EN_LOCAL=false el panel no pide la app de
        // autenticación. En cualquier otro entorno se ignora: un servidor
        // no se puede quedar sin segundo factor por un .env mal copiado.
        'segundo_factor_en_local' => (bool) env('SEGUNDO_FACTOR_EN_LOCAL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Codigo de un solo uso (OTP)
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Asesorias
    |--------------------------------------------------------------------------
    | La puerta para quien todavia no tiene el certifab (§10). La duracion es
    | corta a proposito: una asesoria ocupa a alguien del equipo, y bloques
    | largos vacian la agenda del laboratorio.
    */
    /*
    |--------------------------------------------------------------------------
    | Borradores de respuesta con IA
    |--------------------------------------------------------------------------
    | Solo BORRADORES: nada se publica sin que una persona lo apruebe (§20).
    |
    | La IA ve el catalogo —equipos, insumos, espacios— y nada mas. Ni personas,
    | ni reservas, ni saldos: mandar datos personales a un servicio externo es
    | tratamiento de datos, y para responder que resina sirve para moldes no
    | hace falta saber quien reservo que.
    |
    | `max_por_dia` no es tacaneria: es el freno que evita que un fallo en bucle
    | o una racha de spam se conviertan en una factura.
    */
    /*
     * La parrilla de redes (§21).
     *
     * `redactor` es la clase que escribe los borradores de las sugerencias.
     * Para conectar la IA propia del laboratorio basta una clase que cumpla
     * App\Services\Redes\Redactor y ponerla aquí (o en REDES_REDACTOR).
     */
    'redes' => [
        'redactor' => env('REDES_REDACTOR', \App\Services\Redes\RedactorConPlantillas::class),
    ],

    'ia' => [
        'activa' => (bool) env('IA_ACTIVA', true),
        'clave' => env('ANTHROPIC_API_KEY'),
        'modelo' => env('IA_MODELO', 'claude-sonnet-5'),
        'max_tokens' => (int) env('IA_MAX_TOKENS', 900),
        'max_por_dia' => (int) env('IA_MAX_POR_DIA', 50),
        'timeout' => (int) env('IA_TIMEOUT', 45),
    ],

    /*
     * Activo IA: el asistente que lee fotos y propone cambios al inventario.
     *
     * Usa la misma clave que el resto de la IA (ANTHROPIC_API_KEY) pero su
     * propio modelo, tope y tiempo: lee fotografías y consulta el inventario
     * varias veces por mensaje, así que gasta más que un borrador de texto y
     * conviene poder frenarlo por separado.
     *
     * El modelo NUNCA escribe en la base: propone, y una persona confirma.
     */
    'asistente_inventario' => [
        'activa' => (bool) env('IA_INVENTARIO_ACTIVA', true),
        // El mismo modelo que el resto de la IA de texto, salvo que se pida otro.
        'modelo' => env('IA_INVENTARIO_MODELO', env('IA_MODELO', 'claude-sonnet-5')),
        // low | medium | high: cuánto piensa antes de contestar.
        'esfuerzo' => env('IA_INVENTARIO_ESFUERZO', 'medium'),
        'max_tokens' => (int) env('IA_INVENTARIO_MAX_TOKENS', 16000),
        'max_por_dia' => (int) env('IA_INVENTARIO_MAX_POR_DIA', 100),
        'timeout' => (int) env('IA_INVENTARIO_TIMEOUT', 120),
    ],

    /*
     * El servidor de IA del FabLab: reconoce objetos por foto (§ Activo IA).
     *
     * Recibe la foto y devuelve su huella —1152 números— y una propuesta de
     * qué es. No guarda nada: fotos, huellas e inventario viven aquí. Como
     * corre dentro del laboratorio, las fotos no salen a internet.
     *
     * Desde la red del FabLab no pide clave. Desde fuera se usa
     * https://ia.fablabean.com con FABLAB_IA_CLAVE. Si el contenedor no
     * resuelve el nombre .local, poner la IP del servidor (cambia: preguntarla).
     */
    /*
     * Pantallas e-paper de los salones (IoT). Las novedades que se reportan
     * desde el QR van a los correos de cada pantalla; si una no tiene, a este.
     */
    'pantallas' => [
        'correo_novedades' => env('PANTALLAS_CORREO_NOVEDADES'),
        // El wifi que sale ya escrito al instalar una pantalla por USB.
        'wifi_red' => env('PANTALLAS_WIFI_RED'),
        'wifi_clave' => env('PANTALLAS_WIFI_CLAVE'),
    ],

    /*
     * Sensores LoRaWAN por The Things Network (docs/IOT-TTN.md). La clave va en
     * el webhook de TTN como encabezado «Authorization: Bearer <clave>».
     */
    'iot' => [
        'ttn_clave' => env('TTN_WEBHOOK_CLAVE'),
    ],

    /*
     * Impresión y escaneo: la multifuncional del laboratorio (HP Deskjet 4640),
     * por Wi-Fi en la misma red que el servidor. fabOS le habla directo:
     * imprime por IPP, escanea por eSCL y lee su estado por LEDM. Sin drivers.
     *
     * La IP va en el .env y no aquí: es de la red del laboratorio. Conviene
     * fijarla en el router (reserva DHCP) para que no cambie.
     */
    'impresora' => [
        'activa' => (bool) env('IMPRESORA_ACTIVA', false),
        'ip' => env('IMPRESORA_IP'),
        'nombre' => env('IMPRESORA_NOMBRE', 'HP Deskjet 4640'),
        // Tamaño máximo de lo que se sube para imprimir, en MB.
        'max_mb' => (int) env('IMPRESORA_MAX_MB', 25),
        // Segundos sin avance antes de dar un trabajo por perdido.
        'tiempo_limite' => (int) env('IMPRESORA_TIEMPO_LIMITE', 300),
        // Horas que se guardan los escaneos para que su dueño los descargue.
        // Después se borran: el laboratorio no se queda con los documentos
        // de nadie. En el registro del equipo queda solo quién, cuándo y cuántas hojas.
        'horas_archivos' => max(1, (int) env('IMPRESORA_HORAS_ARCHIVOS', 24)),
    ],

    /*
     * Presentaciones en vivo: módulos que siguen al profesor (la agenda) y
     * dejan votar a quien los tiene abiertos. Cada sala dice qué preguntas
     * tiene y cuántas opciones lleva cada una; los textos van en el HTML.
     */
    'envivo' => [
        'almacen' => env('ENVIVO_CACHE', 'redis'),
        'salas' => [
            'agentic-dia-1' => [
                'titulo' => 'Bootcamp AGENTIC · Día 1',
                'zona' => 'agentic',
                'modulo' => 'dia-1',
                'preguntas' => ['chat' => 3, 'editor' => 3, 'api' => 3, 'escalon' => 4],
                // El bloque 2: cada quien publica su proyecto en un minuto.
                'muro' => true,
            ],
            // Sin votos ni muro: la agenda y seguir a quien presenta.
            'agentic-dia-2' => [
                'titulo' => 'Bootcamp AGENTIC · Día 2',
                'zona' => 'agentic',
                'modulo' => 'dia-2',
                'preguntas' => [],
                // Quien entra escribe su nombre y recibe un ID que sirve en todo el curso.
                'registro' => 'agentic',
                // El bloque 4: mensajes cortos que lee la IA del FabLab (la IA adentro del programa).
                'tweets' => true,
            ],
            // Sin votos ni muro: la agenda, seguir a quien presenta y el mismo ID.
            'agentic-dia-3' => [
                'titulo' => 'Bootcamp AGENTIC · Día 3',
                'zona' => 'agentic',
                'modulo' => 'dia-3',
                'preguntas' => [],
                'registro' => 'agentic',
            ],
        ],
    ],

    'servidor_fablab' => [
        'activo' => (bool) env('FABLAB_IA_ACTIVO', true),
        'url' => rtrim((string) env('FABLAB_IA_URL', 'http://spark-885a.local:11434'), '/'),
        'clave' => env('FABLAB_IA_CLAVE'),
        'modelo_texto' => env('FABLAB_IA_MODELO_TEXTO', 'bge-m3'),
        // El que ve la foto entera y separa cada objeto, con su caja. Una foto
        // con tres resinas son tres tarjetas, no una con las otras dos de texto.
        // qwen3.5 y no qwen3-vl: el segundo piensa aunque se le pida que no, y con
        // una foto llena de cosas se gastaba la respuesta pensando.
        'modelo_vision' => env('FABLAB_IA_MODELO_VISION', 'qwen3.5:9b'),
        // El asistente del Bootcamp AGENTIC: rápido (unos 40 tokens/s) y buen español.
        'modelo_asistente' => env('FABLAB_IA_MODELO_ASISTENTE', 'qwen3.5:9b'),
        'separar_objetos' => (bool) env('FABLAB_IA_SEPARAR_OBJETOS', true),
        // Primero se revisa qué es de verdad un objeto; después, el inventario.
        'filtro_de_objetos' => (bool) env('FABLAB_IA_FILTRO_DE_OBJETOS', true),
        // Una repisa llena trae nueve o diez botes: con 8 se quedaba alguno fuera.
        'max_objetos' => (int) env('FABLAB_IA_MAX_OBJETOS', 16),
        'timeout_vision' => (int) env('FABLAB_IA_TIMEOUT_VISION', 240),
        'timeout' => (int) env('FABLAB_IA_TIMEOUT', 120),
        // Producto punto de dos huellas: desde aquí es el mismo objeto…
        'umbral_mismo' => (float) env('FABLAB_IA_UMBRAL_MISMO', 0.85),
        // …y desde aquí, posiblemente.
        'umbral_posible' => (float) env('FABLAB_IA_UMBRAL_POSIBLE', 0.70),
    ],

    /*
     * Ilustraciones del catalogo, generadas (§14).
     *
     * Proveedor distinto al de texto porque Claude no genera imagenes. Se saca
     * en Google AI Studio. VACIA, el boton no aparece y no estorba: el
     * catalogo sigue funcionando con sus fotos de siempre.
     *
     * La cuota diaria no es por dinero: es el freno que impide que un descuido
     * —un boton pulsado en bucle— gaste la cuenta de un tiron.
     */
    'ilustraciones' => [
        'clave' => env('GEMINI_API_KEY'),
        'modelo' => env('GEMINI_IMAGEN_MODELO', 'gemini-3.1-flash-image'),
        'max_por_dia' => (int) env('GEMINI_MAX_POR_DIA', 30),
        'timeout' => (int) env('GEMINI_TIMEOUT', 60),
    ],

    /*
     * Texto a voz: el servidor del FabLab (§3, anuncios con voz).
     *
     * Solo responde desde la red del laboratorio, y ahí no pide clave. Dentro
     * de un contenedor el nombre `.local` suele no resolverse: entonces va la
     * IP del servidor, que puede cambiar y hay que preguntarla. VACIA, los
     * anuncios se guardan igual y esperan su audio.
     *
     * El tiempo de espera es largo a propósito: generar tarda la mitad de lo
     * que dura el audio, y el servidor atiende una petición a la vez.
     */
    'voz' => [
        'url' => env('FABLAB_VOZ_URL', 'http://spark-885a.local:8880'),
        'timeout' => (int) env('FABLAB_VOZ_TIMEOUT', 300),
    ],

    /*
     * El servidor de IA del laboratorio (el PGX), servicio `vision`.
     *
     * Una sola conexión para todo fabOS: el conteo de personas hoy, el
     * inventario cuando suba. Acepta PGX_* o los IA_URL / IA_API_KEY de la
     * guía del PGX. La clave se manda siempre, también en la red local, para
     * que el PGX sepa que la petición es de fabOS.
     */
    'pgx' => [
        'url' => rtrim((string) env('PGX_URL', env('IA_URL', '')), '/'),
        'clave' => env('PGX_API_KEY', env('IA_API_KEY')),
        'timeout' => (int) env('PGX_TIMEOUT', 20),
    ],

    /*
     * Conteo de personas con las cámaras.
     *
     * Cuando la cámara avisa que ve personas, se toma un cuadro cada segundo
     * mientras dura el aviso, y el PGX dice cuántas personas hay y sus huellas
     * faciales. Sin personas no se manda nada. Las huellas sirven para no contar
     * dos veces a la misma persona y para saber si ya vino otros días: cada
     * persona es un número, nunca un nombre ni un documento. Quien no aparece
     * en `dias_de_personas` (30) se borra con sus huellas y sus fotos (dato
     * sensible, Ley 1581). Lo que queda son los totales de cada día.
     *
     * `ancho_minimo` y `nitidez_minima`: un rostro más pequeño o más borroso
     * da una huella poco fiable, y esa persona va como «sin identificar».
     *
     * `disparo`: qué aviso de la cámara hace tomar fotos —`personas` (la
     * detección de personas de la cámara), `movimiento`, o `minuto` para no
     * escuchar avisos y tomar una foto por minuto—. `cada_segundos` es el
     * ritmo mientras dura el aviso, y `segundos_despues` cuánto se sigue tras
     * el último «hay personas», por si la cámara tarda en repetirlo.
     */
    'conteo' => [
        'activo' => (bool) env('CONTEO_PERSONAS', true),
        'ancho_minimo' => (int) env('CONTEO_ANCHO_MINIMO', 60),
        'nitidez_minima' => (float) env('CONTEO_NITIDEZ_MINIMA', 30),
        'dias_de_lecturas' => (int) env('CONTEO_DIAS_DE_LECTURAS', 90),
        'dias_de_personas' => (int) env('CONTEO_DIAS_DE_PERSONAS', 30),
        'disparo' => env('CONTEO_DISPARO', 'personas'),
        'cada_segundos' => (float) env('CONTEO_CADA_SEGUNDOS', 1),
        'segundos_despues' => (float) env('CONTEO_SEGUNDOS_DESPUES', 3),
        // La huella del cuerpo (silueta y ropa), solo dentro del mismo día. Medido
        // en la cámara 2: la misma persona entre cuadros da 0,6–0,97 y dos
        // distintas casi siempre menos de 0,55 (alguna vez 0,75). Por eso se pide
        // `cuerpo_umbral`, que la ropa no sea muy distinta (`color_minimo`) y que
        // la que sigue quede `cuerpo_margen` más abajo.
        'cuerpo_umbral' => (float) env('CONTEO_CUERPO_UMBRAL', 0.72),
        'cuerpo_margen' => (float) env('CONTEO_CUERPO_MARGEN', 0.1),
        'color_minimo' => (float) env('CONTEO_COLOR_MINIMO', 0.7),
        // Una cara que se queda hasta esto por debajo del umbral se acepta si el
        // cuerpo de ese día coincide.
        'rostro_dudoso' => (float) env('CONTEO_ROSTRO_DUDOSO', 0.08),
    ],

    /*
     * Las cámaras del laboratorio (Operación → Cámaras).
     *
     * Cada una es una dirección RTSP con su usuario y clave: CAMARA_1_URL,
     * CAMARA_2_URL… y su nombre en CAMARA_N_NOMBRE. Solo se ven desde la red
     * del laboratorio, como el servidor de voz: el servidor lee la cámara y le
     * pasa al navegador la foto, así que el puerto 554 nunca sale a internet.
     */
    'camaras' => array_values(array_filter(array_map(
        fn (int $n) => env("CAMARA_{$n}_URL") ? [
            'numero' => $n,
            'nombre' => env("CAMARA_{$n}_NOMBRE", "Cámara {$n}"),
            'url' => env("CAMARA_{$n}_URL"),
            'onvif' => (int) env("CAMARA_{$n}_ONVIF", 2020),
        ] : null,
        range(1, 8),
    ))),

    'asesorias' => [
        'minutos' => (int) env('ASESORIA_MINUTOS', 45),
        'dias_vista' => (int) env('ASESORIA_DIAS_VISTA', 7),
    ],

    /*
     * Las zonas de conocimiento: robotica.fablabean.com y las que vengan.
     *
     * `dominio` es la base de los subdominios; sale del APP_URL. Los
     * subdominios se anuncian solo con ZONAS_SUBDOMINIOS=true, cuando el
     * comodín *.fablabean.com ya esté en Cloudflare (docs/TUNEL.md): antes de
     * eso, cada zona vive en /zonas/{zona} del dominio principal, que funciona
     * siempre.
     */
    'zonas' => [
        'dominio' => env('ZONAS_DOMINIO', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),
        'subdominios' => (bool) env('ZONAS_SUBDOMINIOS', false),
    ],

    'formacion' => [
        // Cuanto dura la prueba practica de un curso, delante de la maquina.
        'practica_minutos' => (int) env('PRACTICA_MINUTOS', 60),

        // Cuantos dias esperar para volver a citar a quien no paso la practica.
        // Una semana: tiempo para practicar, no un castigo.
        'dias_para_repetir_practica' => (int) env('PRACTICA_DIAS_PARA_REPETIR', 7),

        // Fab Academy: lo que este laboratorio puede decir de si mismo y donde
        // se comprueba. La lista de nodos es la de la propia Fab Academy: decir
        // «somos el unico» sin enlazar a quien lo certifica es solo decirlo.
        // Otro laboratorio de la red cambia estas dos lineas; vacio, no se dice.
        'fab_academy' => [
            'distintivo' => env('FAB_ACADEMY_DISTINTIVO', 'El único nodo de Fab Academy en Colombia'),
            'nodos_url'  => env('FAB_ACADEMY_NODOS_URL', 'https://fabacademy.org/nodes/list.html#america'),
        ],

        // Lo que se acepta al inscribirse en un curso, taller o evento, cuando
        // la actividad no escribe el suyo.
        'condiciones_de_inscripcion' => 'Me comprometo a asistir. Si no puedo, cancelo mi inscripción con al menos 48 horas de anticipación para liberar el cupo a quien está en lista de espera. '
            . 'Si el laboratorio cancela o reprograma la actividad, me avisan a este correo. '
            . 'Autorizo el tratamiento de mis datos personales para gestionar esta inscripción (Ley 1581 de 2012).',
    ],

    /**
     * Proyectos por encargo.
     *
     * La «venta interna» es el circuito con que la Universidad mueve
     * presupuesto de un área a otra: formulario, visto bueno del líder que
     * paga, visto bueno del que recibe, y traslado presupuestal de Planeación.
     * Son cuatro manos antes de que llegue un peso, y por eso a un área no se
     * le puede prometer una fecha cercana.
     *
     * Esto es propio de la Universidad Ean: otro laboratorio pondrá su enlace
     * y sus días, o dejará el enlace vacío y el aviso saldrá sin él.
     */
    'proyectos' => [
        /*
         * Dias calendario de anticipacion que se exigen al pedir, por tipo de
         * cliente. A uno de fuera, dos semanas: hay cotizacion, contrato y
         * compra de material. A un estudiante, tres dias: se acuerda y se
         * arranca. A un area de la Universidad no se le exige minimo, porque
         * no todo encargo interno mueve presupuesto; pero se le avisa de que
         * si lo mueve, el traslado tiene sus propios tiempos.
         */
        'dias_minimos' => [
            'externo' => (int) env('PROYECTO_DIAS_MINIMOS_EXTERNO', 15),
            'estudiante' => (int) env('PROYECTO_DIAS_MINIMOS_ESTUDIANTE', 3),
            'interno' => (int) env('PROYECTO_DIAS_MINIMOS_INTERNO', 0),
        ],

        // Lo que tarda el traslado presupuestal de la Universidad, para
        // avisarle a un area que pide antes de eso.
        'dias_presupuesto' => (int) env('PROYECTO_DIAS_PRESUPUESTO', 15),

        /*
         * Una pausa que espera la respuesta de quien pidió el proyecto: a los
         * cuántos días sin respuesta se cierra y se archiva, y cuántos días
         * antes se le recuerda. Las pausas por motivos del laboratorio —una
         * pieza, una firma— no tienen plazo.
         */
        'dias_sin_respuesta' => (int) env('PROYECTO_DIAS_SIN_RESPUESTA', 7),

        /*
         * La cola de revisión: cada solicitud que llega aparta este tiempo en
         * la agenda de quien la recibe, en su siguiente franja libre, y se le
         * dice a quien pidió qué día se revisa. Se busca hasta estos días.
         */
        'minutos_de_revision' => (int) env('PROYECTO_MINUTOS_DE_REVISION', 60),
        'dias_para_buscar_revision' => (int) env('PROYECTO_DIAS_PARA_BUSCAR_REVISION', 21),

        /*
         * Y el paso anterior: un proyecto ACTIVO al que se le escribió y que
         * lleva estos días sin que quien lo pidió conteste pasa solo a pausa
         * esperando respuesta, y ahí empieza el plazo de arriba.
         *
         * Solo antes de que haya acuerdo. En contrato, brief o ejecución el
         * laboratorio escribe muchas veces para informar —«ya está impreso»—
         * sin esperar nada: pausar y cerrar por eso un proyecto que se está
         * fabricando sería romperlo.
         */
        'dias_para_pausar' => (int) env('PROYECTO_DIAS_PARA_PAUSAR', 7),
        'etapas_que_esperan' => ['idea', 'propuesta'],
        'dias_de_aviso_previo' => (int) env('PROYECTO_DIAS_DE_AVISO_PREVIO', 2),

        // El formulario de pedido con que arranca el traslado presupuestal.
        'formulario_venta_interna' => env('PROYECTO_FORMULARIO_VENTA_INTERNA'),
    ],

    /**
     * Banco de contenido (§21).
     *
     * El texto de la autorización vive aquí y **se versiona**: lo que alguien
     * aceptó en marzo tiene que seguir siendo consultable en diciembre, aunque
     * el texto haya cambiado. Cada pieza guarda la versión que aceptó su autor.
     *
     * Al cambiar el texto se sube la versión. Nunca se edita una versión ya
     * publicada: eso reescribiría lo que la gente aceptó.
     */
    'contenido' => [
        'terminos_version' => env('CONTENIDO_TERMINOS_VERSION', '2026-08'),

        'terminos' => env('CONTENIDO_TERMINOS', 'Declaro que este material es de mi autoría o que cuento con los '
            .'permisos necesarios, que está libre de derechos de terceros, y que las personas que aparecen en él '
            .'conocen y aceptan su uso. Autorizo al laboratorio y a la Universidad a usarlo, publicarlo y '
            .'adaptarlo con fines de divulgación, comunicación institucional y memoria del laboratorio, sin '
            .'límite de tiempo y sin contraprestación económica.'),

        /*
         * El tope por archivo.
         *
         * No lo decide el gusto: el sitio sale por un tunel de Cloudflare, y el
         * plan gratuito **corta cualquier peticion de mas de 100 MB**. Poner
         * 200 aqui no daria videos de 200 MB: daria subidas que fallan al
         * final, despues de tres minutos esperando, sin decir por que.
         *
         * 90 deja margen para la cabecera y el resto del formulario. Un video
         * de un minuto grabado con el telefono suele caber; uno de cinco, no
         * -y para eso esta el enlace a donde ya vive-.
         */
        'max_mb' => (int) env('CONTENIDO_MAX_MB', 90),

        /*
         * Lo que vale un aporte reconocido, en FabCoins.
         *
         * Documentar es trabajo, y hasta ahora era trabajo gratis. No se abona
         * solo al subir: se reconoce a mano desde Comunicaciones, una pieza por
         * una. Abonar cada subida premiaria por cantidad y no por valor, y
         * doscientas fotos borrosas acabarian valiendo mas que el video en que
         * alguien explica como lo hizo.
         *
         * Este numero es el que sale propuesto al reconocer; quien reconoce lo
         * puede cambiar en ese momento sin desplegar nada. En cero, el boton
         * desaparece: el laboratorio no reconoce con saldo y no se promete lo
         * que no se va a pagar.
         */
        'reconocimiento' => (float) env('CONTENIDO_RECONOCIMIENTO', 5),

        'reconocimiento_minor' => (int) round(
            (float) env('CONTENIDO_RECONOCIMIENTO', 5) * 100,
        ),
    ],

    /*
     * El captcha de Cloudflare delante de lo que manda correo (§5).
     *
     * Las claves van aqui y no en la pantalla de ajustes: es la regla de la
     * casa —identidad y presentacion se administran, las claves viven en
     * `.env`—. Sin ellas el captcha no se pinta y deja pasar todo, para que un
     * despliegue no pueda dejar al laboratorio sin poder entrar.
     *
     * Se sacan de Cloudflare → Turnstile. La del sitio es publica y va en el
     * HTML; la secreta no sale del servidor.
     */
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'otp' => [
        // Redis, no el almacen por defecto: en produccion la cache va a la
        // base de datos, y un codigo en claro acabaria dentro del respaldo
        // diario. En pruebas se sustituye por 'array'.
        'captura_almacen' => env('OTP_CAPTURA_ALMACEN', 'redis'),

        'length' => (int) env('OTP_LENGTH', 6),
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'throttle_per_email' => (int) env('OTP_THROTTLE_PER_EMAIL', 3),
        'throttle_window' => (int) env('OTP_THROTTLE_WINDOW_MINUTES', 15),
        'remember_days' => (int) env('OTP_REMEMBER_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Qué se está construyendo
    |--------------------------------------------------------------------------
    | Se muestra en la portada pública. Vive en configuración y no en la vista
    | para que actualizarlo sea cambiar una línea, y para que no se quede
    | contando una historia vieja.
    |
    | estado: listo | curso | proximo
    */
    'roadmap' => [
        ['estado' => 'listo',   'nombre' => 'Ingreso sin contraseñas', 'icono' => 'llave',   'detalle' => 'Código al correo o escaneando el carné digital de la Universidad.'],
        ['estado' => 'listo',   'nombre' => 'Catálogo de equipos', 'icono' => 'fichas',       'detalle' => 'Los 82 activos del laboratorio, con su área y sus condiciones de uso.'],
        ['estado' => 'listo',   'nombre' => 'Reservas', 'icono' => 'calendario',                  'detalle' => 'Agenda por equipo, con llegada y salida escaneando el QR de la máquina.'],
        ['estado' => 'listo',   'nombre' => 'Habilitaciones', 'icono' => 'insignia',            'detalle' => 'Los certifabs que abren cada equipo, verificables públicamente.'],
        ['estado' => 'listo',   'nombre' => 'Formación', 'icono' => 'birrete',                 'detalle' => 'Los cursos bit, byte, kilo, mega, giga y tera, hasta Fab Academy. Aprobar habilita las máquinas y deja un certificado verificable.'],
        ['estado' => 'listo',   'nombre' => 'Mantenimiento', 'icono' => 'engranaje',             'detalle' => 'Planes preventivos que se vuelven órdenes solos, y órdenes correctivas con evidencia fotográfica.'],
        // El detalle no dice si el cobro esta encendido: es un interruptor del
        // panel -«cobros.activos»- que se mueve cuando hace falta, y una
        // portada que afirme su estado de hoy miente el dia que cambie.
        ['estado' => 'listo',   'nombre' => 'FabCoins', 'icono' => 'moneda',                  'detalle' => 'La moneda interna para reservar equipos, espacios y acompañamiento. Cotiza cada reserva, retiene lo comprometido y liquida contra lo que de verdad se usó, con recargas, cortesías y el libro de movimientos en el panel.'],
        ['estado' => 'listo',   'nombre' => 'Tienda', 'icono' => 'bolsa',                    'detalle' => 'Venta de insumos y trabajos por encargo. Se pide desde el sitio, se cotiza, se produce y se entrega, descontando el material del inventario.'],
        ['estado' => 'listo',   'nombre' => 'Proyectos', 'icono' => 'tablero',                 'detalle' => 'Del primer correo con una idea hasta el acta de cierre, con tablero, cronograma y el costo real de lo que consumió.'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Horas extras
    |--------------------------------------------------------------------------
    | Política del laboratorio (§5). El control es PREVENTIVO: se valida al
    | programar, no al cerrar el mes. Un informe que a fin de mes avisa que
    | alguien se pasó no evita nada.
    |
    | Los topes y los recargos deben confirmarse con Talento Humano: la
    | legislación laboral colombiana ha cambiado varias veces.
    */
    'overtime' => [
        'max_dia_minutos' => (int) env('EXTRAS_MAX_DIA', 2 * 60),
        'max_semana_minutos' => (int) env('EXTRAS_MAX_SEMANA', 12 * 60),
        // Por periodo de corte, no por mes calendario: del 16 al 15.
        'max_mes_minutos' => (int) env('EXTRAS_MAX_MES', 48 * 60),
        'dia_de_corte' => (int) env('EXTRAS_DIA_DE_CORTE', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Check-in y check-out
    |--------------------------------------------------------------------------
    | La ventana de llegada no es cortesía: sin un límite, una reserva sin
    | presentarse bloquea el equipo toda la franja y nadie más lo aprovecha.
    */
    'checkin' => [
        // Minutos antes del inicio en que ya se puede llegar.
        'antes' => (int) env('CHECKIN_ANTES_MINUTOS', 15),
        // Tolerancia de retraso. Pasada, la reserva se marca como no presentado.
        'tolerancia' => (int) env('CHECKIN_TOLERANCIA_MINUTOS', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Carnet digital EAN
    |--------------------------------------------------------------------------
    | Se usa para VERIFICAR identidad (enrolamiento, revalidacion, check-in),
    | nunca para sostener la sesion: si el servicio se cae, se entra por OTP.
    | Endpoint no documentado -> desactivable por configuracion.
    */
    'carnet' => [
        'enabled' => (bool) env('CARNET_EAN_ENABLED', false),
        'base_url' => env('CARNET_EAN_BASE_URL'),
        'timeout' => (int) env('CARNET_EAN_TIMEOUT', 5),
    ],

];
