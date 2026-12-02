<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Sistema\Capacidad;
use App\Support\FactoresDeSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** La página que se le muestra a la Universidad: abre y dice lo que tiene que decir. */
class ArquitecturaYCapacidadTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        foreach (User::ROLES_BACKOFFICE as $r) {
            Role::findOrCreate($r, 'web');
        }

        $u = User::create(['name' => 'Admin', 'email' => uniqid() . '@test.co', 'status' => 'activo']);
        $u->assignRole(User::ROL_ADMINISTRADOR);

        $servicio = app(TwoFactorService::class);
        $secreto = $servicio->generarSecreto($u);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($secreto));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        return $u;
    }

    public function test_la_pagina_abre_con_la_arquitectura_el_uso_y_la_nube(): void
    {
        $this->admin();

        $this->get(\App\Filament\Pages\ArquitecturaYCapacidad::getUrl())
            ->assertOk()
            ->assertSee('Cómo está armado')
            ->assertSee('Cuánto ocupa')
            ->assertSee('Proyección a un año')
            ->assertSee('¿Y si se llevara a la nube?')
            ->assertSee('PostgreSQL 18');
    }

    public function test_los_escenarios_de_la_nube_suman_lo_que_dicen(): void
    {
        $esc = Capacidad::escenariosAws();
        $minimo = array_sum(array_column($esc[0]['partes'], 1));

        $this->assertEqualsWithDelta(128, $minimo, 5);
        $this->assertGreaterThan($minimo, array_sum(array_column($esc[1]['partes'], 1)));
    }

    public function test_el_peso_se_dice_en_la_unidad_que_corresponde(): void
    {
        $this->assertSame('100 MB', Capacidad::peso(100 * 1024 * 1024));
        $this->assertSame('2,5 GB', Capacidad::peso(2.5 * 1024 ** 3));
    }
}
