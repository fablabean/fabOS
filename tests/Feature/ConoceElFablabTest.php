<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
