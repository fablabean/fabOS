<?php

namespace App\Services\Sistema;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto ocupa fabOS, cuánto se usa y cuánto aguanta el servidor.
 *
 * Existe para una conversación concreta: que la Universidad pueda decidir con
 * cifras si el sistema se queda en el servidor del laboratorio o se lleva a la
 * nube. Por eso lo que se puede medir se lee al abrir la página, y lo que no
 * —la prueba de carga y los precios de la nube— lleva su fecha al lado.
 */
class Capacidad
{
    /**
     * La prueba de carga, hecha a mano sobre producción.
     *
     * Peticiones a la página de inicio desde el propio servidor, con 20
     * procesos de PHP atendiendo. Se repite cuando cambie el servidor o la
     * configuración de PHP, y se actualiza aquí.
     */
    public const PRUEBA_DE_CARGA = [
        'fecha'        => '2026-12-01',
        'peticiones'   => 600,
        'resultados'   => [
            ['concurrencia' => 1,  'por_segundo' => 9,  'p95' => 0.11],
            ['concurrencia' => 10, 'por_segundo' => 73, 'p95' => 0.15],
            ['concurrencia' => 30, 'por_segundo' => 85, 'p95' => 0.44],
        ],
        'errores'      => 0,
        'procesos_php' => 20,
    ];

    /**
     * Cuántas peticiones al servidor genera una página vista: la página, las
     * actualizaciones de Livewire y la medición de la visita. Las imágenes y
     * los estilos los sirve nginx sin pasar por PHP. Es una estimación
     * prudente, por arriba.
     */
    public const PETICIONES_POR_PAGINA = 4;

    /**
     * Precios de lista de AWS, us-east-1, bajo demanda, en dólares, sin
     * impuestos. São Paulo, la región más cercana, cuesta del orden de un 50 %
     * más. Referencia de noviembre de 2026: se verifican en calculator.aws
     * antes de presentarlos como oferta.
     */
    public const PRECIOS_AWS = [
        'fecha'  => '2026-11',
        'region' => 'us-east-1 (Virginia), bajo demanda',
    ];

    /** @return list<array{nombre:string,detalle:string,partes:list<array{0:string,1:float}>}> */
    public static function escenariosAws(): array
    {
        $h = 730; // horas al mes

        return [
            [
                'nombre'  => 'Lo mínimo para la carga de hoy',
                'detalle' => 'Máquinas pequeñas, una sola zona, sin redundancia. Igual que hoy, pero en la nube.',
                'partes'  => [
                    ['Servidor de la aplicación · EC2 t3.large (2 vCPU, 8 GB)', 0.0832 * $h],
                    ['Disco del servidor · EBS gp3 60 GB', 60 * 0.08],
                    ['Base de datos · RDS PostgreSQL db.t4g.medium (2 vCPU, 4 GB)', 0.065 * $h],
                    ['Disco de la base · 20 GB', 20 * 0.115],
                    ['Redis · ElastiCache cache.t4g.micro', 0.016 * $h],
                    ['Archivos · S3, 30 GB', 30 * 0.023],
                    ['Respaldos · instantáneas, 50 GB', 50 * 0.05],
                ],
            ],
            [
                'nombre'  => 'Equivalente al servidor del laboratorio',
                'detalle' => 'Potencia parecida a la que ya tenemos instalada (16 hilos, 16 GB), con margen para crecer.',
                'partes'  => [
                    ['Servidor de la aplicación · EC2 m6i.2xlarge (8 vCPU, 32 GB)', 0.384 * $h],
                    ['Disco del servidor · EBS gp3 100 GB', 100 * 0.08],
                    ['Base de datos · RDS PostgreSQL db.m6g.large (2 vCPU, 8 GB)', 0.159 * $h],
                    ['Disco de la base · 50 GB', 50 * 0.115],
                    ['Redis · ElastiCache cache.t4g.small', 0.032 * $h],
                    ['Archivos · S3, 60 GB', 60 * 0.023],
                    ['Respaldos · instantáneas, 100 GB', 100 * 0.05],
                ],
            ],
            [
                'nombre'  => 'Equivalente, con la IA del laboratorio en la nube',
                'detalle' => 'Lo anterior más una máquina con GPU para lo que hoy hace el servidor de IA del laboratorio (voz, visión, Activo IA).',
                'partes'  => [
                    ['Todo lo del escenario anterior', 0],
                    ['Servidor de IA · EC2 g5.xlarge (GPU A10G, 24 GB)', 1.006 * $h],
                ],
            ],
        ];
    }

