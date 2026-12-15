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
}
