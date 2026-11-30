<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Activo fijo o herramienta: unidad individualizada con historial (§7). */
class Asset extends Model
{
    use SoftDeletes;

    /**
     * Cuánto se puede dejar sola una máquina que trabaja desatendida (§7).
     *
     * Una impresión 3D de seis horas es un trabajo corriente: se deja puesta y
     * uno se va. Con el valor de siempre —una hora— cualquier impresión normal
     * caía en «requiere visto bueno», y la coordinación terminaba aprobando a
     * mano lo que nunca tuvo que pasar por sus manos.
     *
     * Es con lo que nace el equipo, no una regla fija: el campo de la ficha
     * sigue mandando, para subirlo donde el trabajo largo es la norma o
     * bajarlo donde ocupar la máquina de más estorba.
     */
    public const AUTONOMIA_DESATENDIDA = 360;

    protected $fillable = [
        'area_id', 'risk_family_id', 'location_id', 'space_id', 'puede_salir', 'reserva_con_espacio', 'name', 'kind',
        'brand', 'model', 'serial', 'asset_tag', 'qr_token', 'status',
        'is_reservable', 'booking_mode', 'allows_off_hours_requests',
        'unattended_use', 'ocupa_a_quien_la_usa', 'exige_certifab', 'pool_key',
        'min_minutes', 'autonomous_minutes', 'max_minutes',
        'purchase_cost', 'purchased_at', 'warranty_until',
        'photo_path', 'video_url', 'public_description', 'is_public',
        'maintenance_resources',
        'esquema_color', 'es_de_apoyo', 'accesorios', 'observaciones',
    ];

    /**
     * El esquema de color del procedimiento INV-118 (§3.6 y §6.2.1).
     *
     * Dice qué se mira en la revisión rutinaria: el verde es lo básico de
     * cualquier herramienta, el amarillo añade lo de una impresora o un láser,
     * el rojo lo de una máquina con ejes, husillos y sistemas de seguridad. La
     * lista es la del procedimiento aprobado, palabra por palabra: es lo que
     * se audita.
     *
     * @var array<string, array{nombre: string, color: string, puntos: list<string>}>
     */
    public const ESQUEMAS = [
        'verde' => [
            'nombre' => 'Verde',
            'color'  => '#16a34a',
            'puntos' => [
                'Limpieza exterior',
                'Comprobación de partes móviles',
                'Inspección de daños visibles',
                'Revisión del cableado y conexiones eléctricas',
                'Prueba funcional básica',
                'Revisión de accesorios y consumibles',
            ],
        ],
        'amarillo' => [
            'nombre' => 'Amarillo',
            'color'  => '#ca8a04',
            'puntos' => [
                'Limpieza exterior',
                'Comprobación de partes móviles',
                'Inspección de daños visibles',
                'Revisión de la estructura externa',
                'Revisión del cableado y conexiones eléctricas',
                'Revisión de accesorios',
                'Verificación de estado del área de trabajo',
                'Comprobación de sistemas de refrigeración',
                'Revisión de correas y/o poleas',
                'Comprobación de sistema de control y correcto funcionamiento',
            ],
        ],
        'rojo' => [
            'nombre' => 'Rojo',
            'color'  => '#dc2626',
            'puntos' => [
                'Limpieza exterior',
                'Revisión de la estructura y robustez',
                'Verificación de cables y conexiones eléctricas',
                'Inspección de sistemas de lubricación',
                'Revisión de componentes mecánicos clave (husillos, guías lineales, etc.)',
                'Inspección de herramientas y portaherramientas',
                'Verificación de los ejes de movimiento',
                'Inspección de sistemas de control y/o pantallas',
                'Revisión de la calidad de las superficies de trabajo',
                'Inspección de sistemas de seguridad y emergencia',
                'Revisión de sistemas de aspiración de virutas y/o colección de polvo',
            ],
        ],
    ];

    /** Nombre del esquema, para listas y formatos. */
    public static function nombresDeEsquema(): array
    {
        return collect(self::ESQUEMAS)->map(fn ($e) => $e['nombre'])->all();
    }

