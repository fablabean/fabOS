<?php

namespace Tests\Feature;

use App\Filament\Resources\RegistroDeImpresion\Pages\ListRegistroDeImpresion;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Impresora\ConfiguracionDeLaImpresora;
use App\Services\Impresora\Multifuncional;
use App\Support\FactoresDeSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfiguracionDeLaImpresoraTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (User::ROLES_BACKOFFICE as $r) {
            Role::findOrCreate($r, 'web');
        }
        Http::fake(['*' => Http::response('', 500)]);
    }

    private function entra(string $rol): void
    {
        $u = User::create(['name' => 'Equipo', 'email' => uniqid() . '@test.co', 'status' => 'activo']);
        $u->assignRole($rol);
        $servicio = app(TwoFactorService::class);
        $secreto = $servicio->generarSecreto($u);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($secreto));

        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);
    }

    public function test_lo_guardado_en_el_panel_manda_sobre_el_env(): void
    {
        config(['fabos.impresora.activa' => false, 'fabos.impresora.ip' => null]);
        $this->assertFalse(app(Multifuncional::class)->configurada());

        ConfiguracionDeLaImpresora::guardar(true, ' 192.168.50.20 ');

        $this->assertTrue(app(Multifuncional::class)->configurada());
        $this->assertSame('192.168.50.20', ConfiguracionDeLaImpresora::ip());

        // Apagada desde el panel, aunque el .env diga lo contrario.
        config(['fabos.impresora.activa' => true]);
        ConfiguracionDeLaImpresora::guardar(false, '192.168.50.20');
        $this->assertFalse(app(Multifuncional::class)->configurada());
    }

    public function test_sin_nada_en_el_panel_sigue_el_env(): void
    {
        config(['fabos.impresora.activa' => true, 'fabos.impresora.ip' => '10.0.0.9']);
        $this->assertNull(Setting::get(ConfiguracionDeLaImpresora::IP));
        $this->assertSame('10.0.0.9', ConfiguracionDeLaImpresora::ip());
        $this->assertTrue(app(Multifuncional::class)->configurada());
    }

    public function test_solo_ips_de_la_red_local(): void
    {
        foreach (['192.168.50.20', '10.1.2.3', '172.16.0.5'] as $ip) {
            $this->assertTrue(ConfiguracionDeLaImpresora::ipValida($ip), $ip);
        }
        foreach (['8.8.8.8', '127.0.0.1', '169.254.169.254', 'impresora.local', '192.168.50.20:80', '', 'http://192.168.1.2'] as $ip) {
            $this->assertFalse(ConfiguracionDeLaImpresora::ipValida($ip), $ip);
        }
    }

    public function test_se_configura_desde_el_registro_de_la_impresora(): void
    {
        $this->entra('superadmin');

        Livewire::test(ListRegistroDeImpresion::class)
            ->assertActionVisible('configurar')
            ->callAction('configurar', ['activa' => true, 'ip' => '8.8.8.8'])
            ->assertHasActionErrors(['ip']);
        $this->assertNull(ConfiguracionDeLaImpresora::ip());

        Livewire::test(ListRegistroDeImpresion::class)
            ->callAction('configurar', ['activa' => true, 'ip' => ''])
            ->assertHasActionErrors(['ip']);

        Livewire::test(ListRegistroDeImpresion::class)
            ->callAction('configurar', ['activa' => true, 'ip' => '192.168.50.20'])
            ->assertHasNoActionErrors()
            ->assertNotified('Guardado, pero no responde en 192.168.50.20');

        $this->assertTrue(ConfiguracionDeLaImpresora::activa());
        $this->assertSame('192.168.50.20', ConfiguracionDeLaImpresora::ip());
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'http://192.168.50.20/'));
    }

    public function test_quien_no_edita_la_seccion_no_configura(): void
    {
        $this->entra('consultor');

        // Puede mirar el registro si su rol lo abre, pero no configurar la impresora.
        $this->assertFalse(ListRegistroDeImpresion::puedeConfigurar());
        if (\App\Filament\Resources\RegistroDeImpresion\RegistroDeImpresionResource::canAccess()) {
            Livewire::test(ListRegistroDeImpresion::class)
                ->assertActionHidden('configurar')
                ->assertActionHidden('probar');
        }
    }
}