    // ------------------------------------------------------------- servidor

    /** @return array<string,mixed> */
    public function servidor(): array
    {
        $mem = $this->meminfo();
        $carga = $this->leer('/proc/loadavg');
        $uptime = (float) $this->leer('/proc/uptime');
        $cpu = $this->leer('/proc/cpuinfo');

        preg_match('/model name\s*:\s*(.+)/', (string) $cpu, $modelo);

        $raiz = base_path();

        return [
            'cpu'          => trim($modelo[1] ?? 'desconocido'),
            'hilos'        => preg_match_all('/^processor\s*:/m', (string) $cpu),
            'ram_total'    => $mem['MemTotal'] ?? null,
            'ram_libre'    => $mem['MemAvailable'] ?? null,
            'carga'        => $carga ? array_map('floatval', array_slice(explode(' ', $carga), 0, 3)) : null,
            'encendido'    => $uptime ? (int) floor($uptime / 86400) : null,
            'disco_total'  => @disk_total_space($raiz) ?: null,
            'disco_libre'  => @disk_free_space($raiz) ?: null,
        ];
    }

    /** @return array<string,int> bytes */
    private function meminfo(): array
    {
        $datos = [];

        foreach (explode("\n", (string) $this->leer('/proc/meminfo')) as $linea) {
            if (preg_match('/^(\w+):\s+(\d+)\s*kB/', $linea, $m)) {
                $datos[$m[1]] = (int) $m[2] * 1024;
            }
        }

        return $datos;
    }

    private function leer(string $ruta): ?string
    {
        return is_readable($ruta) ? (@file_get_contents($ruta) ?: null) : null;
    }

    // ------------------------------------------------------- base de datos

