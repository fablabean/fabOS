<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un proyecto, de la idea al acta de cierre (§11). */
class Project extends Model
{
    protected $fillable = [
        'code', 'name', 'stage', 'status', 'source', 'is_internal', 'client_kind',
        'client_person_kind', 'client_document_type', 'client_document',
        'client_legal_name', 'client_representative', 'client_address', 'contract_sent_at',
        'contact_name', 'contact_email', 'contact_phone', 'organization',
        'requested_by', 'lead_id', 'area_id',
        'summary', 'reference_image_path', 'notes', 'agreed_value', 'estimated_value',
        'starts_on', 'due_on', 'closed_at', 'closing_notes', 'proposal_sent_at', 'opened_at', 'aproximado_de', 'review_week',
        'accepted_at', 'accepted_by', 'acceptance_note',
        'modality', 'alliance_open', 'alliance_public', 'alliance_pitch', 'market_value',
        'paused_at', 'awaits_client', 'pause_reminded_at', 'avance_manual',
    ];

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'avance_manual' => 'integer',
            'alliance_open' => 'boolean',
            'alliance_public' => 'boolean',
            'contract_sent_at' => UtcDateTime::class,
            'starts_on' => 'date',
            'due_on'    => 'date',
            'review_week' => 'date',
            'closed_at'        => UtcDateTime::class,
            'opened_at'        => UtcDateTime::class,
            'proposal_sent_at' => UtcDateTime::class,
            'accepted_at'      => UtcDateTime::class,
            'paused_at'         => UtcDateTime::class,
            'awaits_client'     => 'boolean',
            'pause_reminded_at' => UtcDateTime::class,
        ];
    }

    /** El embudo, en orden. El orden es la regla: no se salta ninguna. */
    public const ETAPAS = [
        'idea'      => 'Idea',
        'propuesta' => 'Propuesta',
        'contrato'  => 'Contrato',
        'brief'     => 'Brief',
        'ejecucion' => 'En ejecución',
        // Entregado, y a la espera de que llegue la plata: no esta en
        // ejecucion —ya no hay nada que fabricar— ni cerrado —no se cierra
        // sin cobrar—. Sin esta etapa, esos proyectos se contaban como en
        // marcha o desaparecian del embudo.
        'pago'      => 'Falta el pago',
        // «Finalizado» y no «Cerrado»: el estado «cerrado» se llama
        // «Archivado», y la etapa y el estado no deben sonar a lo mismo.
        'cierre'    => 'Finalizado',
    ];

    /**
     * El embudo de un vistazo: cuantos proyectos hay en cada etapa.
     *
     * Las cinco primeras cuentan lo **activo**, que es trabajo por delante. La
     * de cierre cuenta lo **cerrado este año**: el total historico crece para
     * siempre y a los dos años deja de decir nada, mientras que «cuantos
     * entregamos este año» se lee de un golpe.
     *
     * Cada etapa lleva ademas la plata que mueve —lo acordado, o lo estimado
     * mientras no haya acuerdo—. Un embudo con solo el conteo dice que hay
     * cuatro cosas en propuesta; con el valor dice si vale la pena empujarlas.
     *
     * @return array<int, array{etapa: string, nombre: string, cuantos: int, valor: int, cerrada: bool}>
     */
    public static function resumenDelEmbudo(?int $ano = null): array
    {
        $ano ??= (int) now(config('fabos.lab.timezone'))->year;

        // Lo acordado manda; si todavia no hay acuerdo, lo estimado. Un
        // compromiso interno vale cero acordado a proposito, y ahi el estimado
        // es justo lo que se quiere ver: lo que costaria si se cobrara.
        $valor = 'coalesce(nullif(agreed_value, 0), estimated_value, 0)';

        $activos = static::query()
            ->soloServicios()
            ->where('status', 'activo')
            ->selectRaw("stage, count(*) as cuantos, sum($valor) as valor")
            ->groupBy('stage')
            ->get()
            ->keyBy('stage');

        // Por la fecha de cierre; si no la tiene —se cerro cambiando el
        // estado a mano, antes de que el modelo la pusiera solo—, por la
        // ultima vez que se toco. Seis proyectos cerrados sin fecha dejaban
        // la tarjeta de cierre en cero con todo el ano trabajado.
        $cerrados = static::query()
            ->soloServicios()
            ->where('status', 'cerrado')
            ->whereRaw('extract(year from coalesce(closed_at, updated_at)) = ?', [$ano])
            ->selectRaw("count(*) as cuantos, sum($valor) as valor")
            ->first();

        $enPausa = static::query()
            ->soloServicios()
            ->where('status', 'pausado')
            ->selectRaw("count(*) as cuantos, sum($valor) as valor")
            ->first();

        $tarjetas = [];

        foreach (self::ETAPAS as $etapa => $nombre) {
            $esCierre = $etapa === 'cierre';
            $fila = $esCierre ? $cerrados : $activos->get($etapa);

            $tarjetas[] = [
                'etapa'   => $etapa,
                'nombre'  => $nombre,
                'cuantos' => (int) ($fila->cuantos ?? 0),
                'valor'   => (int) ($fila->valor ?? 0),
                'cerrada' => $esCierre,
                'pausa'   => false,
            ];
        }

        /*
         * Lo pausado va en su propia tarjeta, no repartido por etapas.
         *
         * El embudo mide lo que se mueve; un proyecto parado en propuesta
         * sumado a los que estan vivos diria que hay mas cosas avanzando de
         * las que hay. Aparte se ve, y se ve que no avanza.
         */
        $tarjetas[] = [
            'etapa'   => 'pausado',
            'nombre'  => 'En pausa',
            'cuantos' => (int) ($enPausa->cuantos ?? 0),
            'valor'   => (int) ($enPausa->valor ?? 0),
            'cerrada' => false,
            'pausa'   => true,
        ];

        return $tarjetas;
    }

    public const ESTADOS = [
        'activo'     => 'Activo',
        // Parado, no muerto. Un proyecto que espera una firma, una pieza que
        // no llega o el semestre siguiente sigue vivo: marcarlo descartado
        // para que deje de aparecer como atrasado es perder el rastro de que
        // hay que volver a el.
        'pausado'    => 'En pausa',
        'ganado'     => 'Ganado',
        'perdido'    => 'Perdido',
        'descartado' => 'Descartado',
        // Se llama «archivado» y no «cerrado»: la etapa de cierre ya se llama
        // «Cerrado», y dos cosas distintas con el mismo nombre en la misma
        // ficha hacen dudar de cuál se está tocando. La clave no cambia.
        'cerrado'    => 'Archivado',
    ];

    public function estaEnPausa(): bool
    {
        return $this->status === 'pausado';
    }

    /** Quién firma: una persona con su cédula, o una empresa con su NIT. */
    public const PERSONAS = [
        'natural'  => 'Persona natural',
        'juridica' => 'Persona jurídica (empresa u organización)',
    ];

    public const DOCUMENTOS = [
        'CC'  => 'Cédula de ciudadanía',
        'CE'  => 'Cédula de extranjería',
        'PA'  => 'Pasaporte',
        'NIT' => 'NIT',
    ];

    public function esPersonaJuridica(): bool
    {
        return $this->client_person_kind === 'juridica';
    }

    /**
     * A nombre de quién va el contrato, en una línea.
     *
     * «Acrílicos del Norte S.A.S. · NIT 900.123.456-7 · representante legal
     * Marcela Ruiz», o «Marcela Ruiz · CC 52.123.456». Es lo que se copia al
     * encabezado del contrato sin preguntar nada por WhatsApp.
     */
    public function quienFirma(): ?string
    {
        if (! $this->client_person_kind) {
            return null;
        }

        $documento = $this->client_document
            ? ($this->client_document_type ?: 'Doc.') . ' ' . $this->client_document
            : null;

        if ($this->esPersonaJuridica()) {
            return collect([
                $this->client_legal_name ?: $this->organization,
                $documento,
                $this->client_representative ? 'representante legal ' . $this->client_representative : null,
            ])->filter()->implode(' · ');
        }

        return collect([$this->contact_name, $documento])->filter()->implode(' · ');
    }

    /** El contrato más reciente cargado en Documentos, si lo hay. */
    public function contratoVigente(): ?ProjectDocument
    {
        return $this->documents()->where('kind', 'contrato')->latest('id')->first();
    }

    /**
     * De quién es el encargo. Cambia el trámite, no el trabajo.
     *
     * Un área de la propia institución no paga: mueve presupuesto por la venta
     * interna, un circuito de cuatro manos que no se corre en tres días. Un
     * estudiante no pasa por nada de eso, y una empresa de fuera tampoco.
     */
    public const CLIENTES = [
        'interno'    => 'Área o facultad de la Universidad',
        'estudiante' => 'Estudiante',
        'externo'    => 'Empresa u organización de fuera',
    ];

    /**
     * Cómo se relaciona el laboratorio con el proyecto (§11).
     *
     * Servicio: un cliente encarga y paga. Alianza: varias partes ponen algo
     * cada una —el laboratorio entre ellas— y lo que se construye es de todos
     * según lo que pusieron. Cambia quién es parte y cómo se habla del dinero;
     * el embudo, las tareas y los costos son los mismos.
     */
    public const MODALIDADES = [
        'servicio' => 'Servicio: un cliente encarga',
        'alianza'  => 'Alianza: varias partes aportan',
    ];

    public function esAlianza(): bool
    {
        return $this->modality === 'alianza';
    }

    /** Las jornadas extra abiertas por este proyecto (§5). */
    public function jornadas(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    /** Los bloqueos de agenda del equipo dedicados a este proyecto (§5). */
    public function bloqueos(): BelongsToMany
    {
        return $this->belongsToMany(ScheduleException::class, 'project_schedule_exception');
    }

    public function partners(): HasMany
    {
        return $this->hasMany(ProjectPartner::class)->orderByRaw("array_position(ARRAY['laboratorio','iniciador','aliado','inversor'], role)")->orderBy('id');
    }

    /** Lo que ponen entre todos los confirmados, en pesos. */
    public function totalAportado(): int
    {
        return (int) $this->partners()->confirmados()->sum('contribution_value');
    }

    /** Cuánta participación está repartida entre los confirmados. */
    public function participacionRepartida(): float
    {
        return (float) $this->partners()->confirmados()->sum('share_percent');
    }

    /*
     |--------------------------------------------------------------------------
     | Una alianza se lee de dos maneras
     |--------------------------------------------------------------------------
     | Cuánto vale el proyecto allá afuera —y qué parte de eso es nuestra— y
     | cuánto nos cuesta ponerlo en pie. No es lo mismo que un servicio, donde
     | hay un cliente y un precio: aquí no entra plata por hacerlo, se pone y
     | se espera. Por eso estas cifras van aparte del embudo de servicios, que
     | mide trabajo vendido.
     */

    /**
     * La fila del laboratorio entre las partes, si ya está.
     *
     * Por la relación y no por una consulta: así una pantalla que precarga
     * `partners` resuelve todas las alianzas sin volver a la base por cada una.
     */
    public function parteDelLaboratorio(): ?ProjectPartner
    {
        return $this->partners
            ->first(fn (ProjectPartner $p) => $p->role === 'laboratorio' && $p->estaConfirmado());
    }

    /** Nuestro porcentaje pactado en esta alianza. */
    public function participacionDelLaboratorio(): float
    {
        return (float) ($this->parteDelLaboratorio()?->share_percent ?? 0);
    }

    /** Lo que nos corresponde del valor de mercado, en pesos. */
    public function nuestraParteDelMercado(): int
    {
        return (int) round((int) $this->market_value * $this->participacionDelLaboratorio() / 100);
    }

    /**
     * Lo que nos comprometimos a poner: el aporte valorado del laboratorio.
     *
     * Es lo pactado con las otras partes —lo que sustenta nuestro porcentaje—,
     * no lo que llevamos gastado. Las dos cifras se miran juntas: la distancia
     * entre ellas es lo que falta por poner, o lo que nos pasamos.
     */
    public function aporteComprometido(): int
    {
        return (int) ($this->parteDelLaboratorio()?->contribution_value ?? 0);
    }

    /*
     |--------------------------------------------------------------------------
     | Mostrarla y abrirla son dos decisiones
     |--------------------------------------------------------------------------
     | Había un solo interruptor que hacía las dos cosas: publicaba la alianza
     | y abría el formulario para pedir entrar. Enseñar lo que el laboratorio
     | construye obligaba a aceptar que cualquiera se postulara, y no querer lo
     | segundo dejaba el proyecto invisible.
     |
     | Una alianza ya cerrada se quiere seguir mostrando —es la prueba de lo
     | que aquí se hace—; una que se está cocinando puede convenir que no se
     | vea todavía. Recibir propuestas exige mostrarse: nadie se postula a lo
     | que no puede ver.
     */

    /** Si sale en el sitio. Lo cerrado y lo descartado no se muestran. */
    public function seMuestraEnElSitio(): bool
    {
        return $this->esAlianza() && $this->alliance_public && ! $this->estaCerrado()
            && ! in_array($this->status, ['pausado', 'perdido', 'descartado'], true);
    }

    /** Si además recibe propuestas de quien quiera entrar. */
    public function admiteAliados(): bool
    {
        return $this->seMuestraEnElSitio() && $this->alliance_open;
    }

    /** Las que salen en el sitio, se pueda pedir entrar o no. */
    public function scopeAlianzasPublicas(Builder $query): Builder
    {
        return $query->where('modality', 'alianza')->where('alliance_public', true)
            ->where('status', 'activo')->whereNot('stage', 'cierre');
    }

    public function scopeAlianzasAbiertas(Builder $query): Builder
    {
        return $query->alianzasPublicas()->where('alliance_open', true);
    }

    /**
     * Lo que se encarga y se cobra, sin las alianzas.
     *
     * El embudo mide trabajo vendido: etapas, valor, cierre del año. Una
     * alianza no tiene cliente ni precio, y sumar su valor ahí decía que
     * habíamos vendido algo que nadie encargó. Cuentan aparte, y de otra
     * manera.
     */
    public function scopeSoloServicios(Builder $query): Builder
    {
        return $query->where('modality', '<>', 'alianza');
    }

    public function scopeAlianzas(Builder $query): Builder
    {
        return $query->where('modality', 'alianza');
    }

    /**
     * Las alianzas vivas, en sus dos cifras (§11).
     *
     * Lo que valen allá afuera y qué parte es nuestra; y lo que nos cuesta,
     * dicho dos veces: lo que nos comprometimos a poner y lo que llevamos
     * puesto. La distancia entre esas dos es lo que falta —o lo que nos
     * pasamos—, y es la pregunta que una sola cifra no contesta.
     *
     * El gasto real se costea proyecto por proyecto porque sale de cuatro
     * sitios distintos —máquina, material, compras y horas— y no hay una
     * columna que sumar. Son pocas alianzas y van en una pantalla que ya
     * consulta; si algún día son cientos, esto es lo primero que habrá que
     * precalcular.
     *
     * @return array{cuantas:int, mercado:int, nuestro:int, porcentaje:?float, comprometido:int, gastado:int, sin_laboratorio:int}
     */
    public static function resumenDeAlianzas(): array
    {
        $vivas = static::query()
            ->alianzas()
            ->whereIn('status', ['activo', 'pausado'])
            ->with('partners')
            ->get();

        $costeo = app(\App\Services\Projects\CostingService::class);

        $mercado = (int) $vivas->sum(fn (self $p) => (int) $p->market_value);
        $nuestro = (int) $vivas->sum(fn (self $p) => $p->nuestraParteDelMercado());

        return [
            'cuantas'      => $vivas->count(),
            'mercado'      => $mercado,
            'nuestro'      => $nuestro,
            // El porcentaje del conjunto sale de las cifras, no del promedio
            // de los porcentajes: una alianza pequeña con el 80% no debe pesar
            // lo mismo que una grande con el 10%.
            'porcentaje'   => $mercado > 0 ? round($nuestro / $mercado * 100, 1) : null,
            'comprometido' => (int) $vivas->sum(fn (self $p) => $p->aporteComprometido()),
            'gastado'      => (int) $vivas->sum(fn (self $p) => $costeo->costear($p)['total']),
            // Las que no tienen al laboratorio entre sus partes: ahi el cero no
            // es «no hemos puesto nada», es «no sabemos qué ponemos». Decirlo
            // igual manda a buscar el dato equivocado.
            'sin_laboratorio' => $vivas->filter(fn (self $p) => $p->parteDelLaboratorio() === null)->count(),
        ];
    }

    /** Solo el área institucional pasa por el traslado presupuestal. */
    public function esClienteInterno(): bool
    {
        return $this->client_kind === 'interno';
    }

    public function estaAceptado(): bool
    {
        return $this->accepted_at !== null;
    }

    /**
     * En qué va, dicho para quien lo pidió.
     *
     * **Sale de los hechos, no de la etapa.** El embudo —idea, propuesta,
     * contrato— es vocabulario interno y avanza con sus compuertas
     * documentales; decirle «Idea» a alguien que ya aceptó la propuesta es
     * mentirle con una palabra que además no significa nada para él.
     *
     * @return array{titulo:string,detalle:?string}
     */
    public function estadoParaElCliente(): array
    {
        if (in_array($this->status, ['descartado', 'perdido'], true)) {
            return ['titulo' => 'No siguió adelante', 'detalle' => $this->closing_notes];
        }

        if ($this->stage === 'cierre' || $this->status === 'cerrado') {
            return ['titulo' => 'Finalizado', 'detalle' => 'El trabajo se entregó.'];
        }

        if ($this->stage === 'pago') {
            return ['titulo' => 'Entregado', 'detalle' => 'El trabajo se entregó; falta el pago para cerrarlo.'];
        }

        if ($this->stage === 'ejecucion') {
            return ['titulo' => 'En ejecución', 'detalle' => 'Se está fabricando.'];
        }

        if ($this->estaAceptado()) {
            $cuando = $this->accepted_at
                ->timezone(config('fabos.lab.timezone'))
                ->format('d/m/Y');

            return [
                'titulo'  => 'Aceptada',
                'detalle' => $this->esClienteInterno()
                    ? "aceptada el {$cuando} · falta el traslado presupuestal"
                    : "aceptada el {$cuando} · preparando el arranque",
            ];
        }

        if ($this->proposal_sent_at) {
            $cuando = $this->proposal_sent_at
                ->timezone(config('fabos.lab.timezone'))
                ->format('d/m/Y');

            return [
                'titulo'  => 'Propuesta enviada',
                'detalle' => "el {$cuando} · esperando tu respuesta",
            ];
        }

        return ['titulo' => 'En revisión', 'detalle' => 'estamos mirando si cabe y cuánto tomaría'];
    }

    public const ORIGENES = [
        'correo'     => 'Correo',
        'whatsapp'   => 'WhatsApp',
        'formulario' => 'Formulario del sitio',
        'presencial' => 'En persona',
        'gerencia'   => 'Gerencia',
        'interno'    => 'Iniciativa del laboratorio',
    ];

    /**
     * Si esta persona lidera el proyecto (§11).
     *
     * El responsable responde por el: darle control sobre lo suyo no es un
     * permiso extra, es lo que ya se espera de el. Lo contrario —tener que
     * pedirle a un administrador que mueva de etapa un proyecto propio— es lo
     * que hace que las etapas dejen de estar al dia.
     */
    public function loLidera(?User $quien): bool
    {
        return $quien !== null && $this->lead_id === $quien->id;
    }

    /**
     * A quién va dirigida la propuesta: al cliente.
     *
     * Parece obvio y no lo era. `requested_by` no siempre es el cliente: un
     * proyecto que anota el propio laboratorio —el que llega por teléfono o por
     * correo— queda a nombre de **quien lo anotó**, que es alguien del equipo.
     * Como la propuesta se mandaba a `requested_by` si existía, esos proyectos
     * le mandaban la propuesta al colaborador y el cliente no recibía nada. Lo
     * contaba, además, con la frase que más cuesta responder: «no pude aceptar
     * la propuesta que me mandaron».
     *
     * El correo de contacto manda porque es, literalmente, el contacto del
     * proyecto. En una solicitud de la web coincide con la cuenta de quien la
     * escribió, así que ahí no cambia nada.
     */
    public function correoDeLaPropuesta(): ?string
    {
        return $this->contact_email ?: $this->requestedBy?->email;
    }

    /**
     * Y su cuenta, si ese correo tiene una.
     *
     * Con cuenta el aviso respeta sus preferencias y queda en su bitácora; sin
     * ella se manda igual, que para eso el laboratorio anota proyectos de quien
     * no entra al sistema.
     */
    public function destinatarioDeLaPropuesta(): ?User
    {
        $correo = $this->correoDeLaPropuesta();

        if (blank($correo)) {
            return null;
        }

        if ($this->requestedBy && mb_strtolower($this->requestedBy->email) === mb_strtolower($correo)) {
            return $this->requestedBy;
        }

        return User::whereRaw('lower(email) = ?', [mb_strtolower($correo)])->first();
    }

    /**
     * Quién puede aceptar la propuesta.
     *
     * La acepta el cliente y nadie más. Tres puertas, y las tres hacen falta:
     *
     *  · El **enlace firmado** del correo, que funciona sin haber entrado.
     *  · La **cuenta de quien la pidió**, para cuando el correo se pierde.
     *  · La **cuenta del correo de contacto**: en los proyectos que anota el
     *    laboratorio, quien pidió figura como el colaborador que los anotó, y
     *    el cliente se quedaba mirando una propuesta sin forma de aceptarla.
     *
     * Y la excepción que sostiene todo lo demás: quien es del laboratorio no
     * acepta en nombre del cliente, aunque el proyecto figure a su nombre por
     * haberlo anotado él.
     */
    public function loPuedeAceptar(?User $quien, bool $conEnlaceFirmado = false): bool
    {
        if ($conEnlaceFirmado) {
            return true;
        }

        if ($quien === null) {
            return false;
        }

        if (filled($this->contact_email)
            && mb_strtolower($quien->email) === mb_strtolower($this->contact_email)) {
            return true;
        }

        return $quien->id === $this->requested_by
            && ! $quien->hasAnyRole(User::rolesDelEquipo());
    }

    /**
     * Si esta persona es del equipo: lo lidera o esta apuntada en el.
     *
     * Solo cuenta quien tiene cuenta. Un proveedor o el cliente son parte del
     * equipo en el acta, pero no entran al sistema.
     */
    public function estaEnElEquipo(?User $quien): bool
    {
        if ($quien === null) {
            return false;
        }

        return $this->loLidera($quien)
            || $this->members()->where('user_id', $quien->id)->exists();
    }

    /** Los proyectos de alguien: los que lidera y en los que esta apuntado. */
    public function scopeDeAlguien(Builder $query, ?User $quien): Builder
    {
        if ($quien === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($quien) {
            $q->where('lead_id', $quien->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $quien->id));
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class);
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(ProjectTimeLog::class)->orderBy('worked_on');
    }

    /** Reservas cargadas a este proyecto: el tiempo de máquina que consumió. */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('position')->orderBy('id');
    }

    /**
     * A qué se comprometió el laboratorio, un renglón por compromiso.
     *
     * Era un párrafo, y un párrafo no se puede marcar como cumplido: al final
     * del proyecto nadie sabía si se entregó lo prometido, sabía que se había
     * trabajado mucho.
     */
    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Los equipos que usa el proyecto. Se declaran para saber con qué se
     * cuenta antes de programar nada; programar producción con uno lo añade
     * solo, porque eso es la prueba más clara de que el proyecto lo usa.
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'project_assets')
            ->withPivot('note')
            ->withTimestamps()
            ->orderBy('assets.name');
    }

    /**
     * Los bloques en que una máquina fabrica para este proyecto.
     *
     * Son reservas: ocupan el equipo igual que cualquier otra, y por eso salen
     * de la lista de horarios disponibles sin que haya que hacer nada más.
     */
    public function producciones(): HasMany
    {
        return $this->hasMany(Reservation::class)
            ->where('is_production', true)
            ->orderBy('starts_at');
    }

    /**
     * Los soportes que adjuntó quien lo pidió: fotos, planos, el PDF con el
     * brief que ya tenía escrito, un dibujo hecho a mano alzada.
     *
     * Una idea explicada solo con palabras se entiende de tantas formas como
     * personas la lean. Una foto de la pieza rota, o un garabato con medidas,
     * ahorra tres correos de ida y vuelta.
     */
    public function evidence(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(Evidencia::class, 'evidenciable')->orderBy('id');
    }

    /**
     * La imagen que resume de qué va, si la hay.
     *
     * Va por una ruta con permiso y no por /storage: es material de alguien de
     * fuera, y una URL adivinable la dejaría a la vista de cualquiera.
     */
    public function imagenDeReferencia(): ?string
    {
        return $this->reference_image_path
            ? route('proyectos.imagen', $this)
            : null;
    }

    /**
     * Lo que se grabó durante el proyecto: fotos y videos del banco.
     *
     * Se sube desde el teléfono, delante de la máquina, que es cuando existe.
     * Aquí queda para el informe de cierre y para enseñar lo que se hizo.
     */
    public function contenido(): HasMany
    {
        return $this->hasMany(Contenido::class)->latest('id');
    }

    /** Cada propuesta que se mandó, en orden. */
    public function proposals(): HasMany
    {
        return $this->hasMany(ProjectProposal::class)->orderBy('version');
    }

    /** Los pagos pedidos a quien lo encargo (§11). */
    public function payments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class)->orderBy('id');
    }

    /** El pago que sigue esperando algo, si lo hay: el ultimo abierto. */
    public function pagoPendiente(): ?ProjectPayment
    {
        return $this->payments()->whereIn('status', ProjectPayment::ABIERTOS)->orderByDesc('id')->first();
    }

    /** La última que se mandó, que es la que el cliente tiene delante. */
    public function propuestaVigente(): ?ProjectProposal
    {
        return $this->proposals()->orderByDesc('version')->first();
    }

    /**
     * Lo que se dijo sobre la propuesta, de los dos lados.
     *
     * Sin esto, «casi, pero cambia la fecha» acaba en un chat donde nadie lo
     * vuelve a encontrar.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ProjectComment::class)->orderBy('created_at');
    }

    /** El historial: responsables, etapas y estados, del más reciente al primero. */
    public function changes(): HasMany
    {
        return $this->hasMany(ProjectChange::class)->latest('created_at')->latest('id');
    }

    /** Su turno en la cola de revisión (App\Services\Projects\RevisionDeSolicitudes). */
    public function revision(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Reservation::class)->ofMany(['starts_at' => 'min'], fn ($q) => $q
            ->where('mode', 'proyecto')
            ->whereNull('project_task_id')
            ->where('purpose', 'like', \App\Services\Projects\RevisionDeSolicitudes::MOTIVO . '%')
            ->whereIn('status', Reservation::BLOQUEANTES));
    }

    /** Activo y sin que quien lo lleva lo haya abierto todavía. */
    public function sinAbrir(): bool
    {
        return $this->status === 'activo' && $this->opened_at === null;
    }

    /**
     * Quien lo lleva acaba de abrir la ficha: deja de estar sin abrir. Si no
     * tiene responsable, cuenta cualquiera del equipo. Sin tocar nada más —ni
     * la fecha de actualización ni los avisos—: mirar no es cambiar.
     */
    public function marcarAbierto(?User $quien): void
    {
        if ($this->opened_at !== null || ! $quien) {
            return;
        }

        $cuenta = $this->lead_id
            ? $this->lead_id === $quien->id
            : $quien->hasAnyRole(User::rolesDelEquipo());

        if ($cuenta) {
            static::whereKey($this->id)->whereNull('opened_at')->update(['opened_at' => now()->utc()]);
            $this->opened_at = now();
        }
    }

    /** Lo último que se dijo: va en la lista, debajo del nombre. */
    public function ultimoComentario(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ProjectComment::class)->latestOfMany();
    }

    /** Lo que se gastó por fuera del laboratorio. */
    public function costs(): HasMany
    {
        return $this->hasMany(ProjectCost::class)->orderBy('incurred_on');
    }

    /**
     * Contra qué se mide el margen: lo firmado si ya se firmó, y si no lo
     * cotizado. Un proyecto en propuesta todavia no tiene valor acordado, y
     * medirlo contra cero lo pintaria en perdida desde el primer dia.
     */
    public function valorDeReferencia(): int
    {
        return (int) ($this->agreed_value ?: $this->estimated_value);
    }

    public function tieneDocumento(string $tipo): bool
    {
        return $this->documents()->where('kind', $tipo)->exists();
    }

    /** Avance del proyecto: promedio de sus tareas, no una barra a dedo. */
    /**
     * El avance del proyecto: el que se fijó a mano en la ficha o, si no se
     * fijó, el que sale de las tareas.
     *
     * Las tareas no siempre cuentan la historia completa —un proyecto se
     * lleva por fases y no todo se carga como tarea—, así que quien responde
     * puede decirlo directamente. Vaciar el campo vuelve al cálculo.
     */
    public function avance(): int
    {
        return $this->avance_manual ?? $this->avanceDeTareas();
    }

    public function avanceEsManual(): bool
    {
        return $this->avance_manual !== null;
    }

    /** El que sale de las tareas: el promedio de su avance (las hechas, al 100). */
    public function avanceDeTareas(): int
    {
        $tareas = $this->tasks;

        if ($tareas->isEmpty()) {
            return in_array($this->stage, ['pago', 'cierre'], true) ? 100 : 0;
        }

        return (int) round($tareas->avg(fn (ProjectTask $t) => $t->status === 'hecha' ? 100 : $t->progress));
    }

    /**
     * El semaforo de la entrega, para teñir la fila en la lista (§11).
     *
     * Vencida sin cerrar: rojo. Hoy: naranja. Mañana: amarillo. Pasado
     * mañana: verde. Lo cerrado no se tiñe: ya no hay nada que entregar.
     */
    public function semaforo(): ?string
    {
        if (! $this->due_on || $this->estaCerrado()) {
            return null;
        }

        // Las dos fechas como dias del laboratorio, sin horas: la de entrega
        // viene en UTC y a medianoche, y comparada con «hoy» en Bogota se
        // corria un dia.
        $tz = config('fabos.lab.timezone');
        $hoy = now($tz)->startOfDay();
        $entrega = \Illuminate\Support\Carbon::parse($this->due_on->format('Y-m-d'), $tz)->startOfDay();
        $dias = (int) round($hoy->diffInDays($entrega, false));

        return match (true) {
            $dias < 0   => 'entrega-vencida',
            $dias === 0 => 'entrega-hoy',
            $dias === 1 => 'entrega-manana',
            $dias === 2 => 'entrega-pasado',
            default     => null,
        };
    }

    /**
     * Desde cuándo espera este proyecto una respuesta nuestra (§11).
     *
     * Espera cuando lo último lo dijo quien pidió: un mensaje, un comprobante
     * de pago, la aceptación de la propuesta. Y cuando es una solicitud de la
     * web a la que todavía nadie le ha dicho nada —ni un comentario ni una
     * propuesta—: ahí lo último que se dijo es la solicitud misma.
     *
     * Contestar es dejar algo del lado del laboratorio: un comentario, una
     * propuesta, un contrato, un cobro. Todo eso queda en la conversación, así
     * que basta mirar de quién es la última línea.
     *
     * Solo lo activo: lo pausado tiene su motivo anotado y lo cerrado ya no
     * espera nada.
     */
    public function esperaRespuestaDesde(): ?\Illuminate\Support\Carbon
    {
        // La lista lo pregunta tres veces por fila: una sola consulta.
        return once(fn () => $this->calcularEsperaDeRespuesta());
    }

    private function calcularEsperaDeRespuesta(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'activo' || $this->estaCerrado()) {
            return null;
        }

        $ultimo = $this->comments()->reorder()->latest('id')->first(['id', 'side', 'created_at']);

        if ($ultimo) {
            if ($ultimo->side !== 'cliente') {
                return null;
            }

            // Desde el primer mensaje que quedó sin contestar, no desde el
            // último: quien escribió tres veces lleva esperando desde la
            // primera, y cada insistencia no puede reiniciarle el plazo.
            $nuestro = $this->comments()->reorder()->where('side', '!=', 'cliente')->max('id') ?? 0;

            return $this->comments()->reorder()->where('id', '>', $nuestro)->oldest('id')->value('created_at');
        }

        $sinTocar = $this->source === 'formulario'
            && $this->stage === 'idea'
            && $this->proposal_sent_at === null;

        return $sinTocar ? $this->created_at : null;
    }

    /** Si lleva más de un día hábil esperando: es lo que hace saltar la fila. */
    public function sinRespuesta(): bool
    {
        $desde = $this->esperaRespuestaDesde();

        return $desde !== null && \App\Support\DiasHabiles::vencio($desde);
    }

    /**
     * Los que llevan más de un día hábil esperando, para filtrar la lista.
     *
     * La misma regla que `sinRespuesta()`, dicha a la base.
     */
    public function scopeConRespuestaVencida(Builder $query): Builder
    {
        $corte = \App\Support\DiasHabiles::corte()->utc();
        $ultimo = fn (string $columna) => "(select {$columna} from project_comments where project_comments.project_id = projects.id order by id desc limit 1)";
        // El primer mensaje después de lo último que dijo el laboratorio.
        $primeroSinContestar = "(select min(c.created_at) from project_comments c where c.project_id = projects.id"
            . " and c.id > coalesce((select max(l.id) from project_comments l where l.project_id = projects.id and l.side <> 'cliente'), 0))";

        return $query
            ->where('projects.status', 'activo')
            ->whereNot('projects.stage', 'cierre')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $c) => $c
                    ->whereRaw($ultimo('side') . " = 'cliente'")
                    ->whereRaw($primeroSinContestar . ' <= ?', [$corte]))
                ->orWhere(fn (Builder $s) => $s
                    ->whereDoesntHave('comments')
                    ->where('projects.source', 'formulario')
                    ->where('projects.stage', 'idea')
                    ->whereNull('projects.proposal_sent_at')
                    ->where('projects.created_at', '<=', $corte)));
    }

    /**
     * Cuándo se cierra sola esta pausa, si es de las que esperan a quien pidió
     * el proyecto. Nulo en cualquier otro caso: una pausa por algo del
     * laboratorio no tiene plazo.
     */
    public function venceLaPausaEl(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'pausado' || ! $this->awaits_client || ! $this->paused_at) {
            return null;
        }

        return $this->paused_at->copy()->addDays((int) config('fabos.proyectos.dias_sin_respuesta'));
    }

    /**
     * Desde cuándo espera este proyecto una respuesta de quien lo pidió.
     *
     * El espejo de `esperaRespuestaDesde()`: activo, todavía sin acuerdo, y lo
     * último de la conversación lo dijo el laboratorio. Nulo si no aplica: si
     * nadie le ha escrito todavía, quien debe una respuesta somos nosotros.
     */
    public function esperaAlClienteDesde(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'activo' || $this->estaCerrado() || $this->is_internal
            || ! in_array($this->stage, (array) config('fabos.proyectos.etapas_que_esperan'), true)) {
            return null;
        }

        $ultimo = $this->comments()->reorder()->latest('id')->first(['id', 'side', 'created_at']);

        return $ultimo && $ultimo->side !== 'cliente' ? $ultimo->created_at : null;
    }

    /** Estados que sacan a un proyecto de la mesa de quien lo lleva. */
    public const ESTADOS_CERRADOS = ['cerrado', 'perdido', 'descartado'];

    public function estaCerrado(): bool
    {
        // Cerrado por etapa o por estado: cambiar el estado a «cerrado» en la
        // ficha cierra tanto como pasar la etapa a «cierre».
        return $this->stage === 'cierre' || in_array($this->status, self::ESTADOS_CERRADOS, true);
    }

    /**
     * Los que siguen encima de la mesa, que es lo que mide la carga (§11).
     *
     * Lo mismo que `estaCerrado()` pero en consulta, para poder contar sin
     * traerse los proyectos. Un proyecto en pausa cuenta: está parado, no
     * muerto, y vuelve a la mesa de la misma persona.
     */
    public function scopeVivos(Builder $query): Builder
    {
        return $query->where('stage', '!=', 'cierre')
            ->whereNotIn('status', self::ESTADOS_CERRADOS);
    }

    /** Quién pide, tenga cuenta o no. */
    public function quienPide(): string
    {
        return $this->organization
            ?: $this->contact_name
            ?: $this->requestedBy?->name
            ?: 'sin identificar';
    }

    /**
     * El código lo pone el modelo, no quien crea el proyecto.
     *
     * Antes lo generaba el servicio, y el formulario del backoffice creaba el
     * proyecto directamente: se saltaba esa línea y la base rechazaba la fila
     * con «null value in column code». El error salía como «Error al cargar la
     * página», que no dice nada.
     *
     * Aquí no hay forma de saltárselo: cualquiera que cree un proyecto, por la
     * vía que sea, obtiene su código.
     */
    /**
     * Si quien está moviendo la etapa ya se encarga del aviso.
     *
     * Lo pone el servicio cuando la mueve él, que sabe quién, con qué texto y
     * si se quiso avisar. No es una columna: vive lo que vive esta instancia.
     */
    public bool $etapaYaAvisada = false;

    /** Si al cambiar la etapa desde la ficha se quiso avisar por correo (la casilla del formulario). */
    public bool $avisarCambioDeEtapa = true;

    protected static function booted(): void
    {
        static::creating(function (self $proyecto) {
            $proyecto->code ??= static::siguienteCodigo();
        });

        // La etapa también se cambia editando la ficha, y ese guardado no
        // pasa por el servicio: el proyecto se movía sin correo y sin dejar
        // nada en la conversación. Aquí se recoge lo que nadie más avisó.
        static::updated(function (self $proyecto) {
            if (! $proyecto->wasChanged('stage') || $proyecto->etapaYaAvisada) {
                return;
            }

            app(\App\Services\Projects\ProjectService::class)->avisarDelCambioDeEtapa(
                $proyecto,
                (string) $proyecto->getOriginal('stage'),
                auth()->user(),
                $proyecto->avisarCambioDeEtapa,
            );
        });

        // El historial: con qué responsable llegó, y cada cambio de
        // responsable, etapa o estado, con quién lo hizo. Aquí y no en el
        // formulario, para que lo anote venga de donde venga el cambio.
        static::created(function (self $proyecto) {
            if ($proyecto->lead_id) {
                ProjectChange::anotar($proyecto, 'responsable', null, User::find($proyecto->lead_id)?->name);
            }
        });

        static::updated(function (self $proyecto) {
            if ($proyecto->wasChanged('lead_id')) {
                ProjectChange::anotar(
                    $proyecto,
                    'responsable',
                    ($antes = $proyecto->getOriginal('lead_id')) ? User::find($antes)?->name : null,
                    $proyecto->lead_id ? User::find($proyecto->lead_id)?->name : null,
                );
            }

            if ($proyecto->wasChanged('stage')) {
                $antes = (string) $proyecto->getOriginal('stage');
                ProjectChange::anotar($proyecto, 'etapa', self::ETAPAS[$antes] ?? ($antes ?: null), self::ETAPAS[$proyecto->stage] ?? $proyecto->stage);
            }

            if ($proyecto->wasChanged('status')) {
                $antes = (string) $proyecto->getOriginal('status');
                ProjectChange::anotar($proyecto, 'estado', self::ESTADOS[$antes] ?? ($antes ?: null), self::ESTADOS[$proyecto->status] ?? $proyecto->status);
            }
        });

        // Su turno en la cola de revisión sigue a lo que le pase: cambia de
        // responsable, se le responde o se cierra.
        static::updated(function (self $proyecto) {
            if ($proyecto->wasChanged(['lead_id', 'proposal_sent_at', 'status', 'stage'])) {
                app(\App\Services\Projects\RevisionDeSolicitudes::class)->ajustar($proyecto);
            }
        });

        // Un proyecto en la etapa de idea todavia no tiene valor acordado, y el
        // formulario manda ese campo vacio. La columna es NOT NULL con default
        // 0, pero un NULL explicito se salta el default y revienta el insert:
        // sin esto no se puede anotar una idea, que es justo lo primero que
        // hace cualquiera. Vacio significa "sin acordar", y eso son 0 pesos.
        static::saving(function (self $proyecto) {
            // Quien escribe el valor a mano lo hace suyo: deja de ser el
            // aproximado por área.
            if ($proyecto->exists && $proyecto->aproximado_de !== null && $proyecto->isDirty(['estimated_value', 'agreed_value'])) {
                $proyecto->aproximado_de = null;
            }

            // Con otro responsable, vuelve a estar sin abrir: quien lo recibe
            // todavía no lo ha mirado.
            if ($proyecto->exists && $proyecto->isDirty('lead_id')) {
                $proyecto->opened_at = null;
            }

            $proyecto->agreed_value ??= 0;
            $proyecto->estimated_value ??= 0;

            // En un compromiso interno no hay contrato que acordar. Sin esto,
            // marcar como interno un proyecto que ya tenia valor acordado
            // dejaria las dos cifras contradiciendose: el formulario esconde
            // el campo y el costeo seguiria midiendo contra el.
            if ($proyecto->is_internal) {
                $proyecto->agreed_value = 0;
            }

            // Cerrar es cerrar, se haga desde la etapa o cambiando el estado
            // en la ficha: la fecha de cierre queda puesta igual. Sin ella el
            // embudo no sabia en que ano contarlo.
            if ($proyecto->status === 'cerrado' && $proyecto->closed_at === null) {
                $proyecto->closed_at = now();
            }
        });
    }

    /** PRY-2026-0001, consecutivo por año. */
    public static function siguienteCodigo(): string
    {
        $ano = now(config('fabos.lab.timezone'))->year;

        // El máximo por texto funciona porque el número va con ceros delante y
        // ancho fijo: «0010» ordena después de «0009».
        $ultimo = static::where('code', 'like', "PRY-{$ano}-%")->max('code');

        return sprintf('PRY-%d-%04d', $ano, $ultimo ? ((int) substr($ultimo, -4)) + 1 : 1);
    }
}
