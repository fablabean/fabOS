<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'email', 'password', 'user_category_id', 'document_number',
    'phone', 'status', 'external_id', 'identity_verified_at',
    'identity_verified_via', 'category_confirmed', 'locale', 'email_verified_at',
    'carnet_subject', 'carnet_linked_at', 'recibe_proyectos',
    'tipo_contrato', 'contrato_flexible', 'area_de_nomina', 'jefe_inmediato',
    'modalidad_trabajo', 'enlace_reunion', 'distincion',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, \Filament\Models\Contracts\HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** Roles internos (§5). El rol es distinto de la categoria de la persona. */
    public const ROL_CONSULTOR     = 'consultor';
    public const ROL_ADMINISTRADOR = 'administrador';
    public const ROL_SUPERADMIN    = 'superadmin';

    /**
     * Comunicaciones de la Universidad. Entra al panel, pero **solo al banco de
     * contenido**: viene a buscar material para divulgación, no a mirar
     * reservas ni saldos. Por eso no está en ROLES_BACKOFFICE —que es la lista
     * de quien administra el laboratorio— y cada recurso sigue exigiendo esa.
     */
    public const ROL_COMUNICACIONES = 'comunicaciones';

    /**
     * Practicante: atiende el laboratorio, no lo administra.
     *
     * Entra al panel, pero solo a lo que se le abra en *Roles y accesos*. Sin
     * un rol propio, la unica forma de que un practicante pudiera cerrar una
     * reserva era hacerlo consultor —y entonces veia el presupuesto, los
     * saldos y los datos de todas las personas—.
     */
    public const ROL_PRACTICANTE = 'practicante';

    public const ROLES_BACKOFFICE = [
        self::ROL_CONSULTOR,
        self::ROL_PRACTICANTE,
        self::ROL_ADMINISTRADOR,
        self::ROL_SUPERADMIN,
    ];

    /**
     * Los roles FIJOS: vienen con el codigo y no se borran. Los demas los crea
     * el laboratorio desde Roles y accesos, y la lista completa —fijos y
     * creados— la da `Roles::todos()`. Todo lo que antes leia esta constante
     * lee aquella.
     */
    public const ROLES = [
        self::ROL_PRACTICANTE    => 'Practicante',
        self::ROL_CONSULTOR      => 'Consultor',
        self::ROL_ADMINISTRADOR  => 'Administrador',
        self::ROL_COMUNICACIONES => 'Comunicaciones',
        self::ROL_SUPERADMIN     => 'Superadmin',
    ];

    /**
     * Quien es «del equipo»: acompana reservas, recibe traspasos, ve el
     * inventario. Los fijos de ROLES_BACKOFFICE mas los que el laboratorio
     * haya creado marcados como del equipo. Es un metodo y no la constante
     * porque la lista vive en la base de datos.
     *
     * @return list<string>
     */
    public static function rolesDelEquipo(): array
    {
        return \App\Support\Roles::delEquipo();
    }

    /**
     * Quien entra al backoffice. Sin esto, Filament en entorno local deja pasar
     * a CUALQUIER usuario autenticado: un estudiante que pide su codigo por
     * correo llegaria al panel de administracion.
     *
     * Entra quien tenga cualquier rol que exista: lo que ve dentro lo dice la
     * matriz, y un rol sin nada marcado ve solo el tablero.
     */
    /**
     * Lo que le falte, tomado de su perfil profesional; lo que ya tenga, no
     * se toca. El perfil es más nuevo, pero no necesariamente más cierto.
     */
    public function rellenarHuecosCon(ProfessionalProfile $perfil): void
    {
        $this->fill(array_filter([
            'phone'           => $this->phone ?: $perfil->phone,
            'document_number' => $this->document_number ?: $perfil->document_number,
        ]));

        if ($this->isDirty()) {
            $this->save();
        }
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === 'activo'
            && $this->hasAnyRole(array_keys(\App\Support\Roles::todos()));
    }

    /**
     * Quién puede mandar a imprimir y escanear en la multifuncional del lab.
     *
     * Estudiantes y colaboradores con la cuenta activa, y el equipo. Se
     * pregunta en el servidor en cada petición, no solo para pintar el botón:
     * una cuenta que se desactiva deja de poder usarla en ese mismo momento.
     */
    public function puedeUsarLaImpresora(): bool
    {
        if ($this->status !== 'activo') {
            return false;
        }

        if ($this->hasAnyRole(\App\Support\Roles::delEquipo())) {
            return true;
        }

        $categoria = $this->category;

        return $categoria !== null
            && ($categoria->esDeEstudiante() || $categoria->slug === 'colaborador');
    }

    /** Quien puede mirar el banco de contenido: lo dice la matriz, como todo. */
    public function puedeVerElContenido(): bool
    {
        return $this->puedeVerLaSeccion('contenido');
    }

    /**
     * Si esta persona entra a una seccion del panel (§5).
     *
     * **El superadmin entra siempre**, sin consultar nada. Un permiso que se le
     * pueda quitar es la forma de quedarse fuera del sistema sin manera de
     * volver a entrar: bastaria un clic mal dado en la propia pantalla de
     * permisos para cerrar la puerta por dentro.
     *
     * Para el resto manda la matriz, que vive en la base y se edita en
     * *Configuracion → Roles y accesos*.
     */
    public function puedeVerLaSeccion(string $clave): bool
    {
        return $this->puedeEnLaSeccion('ver', $clave);
    }

    /**
     * Si esta persona puede hacer algo —ver, crear, editar, borrar— en una
     * seccion.
     *
     * **Sin ver no hay nada mas.** Poder editar algo que no se puede abrir no
     * es un permiso, es un estado imposible; dejarlo existir es como acaban
     * apareciendo botones que fallan al pulsarlos.
     */
    /**
     * Particulas que van pegadas al apellido que arrastran: «de la Cruz» es
     * un apellido, no tres.
     */
    private const PARTICULAS = [
        'de', 'del', 'la', 'las', 'los', 'y', 'e', 'van', 'von', 'da', 'das', 'dos', 'di', 'san', 'santa',
    ];

    /**
     * El nombre partido en dos: los nombres por un lado, los apellidos por otro.
     *
     * **Es una conjetura, no un dato.** En `users` solo vive `name`: nadie
     * guardo nombres y apellidos por separado, asi que esto se deduce de como
     * se escriben los nombres aqui. Por eso solo se parte cuando la conjetura
     * es razonablemente segura -cuatro partes o mas, que son dos nombres y dos
     * apellidos- y se devuelve null en cuanto hay duda.
     *
     * Con tres partes no se sabe: «Ana Maria Ruiz» puede ser dos nombres y un
     * apellido, o uno y dos. Partir mal el nombre de alguien es peor que no
     * partirlo, asi que ahi no se toca y se deja que la linea fluya sola.
     *
     * @return array{0:string,1:string}|null  nombres y apellidos, o null si no se sabe
     */
    public function nombreYApellidos(): ?array
    {
        $partes = preg_split('/\s+/', trim((string) $this->name)) ?: [];

        if (count($partes) < 4) {
            return null;
        }

        // Dos apellidos contados desde el final, arrastrando sus particulas.
        $corte = count($partes);

        for ($apellido = 0; $apellido < 2 && $corte > 1; $apellido++) {
            $corte--;

            while ($corte > 1 && in_array(mb_strtolower($partes[$corte - 1]), self::PARTICULAS, true)) {
                $corte--;
            }
        }

        $nombres = array_slice($partes, 0, $corte);

        // Si lo que queda de nombre son solo particulas, la conjetura era
        // mala: nadie se llama «de la». Se deja el nombre entero.
        $soloParticulas = $nombres === [] || collect($nombres)
            ->every(fn (string $parte) => in_array(mb_strtolower($parte), self::PARTICULAS, true));

        if ($soloParticulas) {
            return null;
        }

        return [
            implode(' ', $nombres),
            implode(' ', array_slice($partes, $corte)),
        ];
    }

    public function puedeEnLaSeccion(string $accion, string $clave): bool
    {
        if ($this->hasRole(self::ROL_SUPERADMIN)) {
            return true;
        }

        // `can` y no `hasPermissionTo`: el segundo revienta cuando el permiso
        // no existe todavia —una seccion recien añadida, una base sin sembrar—
        // y una pantalla que revienta al mirarla es peor que una cerrada.
        if (! $this->can('ver.' . $clave)) {
            return false;
        }

        return $accion === 'ver' || $this->can($accion . '.' . $clave);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'identity_verified_at' => 'datetime',
            'carnet_linked_at'     => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            // Sin esto llega como texto y la cuenta revienta al escribir «leído
            // hace un momento», que es justo la linea que se añadio para
            // tranquilizar a quien pego su calendario.
            'external_calendar_synced_at' => 'datetime',
            'category_confirmed'   => 'boolean',
            'recibe_proyectos'     => 'boolean',
            'contrato_flexible'    => 'boolean',
            'password'             => 'hashed',
        ];
    }

    /** Áreas de las que responde, y por tanto en las que puede certificar. */
    public function responsibleAreas(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'area_responsibles')
            ->withPivot('is_backup')
            ->withTimestamps();
    }

    public function esResponsableDe(?int $areaId): bool
    {
        return $areaId !== null
            && $this->responsibleAreas()->whereKey($areaId)->exists();
    }

    /**
     * Quién debe usar segundo factor (§16): quien puede cambiar el catálogo,
     * los permisos o el dinero. Un consultor solo mira.
     */
    public function segundoFactorObligatorio(): bool
    {
        // En el computador de quien desarrolla se puede apagar (ver
        // config/fabos.php). Solo en «local»: en producción no hay manera.
        if (app()->environment('local') && ! config('fabos.sesion.segundo_factor_en_local', true)) {
            return false;
        }

        return $this->hasAnyRole([self::ROL_ADMINISTRADOR, self::ROL_SUPERADMIN]);
    }

    public function tieneSegundoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * El cargo, para ponerlo al lado del nombre: el rol en el panel si lo
     * tiene, y si no, su categoria. «Ana Pérez · Practicante».
     */
    public function cargo(): ?string
    {
        $roles = $this->roles
            ->pluck('name')
            ->map(fn (string $r) => \App\Support\Roles::etiqueta($r))
            ->implode(', ');

        return $roles ?: $this->category?->name;
    }

    public function etiquetaConCargo(): string
    {
        $cargo = $this->cargo();
        $distincion = $this->distincion ? '★ ' . $this->distincion : null;

        return implode(' · ', array_filter([$this->name, $distincion, $cargo]));
    }

    public function certifabs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Certifab::class);
    }

    /** Equipos sobre los que esta declarada para asesorar (§10). */
    public function assetAdvisories(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'asset_advisors')
            ->withPivot('es_responsable')
            ->withTimestamps();
    }

    /** Patron semanal de jornada, una fila por dia (§5). */
    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function reportesDeExtras(): HasMany
    {
        return $this->hasMany(ReporteDeExtras::class);
    }

    /**
     * Contrato flexible: no hace horas extras. Lo que trabaja fuera de su
     * jornada —un sábado— se le compensa con tiempo dentro de la semana
     * siguiente, y solo se le reconoce el recargo nocturno.
     */
    public function tieneContratoFlexible(): bool
    {
        return (bool) $this->contrato_flexible;
    }

    public const TRABAJO_NORMAL = 'normal';
    public const TRABAJO_HIBRIDO = 'hibrida';
    public const TRABAJO_FLEXIBLE = 'flexible';

    /**
     * Modalidad de trabajo (§5): qué puede cambiar la persona de su semana.
     *
     * Normal: su horario es el de siempre, en el laboratorio. Híbrida: reparte
     * las horas de cada día entre presencial y remoto. Flexible: además mueve
     * el horario de un día (de 14:00 a 22:00 en vez de 8:00 a 17:30).
     */
    public const MODALIDADES_DE_TRABAJO = [
        self::TRABAJO_NORMAL => 'Normal',
        self::TRABAJO_HIBRIDO => 'Híbrida',
        self::TRABAJO_FLEXIBLE => 'Flexible',
    ];

    public function modalidadDeTrabajo(): string
    {
        return isset(self::MODALIDADES_DE_TRABAJO[$this->modalidad_trabajo]) ? $this->modalidad_trabajo : self::TRABAJO_NORMAL;
    }

    /** Los cambios de horario por fecha (§5). */
    public function jornadasDelDia(): HasMany
    {
        return $this->hasMany(JornadaDelDia::class);
    }

    public function workSchedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(UserCategory::class, 'user_category_id');
    }

    /** Pertenece a la institucion segun su correo (§5). */
    public function isInstitutional(): bool
    {
        return self::correoInstitucional($this->email);
    }

    /**
     * Sin dominio configurado, nadie es institucional.
     *
     * El guarda importa. Sin el, una instalacion nueva heredaba el dominio de
     * la EAN y quien entrara con ese correo en el fablab de otra ciudad quedaba
     * registrado como estudiante suyo, sin que nadie lo hubiera decidido.
     *
     * La comparacion incluye la arroba a proposito: sin ella, `noejemplo.edu.co`
     * pasaria por `ejemplo.edu.co`.
     */
    public static function correoInstitucional(string $email): bool
    {
        $dominio = trim((string) config('fabos.identity.institutional_domain'));

        return $dominio !== '' && str_ends_with(strtolower($email), '@' . strtolower($dominio));
    }

    /**
     * El nick institucional: lo que va antes de la arroba en un correo de la
     * Universidad. No se repite, y por eso identifica mejor que el nombre.
     * Para un correo de fuera no hay nick: ahí la parte local no es de nadie.
     */
    public static function nickDe(?string $email): ?string
    {
        if (blank($email) || ! self::correoInstitucional($email)) {
            return null;
        }

        $nick = strtolower(trim(explode('@', $email, 2)[0]));

        return $nick !== '' ? $nick : null;
    }

    /**
     * Lo que alguien escribe para identificarse, vuelto correo: «ehansen» es
     * ehansen@universidadean.edu.co; un correo completo se deja como está.
     */
    public static function correoDesde(string $identificador): string
    {
        $texto = strtolower(trim($identificador));
        $dominio = strtolower(trim((string) config('fabos.identity.institutional_domain')));

        if ($texto === '' || str_contains($texto, '@') || $dominio === '') {
            return $texto;
        }

        return preg_match('/^[a-z0-9._+-]+$/', $texto) ? $texto . '@' . $dominio : $texto;
    }

    /**
     * Las iniciales, para el circulo de la barra cuando no hay foto: la
     * primera letra de las dos primeras palabras del nombre.
     */
    public function iniciales(): string
    {
        $palabras = preg_split('/\s+/u', trim((string) $this->name)) ?: [];
        $letras = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(array_filter($palabras), 0, 2));

        return implode('', $letras) ?: '?';
    }

    public function fotoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/' . $this->photo_path) : null;
    }

    /** La misma foto en el panel. */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->fotoUrl();
    }

    protected static function booted(): void
    {
        // El nick va siempre pegado al correo: cambia el correo, cambia el nick.
        static::saving(function (self $user) {
            // La modalidad flexible es la misma que el contrato flexible de la
            // nómina: se cambia aquí y vale en los dos.
            if ($user->isDirty('modalidad_trabajo')) {
                $user->contrato_flexible = $user->modalidad_trabajo === self::TRABAJO_FLEXIBLE;
            }

            if ($user->isDirty('email') || ($user->nick === null && $user->email)) {
                $user->nick = self::nickDe($user->email);
            }
        });

        /*
         * La bienvenida (§12), aqui y no en cada sitio donde nace una cuenta:
         * nacen por el codigo al correo, por el panel, por una matricula, por
         * una preinscripcion... y la que se olvidara dejaria a alguien en cero
         * hasta el lunes. Tambien cuando cambia la categoria: pasar a diplomado
         * completa hasta lo del diplomado. El servicio decide si toca algo.
         */
        static::saved(function (self $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('user_category_id') || $user->wasChanged('status')) {
                app(\App\Services\Money\Bienvenida::class)->dar($user, auth()->user());
            }

            /*
             * La cuenta del libro se llama como la persona, siempre.
             *
             * Guardaba el nombre del día en que se abrió y no lo volvía a
             * mirar: la cuenta de sistema con la que se instaló seguía
             * diciendo «Erick Hansen» después de llamarse «Fablab Master», y
             * en Cuentas aparecían dos Ericks con saldos distintos. El nombre
             * no entra en el hash de ningún asiento: cambiarlo no toca la
             * cadena del libro.
             */
            if ($user->wasChanged('name')) {
                \App\Models\LedgerAccount::where('code', 'usuario:' . $user->id)
                    ->update(['name' => $user->name]);
            }
        });
    }
}
