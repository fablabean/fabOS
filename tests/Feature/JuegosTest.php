<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La sección de juegos (/juegos).
 *
 * Lo que se defiende: que la portada liste los juegos con su enlace completo y
 * su QR, y que la dirección del QR de sala no sirva para fabricar un QR de
 * cualquier cosa con el dominio del laboratorio.
 */
class JuegosTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_portada_lista_neon_slot_con_enlace_y_qr(): void
    {
        $this->get('/juegos')
            ->assertOk()
            ->assertSee('NEON SLOT')
            ->assertSee(url('/juegos/neon-slot') . '/', false)
            ->assertSee('aria-label="Código QR"', false);
    }

    public function test_el_menu_publico_lleva_a_juegos(): void
    {
        $this->get('/')->assertSee(route('juegos.index'), false);
    }

    public function test_el_qr_de_una_sala_apunta_al_juego_con_su_codigo(): void
    {
        $this->get('/juegos/qr/neon-slot/ABCD')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_el_qr_no_se_fabrica_para_cualquier_cosa(): void
    {
        // Juego que no existe, código con letras que el juego no usa, y en minúsculas.
        $this->get('/juegos/qr/otro-juego/ABCD')->assertNotFound();
        $this->get('/juegos/qr/neon-slot/ABCI')->assertNotFound();
        $this->get('/juegos/qr/neon-slot/abcd')->assertNotFound();
    }
}