    /** @return array{tamano:int,tablas:int,mayores:list<array{tabla:string,bytes:int,filas:int}>} */
    public function baseDeDatos(): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return ['tamano' => 0, 'tablas' => 0, 'mayores' => []];
        }

        $mayores = collect(DB::select(
            'select relname as tabla, pg_total_relation_size(relid) as bytes, n_live_tup as filas
               from pg_catalog.pg_stat_user_tables order by pg_total_relation_size(relid) desc limit 10'
        ))->map(fn ($r) => ['tabla' => $r->tabla, 'bytes' => (int) $r->bytes, 'filas' => (int) $r->filas])->all();

        return [
            'tamano'  => (int) DB::selectOne('select pg_database_size(current_database()) as b')->b,
            'tablas'  => (int) DB::selectOne("select count(*) as n from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE'")->n,
            'mayores' => $mayores,
        ];
    }

    // ------------------------------------------------------------ archivos

    /**
     * Las carpetas de archivos, con su peso y lo que crecieron cada mes.
     *
     * Recorre el disco, así que se guarda seis horas: son unos miles de
     * archivos y no cambia de un minuto a otro.
     *
     * @return array{carpetas:list<array{grupo:string,carpeta:string,bytes:int,archivos:int}>,por_mes:array<string,int>,total:int,archivos:int,respaldos:array{bytes:int,cantidad:int,ultimo:?int}}
     */
    public function archivos(bool $refrescar = false): array
    {
        if ($refrescar) {
            Cache::forget('capacidad:archivos');
        }

        return Cache::remember('capacidad:archivos', now()->addHours(6), function () {
            $base = storage_path('app');
            $carpetas = [];
            $porMes = [];

            foreach (['public' => 'Públicos del sitio', 'private' => 'Privados'] as $dir => $grupo) {
                foreach (glob($base . '/' . $dir . '/*', GLOB_ONLYDIR) ?: [] as $carpeta) {
                    [$bytes, $n] = $this->recorrer($carpeta, $porMes);
                    $carpetas[] = ['grupo' => $grupo, 'carpeta' => basename($carpeta), 'bytes' => $bytes, 'archivos' => $n];
                }
            }

            $respaldos = glob($base . '/respaldos/*') ?: [];
            ksort($porMes);
            usort($carpetas, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);

            return [
                'carpetas'  => $carpetas,
                'por_mes'   => $porMes,
                'total'     => array_sum(array_column($carpetas, 'bytes')),
                'archivos'  => array_sum(array_column($carpetas, 'archivos')),
                'respaldos' => [
                    'bytes'    => array_sum(array_map('filesize', $respaldos)),
                    'cantidad' => count($respaldos),
                    'ultimo'   => $respaldos ? filesize(end($respaldos)) : null,
                ],
                'medido'    => now()->toIso8601String(),
            ];
        });
    }

    /** @return array{0:int,1:int} bytes y archivos */
    private function recorrer(string $carpeta, array &$porMes): array
    {
        $bytes = 0;
        $n = 0;

        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($carpeta, \FilesystemIterator::SKIP_DOTS));

            foreach ($it as $f) {
                if (! $f->isFile()) {
                    continue;
                }

                $tam = $f->getSize();
                $bytes += $tam;
                $n++;
                $mes = date('Y-m', $f->getMTime());
                $porMes[$mes] = ($porMes[$mes] ?? 0) + $tam;
            }
        } catch (\Throwable) {
            // Una carpeta sin permiso de lectura no tumba la página.
        }

        return [$bytes, $n];
    }

    // ----------------------------------------------------------------- uso

    /** @return array<string,mixed> */
    public function uso(): array
    {
        return Cache::remember('capacidad:uso', now()->addMinutes(30), function () {
            $tz = config('fabos.lab.timezone');
            $visitas = DB::table('analitica_visitas');

            $picoDia = (clone $visitas)->selectRaw('dia, count(*) as n, count(distinct visitante) as v')
                ->groupBy('dia')->orderByDesc('n')->first();

            $truncar = fn (string $unidad) => DB::getDriverName() === 'pgsql'
                ? "date_trunc('{$unidad}', created_at)"
                : "strftime('%Y-%m-%d %H" . ($unidad === 'minute' ? ':%M' : '') . "', created_at)";

            $picoHora = (clone $visitas)->selectRaw($truncar('hour') . ' as t, count(*) as n')->groupBy('t')->orderByDesc('n')->first();
            $picoMinuto = (clone $visitas)->selectRaw($truncar('minute') . ' as t, count(*) as n')->groupBy('t')->orderByDesc('n')->first();

            $hace30 = now($tz)->subDays(30)->toDateString();
            $diarios = (clone $visitas)->where('dia', '>=', $hace30)->selectRaw('dia, count(*) as n, count(distinct visitante) as v')->groupBy('dia')->get();

            $mes = fn (string $tabla, string $columna = 'created_at') => DB::table($tabla)
                ->where($columna, '>=', now()->subMonths(6)->startOfMonth())
                ->get([$columna])
                ->groupBy(fn ($r) => Carbon::parse($r->{$columna})->timezone($tz)->format('Y-m'))
                ->map->count()
                ->sortKeys()
                ->all();

            return [
                'desde'          => (clone $visitas)->min('dia'),
                'pico_dia'       => $picoDia ? ['dia' => $picoDia->dia, 'vistas' => (int) $picoDia->n, 'visitantes' => (int) $picoDia->v] : null,
                'pico_hora'      => $picoHora ? ['cuando' => $picoHora->t, 'vistas' => (int) $picoHora->n] : null,
                'pico_minuto'    => $picoMinuto ? ['cuando' => $picoMinuto->t, 'vistas' => (int) $picoMinuto->n] : null,
                'promedio_dia'   => (int) round($diarios->avg('n') ?? 0),
                'visitantes_dia' => (int) round($diarios->avg('v') ?? 0),
                'en_linea'       => DB::table('sessions')->where('last_activity', '>', now()->subMinutes(15)->timestamp)->count(),
                'personas'       => DB::table('users')->count(),
                'por_mes'        => [
                    'Páginas vistas'   => (clone $visitas)->where('dia', '>=', now()->subMonths(6)->startOfMonth()->toDateString())
                        ->get(['dia'])->groupBy(fn ($r) => substr((string) $r->dia, 0, 7))->map->count()->sortKeys()->all(),
                    'Reservas'         => $mes('reservations'),
                    'Proyectos'        => $mes('projects'),
                    'Personas nuevas'  => $mes('users'),
                    'Correos enviados' => $mes('notification_logs'),
                ],
            ];
        });
    }

    // -------------------------------------------------------------- código

    /** @return array<string,int> */
    public function codigo(): array
    {
        $contar = fn (string $patron) => count(glob(base_path($patron)) ?: []);

        return [
            'Modelos de datos'           => $contar('app/Models/*.php'),
            'Tablas en la base'          => $this->baseDeDatos()['tablas'],
            'Secciones del panel'        => $contar('app/Filament/Resources/*') + $contar('app/Filament/Pages/*.php'),
            'Servicios (lógica)'         => $contar('app/Services/*/*.php'),
            'Migraciones'                => $contar('database/migrations/*.php'),
            'Rutas web y API'            => app('router')->getRoutes()->count(),
            'Archivos de pruebas'        => $contar('tests/Feature/*.php') + $contar('tests/Unit/*.php'),
        ];
    }

    // ----------------------------------------------------------- proyección

    /**
     * La carga de hoy contra lo que aguanta el servidor, y lo mismo a un año.
     *
     * @return array<string,mixed>
     */
    public function proyeccion(array $uso, array $archivos, array $base): array
    {
        $capacidad = max(array_column(self::PRUEBA_DE_CARGA['resultados'], 'por_segundo'));
        $picoMinuto = $uso['pico_minuto']['vistas'] ?? 0;
        $picoPorSegundo = $picoMinuto * self::PETICIONES_POR_PAGINA / 60;

        // Lo que crecieron los archivos en los últimos tres meses completos.
        $meses = collect($archivos['por_mes'])
            ->filter(fn ($b, $m) => $m < now()->format('Y-m'))
            ->take(-3);
        $mesMayor = (int) ($meses->max() ?? 0);
        $mesPromedio = (int) ($meses->avg() ?? 0);

        // La base creció lo que tiene desde que arrancó: se proyecta a ese ritmo.
        $inicio = DB::table('users')->min('created_at');
        $mesesDeVida = $inicio ? max(1, Carbon::parse($inicio)->diffInMonths(now())) : 1;
        $baseAlMes = $base['tamano'] / $mesesDeVida;

        $escenarios = [];

        foreach (['Si el uso se mantiene' => 1, 'Si el uso se triplica' => 3, 'Si el uso se multiplica por diez' => 10] as $nombre => $x) {
            $pico = $picoPorSegundo * $x;
            $escenarios[] = [
                'nombre'        => $nombre,
                'factor'        => $x,
                'pico_por_seg'  => $pico,
                'uso_capacidad' => $capacidad ? $pico / $capacidad : null,
                'archivos'      => $archivos['total'] + 12 * $mesMayor * $x,
                'base'          => $base['tamano'] + 12 * $baseAlMes * $x,
            ];
        }

        return [
            'capacidad'        => $capacidad,
            'pico_por_seg'     => $picoPorSegundo,
            'uso_hoy'          => $capacidad ? $picoPorSegundo / $capacidad : null,
            'archivos_mes_max' => $mesMayor,
            'archivos_mes_avg' => $mesPromedio,
            'base_al_mes'      => $baseAlMes,
            'escenarios'       => $escenarios,
        ];
    }

    public static function peso(?float $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }

        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($u) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return number_format($bytes, $bytes < 10 && $i > 0 ? 1 : 0, ',', '.') . ' ' . $u[$i];
    }
}