    /**
     * Los esquemas con su semáforo al lado, para selectores que admiten HTML.
     *
     * @return array<string, string>
     */
    public static function esquemasConColor(): array
    {
        return collect(self::ESQUEMAS)->map(fn ($e) => '<span style="display:inline-flex;align-items:center;gap:.5rem">'
            . '<span style="width:.8rem;height:.8rem;border-radius:50%;background:' . $e['color'] . ';box-shadow:0 0 0 2px ' . $e['color'] . '33"></span>'
            . e($e['nombre']) . '</span>')->all();
    }

    /** Lo que se revisa según su esquema de color; vacío si no tiene. */
    public function puntosDeRevision(): array
    {
        return self::ESQUEMAS[$this->esquema_color]['puntos'] ?? [];
    }

    /**
     * Si lleva hoja de vida (formato INV-113-f1).
     *
     * Los equipos de apoyo del Anexo 2 —fuentes, multímetros, osciloscopios,
     * gafas de realidad virtual— no la llevan: hay unidades de sobra y que una
     * falle no detiene el laboratorio. Los computadores tampoco: los mantiene
     * Tecnología (ADF-507).
     */
    public function llevaHojaDeVida(): bool
    {
        return ! $this->es_de_apoyo && $this->kind !== 'computador';
    }

