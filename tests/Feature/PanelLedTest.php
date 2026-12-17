<?php

namespace Tests\Feature;

use App\Filament\Resources\PanelesLed\Pages\EditPanelLed;
use App\Filament\Resources\PanelesLed\RelationManagers\ElementosRelationManager;
use App\Models\Iot\ElementoDePanelLed;
use App\Models\Iot\PanelLed;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Support\FactoresDeSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** El panel de LEDs: lo que fabOS le dice a su programa, y la sección donde se arma. */
class PanelLedTest extends TestCase
{
    use RefreshDatabase;

    private string $tz;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->tz = config('fabos.lab.timezone');
        // Martes 25 de noviembre de 2026, 23:00 en Bogotá (04:00 UTC del día 26).
        $this->travelTo(Carbon::parse('2026-11-25 23:00', $this->tz));
    }

    private function panel(): array
    {
        $panel = PanelLed::create(['nombre' => 'Entrada']);

        return [$panel, ['Authorization' => 'Bearer ' . $panel->generarClave()]];
    }

    private function texto(PanelLed $panel, array $extra = []): ElementoDePanelLed
    {
        return $panel->elementos()->create($extra + ['tipo' => 'texto', 'texto' => '¡Bienvenidos!', 'duracion' => 12]);
    }

    public function test_solo_entra_quien_tiene_la_clave_de_un_panel_activo(): void
    {
        [$panel, $auth] = $this->panel();

        $this->getJson('/api/iot/led/estado')->assertUnauthorized();
        $this->getJson('/api/iot/led/estado', ['Authorization' => 'Bearer led_falsa'])->assertUnauthorized();
        $this->getJson('/api/iot/led/estado', $auth)->assertOk()->assertJsonPath('panel', 'Entrada');

        $panel->update(['activo' => false]);
        $this->getJson('/api/iot/led/estado', $auth)->assertUnauthorized();
    }

    public function test_se_manda_solo_lo_que_toca_ahora_en_la_hora_del_laboratorio(): void
    {
        [$panel, $auth] = $this->panel();
        $siempre = $this->texto($panel, ['texto' => 'Siempre']);
        // A las 23:00 en Bogotá ya empezó (22:00) y no ha terminado (23:30).
        $ahora = $this->texto($panel, ['texto' => 'Ahora', 'desde_at' => Carbon::parse('2026-11-25 22:00', $this->tz), 'hasta_at' => Carbon::parse('2026-11-25 23:30', $this->tz)]);
        $this->texto($panel, ['texto' => 'Mañana', 'desde_at' => Carbon::parse('2026-11-26 08:00', $this->tz)]);
        $this->texto($panel, ['texto' => 'Ya pasó', 'hasta_at' => Carbon::parse('2026-11-25 22:59', $this->tz)]);
        $this->texto($panel, ['texto' => 'Apagado', 'activo' => false]);
        $this->texto($panel, ['texto' => '']);

        $r = $this->getJson('/api/iot/led/estado', $auth)->assertOk();

        $this->assertSame(["fabos-{$siempre->id}", "fabos-{$ahora->id}"], array_column($r->json('elementos'), 'id'));
        $this->assertSame(['Siempre', 'Ahora'], array_column($r->json('elementos'), 'texto'));
        $this->assertSame(PanelLed::huellaDe($r->json('elementos')), $r->json('huella'));

        // Una hora después ya no está «Ahora».
        $this->travel(1)->hours();
        $this->assertSame(['Siempre'], array_column($this->getJson('/api/iot/led/estado', $auth)->json('elementos'), 'texto'));
    }

    public function test_una_imagen_se_baja_con_su_md5_y_borrada_deja_de_salir(): void
    {
        [$panel, $auth] = $this->panel();
        Storage::disk('public')->put('paneles-led/logo.png', 'PNG-DE-PRUEBA');
        $e = $panel->elementos()->create(['tipo' => 'imagen', 'imagen_path' => 'paneles-led/logo.png', 'duracion' => 10]);

        $item = $this->getJson('/api/iot/led/estado', $auth)->json('elementos.0');
        $this->assertSame(['archivo' => "fabos-{$e->id}.png", 'md5' => md5('PNG-DE-PRUEBA'), 'bytes' => 13], array_intersect_key($item, array_flip(['archivo', 'md5', 'bytes'])));
        $this->get("/api/iot/led/imagen/{$e->id}", $auth)->assertOk()->assertHeader('Content-Length', '13');

        // La de otro panel no se entrega.
        [, $otra] = $this->panel();
        $this->get("/api/iot/led/imagen/{$e->id}", $otra)->assertNotFound();

        // Sin el archivo no hay imagen que mostrar.
        Storage::disk('public')->delete('paneles-led/logo.png');
        $this->assertSame([], $this->getJson('/api/iot/led/estado', $auth)->json('elementos'));
        $this->get("/api/iot/led/imagen/{$e->id}", $auth)->assertNotFound();
    }

    public function test_el_estado_dice_si_el_panel_esta_al_dia_o_con_error(): void
    {
        [$panel, $auth] = $this->panel();
        $this->texto($panel);

        $huella = $this->getJson('/api/iot/led/estado', $auth)->json('huella');
        $this->assertFalse($panel->refresh()->alDia());

        $this->getJson('/api/iot/led/estado?huella=' . $huella, $auth);
        $this->assertTrue($panel->refresh()->alDia());

        // Cambiar la lista lo deja por actualizar; la pregunta sin huella no pisa lo anterior.
        $this->texto($panel, ['texto' => 'Otro']);
        $this->assertFalse($panel->refresh()->alDia());
        $this->getJson('/api/iot/led/estado', $auth);
        $this->assertSame($huella, $panel->refresh()->huella_aplicada);

        $this->getJson('/api/iot/led/estado?huella=' . $huella . '&error=' . urlencode('El panel no responde'), $auth);
        $this->assertSame('El panel no responde', $panel->refresh()->error);

        // Sin noticias del puente, sin señal.
        $this->travel(10)->minutes();
        $this->assertTrue($panel->refresh()->sinSenal());
    }

    public function test_desde_el_panel_se_genera_la_clave_y_se_agrega_un_texto(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        $panel = PanelLed::create(['nombre' => 'Entrada']);

        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])->callAction('clave');
        $this->assertNotNull($panel->refresh()->clave_hash);

        Livewire::test(ElementosRelationManager::class, ['ownerRecord' => $panel, 'pageClass' => EditPanelLed::class])
            ->callTableAction('create', data: ['tipo' => 'texto', 'texto' => 'Hola FabLab', 'duracion' => 20, 'activo' => true, 'orden' => 0])
            ->assertHasNoTableActionErrors();

        $this->assertSame(['Hola FabLab'], array_column($panel->lista(), 'texto'));
    }

    public function test_el_panel_cuenta_que_se_ve_y_fabos_guarda_la_foto(): void
    {
        [$panel, $auth] = $this->panel();

        $this->postJson('/api/iot/led/reporte', ['ahora' => 'x'])->assertUnauthorized();

        $this->postJson('/api/iot/led/reporte', [
            'ahora' => 'logo.png', 'actual' => 'a1',
            'lista' => [['id' => 'a1', 'tipo' => 'image', 'nombre' => 'logo.png', 'duracion' => 10, 'activo' => true]],
            'medios' => ['logo.png', 'gaf1.gif'], 'brillo' => 80, 'vista' => base64_encode("\x89PNGfoto"),
        ], $auth)->assertOk();

        $panel->refresh();
        $this->assertSame(['logo.png', 'gaf1.gif'], $panel->reportado['medios']);
        $this->assertNotNull($panel->vista_at);
        Storage::disk('public')->assertExists("paneles-led/vista-{$panel->id}.png");

        // Lo que no es un PNG no se guarda como foto.
        Storage::disk('public')->delete("paneles-led/vista-{$panel->id}.png");
        $this->postJson('/api/iot/led/reporte', ['lista' => [], 'vista' => base64_encode('<html>')], $auth)->assertOk();
        Storage::disk('public')->assertMissing("paneles-led/vista-{$panel->id}.png");
    }

    public function test_los_ajustes_y_reproducir_ahora_salen_en_el_estado_solo_si_fabos_los_maneja(): void
    {
        [$panel, $auth] = $this->panel();

        $r = $this->getJson('/api/iot/led/estado', $auth)->assertOk();
        $this->assertNull($r->json('ajustes'));
        $this->assertNull($r->json('reproducir'));

        $panel->update(['brillo' => 40, 'brillos' => [10, 20, 30, null], 'solo_panel' => 0]);
        $a = $this->getJson('/api/iot/led/estado', $auth)->json('ajustes');
        $this->assertSame(40, $a['brillo']);
        $this->assertSame(0, $a['solo_panel']);
        $this->assertArrayNotHasKey('brillos', $a);  // con uno vacío no se manda
        $huella = $a['huella'];

        $panel->update(['brillos' => [10, 20, 30, 40]]);
        $this->assertNotSame($huella, $this->getJson('/api/iot/led/estado', $auth)->json('ajustes.huella'));

        $panel->ordenarReproducir('fabos-7');
        $panel->ordenarReproducir('fabos-7');
        $this->assertSame(['id' => 'fabos-7', 'n' => 2], $this->getJson('/api/iot/led/estado', $auth)->json('reproducir'));
    }

    public function test_un_reloj_y_una_imagen_de_la_biblioteca_no_necesitan_archivo(): void
    {
        [$panel, $auth] = $this->panel();
        $reloj = $panel->elementos()->create(['tipo' => 'reloj', 'color' => '#00d0ff', 'duracion' => 8]);
        $gif = $panel->elementos()->create(['tipo' => 'imagen', 'medio' => 'gaf10.gif', 'duracion' => 7]);
        $panel->elementos()->create(['tipo' => 'imagen', 'duracion' => 7]); // sin archivo ni medio: no sale

        $this->assertSame([
            ['id' => "fabos-{$reloj->id}", 'tipo' => 'reloj', 'duracion' => 8, 'color' => '#00d0ff'],
            ['id' => "fabos-{$gif->id}", 'tipo' => 'imagen', 'duracion' => 7, 'medio' => 'gaf10.gif'],
        ], $this->getJson('/api/iot/led/estado', $auth)->json('elementos'));
    }

    public function test_desde_fabos_se_ajusta_la_pantalla_y_se_pide_reproducir(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        $panel = PanelLed::create(['nombre' => 'Entrada']);
        $panel->forceFill(['reportado' => ['lista' => [['id' => 'a1', 'tipo' => 'image', 'nombre' => 'logo.png']], 'medios' => ['gaf1.gif']]])->save();

        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])
            ->assertOk()
            ->fillForm(['brillo' => 55, 'solo_panel' => 3])
            ->call('save')
            ->assertHasNoFormErrors()
            ->callAction('reproducir', data: ['id' => 'a1']);

        $panel->refresh();
        $this->assertSame(55, $panel->brillo);
        $this->assertSame(3, $panel->solo_panel);
        $this->assertSame(['a1', 1], [$panel->reproducir_id, $panel->reproducir_n]);

        Livewire::test(ElementosRelationManager::class, ['ownerRecord' => $panel, 'pageClass' => EditPanelLed::class])
            ->callTableAction('create', data: ['tipo' => 'reloj', 'color' => '#00d0ff', 'duracion' => 10, 'activo' => true, 'orden' => 0])
            ->assertHasNoTableActionErrors()
            ->callTableAction('create', data: ['tipo' => 'imagen', 'medio' => 'gaf1.gif', 'duracion' => 10, 'activo' => true, 'orden' => 1])
            ->assertHasNoTableActionErrors();

        $this->assertCount(2, $panel->lista());
    }

    public function test_la_biblioteca_guarda_miniaturas_y_pide_solo_las_que_faltan(): void
    {
        [$panel, $auth] = $this->panel();
        $info = [['name' => 'a.gif', 'mtime' => 100], ['name' => 'b.png', 'mtime' => 200]];

        $r = $this->postJson('/api/iot/led/reporte', ['lista' => [], 'medios' => ['a.gif', 'b.png'], 'medios_info' => $info], $auth)->assertOk();
        $this->assertSame(['a.gif', 'b.png'], $r->json('faltan'));

        $this->call('POST', '/api/iot/led/medio?nombre=a.gif&mtime=100', [], [], [], $this->transformHeadersToServerVars($auth), "GIF89a-chica")->assertOk();
        $this->assertSame('paneles-led/biblioteca/' . $panel->id . '/' . sha1('a.gif') . '.gif', $panel->refresh()->miniatura('a.gif'));
        Storage::disk('public')->assertExists($panel->miniatura('a.gif'));

        // Un archivo que no es imagen se rechaza.
        $this->call('POST', '/api/iot/led/medio?nombre=x.gif&mtime=1', [], [], [], $this->transformHeadersToServerVars($auth), '<html>')->assertStatus(422);

        $r = $this->postJson('/api/iot/led/reporte', ['lista' => [], 'medios' => ['a.gif', 'b.png'], 'medios_info' => $info], $auth);
        $this->assertSame(['b.png'], $r->json('faltan'));

        // Si el panel borra a.gif, su miniatura se va.
        $ruta = $panel->miniatura('a.gif');
        $this->postJson('/api/iot/led/reporte', ['lista' => [], 'medios' => ['b.png'], 'medios_info' => [$info[1]]], $auth)->assertOk();
        Storage::disk('public')->assertMissing($ruta);
    }

    public function test_el_orden_de_la_lista_se_guarda_solo_si_cambia_y_sale_en_el_estado(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        [$panel, $auth] = $this->panel();
        $panel->forceFill(['reportado' => ['lista' => [
            ['id' => 'a', 'tipo' => 'image', 'nombre' => 'logo.png'],
            ['id' => 'b', 'tipo' => 'text', 'nombre' => 'Hola'],
        ], 'medios' => []]])->save();

        $this->assertNull($this->getJson('/api/iot/led/estado', $auth)->json('orden'));

        // Guardar sin mover nada no manda ningún orden.
        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])->fillForm(['brillo' => 50])->call('save');
        $this->assertNull($panel->refresh()->orden_lista);

        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])
            ->fillForm(['orden_lista' => [
                ['id' => 'b', 'tipo' => 'text', 'nombre' => 'Hola'],
                ['id' => 'a', 'tipo' => 'image', 'nombre' => 'logo.png'],
            ]])->call('save');

        $this->assertSame(['b', 'a'], $this->getJson('/api/iot/led/estado', $auth)->json('orden.ids'));

        // Agregar una imagen de la biblioteca desde la página crea el elemento.
        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])->call('agregarMedio', 'gaf1.gif');
        $this->assertSame('gaf1.gif', $panel->elementos()->first()->medio);
    }

    public function test_lo_que_se_sube_en_fabos_espera_al_puente_y_se_borra_cuando_lo_pasa(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        [$panel, $auth] = $this->panel();

        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])
            ->callAction('subir', data: [
                'archivos' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('Mi gato.gif', 'GIF89a-datos')],
                'agregar' => true,
            ])->assertHasNoActionErrors();

        $subir = $this->getJson('/api/iot/led/estado', $auth)->json('subir');
        $this->assertSame('Mi-gato.gif', $subir[0]['nombre']);
        $this->assertSame(md5('GIF89a-datos'), $subir[0]['md5']);
        $this->get('/api/iot/led/subida?nombre=Mi-gato.gif', $auth)->assertOk();
        $this->assertSame('Mi-gato.gif', $panel->elementos()->first()->medio);  // y ya está en la lista

        $ruta = $panel->refresh()->subir_medios[0]['path'];
        $this->postJson('/api/iot/led/reporte', ['lista' => [], 'medios' => ['Mi-gato.gif'], 'subidas_hechas' => ['Mi-gato.gif']], $auth)->assertOk();
        $this->assertSame([], $this->getJson('/api/iot/led/estado', $auth)->json('subir'));
        Storage::disk('public')->assertMissing($ruta);
    }

    public function test_quitar_de_la_lista_pide_al_puente_lo_que_ya_tenia_y_borra_lo_de_fabos(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        [$panel, $auth] = $this->panel();
        $propio = $this->texto($panel);
        $panel->forceFill(['reportado' => ['lista' => [
            ['id' => 'a', 'tipo' => 'image', 'nombre' => 'logo.png'],
            ['id' => 'b', 'tipo' => 'text', 'nombre' => 'Hola'],
            ['id' => "fabos-{$propio->id}", 'tipo' => 'text', 'nombre' => '¡Bienvenidos!'],
        ], 'medios' => []]])->save();

        // Se quitan «a» (del panel) y el de fabOS; queda «b».
        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])
            ->fillForm(['orden_lista' => [['id' => 'b', 'tipo' => 'text', 'nombre' => 'Hola']]])
            ->call('save');

        $this->assertSame(['a'], $this->getJson('/api/iot/led/estado', $auth)->json('quitar'));
        $this->assertSame(0, $panel->elementos()->count());
        $this->assertNull($panel->refresh()->orden_lista);  // lo que queda ya está en su orden

        // Cuando el panel cuenta que «a» ya no está, la orden se da por cumplida.
        $this->postJson('/api/iot/led/reporte', ['lista' => [['id' => 'b', 'tipo' => 'text', 'nombre' => 'Hola']], 'medios' => []], $auth)->assertOk();
        $this->assertSame([], $this->getJson('/api/iot/led/estado', $auth)->json('quitar'));
    }

    public function test_la_vista_en_vivo_manda_fotos_seguidas_solo_si_alguien_mira_y_nunca_de_cache(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => 'c@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        [$panel, $auth] = $this->panel();
        $foto = "\x89PNGfoto";

        // Nadie mira: la foto se guarda y el puente sabe que no hace falta insistir.
        $this->call('POST', '/api/iot/led/vista', [], [], [], $this->transformHeadersToServerVars($auth), $foto)
            ->assertOk()->assertJsonPath('ver', false);

        // Quien tiene abierta la página avisa que mira; el puente se entera en su siguiente foto.
        Livewire::test(EditPanelLed::class, ['record' => $panel->getRouteKey()])->call('mirando');
        $this->call('POST', '/api/iot/led/vista', [], [], [], $this->transformHeadersToServerVars($auth), $foto)
            ->assertJsonPath('ver', true);

        $this->travel(2)->minutes();
        $this->call('POST', '/api/iot/led/vista', [], [], [], $this->transformHeadersToServerVars($auth), $foto)
            ->assertJsonPath('ver', false);  // dejó de mirar

        // Lo que no es un PNG no entra, y sin clave tampoco.
        $this->call('POST', '/api/iot/led/vista', [], [], [], $this->transformHeadersToServerVars($auth), '<html>')->assertStatus(422);
        $this->call('POST', '/api/iot/led/vista', [], [], [], [], $foto)->assertUnauthorized();

        // Al admin se le sirve sin caché; a quien no ha entrado, nada.
        $this->get(route('paneles-led.foto', $panel))->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        auth()->logout();
        $this->get(route('paneles-led.foto', $panel))->assertRedirect();
    }
}
