<?php

namespace Tests\Feature;

use App\Livewire\ImpresionYEscaneo;
use App\Models\TrabajoDeImpresion;
use App\Models\User;
use App\Models\UserCategory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Impresión y escaneo: quién puede usar la multifuncional y qué ve cada uno.
 *
 * La regla: estudiantes y colaboradores con la cuenta activa, y el equipo.
 * Cada persona ve solo sus solicitudes, y el código que va en la dirección
 * no se puede adivinar.
 */
class ImpresionYEscaneoTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private function persona(?string $categoria = null, ?string $rol = null, string $estado = 'activo'): User
    {
        $u = User::create([
            'name' => 'Persona',
            'email' => uniqid() . '@lab.co',
            'status' => $estado,
            'user_category_id' => $categoria
                ? UserCategory::firstOrCreate(['slug' => $categoria], ['name' => ucfirst($categoria)])->id
                : null,
        ]);

        if ($rol) {
            $u->assignRole(Role::findOrCreate($rol, 'web'));
        }

        return $u;
    }

    public function test_estudiantes_y_colaboradores_activos_pueden_usarla(): void
    {
        $this->assertTrue($this->persona('estudiante')->puedeUsarLaImpresora());
        $this->assertTrue($this->persona('estudiante-educacion-continua')->puedeUsarLaImpresora());
        $this->assertTrue($this->persona('colaborador')->puedeUsarLaImpresora());
    }

    public function test_el_equipo_puede_usarla_aunque_no_tenga_categoria(): void
    {
        $this->assertTrue($this->persona(null, User::ROL_ADMINISTRADOR)->puedeUsarLaImpresora());
    }

    public function test_quien_no_es_estudiante_ni_colaborador_no_puede(): void
    {
        $this->assertFalse($this->persona('externo')->puedeUsarLaImpresora());
        $this->assertFalse($this->persona()->puedeUsarLaImpresora());
    }

    public function test_una_cuenta_inactiva_no_puede_aunque_sea_estudiante_o_del_equipo(): void
    {
        $this->assertFalse($this->persona('estudiante', null, 'inactivo')->puedeUsarLaImpresora());
        $this->assertFalse($this->persona(null, User::ROL_ADMINISTRADOR, 'inactivo')->puedeUsarLaImpresora());
    }

    public function test_cada_persona_ve_solo_sus_solicitudes(): void
    {
        $ana = $this->persona('estudiante');
        $beto = $this->persona('estudiante');
        $jefa = $this->persona(null, User::ROL_ADMINISTRADOR);

        $deAna = TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => TrabajoDeImpresion::TIPO_ESCANEAR]);

        $this->assertTrue($deAna->laPuedeVer($ana));
        $this->assertFalse($deAna->laPuedeVer($beto));
        $this->assertFalse($deAna->laPuedeVer(null));
        // El equipo la ve desde el panel, no desde la cuenta de otra persona.
        $this->assertFalse($deAna->laPuedeVer($jefa));

        $this->assertSame([$deAna->id], TrabajoDeImpresion::de($ana)->pluck('id')->all());
        $this->assertSame([], TrabajoDeImpresion::de($beto)->pluck('id')->all());
    }

    public function test_si_la_cuenta_se_desactiva_deja_de_ver_sus_solicitudes(): void
    {
        $ana = $this->persona('estudiante');
        $trabajo = TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => TrabajoDeImpresion::TIPO_IMPRIMIR]);

        $ana->update(['status' => 'inactivo']);

        $this->assertFalse($trabajo->laPuedeVer($ana->fresh()));
    }

    public function test_la_direccion_lleva_un_codigo_que_no_se_adivina(): void
    {
        $ana = $this->persona('estudiante');
        $a = TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => TrabajoDeImpresion::TIPO_IMPRIMIR]);
        $b = TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => TrabajoDeImpresion::TIPO_IMPRIMIR]);

        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/i', (string) $a->codigo);
        $this->assertNotSame($a->codigo, $b->codigo);
        $this->assertSame($a->codigo, $a->getRouteKey());
        // El id sigue siendo el número de siempre.
        $this->assertSame($a->id + 1, $b->id);
    }

    // ------------------------------------------------------------ escanear

    /** La impresora simulada: libre, con o sin hojas, y lo que entrega al escanear. */
    private function impresora(string $estadoEscaner = 'Idle', string $adf = 'ScannerAdfEmpty', int $paginas = 1, int $respuestaAlCrear = 201): void
    {
        config(['fabos.impresora.activa' => true, 'fabos.impresora.ip' => '10.0.0.9']);

        $documentos = Http::sequence();
        for ($i = 0; $i < $paginas; $i++) {
            $documentos->push('%PDF-1.7 hoja ' . ($i + 1), 200, ['Content-Type' => 'application/pdf']);
        }
        $documentos->push('', 404);

        Http::fake([
            '10.0.0.9/eSCL/ScannerStatus' => Http::response(
                '<?xml version="1.0"?><scan:ScannerStatus xmlns:scan="http://schemas.hp.com/imaging/escl/2011/05/03" xmlns:pwg="http://www.pwg.org/schemas/2010/12/sm">'
                . "<pwg:State>{$estadoEscaner}</pwg:State><scan:AdfState>{$adf}</scan:AdfState></scan:ScannerStatus>"
            ),
            '10.0.0.9/DevMgmt/ProductStatusDyn.xml' => Http::response(
                '<?xml version="1.0"?><psdyn:ProductStatusDyn xmlns:psdyn="x" xmlns:pscat="y"><psdyn:Status><pscat:StatusCategory>ready</pscat:StatusCategory></psdyn:Status></psdyn:ProductStatusDyn>'
            ),
            '10.0.0.9/eSCL/ScanJobs' => Http::response('', $respuestaAlCrear, ['Location' => 'http://10.0.0.9/eSCL/ScanJobs/abc']),
            '10.0.0.9/eSCL/ScanJobs/abc/NextDocument' => $documentos,
        ]);
    }

    private function escanearComo(User $u, array $opciones = [], bool $conNormas = true): \Livewire\Features\SupportTesting\Testable
    {
        $this->actingAs($u);

        if ($conNormas) {
            \App\Services\Impresora\NormasDeUso::registrar($u);
        }

        $c = Livewire::test(ImpresionYEscaneo::class);
        foreach ($opciones as $campo => $valor) {
            $c->set($campo, $valor);
        }

        return $c->call('escanear');
    }

    public function test_un_estudiante_escanea_y_descarga_su_archivo(): void
    {
        Storage::fake('local');
        $this->impresora();
        $ana = $this->persona('estudiante');

        $this->escanearComo($ana, ['origen' => 'vidrio', 'formato' => 'pdf', 'ppp' => 300])
            ->assertHasNoErrors()
            ->assertSet('pestana', 'mis');

        $t = TrabajoDeImpresion::sole();
        $this->assertSame(TrabajoDeImpresion::COMPLETADO, $t->estado);
        $this->assertCount(1, $t->resultados);
        $this->assertNotNull($t->terminado_at);
        $this->assertStringStartsWith('Escaneo_', $t->resultados[0]['nombre']);
        // En el disco, con nombre aleatorio dentro de la carpeta de la solicitud.
        $this->assertStringStartsWith('impresion/' . $t->codigo . '/', $t->resultados[0]['archivo']);
        Storage::disk('local')->assertExists($t->resultados[0]['archivo']);

        // Lo que se le pidió a la impresora: vidrio, 300 ppp, PDF.
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/eSCL/ScanJobs')
            && str_contains($r->body(), '<pwg:InputSource>Platen</pwg:InputSource>')
            && str_contains($r->body(), '<scan:XResolution>300</scan:XResolution>')
            && str_contains($r->body(), 'application/pdf'));

        $this->get(route('impresion.descargar', [$t, 0]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload($t->resultados[0]['nombre']);
    }

    public function test_por_el_alimentador_salen_todas_las_hojas(): void
    {
        Storage::fake('local');
        $this->impresora(adf: 'ScannerAdfLoaded', paginas: 3);

        $this->escanearComo($this->persona('estudiante'), ['origen' => 'alimentador', 'formato' => 'jpg'])->assertHasNoErrors();

        $t = TrabajoDeImpresion::sole();
        $this->assertSame(TrabajoDeImpresion::COMPLETADO, $t->estado);
        $this->assertCount(3, $t->resultados);
        $this->assertStringEndsWith('_pag03.jpg', $t->resultados[2]['nombre']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/eSCL/ScanJobs') && str_contains($r->body(), 'Feeder'));
    }

    public function test_nadie_descarga_el_escaneo_de_otra_persona(): void
    {
        Storage::fake('local');
        $this->impresora();
        $ana = $this->persona('estudiante');
        $this->escanearComo($ana);
        $t = TrabajoDeImpresion::sole();

        // Otra estudiante: no existe para ella.
        $this->actingAs($this->persona('estudiante'))
            ->get(route('impresion.descargar', [$t, 0]))->assertNotFound();

        // Ni siquiera alguien del equipo, desde aquí.
        $this->actingAs($this->persona(null, User::ROL_ADMINISTRADOR))
            ->get(route('impresion.descargar', [$t, 0]))->assertNotFound();

        // Un índice que no existe tampoco.
        $this->actingAs($ana)->get(route('impresion.descargar', [$t, 5]))->assertNotFound();
    }

    public function test_sin_sesion_no_se_entra_ni_se_descarga(): void
    {
        $t = TrabajoDeImpresion::create(['user_id' => $this->persona('estudiante')->id, 'tipo' => 'escanear']);

        $this->get(route('impresion'))->assertRedirect();
        $this->get(route('impresion.descargar', [$t, 0]))->assertRedirect();
    }

    public function test_quien_no_esta_autorizado_no_puede_escanear(): void
    {
        $this->impresora();
        $externo = $this->persona('externo');

        $this->actingAs($externo)->get(route('impresion'))->assertForbidden();
        Livewire::actingAs($externo)->test(ImpresionYEscaneo::class)->assertForbidden();

        $this->assertSame(0, TrabajoDeImpresion::count());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'ScanJobs'));
    }

    public function test_si_el_alimentador_esta_vacio_se_le_dice_claro(): void
    {
        $this->impresora(adf: 'ScannerAdfEmpty');

        $this->escanearComo($this->persona('estudiante'), ['origen' => 'alimentador']);

        $t = TrabajoDeImpresion::sole();
        $this->assertSame(TrabajoDeImpresion::ERROR, $t->estado);
        $this->assertStringContainsString('No hay hojas en el alimentador', $t->mensaje);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/eSCL/ScanJobs'));
    }

    public function test_si_el_escaner_esta_ocupado_la_solicitud_espera_su_turno(): void
    {
        $this->impresora(estadoEscaner: 'Processing');

        $this->escanearComo($this->persona('estudiante'));

        // No falla: vuelve a la cola y se reintenta sola.
        $t = TrabajoDeImpresion::sole();
        $this->assertSame(TrabajoDeImpresion::EN_COLA, $t->estado);
        $this->assertNull($t->terminado_at);
    }

    public function test_si_la_impresora_no_responde_se_informa_sin_romper_la_pagina(): void
    {
        config(['fabos.impresora.activa' => true, 'fabos.impresora.ip' => '10.0.0.9']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $ana = $this->persona('estudiante');
        \App\Services\Impresora\NormasDeUso::registrar($ana);
        $this->actingAs($ana);
        Livewire::test(ImpresionYEscaneo::class)
            ->assertOk()
            ->assertSee('Sin conexión')
            ->call('escanear');

        $t = TrabajoDeImpresion::sole();
        $this->assertSame(TrabajoDeImpresion::ERROR, $t->estado);
        $this->assertStringContainsString('no responde', $t->mensaje);
    }

    public function test_opciones_que_la_impresora_no_soporta_se_rechazan(): void
    {
        $this->impresora();
        $this->actingAs($this->persona('estudiante'));

        // 1200 ppp por el alimentador: la impresora no lo soporta.
        Livewire::test(ImpresionYEscaneo::class)
            ->set('origen', 'alimentador')
            ->set('ppp', 1200)
            ->call('escanear')
            ->assertHasErrors('escaneo');

        // Un valor inventado desde el navegador.
        Livewire::test(ImpresionYEscaneo::class)
            ->set('formato', 'exe')
            ->call('escanear')
            ->assertHasErrors('escaneo');

        $this->assertSame(0, TrabajoDeImpresion::count());
    }

    public function test_un_escaneo_a_la_vez_por_persona(): void
    {
        $ana = $this->persona('estudiante');
        TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => 'escanear', 'estado' => TrabajoDeImpresion::EN_COLA]);
        $this->impresora();

        $this->escanearComo($ana)->assertHasErrors('escaneo');

        $this->assertSame(1, TrabajoDeImpresion::count());
    }

    public function test_se_puede_cancelar_lo_que_aun_no_empieza_y_solo_lo_propio(): void
    {
        $ana = $this->persona('estudiante');
        $beto = $this->persona('estudiante');
        $deAna = TrabajoDeImpresion::create(['user_id' => $ana->id, 'tipo' => 'escanear', 'estado' => TrabajoDeImpresion::EN_COLA]);
        $this->impresora();

        // Beto no puede cancelar lo de Ana, aunque conozca el código.
        $this->actingAs($beto);
        Livewire::test(ImpresionYEscaneo::class)->call('cancelar', $deAna->codigo);
        $this->assertSame(TrabajoDeImpresion::EN_COLA, $deAna->fresh()->estado);

        $this->actingAs($ana);
        Livewire::test(ImpresionYEscaneo::class)->call('cancelar', $deAna->codigo);
        $this->assertSame(TrabajoDeImpresion::CANCELADO, $deAna->fresh()->estado);
    }

    public function test_mi_cuenta_muestra_el_acceso_solo_a_quien_puede_usarla(): void
    {
        $this->impresora();

        $this->actingAs($this->persona('estudiante'))->get(route('impresion'))
            ->assertOk()->assertSee('Escanear documento')->assertSee('Mis solicitudes');

        $this->actingAs($this->persona('estudiante'))->get(route('home'))->assertSee('Ir a Impresión y escaneo');
        $this->actingAs($this->persona('externo'))->get(route('home'))->assertDontSee('Ir a Impresión y escaneo');
    }

    public function test_una_solicitud_nueva_empieza_recibida_y_sin_terminar(): void
    {
        $t = TrabajoDeImpresion::create([
            'user_id' => $this->persona('estudiante')->id,
            'tipo' => TrabajoDeImpresion::TIPO_IMPRIMIR,
        ])->fresh();

        $this->assertSame(TrabajoDeImpresion::RECIBIDO, $t->estado);
        $this->assertSame('Recibido', $t->etiquetaDelEstado());
        $this->assertFalse($t->estaTerminado());
        $this->assertSame(1, TrabajoDeImpresion::pendientes()->count());
    }

    // ------------------------------------------------------------ registro del equipo y borrado

    /** Alguien del equipo dentro del panel, con su segundo factor como cualquier sesión real. */
    private function delEquipoEnElPanel(string $rol = User::ROL_SUPERADMIN): User
    {
        foreach (User::ROLES_BACKOFFICE as $r) {
            Role::findOrCreate($r, 'web');
        }
        $u = $this->persona(null, $rol);

        $servicio = app(\App\Services\Auth\TwoFactorService::class);
        $secreto = $servicio->generarSecreto($u);
        $servicio->confirmar($u, app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secreto));

        $this->actingAs($u->fresh())
            ->withSession([\App\Support\FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        return $u->fresh();
    }

    public function test_el_equipo_ve_quien_uso_la_impresora_pero_no_el_documento(): void
    {
        $ana = $this->persona('estudiante');
        $ana->update(['name' => 'Ana Estudiante']);
        TrabajoDeImpresion::create([
            'user_id' => $ana->id,
            'tipo' => TrabajoDeImpresion::TIPO_ESCANEAR,
            'estado' => TrabajoDeImpresion::COMPLETADO,
            'opciones' => ['origen' => 'alimentador', 'color' => 'gris', 'ppp' => 300, 'formato' => 'pdf', 'tamano' => 'carta'],
            'paginas' => 7,
            'nombre_original' => 'Mi-tesis-secreta.docx',
            'resultados' => [['archivo' => 'impresion/x/abc.pdf', 'nombre' => 'Escaneo_2026-11-27_10-00.pdf', 'mime' => 'application/pdf', 'tamano' => 10]],
        ]);

        $this->delEquipoEnElPanel();

        $this->get('/admin/registro-de-la-impresora')
            ->assertOk()
            ->assertSee('Ana Estudiante')
            ->assertSee('Alimentador · Gris · 300 ppp')
            ->assertDontSee('Mi-tesis-secreta')
            ->assertDontSee('Escaneo_2026-11-27_10-00.pdf')
            ->assertDontSee('/descargar/');
    }

    public function test_un_estudiante_no_entra_al_registro(): void
    {
        $this->actingAs($this->persona('estudiante'));

        $this->get('/admin/registro-de-la-impresora')->assertStatus(403);
    }

    public function test_los_archivos_se_borran_al_cumplir_el_plazo_y_el_registro_queda(): void
    {
        Storage::fake('local');
        config(['fabos.impresora.horas_archivos' => 24]);
        $ana = $this->persona('estudiante');

        $hacer = function (int $horas) use ($ana) {
            $t = TrabajoDeImpresion::create([
                'user_id' => $ana->id,
                'tipo' => TrabajoDeImpresion::TIPO_ESCANEAR,
                'estado' => TrabajoDeImpresion::COMPLETADO,
                'paginas' => 2,
            ]);
            $ruta = 'impresion/' . $t->codigo . '/a.pdf';
            Storage::disk('local')->put($ruta, '%PDF');
            $t->update(['resultados' => [['archivo' => $ruta, 'nombre' => 'E.pdf', 'mime' => 'application/pdf', 'tamano' => 4]], 'terminado_at' => now()->subHours($horas)]);

            return $t;
        };

        $viejo = $hacer(25);
        $reciente = $hacer(2);
        Storage::disk('local')->put('impresion/huerfana/x.pdf', '%PDF');

        $this->artisan('fabos:limpiar-impresion')->assertSuccessful();

        $viejo->refresh();
        $this->assertNotNull($viejo->archivos_borrados_at);
        $this->assertNull($viejo->resultados);
        $this->assertSame(2, $viejo->paginas, 'el registro conserva cuántas hojas fueron');
        Storage::disk('local')->assertMissing('impresion/' . $viejo->codigo . '/a.pdf');
        Storage::disk('local')->assertMissing('impresion/huerfana/x.pdf');

        $this->assertNull($reciente->fresh()->archivos_borrados_at);
        Storage::disk('local')->assertExists('impresion/' . $reciente->codigo . '/a.pdf');

        // Y su dueño ya no lo puede bajar.
        $this->actingAs($ana)->get(route('impresion.descargar', [$viejo, 0]))->assertStatus(410);
    }

    // ------------------------------------------------------------ normas de uso

    public function test_sin_aceptar_las_normas_no_se_puede_escanear(): void
    {
        Storage::fake('local');
        $this->impresora();
        $ana = $this->persona('estudiante');

        $this->escanearComo($ana, [], conNormas: false)
            ->assertHasErrors('escaneo')
            ->assertSee('Antes de usar la impresora')
            ->assertDontSee('Escanear ahora');

        $this->assertSame(0, TrabajoDeImpresion::count());
    }

    public function test_aceptar_las_normas_exige_la_casilla_y_deja_constancia(): void
    {
        $ana = $this->persona('estudiante');
        $this->actingAs($ana);

        $c = Livewire::test(ImpresionYEscaneo::class)
            ->call('aceptarNormas')
            ->assertHasErrors('normas');
        $this->assertFalse(\App\Services\Impresora\NormasDeUso::lasAcepto($ana));

        $c->set('aceptoNormas', true)->call('aceptarNormas')
            ->assertHasNoErrors()
            ->assertSee('Escanear ahora');

        $this->assertTrue(\App\Services\Impresora\NormasDeUso::lasAcepto($ana));
        $this->assertDatabaseHas('aceptaciones_de_normas_de_impresion', [
            'user_id' => $ana->id,
            'version' => \App\Services\Impresora\NormasDeUso::VERSION,
        ]);

        // Aceptarlas otra vez no duplica la constancia.
        $c->call('aceptarNormas');
        $this->assertSame(1, \App\Models\AceptacionDeNormasDeImpresion::count());
    }

    public function test_las_normas_se_pueden_leer_en_su_pestana(): void
    {
        $this->actingAs($this->persona('colaborador'));

        Livewire::test(ImpresionYEscaneo::class)
            ->call('irA', 'normas')
            ->assertSee('Normas de uso de la impresora')
            ->assertSee('respondes por su reparación o reposición');
    }

    /**
     * El caché del sitio no revive objetos (cache.serializable_classes =
     * false): el estado tiene que guardarse como datos simples, o la segunda
     * lectura vuelve como __PHP_Incomplete_Class y la página se cae.
     */
    public function test_el_estado_sobrevive_al_cache_que_no_revive_objetos(): void
    {
        config(['cache.default' => 'file', 'cache.serializable_classes' => false]);
        \Illuminate\Support\Facades\Cache::store('file')->flush();
        $this->impresora('Idle', 'ScannerAdfLoaded');

        $m = app(\App\Services\Impresora\Multifuncional::class);
        $m->estado(true);
        $segunda = $m->estado();

        $this->assertInstanceOf(\App\Services\Impresora\EstadoDeLaImpresora::class, $segunda);
        $this->assertSame('Lista', $segunda->titulo());
        $this->assertTrue($segunda->alimentadorConHojas);
    }
}
