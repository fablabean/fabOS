<?php

namespace Tests\Feature;

use App\Jobs\ConvertirModeloPanal;
use App\Models\PanalModelo;
use App\Models\PanalTema;
use App\Models\User;
use App\Services\PanalRitmico\ConvertidorDeModelos;
use App\Services\PanalRitmico\ValidadorGlb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panal Rítmico: modelos en otros formatos (FBX, OBJ, .blend, .zip…) que el contenedor
 * panal-convertidor (Blender) convierte a .glb. El convertidor se simula con Http::fake:
 * lo que hace Blender de verdad se prueba dentro del contenedor con `python probar.py`.
 */
class PanalConversionModelosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'panal-convertidor:8000/convertir';

    protected function setUp(): void
    {
        putenv('PANAL_RITMICO_ACTIVO=true');
        $_ENV['PANAL_RITMICO_ACTIVO'] = $_SERVER['PANAL_RITMICO_ACTIVO'] = 'true';

        parent::setUp();

        Storage::fake('local');
        config(['panal-ritmico.convertidor_url' => 'http://panal-convertidor:8000', 'panal-ritmico.convertidor_token' => 'token-de-prueba']);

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

    private function admin(): User
    {
        $u = User::create(['name' => 'Ana', 'email' => 'ana@test.co', 'status' => 'activo']);
        $u->assignRole(User::ROL_ADMINISTRADOR);

        return $u;
    }

    /** Un .glb mínimo y válido con `$triangulos` triángulos (lo que «devolvería» Blender). */
    private function glb(int $triangulos = 12): string
    {
        $vertices = $triangulos * 3;
        $bin = str_repeat(pack('g3', 0.0, 0.0, 0.0), $vertices);
        $texto = json_encode([
            'asset'       => ['version' => '2.0'],
            'scene'       => 0,
            'scenes'      => [['nodes' => [0]]],
            'nodes'       => [['mesh' => 0]],
            'meshes'      => [['primitives' => [['attributes' => ['POSITION' => 0]]]]],
            'accessors'   => [['bufferView' => 0, 'componentType' => 5126, 'count' => $vertices, 'type' => 'VEC3', 'min' => [0, 0, 0], 'max' => [0, 0, 0]]],
            'bufferViews' => [['buffer' => 0, 'byteLength' => strlen($bin)]],
            'buffers'     => [['byteLength' => strlen($bin)]],
        ]);
        $texto .= str_repeat(' ', (4 - strlen($texto) % 4) % 4);
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
        $largo = 12 + 8 + strlen($texto) + 8 + strlen($bin);

        return 'glTF' . pack('VV', 2, $largo) . pack('V', strlen($texto)) . 'JSON' . $texto . pack('V', strlen($bin)) . "BIN\0" . $bin;
    }

    private function subir(User $u, string $nombreArchivo, string $contenido = 'contenido de prueba', array $extra = [])
    {
        return $this->actingAs($u)->postJson('/panal-ritmico/modelos', [
            'archivo' => UploadedFile::fake()->createWithContent($nombreArchivo, $contenido),
        ] + $extra);
    }

    /** Sube un FBX (el trabajo queda en la cola, sin correr) y devuelve el modelo. */
    private function modeloEnCola(User $u, string $archivo = 'balon.fbx'): PanalModelo
    {
        Queue::fake();
        $this->subir($u, $archivo)->assertStatus(202);

        return PanalModelo::firstOrFail();
    }

    private function convertir(PanalModelo $m): void
    {
        (new ConvertirModeloPanal($m))->handle(app(ConvertidorDeModelos::class), app(ValidadorGlb::class));
    }

    private function respuestaDelConvertidor(string $glb, array $avisos = [], int $triangulos = 12)
    {
        return Http::response($glb, 200, [
            'Content-Type'    => 'model/gltf-binary',
            'X-Panal-Resumen' => rawurlencode(json_encode(['triangulos' => $triangulos, 'avisos' => $avisos], JSON_UNESCAPED_UNICODE)),
        ]);
    }

    public function test_un_formato_convertible_se_guarda_y_se_encola(): void
    {
        $ana = $this->admin();

        foreach (['balon.fbx', 'balon.obj', 'balon.blend', 'balon.stl', 'balon.dae', 'balon.ply', 'balon.gltf', 'balon.usdz', 'balon.zip', 'BALON.FBX'] as $archivo) {
            Queue::fake();
            $this->subir($ana, $archivo)
                ->assertStatus(202)
                ->assertJsonPath('convirtiendo', true);
        }

        $m = PanalModelo::where('archivo_nombre', 'balon.fbx')->firstOrFail();
        $this->assertSame(PanalModelo::EN_COLA, $m->estado);
        $this->assertSame('fbx', $m->formato_origen);
        $this->assertSame($ana->id, $m->user_id);
        $this->assertNull($m->ruta);
        Storage::disk('local')->assertExists($m->ruta_original);
        $this->assertTrue($m->pendiente());
        $this->assertFalse($m->listo());

        Queue::fake();
        $this->subir($ana, 'balon.fbx')->assertStatus(202);
        Queue::assertPushed(ConvertirModeloPanal::class);
    }

    public function test_las_conversiones_van_en_su_propia_cola_y_las_canciones_en_la_suya(): void
    {
        $this->assertSame('panal-modelos', (new ConvertirModeloPanal(new \App\Models\PanalModelo()))->queue);
        $this->assertSame('panal', (new \App\Jobs\ProcesarCancionPanal(new \App\Models\PanalCancion()))->queue);
        $this->assertSame('panal', (new ConvertirModeloPanal(new \App\Models\PanalModelo()))->connection);

        // Cada cola tiene su trabajador en el compose.
        $compose = file_get_contents(base_path('compose.panal.yaml'));
        $this->assertStringContainsString("'--queue=panal-modelos'", $compose);
        $this->assertStringContainsString('panal-worker-modelos:', $compose);
    }

    public function test_el_nombre_sale_del_archivo_o_se_escribe(): void
    {
        $ana = $this->admin();
        Queue::fake();

        $this->subir($ana, 'balon_de_futbol.fbx')->assertStatus(202)->assertJsonPath('modelo.nombre', 'balon de futbol');
        $this->subir($ana, 'x.obj', 'v', ['nombre' => 'Mi balón'])->assertStatus(202)->assertJsonPath('modelo.nombre', 'Mi balón');
    }

    public function test_rechaza_formatos_que_no_se_convierten(): void
    {
        $ana = $this->admin();
        Queue::fake();

        $this->subir($ana, 'virus.exe')->assertJsonValidationErrors(['archivo' => 'Formato no admitido']);
        $this->subir($ana, 'sin_extension')->assertJsonValidationErrors('archivo');
        $this->subir($ana, 'doc.pdf')->assertJsonValidationErrors('archivo');

        $this->assertSame(0, PanalModelo::count());
        Queue::assertNothingPushed();
    }

    public function test_el_original_tiene_su_propio_limite_de_tamano(): void
    {
        $ana = $this->admin();
        Queue::fake();
        config(['panal-ritmico.modelos_origen_max_kb' => 2]);

        $this->subir($ana, 'enorme.fbx', str_repeat('a', 4096))->assertJsonValidationErrors('archivo');
        $this->assertSame(0, PanalModelo::count());
    }

    public function test_un_glb_sigue_quedando_listo_al_instante(): void
    {
        $ana = $this->admin();
        Queue::fake();

        $this->subir($ana, 'balon.glb', $this->glb(40))->assertCreated();

        $m = PanalModelo::firstOrFail();
        $this->assertSame(PanalModelo::LISTO, $m->estado);
        $this->assertSame('glb', $m->formato_origen);
        $this->assertSame(40, $m->triangulos);
        $this->assertNull($m->ruta_original);
        Queue::assertNothingPushed();
    }

    public function test_convierte_y_deja_el_modelo_listo(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        $original = $m->ruta_original;
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(12), ['Se simplificó de 81.920 a 12 triángulos para el Quest.'])]);

        $this->convertir($m);

        $m->refresh();
        $this->assertSame(PanalModelo::LISTO, $m->estado);
        $this->assertSame(12, $m->triangulos);
        $this->assertSame(sha1($this->glb(12)), $m->huella);
        $this->assertSame(strlen($this->glb(12)), $m->tamano_bytes);
        $this->assertSame(['Se simplificó de 81.920 a 12 triángulos para el Quest.'], $m->listaDeAvisos());
        $this->assertTrue($m->convertido());
        Storage::disk('local')->assertExists($m->ruta);
        // El original se guarda: permite «Añadir texturas» después.
        Storage::disk('local')->assertExists($original);
        $this->assertSame($original, $m->ruta_original);

        // Va con el token y los límites del juego.
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer token-de-prueba')
            && str_contains($r->body(), 'max_triangulos') && str_contains($r->body(), '20000'));
    }

    public function test_un_modelo_convertido_se_sirve_igual_que_un_glb(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(12))]);
        $this->convertir($m);

        $this->actingAs($ana)->get('/panal-ritmico/modelos/' . $m->id . '/archivo')
            ->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
    }

    public function test_si_el_convertidor_rechaza_el_archivo_queda_con_error(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake([self::URL => Http::response(['detail' => 'El archivo no tiene ninguna malla.'], 422)]);

        $this->convertir($m);

        $m->refresh();
        $this->assertSame(PanalModelo::ERROR, $m->estado);
        $this->assertSame('El archivo no tiene ninguna malla.', $m->motivo);
        // Se conserva el original para poder reintentar.
        Storage::disk('local')->assertExists($m->ruta_original);
        $this->assertNull($m->ruta);
    }

    public function test_un_glb_convertido_que_el_juego_no_puede_cargar_queda_con_error(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        config(['panal-ritmico.modelos_max_triangulos' => 100]);
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(300), [], 300)]);

        $this->convertir($m);

        $m->refresh();
        $this->assertSame(PanalModelo::ERROR, $m->estado);
        $this->assertStringContainsString('triángulos', $m->motivo);
    }

    public function test_un_glb_convertido_demasiado_pesado_queda_con_error(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        config(['panal-ritmico.modelos_max_kb' => 1]);
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(500))]);

        $this->convertir($m);

        $m->refresh();
        $this->assertSame(PanalModelo::ERROR, $m->estado);
        $this->assertStringContainsString('máximo', $m->motivo);
    }

    public function test_si_no_devuelve_un_glb_queda_con_error(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake([self::URL => Http::response('<html>502</html>', 200)]);

        $this->convertir($m);

        $this->assertSame(PanalModelo::ERROR, $m->fresh()->estado);
    }

    public function test_el_token_equivocado_se_explica(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake([self::URL => Http::response(['detail' => 'Falta el token'], 401)]);

        $this->convertir($m);

        $this->assertStringContainsString('PANAL_CONVERTIDOR_TOKEN', $m->fresh()->motivo);
    }

    public function test_con_el_convertidor_apagado_se_reintenta_y_al_final_se_explica(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        // Un intento: la excepción sube para que la cola lo reintente; el modelo no se da por perdido.
        try {
            $this->convertir($m);
            $this->fail('Debía lanzar la excepción de conexión.');
        } catch (ConnectionException) {
            $this->assertSame(PanalModelo::CONVIRTIENDO, $m->fresh()->estado);
        }

        // Sin más intentos: la persona ve qué pasó.
        (new ConvertirModeloPanal($m))->failed(new ConnectionException('Connection refused'));
        $m->refresh();
        $this->assertSame(PanalModelo::ERROR, $m->estado);
        $this->assertStringContainsString('No se pudo conectar con el convertidor', $m->motivo);
    }

    public function test_un_error_500_del_convertidor_se_reintenta(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake([self::URL => Http::response(['detail' => 'Blender se cerró'], 500)]);

        $this->expectException(RequestException::class);
        $this->convertir($m);
    }

    public function test_si_el_original_ya_no_esta_se_dice(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Storage::disk('local')->delete($m->ruta_original);
        Http::fake();

        $this->convertir($m);

        $this->assertSame(PanalModelo::ERROR, $m->fresh()->estado);
        $this->assertStringContainsString('ya no está', $m->fresh()->motivo);
        Http::assertNothingSent();
    }

    public function test_reintentar_vuelve_a_encolar(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        $m->update(['estado' => PanalModelo::ERROR, 'motivo' => 'algo']);
        Queue::fake();

        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/reintentar')
            ->assertRedirect(route('panal.index') . '#modelos');

        $m->refresh();
        $this->assertSame(PanalModelo::EN_COLA, $m->estado);
        $this->assertNull($m->motivo);
        Queue::assertPushed(ConvertirModeloPanal::class);
    }

    public function test_solo_se_reintenta_lo_que_fallo(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Queue::fake();

        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/reintentar')->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_el_estado_dice_que_modelos_siguen_pendientes(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);

        $this->actingAs($ana)->getJson('/panal-ritmico/modelos/estado')
            ->assertOk()->assertJsonPath('pendientes', true)->assertJsonPath("modelos.{$m->id}", 'en_cola');

        $m->update(['estado' => PanalModelo::LISTO]);
        $this->actingAs($ana)->getJson('/panal-ritmico/modelos/estado')->assertJsonPath('pendientes', false);
    }

    public function test_un_modelo_sin_convertir_no_se_puede_poner_en_un_tema(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        $tema = PanalTema::create(['user_id' => $ana->id, 'nombre' => 'Fútbol']);

        $this->actingAs($ana)->put('/panal-ritmico/temas/' . $tema->id, [
            'nombre' => 'Fútbol', 'objetos' => ['normal' => ['modelo' => $m->id]],
        ])->assertSessionHasErrors('objetos.normal.modelo');

        $this->assertSame(0, $tema->objetos()->count());
        // Tampoco tiene archivo que ver.
        $this->actingAs($ana)->get('/panal-ritmico/modelos/' . $m->id . '/archivo')->assertNotFound();
    }

    public function test_borrar_un_modelo_sin_terminar_borra_su_original(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        $original = $m->ruta_original;

        $this->actingAs($ana)->delete('/panal-ritmico/modelos/' . $m->id)->assertRedirect();

        $this->assertSame(0, PanalModelo::count());
        Storage::disk('local')->assertMissing($original);
    }

    public function test_si_se_borra_mientras_espera_el_trabajo_no_hace_nada(): void
    {
        $ana = $this->admin();
        $m = $this->modeloEnCola($ana);
        Http::fake();
        $this->actingAs($ana)->delete('/panal-ritmico/modelos/' . $m->id);

        $this->convertir($m);

        Http::assertNothingSent();
    }

    public function test_la_pagina_muestra_estados_y_avisos(): void
    {
        $ana = $this->admin();
        $enCola = $this->modeloEnCola($ana, 'uno.fbx');
        $fallido = PanalModelo::create(['user_id' => $ana->id, 'nombre' => 'Roto', 'estado' => PanalModelo::ERROR, 'archivo_nombre' => 'roto.obj',
            'formato_origen' => 'obj', 'ruta_original' => 'x/roto.obj', 'motivo' => 'El archivo no tiene ninguna malla.']);
        $listo = PanalModelo::create(['user_id' => $ana->id, 'nombre' => 'Bola', 'estado' => PanalModelo::LISTO, 'archivo_nombre' => 'bola.fbx',
            'formato_origen' => 'fbx', 'ruta' => 'x/bola.glb', 'tamano_bytes' => 1000, 'triangulos' => 320, 'huella' => sha1('a'),
            'avisos' => "Faltan 1 textura(s) (piel.png)\nOtra cosa"]);

        $this->actingAs($ana)->get('/panal-ritmico')->assertOk()
            ->assertSee('En cola para convertir')
            ->assertSee('No se pudo convertir')
            ->assertSee('El archivo no tiene ninguna malla.')
            ->assertSee('Reintentar')
            ->assertSee('2 advertencias')
            ->assertDontSee('Revisa esto')
            ->assertSee('convertido de .fbx')
            ->assertSee('Faltan 1 textura(s) (piel.png)', false);
    }

    public function test_la_pagina_usa_escenarios_personalizados_y_acepta_varios_archivos(): void
    {
        $html = $this->actingAs($this->admin())->get('/panal-ritmico')->assertOk()
            ->assertSee('Escenarios personalizados')
            ->assertSee('Crear escenario')
            ->assertSee('Elegir carpeta')
            ->assertSee('selecciona todos los archivos juntos')
            ->getContent();

        // Ya no se habla de «temas» ni de «Modelos del mundo» en lo que ve la persona.
        $this->assertStringNotContainsString('Modelos del mundo', $html);
        $this->assertStringNotContainsString('Crear tema', $html);
        $this->assertStringNotContainsString('Guardar tema', $html);
        // Las confirmaciones usan el cuadro de fabOS, no la ventana del navegador.
        $this->assertStringContainsString('id="panal-confirmar"', $html);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $html);
        // El campo de varios archivos y el de carpeta existen; el servidor sigue recibiendo un solo «archivo».
        $this->assertStringContainsString('id="mod-archivo" type="file" multiple', $html);
        $this->assertStringContainsString('webkitdirectory', $html);
        $this->assertStringContainsString('id="mod-mas-archivos"', $html); // completar el modelo antes de subirlo
    }

    public function test_un_zip_armado_por_el_navegador_se_convierte_como_cualquier_zip(): void
    {
        Queue::fake();
        $ana = $this->admin();
        $zip = UploadedFile::fake()->createWithContent('casa.zip', 'PK-contenido-de-prueba');

        $this->actingAs($ana)->postJson('/panal-ritmico/modelos', ['archivo' => $zip, 'nombre' => 'Casa'])
            ->assertStatus(202)->assertJsonPath('convirtiendo', true);

        $this->assertSame('zip', PanalModelo::where('nombre', 'Casa')->firstOrFail()->formato_origen);
        Queue::assertPushed(ConvertirModeloPanal::class);
    }

    /** Quita las respuestas simuladas anteriores: con dos fakes de la misma URL gana el primero. */
    private function reiniciarHttp(): void
    {
        app()->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
    }

    /** Un modelo ya convertido a partir de un .fbx suelto, con su original guardado. */
    private function modeloConvertido(User $ana): PanalModelo
    {
        $m = $this->modeloEnCola($ana, 'casa.fbx');
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(12), ['Faltan 2 textura(s) (a.png, b.png)'])]);
        $this->convertir($m);

        return $m->refresh();
    }

    private function zipCon(array $archivos): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'tx');
        $zip = new \ZipArchive();
        $zip->open($ruta, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($archivos as $nombre => $contenido) {
            $zip->addFromString($nombre, $contenido);
        }
        $zip->close();

        return new UploadedFile($ruta, 'texturas.zip', 'application/zip', null, true);
    }

    public function test_anadir_texturas_mezcla_el_original_y_lo_convierte_de_nuevo(): void
    {
        $ana = $this->admin();
        $m = $this->modeloConvertido($ana);
        $glbViejo = $m->ruta;
        $originalViejo = $m->ruta_original;
        $this->assertTrue($m->aceptaTexturas());
        Queue::fake();

        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', [
            'archivo' => $this->zipCon(['tex/a.png' => 'AAA', 'b.png' => 'BBB']),
        ])->assertRedirect()->assertSessionHas('status');

        $m->refresh();
        $this->assertTrue($m->reconvirtiendo);
        $this->assertTrue($m->listo()); // sigue sirviendo su .glb de antes
        $this->assertSame($glbViejo, $m->ruta);
        Storage::disk('local')->assertExists($glbViejo);
        Storage::disk('local')->assertMissing($originalViejo);
        $this->assertStringEndsWith('.zip', $m->ruta_original);
        Queue::assertPushed(ConvertirModeloPanal::class);

        // El paquete tiene el .fbx original y las texturas, cada una en su ruta.
        $zip = new \ZipArchive();
        $zip->open(Storage::disk('local')->path($m->ruta_original));
        $nombres = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->sort()->values()->all();
        $this->assertSame(['b.png', 'casa.fbx', 'tex/a.png'], $nombres);
        $this->assertSame('BBB', $zip->getFromName('b.png'));
        $zip->close();

        // Al terminar, el .glb nuevo reemplaza al anterior y se conserva el original.
        $this->reiniciarHttp();
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(20), [], 20)]);
        $this->convertir($m);
        $m->refresh();
        $this->assertFalse($m->reconvirtiendo);
        $this->assertSame(20, $m->triangulos);
        $this->assertNull($m->avisos);
        $this->assertNotSame($glbViejo, $m->ruta);
        Storage::disk('local')->assertMissing($glbViejo);
        Storage::disk('local')->assertExists($m->ruta_original);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'filename="' . basename($m->ruta_original) . '"'));
    }

    public function test_si_la_reconversion_falla_queda_el_glb_anterior_y_el_motivo(): void
    {
        $ana = $this->admin();
        $m = $this->modeloConvertido($ana);
        $glbViejo = $m->ruta;
        Queue::fake();
        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', ['archivo' => $this->zipCon(['a.png' => 'A'])])->assertRedirect();
        $m->refresh();

        $this->reiniciarHttp();
        Http::fake([self::URL => Http::response(['detail' => 'El archivo no tiene ninguna malla.'], 422)]);
        $this->convertir($m);

        $m->refresh();
        $this->assertSame(PanalModelo::LISTO, $m->estado);
        $this->assertFalse($m->reconvirtiendo);
        $this->assertSame($glbViejo, $m->ruta);
        $this->assertSame('El archivo no tiene ninguna malla.', $m->motivo);
        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('sigue la versión anterior');
    }

    public function test_anadir_texturas_a_un_zip_se_las_agrega_al_zip(): void
    {
        $ana = $this->admin();
        Queue::fake();
        $this->actingAs($ana)->post('/panal-ritmico/modelos', ['archivo' => $this->zipCon(['casa.fbx' => 'FBX', 'tex/viejo.png' => 'V']), 'nombre' => 'Casa'])->assertStatus(202);
        $m = PanalModelo::firstOrFail();
        Http::fake([self::URL => $this->respuestaDelConvertidor($this->glb(12))]);
        $this->convertir($m);

        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', ['archivo' => $this->zipCon(['tex/viejo.png' => 'NUEVO', 'otra.png' => 'O'])])->assertRedirect();

        $zip = new \ZipArchive();
        $zip->open(Storage::disk('local')->path($m->refresh()->ruta_original));
        $this->assertSame(3, $zip->numFiles);
        $this->assertSame('NUEVO', $zip->getFromName('tex/viejo.png')); // lo nuevo reemplaza
        $this->assertSame('FBX', $zip->getFromName('casa.fbx'));
        $zip->close();
    }

    public function test_anadir_texturas_rechaza_rutas_peligrosas_y_no_cambia_nada(): void
    {
        $ana = $this->admin();
        $m = $this->modeloConvertido($ana);
        $original = $m->ruta_original;
        Queue::fake();

        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', ['archivo' => $this->zipCon(['../fuera.png' => 'X'])])
            ->assertRedirect()->assertSessionHasErrors('modelo');

        $m->refresh();
        $this->assertFalse($m->reconvirtiendo);
        $this->assertSame($original, $m->ruta_original);
        Queue::assertNothingPushed();
    }

    public function test_anadir_texturas_no_aplica_a_un_glb_ni_sin_original_ni_con_otro_en_curso(): void
    {
        $ana = $this->admin();
        $m = $this->modeloConvertido($ana);

        Queue::fake();
        $this->subir($ana, 'balon.glb', $this->glb(12))->assertCreated();
        $glb = PanalModelo::where('formato_origen', 'glb')->firstOrFail();
        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $glb->id . '/texturas', ['archivo' => $this->zipCon(['a.png' => 'A'])])->assertNotFound();

        $m->update(['reconvirtiendo' => true]);
        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', ['archivo' => $this->zipCon(['a.png' => 'A'])])
            ->assertSessionHasErrors('modelo');

        $m->update(['reconvirtiendo' => false]);
        Storage::disk('local')->delete($m->ruta_original);
        $this->actingAs($ana)->post('/panal-ritmico/modelos/' . $m->id . '/texturas', ['archivo' => $this->zipCon(['a.png' => 'A'])])
            ->assertSessionHasErrors('modelo');
    }

    public function test_solo_se_ofrece_anadir_texturas_cuando_corresponde(): void
    {
        $ana = $this->admin();
        $m = $this->modeloConvertido($ana);

        $this->actingAs($ana)->get('/panal-ritmico')->assertSee('Añadir texturas o archivos');

        $m->update(['reconvirtiendo' => true]);
        $this->actingAs($ana)->get('/panal-ritmico')->assertDontSee('Añadir texturas o archivos')->assertSee('Aplicando los archivos nuevos');

        $this->actingAs($ana)->getJson('/panal-ritmico/modelos/estado')->assertJsonPath('pendientes', true)
            ->assertJsonPath('modelos.' . $m->id, 'reconvirtiendo');
    }
}