    /**
     * El modo por defecto también en memoria, no solo en la base de datos.
     *
     * Sin esto, un activo recién creado tiene `booking_mode` nulo hasta que se
     * relee, y el motor de reservas lo interpretaría como «no es directa».
     */
    protected $attributes = [
        'booking_mode' => 'directa',
        'allows_off_hours_requests' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_reservable'  => 'boolean',
            'is_public'      => 'boolean',
            'unattended_use' => 'boolean',
            'ocupa_a_quien_la_usa' => 'boolean',
            // Nulo a propósito: es «lo que diga la regla», distinto de «no».
            'exige_certifab' => 'boolean',
            'allows_off_hours_requests' => 'boolean',
            'purchased_at'   => 'date',
            'warranty_until' => 'date',
            'purchase_cost'  => 'decimal:2',
            'maintenance_resources' => 'array',
            'es_de_apoyo'    => 'boolean',
            'accesorios'     => 'array',
        ];
    }

    /**
     * Qué clase de cosa es.
     *
     * `computador` va aparte de «activo fijo» porque se reserva de otra manera:
     * no exige certifab —usar un computador no es operar una máquina de riesgo—
     * y su valor está en la hora de uso, no en el material que consume.
     */
    /** Que significa que este equipo dependa de otro (§7). */
    public const MODOS_DEPENDENCIA = [
        'operativo' => 'Tiene que estar operativo',
        'junto'     => 'Se reserva junto con este',
        'opcional'  => 'Se ofrece al reservar',
    ];

    public const TIPOS = [
        'fijo'        => 'Activo fijo',
        'herramienta' => 'Herramienta',
        'computador'  => 'Computador',
    ];

    /**
     * Lo que se presta: herramientas y computadores.
     *
     * Un computador de la sala de cómputo se toma como una herramienta —se
     * marca dentro de la sala, no pide certifab, no se libera por llegar
     * tarde—, pero no es una: se lista y se cuenta aparte. Todo lo que pregunta
     * «¿se presta?» mira esta lista, no el tipo.
     */
    public const DE_PRESTAMO = ['herramienta', 'computador'];

    /** Un estado distinto de operativo bloquea la agenda (§8). */
    /** Cómo se toma este recurso (§10). El modo puede exigir más que la
     *  autonomía de la persona, nunca menos. */
    public const MODOS_RESERVA = [
        'directa'        => 'Directa: quien esté habilitado reserva',
        'con_aprobacion' => 'Con aprobación: siempre pasa por la coordinación',
        'solo_solicitud' => 'Solo solicitud: no se reserva, se pide',
    ];

    /**
     * Se puede pedir fuera de la franja atendida.
     *
     * Lo que no se reserva sino que se pide admite pedidos fuera de horario por
     * definición: es de lo que se trata. En el resto es una decisión explícita.
     */
    public function admitePedidosFueraDeJornada(): bool
    {
        return $this->allows_off_hours_requests || $this->booking_mode === 'solo_solicitud';
    }

    public const ESTADOS = [
        'operativo'         => 'Operativo',
        'mantenimiento'     => 'En mantenimiento',
        'fuera_de_servicio' => 'Fuera de servicio',
        'baja'              => 'Dado de baja',
    ];

    /** URL de la foto, o null si no tiene. */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/' . $this->photo_path) : null;
    }

    /** Proyectos que declararon usar este equipo (§11). */
    public function projects(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_assets')->withTimestamps();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function riskFamily(): BelongsTo
    {
        return $this->belongsTo(RiskFamily::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Sin compresor no hay CNC; sin aspiradora no hay láser (§7). */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'asset_dependencies', 'asset_id', 'depends_on_asset_id')
            ->withPivot('note', 'modo')
            ->withTimestamps();
    }

    /** Las fotos confirmadas en Activo IA: con ellas se reconoce la próxima vez. */
    public function fotosDeInventario(): MorphMany
    {
        return $this->morphMany(FotoDeInventario::class, 'registro')->latest('id');
    }

    /**
     * La foto de reconocimiento más reciente que siga en el servidor.
     *
     * Solo para las listas del panel: es una foto de trabajo y su enlace va
     * firmado y pide sesión. La tienda y la vitrina no la usan, así que
     * enseñarla aquí no la publica.
     */
    public function fotoDeReconocimientoUrl(): ?string
    {
        foreach ($this->fotosDeInventario as $foto) {
            if ($enlace = $foto->enlace()) {
                return url($enlace);
            }
        }

        return null;
    }

    public function reservations(): MorphMany
    {
        return $this->morphMany(Reservation::class, 'reservable');
    }

    /** Reservable de verdad: además de estar marcado, debe estar operativo. */
    public function isBookable(): bool
    {
        return $this->is_reservable
            && $this->status === 'operativo'
            && ! $this->dependencies()->where('status', '!=', 'operativo')->exists();
    }

    /** Personas declaradas para asesorar sobre este equipo (§10). */
    public function advisors(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'asset_advisors')
            ->withPivot('es_responsable')
            ->withTimestamps();
    }

    /** El espacio donde se usa; distinto del mueble donde se guarda (§7). */
    /** Sus órdenes de trabajo: las que lo detienen y lo devuelven (§8). */
    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /** Herramienta o kit: se toma dentro de un espacio, no se reserva suelta. */
    /**
     * El número del activo, a tres cifras: 007, 042, 115.
     *
     * Es el consecutivo con que se registró, y es como se nombra en voz alta
     * y en una etiqueta; con más de 999 activos sale con las cifras que haga
     * falta.
     */
    public function numero(): string
    {
        return str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    public function esHerramienta(): bool
    {
        return in_array($this->kind, self::DE_PRESTAMO, true);
    }

    /**
     * Si para usar esto hace falta estar habilitado (§7).
     *
     * El certifab dice que alguien te vio operar una maquina. Una herramienta
     * que se presta no es una maquina: se pide, se usa y se devuelve. Exigir
     * un curso para llevarse un multimetro solo consigue que nadie lo pida.
     *
     * La ficha del equipo manda sobre la regla, en los dos sentidos. Es lo que
     * se le marca al robot, que se presta pero no se le entrega a cualquiera,
     * y responde a «deberia ser herramienta y activo fijo a la vez»: lo que se
     * queria del activo fijo era justo esto.
     */
    public function exigeCertifab(): bool
    {
        if ($this->exige_certifab !== null) {
            return (bool) $this->exige_certifab;
        }

        return ! ($this->esHerramienta() && \App\Support\Settings::prestamoSinCertifab());
    }

    /** Lo que se reserva SIEMPRE con este equipo. */
    public function seReservanJunto()
    {
        return $this->dependencies()->wherePivot('modo', 'junto');
    }

    /** Lo que se OFRECE al reservar, y decide quien reserva. */
    public function complementosOpcionales()
    {
        return $this->dependencies()->wherePivot('modo', 'opcional');
    }

    /**
     * Reservar este equipo reserva tambien su espacio.
     *
     * Unas gafas de realidad virtual sin la sala donde estan no sirven de
     * nada: quien las reserva ocupa el sitio, aunque no lo pida.
     */
    public function arrastraSuEspacio(): bool
    {
        return $this->reserva_con_espacio && $this->space_id !== null;
    }

    /** Las relaciones con su modo, para poder editarlas con su dato. */
    public function dependenciasConModo(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetDependency::class, 'asset_id');
    }
}
