<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuDelPanel;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panal Rítmico en el menú del backoffice: el grupo «Experiencias VR» y, dentro,
 * el enlace a la página /panal-ritmico. Solo lo ve quien puede entrar a ella y
 * solo con el juego encendido (PANAL_RITMICO_ACTIVO).
 */
class PanalMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (User::ROLES_BACKOFFICE as $rol) {
            Role::findOrCreate($rol, 'web');
        }
    }

    private function enlace(): NavigationItem
    {
        $item = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn (NavigationItem $i) => $i->getLabel() === 'Panal Rítmico');

        $this->assertNotNull($item, 'el menú no trae la opción «Panal Rítmico»');

        return $item;
    }

    private function persona(string $rol): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $rol . '@test.co', 'status' => 'activo']);
        $u->assignRole($rol);

        return $u;
    }

    public function test_panal_ritmico_cuelga_del_grupo_experiencias_vr(): void
    {
        config(['panal-ritmico.activo' => true]);
        $this->actingAs($this->persona(User::ROL_ADMINISTRADOR));

        $item = $this->enlace();

        $this->assertSame('Experiencias VR', $item->getGroup());
        $this->assertSame(url('/panal-ritmico'), $item->getUrl());
        $this->assertTrue($item->isVisible());
        $this->assertContains('Experiencias VR', MenuDelPanel::ordenDeGrupos());
    }

    public function test_lo_ven_administrador_y_superadmin_y_nadie_mas(): void
    {
        config(['panal-ritmico.activo' => true]);

        $this->actingAs($this->persona(User::ROL_SUPERADMIN));
        $this->assertTrue($this->enlace()->isVisible());

        foreach (array_diff(User::ROLES_BACKOFFICE, [User::ROL_ADMINISTRADOR, User::ROL_SUPERADMIN]) as $rol) {
            $this->actingAs($this->persona($rol));
            $this->assertFalse($this->enlace()->isVisible(), "«{$rol}» no debería ver Panal Rítmico en el menú");
        }
    }

    public function test_con_el_panal_apagado_no_aparece_en_el_menu(): void
    {
        config(['panal-ritmico.activo' => false]);
        $this->actingAs($this->persona(User::ROL_SUPERADMIN));

        $this->assertFalse($this->enlace()->isVisible());
    }
}
