<?php

namespace Tests\Feature;

use App\Models\PanalModelo;
use App\Models\PanalTema;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panal Rítmico, «Escenarios personalizados»: subir .glb (validados), armar temas de pista y
 * que las gafas los vean y los descarguen. Igual que PanalRitmicoTest, la sección se
 * enciende ANTES de arrancar la aplicación.
 */
class PanalModelosTest extends TestCase
{
    use RefreshDatabase;

    private const GAFAS = ['Authorization' => 'Bearer clave-de-las-gafas'];

    protected function setUp(): void
    {
        putenv('PANAL_RITMICO_ACTIVO=true');
        $_ENV['PANAL_RITMICO_ACTIVO'] = $_SERVER['PANAL_RITMICO_ACTIVO'] = 'true';

        parent::setUp();

        Storage::fake('local');
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);

        foreach (User::ROLES_BACKOFFICE as $rol) {
            Role::findOrCreate($rol, 'web');
        }
    }

    protected function tearDown(): void
    {
        putenv('PANAL_RITMICO_ACTIVO');
        unset($_ENV['PANAL_RITMICO_ACTIVO'], $_SERVER['PANAL_RITMICO_ACTIVO']);

        parent::tearDown();
    }

    private function admin(string $correo = 'ana@test.co'): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $correo, 'status' => 'activo']);
        $u->assignRole(User::ROL_ADMINISTRADOR);

        return $u;
    }

    /**
     * Un .glb mínimo y válido: `triangulos` triángulos sueltos, con el JSON y el bloque
     * binario que pide la especificación. $json permite estropearlo a propósito.
     */
    private function glb(int $triangulos = 12, array $json = []): string
    {
        $vertices = $triangulos * 3;
        $bin = str_repeat(pack('g3', 0.0, 0.0, 0.0), $vertices);
        $gltf = array_replace_recursive([
            'asset'       => ['version' => '2.0'],
            'scene'       => 0,
            'scenes'      => [['nodes' => [0]]],
            'nodes'       => [['mesh' => 0]],
            'meshes'      => [['primitives' => [['attributes' => ['POSITION' => 0]]]]],
            'accessors'   => [['bufferView' => 0, 'componentType' => 5126, 'count' => $vertices, 'type' => 'VEC3', 'min' => [0, 0, 0], 'max' => [0, 0, 0]]],
            'bufferViews' => [['buffer' => 0, 'byteLength' => strlen($bin)]],
            'buffers'     => [['byteLength' => strlen($bin)]],
        ], $json);

        $texto = json_encode($gltf);
        $texto .= str_repeat(' ', (4 - strlen($texto) % 4) % 4);
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
        $largo = 12 + 8 + strlen($texto) + 8 + strlen($bin);

        return 'glTF' . pack('VV', 2, $largo)
            . pack('V', strlen($texto)) . 'JSON' . $texto
            . pack('V', strlen($bin)) . "BIN\0" . $bin;
    }

    private function subir(User $u, string $bytes, string $nombreArchivo = 'balon.glb', array $extra = [])
    {
        return $this->actingAs($u)->postJson('/panal-ritmico/modelos', [
            'archivo' => UploadedFile::fake()->createWithContent($nombreArchivo, $bytes),
        ] + $extra);
    }

    private function modelo(User $u, string $nombre = 'Balón'): PanalModelo
    {
        $this->subir($u, $this->glb(), 'x.glb', ['nombre' => $nombre])->assertCreated();

        return PanalModelo::where('nombre', $nombre)->firstOrFail();
    }

    public function test_sube_un_glb_valido(): void
    {
        $ana = $this->admin();

        $this->subir($ana, $this->glb(40), 'balon_de_futbol.glb')
            ->assertCreated()
            ->assertJsonPath('modelo.nombre', 'balon de futbol');

        $m = PanalModelo::firstOrFail();
        $this->assertSame(40, $m->triangulos);
        $this->assertSame($ana->id, $m->user_id);
        Storage::disk('local')->assertExists($m->ruta);
    }

    public function test_rechaza_lo_que_el_juego_no_puede_cargar(): void
    {
        $ana = $this->admin();

        $this->subir($ana, 'esto no es un modelo', 'falso.glb')->assertJsonValidationErrors('archivo');
        $this->subir($ana, $this->glb(), 'modelo.xyz')->assertJsonValidationErrors('archivo');
        // Demasiados triángulos.
        config(['panal-ritmico.modelos_max_triangulos' => 100]);
        $this->subir($ana, $this->glb(101))->assertJsonValidationErrors(['archivo' => 'triángulos']);
        // Texturas o datos en archivos aparte.
        $this->subir($ana, $this->glb(5, ['buffers' => [['uri' => 'datos.bin']]]))->assertJsonValidationErrors(['archivo' => 'archivo aparte']);
        $this->subir($ana, $this->glb(5, ['images' => [['uri' => 'textura.png']]]))->assertJsonValidationErrors(['archivo' => 'textura']);
        // Compresión que el juego no trae.
        $this->subir($ana, $this->glb(5, ['extensionsRequired' => ['KHR_draco_mesh_compression']]))->assertJsonValidationErrors(['archivo' => 'Draco']);
        // Archivo cortado.
        $this->subir($ana, substr($this->glb(), 0, -8))->assertJsonValidationErrors(['archivo' => 'incompleto']);

        $this->assertSame(0, PanalModelo::count());
    }

    public function test_solo_administradores(): void
    {
        $beto = User::create(['name' => 'Beto', 'email' => 'beto@test.co', 'status' => 'activo']);

        // Para quien no es administrador la sección no existe (404), como el resto de la página.
        $this->subir($beto, $this->glb())->assertNotFound();
        $this->actingAs($beto)->post('/panal-ritmico/temas', ['nombre' => 'X'])->assertNotFound();
        $this->assertSame(0, PanalModelo::count());
    }

    public function test_arma_un_tema_y_las_gafas_lo_descargan(): void
    {
        $ana = $this->admin();
        $balon = $this->modelo($ana, 'Balón');
        $cono = $this->modelo($ana, 'Cono');

        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Fútbol'])->assertRedirect();
        $tema = PanalTema::firstOrFail();

        // Sin objetos todavía: el juego no lo ofrece.
        $this->getJson('/api/panal/temas', self::GAFAS)->assertOk()->assertJsonCount(0);

        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, [
            'nombre'  => 'Fútbol',
            'objetos' => [
                'normal' => ['modelo' => $balon->id, 'escala' => 1.2, 'rot_x' => 90, 'girar' => 160, 'tenir' => 1],
                'larga'  => ['modelo' => $balon->id],
                'espina' => ['modelo' => $cono->id, 'altura' => 0.1],
                'bomba'  => ['modelo' => ''],
            ],
        ])->assertRedirect(route('panal.index') . '#tema-' . $tema->id);

        $lista = $this->getJson('/api/panal/temas', self::GAFAS)->assertOk()->assertJsonCount(1);
        $this->assertSame('fabos-' . $tema->id, $lista->json('0.id'));
        $this->assertSame(['normal', 'larga', 'espina'], collect($lista->json('0.roles'))->sort(fn ($a, $b) => array_search($a, array_keys(PanalTema::ROLES)) <=> array_search($b, array_keys(PanalTema::ROLES)))->values()->all());
        $this->assertCount(2, $lista->json('0.archivos')); // el balón va una sola vez

        // El tema.json con la forma de TemaPista.DatosTema en el juego.
        $datos = $this->getJson('/api/panal/temas/' . $tema->id, self::GAFAS)->assertOk();
        $this->assertSame('Fútbol', $datos->json('nombre'));
        $normal = collect($datos->json('modelos'))->firstWhere('rol', 'normal');
        $this->assertSame($balon->archivoEnGafas(), $normal['archivo']);
        $this->assertEquals([1.2, 90, 160, true], [$normal['escala'], $normal['rotX'], $normal['girar'], $normal['tenir']]);

        $this->get('/api/panal/temas/' . $tema->id . '/modelos/' . $balon->archivoEnGafas(), self::GAFAS)
            ->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
        // Un modelo que no es del tema no se sirve.
        $suelto = $this->modelo($ana, 'Suelto');
        $this->get('/api/panal/temas/' . $tema->id . '/modelos/' . $suelto->archivoEnGafas(), self::GAFAS)->assertNotFound();

        // Cambiar un ajuste cambia la versión (así el juego sabe que debe volver a bajarlo).
        $antes = $lista->json('0.version');
        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, [
            'nombre' => 'Fútbol', 'objetos' => ['normal' => ['modelo' => $balon->id, 'escala' => 2]],
        ]);
        $this->assertNotSame($antes, $this->getJson('/api/panal/temas', self::GAFAS)->json('0.version'));

        // Oculto: desaparece del juego.
        $this->actingAs($ana)->post('/panal-ritmico/temas/' . $tema->id . '/visibilidad');
        $this->getJson('/api/panal/temas', self::GAFAS)->assertJsonCount(0);
        $this->getJson('/api/panal/temas/' . $tema->id, self::GAFAS)->assertNotFound();
    }

    public function test_los_temas_piden_la_clave_de_las_gafas(): void
    {
        $this->getJson('/api/panal/temas')->assertUnauthorized();
        $this->getJson('/api/panal/temas', ['Authorization' => 'Bearer otra'])->assertUnauthorized();
    }

    public function test_borrar_un_modelo_en_uso_lo_quita_de_los_escenarios(): void
    {
        $ana = $this->admin();
        $balon = $this->modelo($ana);
        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Fútbol']);
        $tema = PanalTema::firstOrFail();
        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, ['nombre' => 'Fútbol', 'objetos' => ['bomba' => ['modelo' => $balon->id]]]);

        // La página avisa, antes de borrar, en qué escenario está puesto.
        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('Al borrarlo, esos objetos volver')->assertSee('Fútbol');

        // Se puede borrar: el objeto del escenario vuelve a «De siempre» y el escenario sigue existiendo.
        $this->actingAs($ana)->delete('/panal-ritmico/modelos/' . $balon->id)
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertNull($balon->fresh());
        $this->assertSame(0, $tema->objetos()->count());
        $this->assertNotNull($tema->fresh());
        Storage::disk('local')->assertMissing($balon->ruta);
    }

    public function test_la_pagina_tiene_las_dos_secciones(): void
    {
        $ana = $this->admin();
        $this->modelo($ana, 'Balón dorado');
        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Tema de prueba']);

        $this->actingAs($ana)->get('/panal-ritmico')
            ->assertOk()
            ->assertSee('Canciones')
            ->assertSee('Escenarios personalizados')
            ->assertSee('Balón dorado')
            ->assertSee('Tema de prueba')
            ->assertSee('Abeja de vida');
    }

    public function test_la_lista_de_escenarios_oculta_y_borra_sin_abrirlos(): void
    {
        $ana = $this->admin();
        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Fútbol']);
        $tema = PanalTema::firstOrFail();

        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('Ocultar')
            ->assertSee(route('panal.temas.visibilidad', $tema->id), false);

        $this->actingAs($ana)->post('/panal-ritmico/temas/' . $tema->id . '/visibilidad', ['desde' => 'lista'])
            ->assertRedirect(route('panal.index') . '#temas');
        $this->assertTrue($tema->fresh()->oculto);

        // Desde el editor sigue volviendo al editor.
        $this->actingAs($ana)->post('/panal-ritmico/temas/' . $tema->id . '/visibilidad')
            ->assertRedirect(route('panal.index') . '#tema-' . $tema->id);

        $this->actingAs($ana)->delete('/panal-ritmico/temas/' . $tema->id)->assertRedirect();
        $this->assertNull($tema->fresh());
    }

    public function test_duplica_un_escenario_con_sus_objetos_y_queda_oculto(): void
    {
        $ana = $this->admin();
        $balon = $this->modelo($ana, 'Balón');
        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Fútbol']);
        $tema = PanalTema::firstOrFail();
        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, [
            'nombre'  => 'Fútbol',
            'objetos' => ['normal' => ['modelo' => $balon->id, 'escala' => 1.3, 'girar' => 90, 'tenir' => 1]],
        ]);

        $this->actingAs($ana)->post('/panal-ritmico/temas/' . $tema->id . '/duplicar')->assertRedirect();
        $this->actingAs($ana)->post('/panal-ritmico/temas/' . $tema->id . '/duplicar')->assertRedirect();

        $copia = PanalTema::where('nombre', 'Fútbol (copia)')->firstOrFail();
        $this->assertTrue($copia->oculto); // no sale en el juego hasta que se muestre
        $this->assertSame(1, $copia->objetos()->count());
        $o = $copia->objetos()->firstOrFail();
        $this->assertEquals([$balon->id, 1.3, 90.0, true], [$o->panal_modelo_id, $o->escala, $o->girar, $o->tenir]);
        $this->assertNotNull(PanalTema::where('nombre', 'Fútbol (copia 2)')->first()); // no repite el nombre

        // El original no se tocó y la copia oculta no la ven las gafas.
        $this->assertSame(1, $tema->fresh()->objetos()->count());
        $this->getJson('/api/panal/temas', self::GAFAS)->assertJsonCount(1);
    }

    public function test_acciones_en_grupo_sobre_escenarios(): void
    {
        $ana = $this->admin();
        foreach (['Uno', 'Dos', 'Tres'] as $n) {
            $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => $n]);
        }
        $ids = PanalTema::orderBy('id')->pluck('id');

        $this->actingAs($ana)->post('/panal-ritmico/temas/lote', ['accion' => 'ocultar', 'ids' => [$ids[0], $ids[1]]])
            ->assertRedirect(route('panal.index') . '#temas')->assertSessionHas('status');
        $this->assertSame([true, true, false], PanalTema::orderBy('id')->pluck('oculto')->all());

        $this->actingAs($ana)->post('/panal-ritmico/temas/lote', ['accion' => 'mostrar', 'ids' => [$ids[0]]]);
        $this->assertFalse(PanalTema::find($ids[0])->oculto);

        $this->actingAs($ana)->post('/panal-ritmico/temas/lote', ['accion' => 'borrar', 'ids' => [$ids[1], $ids[2]]]);
        $this->assertSame([$ids[0]], PanalTema::pluck('id')->all());

        // Sin marcar nada, o con una acción rara, no hace nada.
        $this->actingAs($ana)->post('/panal-ritmico/temas/lote', ['accion' => 'borrar', 'ids' => []])->assertSessionHasErrors('ids');
        $this->actingAs($ana)->post('/panal-ritmico/temas/lote', ['accion' => 'otra', 'ids' => [$ids[0]]])->assertSessionHasErrors('accion');
        $this->assertSame(1, PanalTema::count());

        // Solo administradores.
        $beto = User::create(['name' => 'Beto', 'email' => 'beto@test.co', 'status' => 'activo']);
        $this->actingAs($beto)->post('/panal-ritmico/temas/lote', ['accion' => 'borrar', 'ids' => [$ids[0]]])->assertNotFound();
        $this->assertSame(1, PanalTema::count());
    }

    public function test_cuenta_las_descargas_de_las_gafas_sin_cambiar_la_version_ni_la_fecha(): void
    {
        $ana = $this->admin();
        $balon = $this->modelo($ana, 'Balón');
        $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => 'Fútbol']);
        $tema = PanalTema::firstOrFail();
        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, ['nombre' => 'Fútbol', 'objetos' => ['bomba' => ['modelo' => $balon->id]]]);

        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('Ninguna gafa lo ha descargado todavía');

        $antes = $tema->fresh();
        $this->getJson('/api/panal/temas', self::GAFAS)->assertOk(); // ver el catálogo no cuenta
        $this->assertSame(0, $tema->fresh()->descargas);

        $this->getJson('/api/panal/temas/' . $tema->id, self::GAFAS)->assertOk();
        $this->getJson('/api/panal/temas/' . $tema->id, self::GAFAS)->assertOk();

        $despues = $tema->fresh();
        $this->assertSame(2, $despues->descargas);
        $this->assertNotNull($despues->ultima_descarga);
        $this->assertSame($antes->updated_at->timestamp, $despues->updated_at->timestamp);
        $this->assertSame($antes->version(), $despues->version());

        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('Descargado por las gafas 2 veces');
    }

    public function test_la_lista_de_escenarios_y_la_de_modelos_traen_buscador_y_orden(): void
    {
        $ana = $this->admin();
        foreach (['Uno', 'Dos'] as $n) {
            $this->actingAs($ana)->post('/panal-ritmico/temas', ['nombre' => $n]);
        }
        $this->actingAs($ana)->get('/panal-ritmico')
            ->assertSee('id="tem-q"', false)->assertSee('id="tem-lote"', false)
            ->assertSee(route('panal.temas.duplicar', PanalTema::first()->id), false)
            ->assertDontSee('id="mod-q"', false); // con pocos modelos no hace falta

        foreach (['A', 'B', 'C', 'D'] as $n) {
            $this->modelo($ana, 'Modelo ' . $n);
        }
        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('id="mod-q"', false)->assertSee('id="mod-orden"', false);
    }
}
