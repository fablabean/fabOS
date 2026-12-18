<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** La presentacion del laboratorio se abre sin sesion, desde un enlace compartido. */
class ConoceElFablabTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_abre_sin_sesion(): void
    {
        $this->get('/conoce-el-fablab')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('Todo empieza', false)
            ->assertSee('Edificio Fundadores · piso 3', false);
    }

    public function test_la_sesion_de_science2venture_se_abre_desde_su_zona(): void
    {
        $this->get('/zonas/conocimiento/protocolo-de-pruebas')
            ->assertOk()
            ->assertSee('Demuéstralo', false)
            ->assertSee('Prevent Link', false);
    }

    public function test_los_resultados_del_fablab_solo_los_abre_el_equipo(): void
    {
        $this->get('/zonas/conocimiento/resultados-2026-2')->assertNotFound();

        $equipo = User::factory()->create(['status' => 'activo']);
        $equipo->assignRole(Role::findOrCreate(User::ROL_CONSULTOR, 'web'));

        $this->actingAs($equipo)->get('/zonas/conocimiento/resultados-2026-2')
            ->assertOk()
            ->assertSee('todavía no sabemos', false);
    }
}
