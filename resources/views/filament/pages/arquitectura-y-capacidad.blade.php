<x-filament-panels::page>
    @php
        $tz = config('fabos.lab.timezone');
        $n = fn ($v, $d = 0) => number_format((float) $v, $d, ',', '.');
        $peso = fn ($b) => \App\Services\Sistema\Capacidad::peso($b);
        $pct = fn ($v) => $v === null ? '—' : ($v < 0.01 ? 'menos de 1 %' : $n($v * 100, $v < 0.1 ? 1 : 0) . ' %');
        $usd = fn ($v) => 'USD ' . number_format($v, 0, ',', '.');
        $fecha = fn ($v, $f = 'd/m/Y') => $v ? \Illuminate\Support\Carbon::parse($v)->timezone($tz)->format($f) : '—';
        $discoUsado = ($servidor['disco_total'] && $servidor['disco_libre']) ? $servidor['disco_total'] - $servidor['disco_libre'] : null;
        $ramUsada = ($servidor['ram_total'] && $servidor['ram_libre']) ? $servidor['ram_total'] - $servidor['ram_libre'] : null;
        $nombres = [
            'proyectos' => 'Proyectos (soportes, evidencia, referencias)', 'activo-ia' => 'Activo IA (fotos de inventario)',
            'camaras' => 'Cámaras (capturas)', 'multimedia' => 'Multimedia', 'compras' => 'Compras (cotizaciones, facturas)',
            'actas' => 'Actas de activos', 'banners' => 'Banners del sitio', 'recorridos' => 'Recorridos virtuales',
            'paginas' => 'Páginas del sitio', 'redes' => 'Redes sociales',
        ];
        $meses = collect($uso['por_mes'])->flatMap(fn ($serie) => array_keys($serie))->unique()->sort()->values();
        $mesLegible = fn ($m) => ucfirst(\Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->locale('es')->translatedFormat('M Y'));
    @endphp

    <style>
        .fi-header-heading{font-size:1.45rem!important;line-height:1.25}
        .arq .fi-section-header-heading{font-size:.95rem}
        .arq h3{font-size:.9rem;font-weight:700;margin:1.1rem 0 .35rem}
        .arq h3:first-child{margin-top:0}
        .arq p{font-size:.9rem;margin:.4rem 0}
        .arq .porque{border-left:3px solid var(--primary-500);padding:.55rem .85rem;margin:.7rem 0 0;font-size:.88rem;
                     background:color-mix(in srgb,var(--primary-500) 6%,transparent);border-radius:0 4px 4px 0}
        .arq .porque b{font-weight:600}
        .arq ul{padding-left:1.2rem;font-size:.9rem;margin:.5rem 0 0;list-style:disc}
        .arq li{margin-bottom:.3rem}
        .arq table{width:100%;font-size:.86rem;border-collapse:collapse;margin-top:.6rem}
        .arq th,.arq td{text-align:left;padding:.35rem .5rem;border-bottom:1px solid rgba(128,128,128,.2);vertical-align:top}
        .arq th{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:rgb(107 114 128)}
        .arq td.num,.arq th.num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
        .arq tr.total td{font-weight:700;border-top:2px solid rgba(128,128,128,.35)}
        .arq .cifras{display:grid;grid-template-columns:repeat(auto-fit,minmax(11rem,1fr));gap:.75rem}
        .arq .cifra{border:1px solid rgba(128,128,128,.25);border-radius:.6rem;padding:.75rem .9rem}
        .arq .cifra .v{font-size:1.35rem;font-weight:700;line-height:1.15;font-variant-numeric:tabular-nums}
        .arq .cifra .l{font-size:.78rem;color:rgb(107 114 128);margin-top:.2rem}
        .arq .barra{height:.5rem;border-radius:99px;background:rgba(128,128,128,.18);overflow:hidden;margin-top:.45rem}
        .arq .barra span{display:block;height:100%;background:var(--primary-500);border-radius:99px}
        .arq .sistemas{display:grid;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr));gap:.6rem;margin-top:.6rem}
        .arq .sistema{border:1px solid rgba(128,128,128,.22);border-radius:.5rem;padding:.6rem .75rem;font-size:.85rem}
        .arq .sistema b{display:block;font-size:.9rem;margin-bottom:.15rem}
        .arq .tenue{color:rgb(107 114 128);font-size:.8rem}
        .arq .ok{color:#0D6E63;font-weight:600}
        .arq .alerta{color:#b45309;font-weight:600}
        /* Tope de ancho: a todo lo ancho de un monitor grande, el texto del
           esquema crecía con él y quedaba más grande que los títulos. */
        .arq .diagrama{width:100%;max-width:860px;height:auto;color:inherit;margin:.5rem auto 0;display:block}
        .arq .diagrama text{fill:currentColor;font-family:inherit}
        .arq .diagrama .caja{fill:#fff;stroke:currentColor;stroke-opacity:.45;stroke-width:1.2}
        .dark .arq .diagrama .caja{fill:rgb(24 24 27)}
        .arq .diagrama .grupo{fill:color-mix(in srgb,var(--primary-500) 5%,transparent);stroke:var(--primary-500);stroke-width:1.4;stroke-dasharray:5 4}
        .arq .diagrama .linea{stroke:currentColor;stroke-opacity:.4;stroke-width:1.4;fill:none}
        .arq .diagrama .t{font-size:13px;font-weight:600}
        .arq .diagrama .s{font-size:11px;opacity:.7}
        .arq .diagrama .g{font-size:12px;font-weight:700;fill:var(--primary-600)}
        .arq .desplazable{overflow-x:auto}
        @media print{
            /* La hoja es angosta y Filament pasa a su diseño de celular: con el menú
               abierto, tiende una capa oscura encima de todo. Sin gráficos de fondo,
               esa capa dejaba el PDF en blanco. */
            .fi-sidebar,.fi-topbar,.fi-header-actions-ctn,.fi-sidebar-close-overlay{display:none!important}
            .fi-main-ctn,.fi-main{margin:0!important;padding:0!important;max-width:none!important}
            .arq .desplazable{overflow:visible}
            .arq .diagrama{min-width:0!important}
            .arq svg,.arq .cifra,.arq .sistema,.arq tr,.arq .porque,.arq h3{break-inside:avoid}
            .arq h3{break-after:avoid}
        }
    </style>

    {{-- En modo oscuro el texto es blanco y el navegador no imprime los fondos:
         el PDF salía en blanco. Para imprimir, la página pasa a modo claro. --}}
    <script>
        (() => {
            let oscuro = false;
            addEventListener('beforeprint', () => {
                oscuro = document.documentElement.classList.contains('dark');
                document.documentElement.classList.remove('dark');
            });
            addEventListener('afterprint', () => { if (oscuro) document.documentElement.classList.add('dark'); });
        })();
    </script>

    <div class="arq grid gap-6">

        {{-- ------------------------------------------------ resumen --}}
        <x-filament::section>
            <x-slot name="heading">En una frase</x-slot>
            <p>
                fabOS es el sistema con el que opera el FabLab —sitio público, reservas, proyectos, cursos, inventario,
                mantenimiento, personal y finanzas— y corre completo en un servidor propio dentro del laboratorio.
                En su hora de más uso ocupó {{ $pct($proyeccion['uso_hoy']) }} de lo que el servidor demostró aguantar,
                y el disco tiene espacio para muchos años al ritmo actual.
            </p>

            <div class="cifras" style="margin-top:.9rem">
                <div class="cifra">
                    <div class="v">{{ $pct($proyeccion['uso_hoy']) }}</div>
                    <div class="l">de la capacidad medida, en el minuto de más uso</div>
                    <div class="barra"><span style="width:{{ max(1, min(100, ($proyeccion['uso_hoy'] ?? 0) * 100)) }}%"></span></div>
                </div>
                <div class="cifra">
                    <div class="v">{{ $peso($discoUsado) }}</div>
                    <div class="l">usados de {{ $peso($servidor['disco_total']) }} de disco ({{ $peso($servidor['disco_libre']) }} libres)</div>
                    <div class="barra"><span style="width:{{ $servidor['disco_total'] ? max(1, round($discoUsado / $servidor['disco_total'] * 100)) : 0 }}%"></span></div>
                </div>
                <div class="cifra">
                    <div class="v">{{ $peso($base['tamano']) }}</div>
                    <div class="l">base de datos · {{ $n($base['tablas']) }} tablas</div>
                </div>
                <div class="cifra">
                    <div class="v">{{ $peso($archivos['total']) }}</div>
                    <div class="l">archivos · {{ $n($archivos['archivos']) }} documentos e imágenes</div>
                </div>
                <div class="cifra">
                    <div class="v">{{ $peso($ramUsada) }}</div>
                    <div class="l">de memoria en uso, de {{ $peso($servidor['ram_total']) }}</div>
                </div>
            </div>
            <p class="tenue" style="margin-top:.7rem">
                Las cifras se leen al abrir la página (los archivos se recorren cada seis horas; «Volver a medir» lo fuerza).
                Archivos medidos el {{ $fecha($archivos['medido'] ?? null, 'd/m/Y H:i') }}.
            </p>
        </x-filament::section>

        {{-- ------------------------------------------------ arquitectura --}}
        <x-filament::section>
            <x-slot name="heading">Cómo está armado</x-slot>
            <p>
                Una sola aplicación web, en contenedores Docker, sobre un servidor del laboratorio. Nadie entra al servidor
                desde internet: un túnel cifrado de Cloudflare saca el sitio hacia fuera sin abrir puertos en la red de la Universidad.
            </p>

            <div class="desplazable">
            <svg class="diagrama" viewBox="0 0 960 480" role="img" aria-label="Esquema de la arquitectura de fabOS" style="min-width:720px">
                {{-- líneas --}}
                <path class="linea" d="M200 75 H240"/>
                <path class="linea" d="M200 165 H220 V125 H240"/>
                <path class="linea" d="M400 115 H440"/>
                <path class="linea" d="M440 300 H400"/>
                <path class="linea" d="M530 340 V380"/>
                <path class="linea" d="M690 340 V380"/>
                <path class="linea" d="M850 340 V380"/>

                {{-- quien entra --}}
                <rect class="caja" x="20" y="45" width="180" height="60" rx="8"/>
                <text class="t" x="110" y="70" text-anchor="middle">Personas</text>
                <text class="s" x="110" y="88" text-anchor="middle">navegador y celular</text>

                <rect class="caja" x="20" y="135" width="180" height="60" rx="8"/>
                <text class="t" x="110" y="160" text-anchor="middle">Dispositivos del lab</text>
                <text class="s" x="110" y="178" text-anchor="middle">pantallas, celulares, sensores</text>

                <rect class="caja" x="240" y="60" width="160" height="110" rx="8"/>
                <text class="t" x="320" y="90" text-anchor="middle">Cloudflare</text>
                <text class="s" x="320" y="110" text-anchor="middle">túnel cifrado</text>
                <text class="s" x="320" y="126" text-anchor="middle">certificado HTTPS</text>
                <text class="s" x="320" y="142" text-anchor="middle">filtro de robots</text>
                <text class="s" x="320" y="158" text-anchor="middle">fablabean.com</text>

                {{-- el servidor --}}
                <rect class="grupo" x="440" y="15" width="500" height="325" rx="12"/>
                <text class="g" x="458" y="38">Servidor fabOS · en el FabLab</text>

                <rect class="caja" x="455" y="52" width="230" height="62" rx="8"/>
                <text class="t" x="570" y="76" text-anchor="middle">Aplicación web</text>
                <text class="s" x="570" y="94" text-anchor="middle">nginx + PHP · Laravel 13 + Filament 5</text>

                <rect class="caja" x="700" y="52" width="225" height="62" rx="8"/>
                <text class="t" x="812" y="76" text-anchor="middle">worker</text>
                <text class="s" x="812" y="94" text-anchor="middle">correos, avisos, tareas programadas</text>

                <rect class="caja" x="455" y="128" width="150" height="56" rx="8"/>
                <text class="t" x="530" y="152" text-anchor="middle">worker-ia</text>
                <text class="s" x="530" y="169" text-anchor="middle">inventario con IA</text>

                <rect class="caja" x="615" y="128" width="150" height="56" rx="8"/>
                <text class="t" x="690" y="152" text-anchor="middle">worker-impresora</text>
                <text class="s" x="690" y="169" text-anchor="middle">imprimir y escanear</text>

                <rect class="caja" x="775" y="128" width="150" height="56" rx="8"/>
                <text class="t" x="850" y="152" text-anchor="middle">cámaras</text>
                <text class="s" x="850" y="169" text-anchor="middle">aforo y capturas</text>

                <rect class="caja" x="455" y="198" width="150" height="62" rx="8"/>
                <text class="t" x="530" y="218" text-anchor="middle">PostgreSQL 18</text>
                <text class="s" x="530" y="235" text-anchor="middle">datos, sesiones, caché</text>
                <text class="s" x="530" y="250" text-anchor="middle">{{ $peso($base['tamano']) }}</text>

                <rect class="caja" x="615" y="198" width="150" height="62" rx="8"/>
                <text class="t" x="690" y="222" text-anchor="middle">Redis</text>
                <text class="s" x="690" y="240" text-anchor="middle">colas de trabajo</text>

                <rect class="caja" x="775" y="198" width="150" height="62" rx="8"/>
                <text class="t" x="850" y="222" text-anchor="middle">Archivos</text>
                <text class="s" x="850" y="240" text-anchor="middle">disco local · {{ $peso($archivos['total']) }}</text>

                <text class="s" x="690" y="292" text-anchor="middle">{{ $servidor['hilos'] }} hilos · {{ $peso($servidor['ram_total']) }} de RAM · {{ $peso($servidor['disco_total']) }} de disco</text>
                <text class="s" x="690" y="310" text-anchor="middle">{{ \Illuminate\Support\Str::limit($servidor['cpu'], 60) }}</text>
                <text class="s" x="690" y="328" text-anchor="middle">respaldo diario de la base, 30 días guardados</text>

                {{-- servicios externos --}}
                <rect class="caja" x="20" y="235" width="380" height="150" rx="8"/>
                <text class="t" x="210" y="260" text-anchor="middle">Servicios externos</text>
                <text class="s" x="40" y="285">Postmark · el correo que sale del sistema</text>
                <text class="s" x="40" y="305">Claude (Anthropic) · asistentes y guías con IA</text>
                <text class="s" x="40" y="325">Google · carpeta de Drive e imágenes con IA</text>
                <text class="s" x="40" y="345">Cloudflare Turnstile · formularios sin robots</text>
                <text class="s" x="40" y="365">The Things Network · sensores LoRaWAN</text>

                {{-- la red del laboratorio --}}
                <text class="g" x="458" y="372">Red del laboratorio</text>
                <rect class="caja" x="455" y="380" width="150" height="62" rx="8"/>
                <text class="t" x="530" y="404" text-anchor="middle">Servidor de IA</text>
                <text class="s" x="530" y="422" text-anchor="middle">voz y visión (GPU)</text>

                <rect class="caja" x="615" y="380" width="150" height="62" rx="8"/>
                <text class="t" x="690" y="404" text-anchor="middle">Multifuncional</text>
                <text class="s" x="690" y="422" text-anchor="middle">impresión y escaneo</text>

                <rect class="caja" x="775" y="380" width="150" height="62" rx="8"/>
                <text class="t" x="850" y="404" text-anchor="middle">Cámaras IP</text>
                <text class="s" x="850" y="422" text-anchor="middle">aforo del laboratorio</text>
            </svg>
            </div>

            <div class="porque">
                <b>Por qué así.</b> Todo lo que maneja datos de personas —la base, las hojas de vida, las fotos, los
                documentos de proyectos— está en el disco del laboratorio. Afuera solo salen los correos, las consultas
                a la IA de texto y el tráfico cifrado del túnel. La IA de voz y de visión corre en un servidor con GPU del
                propio laboratorio: las fotos del inventario se analizan ahí, sin salir a un servicio externo.
            </div>
        </x-filament::section>

        {{-- ------------------------------------------------ los sistemas --}}
        <x-filament::section>
            <x-slot name="heading">Los sistemas que lo componen</x-slot>
            <div class="sistemas">
                <div class="sistema"><b>Sitio público</b>Páginas, cursos, galería 3D, recorridos, prácticas y formularios, con analítica propia sin cookies.</div>
                <div class="sistema"><b>Reservas</b>Equipos, herramientas y espacios, con certifab, acompañamiento, aprobaciones y préstamos.</div>
                <div class="sistema"><b>Proyectos</b>De la solicitud al cierre: propuesta, tareas, documentos, conversación, costos y pagos.</div>
                <div class="sistema"><b>Formación</b>Cursos, ediciones, inscripciones, evaluaciones, certificados y certifab.</div>
                <div class="sistema"><b>Inventario y activos</b>Equipos, insumos, actas, compras, proveedores y Activo IA.</div>
                <div class="sistema"><b>Mantenimiento</b>Planes preventivos, órdenes de trabajo, la pauta de revisión de cada equipo e informes en PDF (INV-118).</div>
                <div class="sistema"><b>Personal</b>Jornadas, turnos, horas extras con su reporte de nómina, prácticas y practicantes.</div>
                <div class="sistema"><b>Finanzas</b>Tarifas, cotizador, libro contable, pagos con QR, ventas e ingresos por proyecto.</div>
                <div class="sistema"><b>Comunicaciones</b>Avisos por correo con plantillas, pantallas del laboratorio, parlante con voz y publicaciones.</div>
                <div class="sistema"><b>Pantallas de salones</b>Tinta electrónica con la agenda del día y QR para reservar, batería a la vista y firmware que se actualiza por wifi.</div>
                <div class="sistema"><b>Sensores LoRaWAN</b>Llegan por The Things Network a un webhook; temperatura, humedad, CO₂ y más, en vivo con gráficas.</div>
                <div class="sistema"><b>Dispositivos</b>API para gafas y credenciales, cámaras de aforo, e impresión y escaneo en la multifuncional.</div>
                <div class="sistema"><b>Accesos y seguridad</b>Ingreso con código por correo y segundo factor, roles y permisos por sección, auditorías.</div>
                <div class="sistema"><b>Zonas de conocimiento</b>Presentaciones en vivo con QR, votos y muro (bootcamp, Science2Venture) y materiales internos del equipo.</div>
                <div class="sistema"><b>Juegos</b>NEON SLOT: carreras multipantalla para 1 a 5 celulares, en ferias y visitas.</div>
                <div class="sistema"><b>Informes</b>Tablero, informes de gestión, caracterización para el auditor (INV-200) y exportaciones.</div>
            </div>
        </x-filament::section>

        {{-- ------------------------------------------------ modelos --}}
        <x-filament::section>
            <x-slot name="heading">Los datos: modelo y estructura</x-slot>
            <p>
                Todo gira alrededor de la persona. Lo que aprende le da el certifab; el certifab la habilita a reservar
                un equipo; lo que reserva y lo que encarga como proyecto pasa por el libro contable.
            </p>

            <div class="desplazable">
            <svg class="diagrama" viewBox="0 0 960 420" role="img" aria-label="Esquema de los datos principales" style="min-width:720px">
                @php
                    $cx = [100, 290, 480, 670, 860];
                    $cy = [42, 162, 282, 382];
                    $lineas = [
                        [0,0, 1,0], [1,0, 2,0], [2,0, 1,1], [2,0, 2,1], [3,0, 4,0], [4,0, 2,1],
                        [0,1, 2,1], [1,1, 0,2], [0,2, 1,2], [1,2, 2,2], [2,2, 2,1], [2,2, 3,2],
                        [4,1, 2,1], [4,1, 4,2], [4,1, 3,2], [1,2, 1,3], [2,2, 2,3],
                    ];
                    $cajas = [
                        [0,0, 'Curso', 'el contenido'], [1,0, 'Edición', 'fechas y cupos'], [2,0, 'Inscripción', 'asistencia y nota'],
                        [3,0, 'Convocatoria', 'prácticas del semestre'], [4,0, 'Postulación', 'hoja de vida y evaluación'],
                        [0,1, 'Categoría', 'estudiante, docente, externo'], [1,1, 'Certifab', 'habilitación por familia'],
                        [2,1, 'Persona', 'cuenta, roles, accesos'], [4,1, 'Proyecto', 'de la solicitud al cierre'],
                        [0,2, 'Familia de riesgo', 'qué exige cada equipo'], [1,2, 'Equipo', 'activo, herramienta'],
                        [2,2, 'Reserva', 'franja, acompañante, cobro'], [3,2, 'Libro contable', 'saldos y movimientos'],
                        [4,2, 'Tareas y documentos', 'conversación, entregables'],
                        [1,3, 'Orden de trabajo', 'mantenimiento'], [2,3, 'Espacio', 'salas del laboratorio'],
                    ];
                @endphp
                @foreach ($lineas as [$a, $b, $c, $d])
                    <line class="linea" x1="{{ $cx[$a] }}" y1="{{ $cy[$b] }}" x2="{{ $cx[$c] }}" y2="{{ $cy[$d] }}"/>
                @endforeach
                @foreach ($cajas as [$col, $fila, $titulo, $sub])
                    <rect class="caja" x="{{ $cx[$col] - 80 }}" y="{{ $cy[$fila] - 22 }}" width="160" height="44" rx="7"
                          @if ($titulo === 'Persona') style="stroke:var(--primary-500);stroke-width:2;stroke-opacity:1" @endif/>
                    <text class="t" x="{{ $cx[$col] }}" y="{{ $cy[$fila] - 3 }}" text-anchor="middle">{{ $titulo }}</text>
                    <text class="s" x="{{ $cx[$col] }}" y="{{ $cy[$fila] + 13 }}" text-anchor="middle">{{ $sub }}</text>
                @endforeach
            </svg>
            </div>

            <table style="max-width:34rem">
                <thead><tr><th>Estructura del código</th><th class="num">Cantidad</th></tr></thead>
                <tbody>
                    @foreach ($codigo as $que => $cuanto)
                        <tr><td>{{ $que }}</td><td class="num">{{ $n($cuanto) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <p class="tenue">Laravel 13 (PHP) con Filament 5 para el panel, PostgreSQL 18, Redis y Docker Compose. Código en un repositorio git; se despliega con un script que respalda, migra y reinicia.</p>
        </x-filament::section>

        {{-- ------------------------------------------------ tamaño --}}
        <x-filament::section>
            <x-slot name="heading">Cuánto ocupa</x-slot>

            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <h3>Base de datos · {{ $peso($base['tamano']) }}</h3>
                    <table>
                        <thead><tr><th>Tabla</th><th class="num">Filas</th><th class="num">Tamaño</th></tr></thead>
                        <tbody>
                            @foreach ($base['mayores'] as $t)
                                <tr><td><code>{{ $t['tabla'] }}</code></td><td class="num">{{ $n($t['filas']) }}</td><td class="num">{{ $peso($t['bytes']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="tenue">Sesiones y caché son temporales: se limpian solas. Lo que crece de verdad son los datos de la operación, y crecen poco.</p>
                </div>

                <div>
                    <h3>Archivos · {{ $peso($archivos['total']) }}</h3>
                    <table>
                        <thead><tr><th>Carpeta</th><th class="num">Archivos</th><th class="num">Tamaño</th></tr></thead>
                        <tbody>
                            @foreach (array_slice($archivos['carpetas'], 0, 10) as $c)
                                <tr>
                                    <td>{{ $nombres[$c['carpeta']] ?? ucfirst($c['carpeta']) }} <span class="tenue">· {{ mb_strtolower($c['grupo']) }}</span></td>
                                    <td class="num">{{ $n($c['archivos']) }}</td>
                                    <td class="num">{{ $peso($c['bytes']) }}</td>
                                </tr>
                            @endforeach
                            @if (count($archivos['carpetas']) > 10)
                                @php $resto = array_slice($archivos['carpetas'], 10); @endphp
                                <tr><td>Otras {{ count($resto) }} carpetas</td><td class="num">{{ $n(array_sum(array_column($resto, 'archivos'))) }}</td><td class="num">{{ $peso(array_sum(array_column($resto, 'bytes'))) }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                    <p class="tenue">
                        Respaldos de la base: {{ $archivos['respaldos']['cantidad'] }} copias diarias, {{ $peso($archivos['respaldos']['bytes']) }} en total
                        (la última, {{ $peso($archivos['respaldos']['ultimo']) }}).
                    </p>
                </div>
            </div>
        </x-filament::section>

        {{-- ------------------------------------------------ uso --}}
        <x-filament::section>
            <x-slot name="heading">Cuánto se usa</x-slot>
            <div class="cifras">
                <div class="cifra"><div class="v">{{ $n($uso['pico_minuto']['vistas'] ?? 0) }}</div><div class="l">páginas en el minuto de más uso · {{ $fecha($uso['pico_minuto']['cuando'] ?? null, 'd/m/Y H:i') }}</div></div>
                <div class="cifra"><div class="v">{{ $n($uso['pico_hora']['vistas'] ?? 0) }}</div><div class="l">páginas en la hora de más uso</div></div>
                <div class="cifra"><div class="v">{{ $n($uso['pico_dia']['vistas'] ?? 0) }}</div><div class="l">páginas el día de más uso ({{ $fecha($uso['pico_dia']['dia'] ?? null) }}), {{ $n($uso['pico_dia']['visitantes'] ?? 0) }} visitantes</div></div>
                <div class="cifra"><div class="v">{{ $n($uso['promedio_dia']) }}</div><div class="l">páginas en un día normal (promedio de 30 días), {{ $n($uso['visitantes_dia']) }} visitantes</div></div>
                <div class="cifra"><div class="v">{{ $n($uso['personas']) }}</div><div class="l">personas con cuenta · {{ $n($uso['en_linea']) }} sesiones activas ahora</div></div>
            </div>

            <div class="desplazable">
            <table>
                <thead>
                    <tr><th>Por mes</th>@foreach ($meses as $m)<th class="num">{{ $mesLegible($m) }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($uso['por_mes'] as $serie => $valores)
                        <tr><td>{{ $serie }}</td>@foreach ($meses as $m)<td class="num">{{ isset($valores[$m]) ? $n($valores[$m]) : '—' }}</td>@endforeach</tr>
                    @endforeach
                    <tr><td>Archivos subidos</td>@foreach ($meses as $m)<td class="num">{{ isset($archivos['por_mes'][$m]) ? $peso($archivos['por_mes'][$m]) : '—' }}</td>@endforeach</tr>
                </tbody>
            </table>
            </div>
            <p class="tenue">
                La analítica del sitio mide desde el {{ $fecha($uso['desde']) }}. Los días de más uso coinciden con el bootcamp de noviembre,
                que es el escenario de carga más alto que ha tenido el sistema hasta ahora.
            </p>
        </x-filament::section>

        {{-- ------------------------------------------------ capacidad --}}
        <x-filament::section>
            <x-slot name="heading">Cuánto aguanta, y cómo se ve a un año</x-slot>

            <h3>La prueba de carga</h3>
            <p>
                El {{ $fecha($prueba['fecha']) }} se le pidieron {{ $n($prueba['peticiones']) }} páginas seguidas al sitio, con varias
                pedidas al mismo tiempo, desde el propio servidor y con el sistema en producción ({{ $prueba['procesos_php'] }} procesos de PHP atendiendo).
                No falló ninguna.
            </p>
            <table style="max-width:36rem">
                <thead><tr><th>Al mismo tiempo</th><th class="num">Páginas por segundo</th><th class="num">95 % respondidas en</th></tr></thead>
                <tbody>
                    @foreach ($prueba['resultados'] as $r)
                        <tr><td>{{ $r['concurrencia'] }} {{ $r['concurrencia'] === 1 ? 'petición' : 'peticiones' }}</td><td class="num">{{ $n($r['por_segundo']) }}</td><td class="num">{{ $n($r['p95'], 2) }} s</td></tr>
                    @endforeach
                </tbody>
            </table>

            <h3>Contra el uso real</h3>
            <p>
                En el minuto de más uso llegaron {{ $n($uso['pico_minuto']['vistas'] ?? 0) }} páginas. Contando por arriba
                {{ \App\Services\Sistema\Capacidad::PETICIONES_POR_PAGINA }} peticiones al servidor por cada página, son unas {{ $n($proyeccion['pico_por_seg'], 1) }} por segundo,
                contra {{ $n($proyeccion['capacidad']) }} que aguantó en la prueba: <b>{{ $pct($proyeccion['uso_hoy']) }} de la capacidad</b>.
            </p>

            <h3>Proyección a un año</h3>
            <p>
                Los archivos crecieron como máximo {{ $peso($proyeccion['archivos_mes_max']) }} en un mes (promedio de los últimos tres meses:
                {{ $peso($proyeccion['archivos_mes_avg']) }}). La base de datos crece unos {{ $peso($proyeccion['base_al_mes']) }} al mes.
                Para no quedarnos cortos, se proyecta como si todos los meses fueran el mes de más crecimiento.
            </p>
            <div class="desplazable">
            <table>
                <thead>
                    <tr><th>Escenario a un año</th><th class="num">Pico por segundo</th><th class="num">Uso de la capacidad</th><th class="num">Archivos</th><th class="num">Base de datos</th><th class="num">Disco usado por fabOS</th></tr>
                </thead>
                <tbody>
                    @foreach ($proyeccion['escenarios'] as $e)
                        @php $discoFabos = $e['archivos'] + $e['base'] * 2 + $archivos['respaldos']['bytes'] * $e['factor']; @endphp
                        <tr>
                            <td>{{ $e['nombre'] }}</td>
                            <td class="num">{{ $n($e['pico_por_seg'], 1) }}</td>
                            <td class="num {{ ($e['uso_capacidad'] ?? 0) > 0.6 ? 'alerta' : 'ok' }}">{{ $pct($e['uso_capacidad']) }}</td>
                            <td class="num">{{ $peso($e['archivos']) }}</td>
                            <td class="num">{{ $peso($e['base']) }}</td>
                            <td class="num">{{ $peso($discoFabos) }} <span class="tenue">de {{ $peso($servidor['disco_libre'] + $archivos['total'] + $base['tamano']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            <div class="porque">
                <b>Qué dice esto.</b> Incluso si el uso se multiplicara por diez en un año, el servidor instalado tendría margen de
                procesamiento y de disco. Lo primero que se agotaría no es la máquina sino la conexión: el túnel depende de la red
                de la Universidad. Si algún día hiciera falta más, el paso siguiente es subir los procesos de PHP o la memoria, no mudarse.
            </div>
        </x-filament::section>

        {{-- ------------------------------------------------ nube --}}
        <x-filament::section>
            <x-slot name="heading">¿Y si se llevara a la nube?</x-slot>
            <p>
                Lo que costaría tener lo mismo en Amazon Web Services. Precios de lista de {{ $preciosAws['region'] }}, en dólares,
                sin impuestos, referencia de {{ $mesLegible($preciosAws['fecha']) }}. São Paulo, la región más cercana, es del orden de un 50 % más cara.
                Antes de presentarlo como cifra oficial se confirma en <a href="https://calculator.aws" target="_blank" style="text-decoration:underline">calculator.aws</a>.
            </p>

            @foreach ($aws as $i => $esc)
                @php
                    $mensual = array_sum(array_column($esc['partes'], 1)) + ($i === 2 ? array_sum(array_column($aws[1]['partes'], 1)) : 0);
                @endphp
                <h3>{{ $esc['nombre'] }}</h3>
                <p class="tenue">{{ $esc['detalle'] }}</p>
                <table>
                    <thead><tr><th>Componente</th><th class="num">Al mes</th></tr></thead>
                    <tbody>
                        @foreach ($esc['partes'] as [$que, $cuanto])
                            <tr><td>{{ $que }}</td><td class="num">{{ $cuanto ? $usd($cuanto) : $usd(array_sum(array_column($aws[1]['partes'], 1))) }}</td></tr>
                        @endforeach
                        <tr class="total"><td>Total</td><td class="num">{{ $usd($mensual) }} al mes · {{ $usd($mensual * 12) }} al año</td></tr>
                    </tbody>
                </table>
            @endforeach

            <div class="porque">
                <b>Lo que estas cifras no incluyen.</b> El plan de soporte de AWS, el tráfico de salida por encima de la capa gratuita,
                la redundancia en dos zonas (duplica la base de datos), y sobre todo el tiempo de alguien que administre la cuenta,
                los permisos y la factura. Tampoco cambia el trabajo de mantener fabOS: el código, las actualizaciones y los respaldos
                siguen siendo nuestros en cualquiera de los dos lugares. El servidor del laboratorio ya está comprado; su costo mensual
                es la electricidad (un equipo de escritorio, del orden de 50 a 100 W) y la conexión.
            </div>
        </x-filament::section>

        {{-- ------------------------------------------------ lo que hace falta --}}
        <x-filament::section>
            <x-slot name="heading">Lo que la Universidad tendría que garantizar para quedarnos aquí</x-slot>
            <p>Quedarse en el servidor del laboratorio es la opción más económica, y tiene puntos débiles que hay que cubrir. Dichos con claridad:</p>
            <ul>
                <li><b>Una sola máquina.</b> Si el servidor se daña, el sistema se cae hasta repararlo. Hace falta un plan de recuperación: un segundo equipo o un disco de reemplazo. Cómo restaurar un respaldo ya está escrito en <code>docs/SERVIDOR.md</code>.</li>
                <li><b>Respaldo de los archivos fuera del servidor.</b> Hoy se respalda la base de datos todos los días, pero las copias quedan en el mismo disco, y los {{ $peso($archivos['total']) }} de archivos no tienen copia en otro lugar. Lo mínimo: una copia diaria a un almacenamiento de la Universidad.</li>
                <li><b>Energía.</b> Una UPS que aguante cortes cortos y apague el servidor ordenadamente en los largos.</li>
                <li><b>Red.</b> Que la red de la Universidad no bloquee el túnel de Cloudflare: cuando lo ha hecho, el sitio se ve a medias o en blanco desde fuera.</li>
                <li><b>Monitoreo.</b> Un aviso automático si el sitio deja de responder, para no enterarse por un usuario.</li>
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
