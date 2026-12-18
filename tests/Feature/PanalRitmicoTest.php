<?php

namespace Tests\Feature;

use App\Jobs\ProcesarCancionPanal;
use App\Models\PanalCancion;
use App\Models\User;
use App\Services\PanalRitmico\ErroresAmigables;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panal Rítmico: subir una canción, verla en la lista y que cada quien vea
 * solo las suyas. La sección va apagada por defecto, así que la prueba la
 * enciende ANTES de arrancar la aplicación (las rutas se registran al arrancar).
 */
class PanalRitmicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        putenv('PANAL_RITMICO_ACTIVO=true');
        $_ENV['PANAL_RITMICO_ACTIVO'] = $_SERVER['PANAL_RITMICO_ACTIVO'] = 'true';

        parent::setUp();

        Storage::fake('local');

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

    /** Por defecto, una persona del equipo con el rol Administrador (la página es solo para ellos). */
    private function persona(string $correo = 'ana@test.co', ?string $rol = User::ROL_ADMINISTRADOR): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $correo, 'status' => 'activo']);

        if ($rol !== null) {
            $u->assignRole($rol);
        }

        return $u;
    }

    public function test_sin_sesion_manda_a_ingresar(): void
    {
        $this->get('/panal-ritmico')->assertRedirect(route('login'));
    }

    public function test_sube_una_cancion_y_queda_en_cola(): void
    {
        Queue::fake();
        $ana = $this->persona();

        $this->actingAs($ana)
            ->post('/panal-ritmico', [
                'archivo' => UploadedFile::fake()->create('mi cancion.mp3', 800, 'audio/mpeg'),
                'artista' => 'Alguien',
            ])
            ->assertRedirect(route('panal.index'));

        $cancion = PanalCancion::firstOrFail();
        $this->assertSame($ana->id, $cancion->user_id);
        $this->assertSame('mi cancion', $cancion->titulo);
        $this->assertSame(PanalCancion::EN_COLA, $cancion->estado);
        Storage::disk('local')->assertExists($cancion->ruta_audio);
        Queue::assertPushed(ProcesarCancionPanal::class);

        $this->actingAs($ana)->get('/panal-ritmico')->assertOk()->assertSee('mi cancion');
    }

    public function test_rechaza_lo_que_no_es_audio(): void
    {
        Queue::fake();

        $this->actingAs($this->persona())
            ->post('/panal-ritmico', ['archivo' => UploadedFile::fake()->create('apuntes.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('archivo');

        $this->assertSame(0, PanalCancion::count());
        Queue::assertNothingPushed();
    }

    public function test_cualquier_administrador_puede_borrar_la_cancion_de_otro(): void
    {
        Queue::fake();
        $ana = $this->persona();
        $beto = $this->persona('beto@test.co', User::ROL_SUPERADMIN);

        $this->actingAs($ana)->post('/panal-ritmico', [
            'archivo' => UploadedFile::fake()->create('a.mp3', 100, 'audio/mpeg'),
        ]);
        $cancion = PanalCancion::firstOrFail();

        $this->actingAs($beto)->delete('/panal-ritmico/' . $cancion->id)->assertRedirect(route('panal.index'));
        $this->assertSame(0, PanalCancion::count());
    }

    public function test_quien_no_es_administrador_no_ve_ni_usa_la_pagina(): void
    {
        Queue::fake();
        $consultor = $this->persona('c@test.co', User::ROL_CONSULTOR);
        $sinRol = $this->persona('s@test.co', null);
        $cancion = $this->listaParaGafas('Suya');

        foreach ([$consultor, $sinRol] as $quien) {
            $this->actingAs($quien)->get('/panal-ritmico')->assertNotFound();
            $this->actingAs($quien)->post('/panal-ritmico', [
                'archivo' => UploadedFile::fake()->create('a.mp3', 100, 'audio/mpeg'),
            ])->assertNotFound();
            $this->actingAs($quien)->delete('/panal-ritmico/' . $cancion->id)->assertNotFound();
            $this->actingAs($quien)->getJson(route('panal.buscar', ['q' => 'algo']))->assertNotFound();
            $this->actingAs($quien)->get(route('panal.audio', $cancion))->assertNotFound();
        }

        $this->assertSame(1, PanalCancion::count());
        Queue::assertNothingPushed();
    }

    private function cancionConAudio(): PanalCancion
    {
        Storage::disk('local')->put('panal-ritmico/1/x/original.mp3', 'audio');

        return PanalCancion::create([
            'user_id' => (User::where('email', 'ana@test.co')->first() ?? $this->persona())->id,
            'titulo' => 'Prueba',
            'archivo_nombre' => 'prueba.mp3',
            'tamano_bytes' => 5,
            'ruta_audio' => 'panal-ritmico/1/x/original.mp3',
        ]);
    }

    private function pasada(PanalCancion $cancion): void
    {
        (new ProcesarCancionPanal($cancion))->handle(app(ProcesadorDeCanciones::class));
    }

    public function test_el_trabajo_simulado_deja_la_cancion_lista_con_su_nivel(): void
    {
        config(['panal-ritmico.simulado' => true]);
        $cancion = $this->cancionConAudio();

        $this->pasada($cancion);

        $cancion->refresh();
        $this->assertSame(PanalCancion::LISTO, $cancion->estado);
        Storage::disk('local')->assertExists('panal-ritmico/1/x/nivel_normal.json');
        Storage::disk('local')->assertExists('panal-ritmico/1/x/nivel_dificil.json');
    }

    public function test_con_procesador_la_cancion_se_envia_se_espera_y_se_trae(): void
    {
        config([
            'panal-ritmico.simulado' => false,
            'panal-ritmico.procesador_url' => 'http://procesador.test',
            'panal-ritmico.procesador_token' => 'secreto',
        ]);
        $cancion = $this->cancionConAudio();

        Http::fake([
            'procesador.test/canciones' => Http::response(['id' => 'abcdef012345', 'estado' => 'en_cola'], 202),
            'procesador.test/canciones/abcdef012345' => Http::sequence()
                ->push(['estado' => 'separando', 'mensaje' => 'Separando las pistas'])
                ->push(['estado' => 'listo', 'bpm' => 120.5, 'duracion' => 181.4])
                ->whenEmpty(Http::response(['borrada' => 'abcdef012345'])),
            'procesador.test/canciones/abcdef012345/nivel/*' => Http::response(['notas' => [['t' => 1.5]]]),
            'procesador.test/canciones/abcdef012345/audio' => Http::response('OGG'),
        ]);

        // Primera pasada: se la entrega al procesador.
        $this->pasada($cancion);
        $cancion->refresh();
        $this->assertSame('abcdef012345', $cancion->procesador_id);
        $this->assertSame(PanalCancion::PROCESANDO, $cancion->estado);

        // Segunda: pregunta y todavía está separando.
        $this->pasada($cancion);
        $cancion->refresh();
        $this->assertSame(PanalCancion::PROCESANDO, $cancion->estado);
        $this->assertSame('Separando las pistas', $cancion->detalle);

        // Tercera: está lista y la trae.
        $this->pasada($cancion);
        $cancion->refresh();
        $this->assertSame(PanalCancion::LISTO, $cancion->estado);
        $this->assertEquals(120.5, $cancion->bpm);
        $this->assertSame(181, $cancion->duracion_seg);
        Storage::disk('local')->assertExists('panal-ritmico/1/x/nivel_normal.json');
        Storage::disk('local')->assertExists('panal-ritmico/1/x/nivel_dificil.json');
        Storage::disk('local')->assertExists('panal-ritmico/1/x/audio.ogg');

        Http::assertSent(fn ($peticion) => $peticion->hasHeader('Authorization', 'Bearer secreto'));
    }

    public function test_si_el_procesador_falla_la_persona_ve_por_que(): void
    {
        config([
            'panal-ritmico.simulado' => false,
            'panal-ritmico.procesador_url' => 'http://procesador.test',
            'panal-ritmico.procesador_token' => 'secreto',
        ]);
        $cancion = $this->cancionConAudio();
        $cancion->update(['procesador_id' => 'abcdef012345']);

        Http::fake([
            'procesador.test/canciones/abcdef012345' => Http::response(['estado' => 'error', 'mensaje' => 'No se pudo procesar la canción: archivo corrupto']),
        ]);

        $this->pasada($cancion);

        $cancion->refresh();
        $this->assertSame(PanalCancion::ERROR, $cancion->estado);
        $this->assertStringContainsString('No se pudo leer el audio', $cancion->motivo);
        $this->assertStringContainsString('archivo corrupto', (string) $cancion->detalle);
    }

    private function listaParaGafas(string $titulo, ?User $de = null, string $estado = PanalCancion::LISTO): PanalCancion
    {
        $de ??= $this->persona('otra@test.co');
        $carpeta = 'panal-ritmico/' . $de->id . '/' . md5($titulo);
        Storage::disk('local')->put($carpeta . '/nivel_normal.json', '{"notas":[]}');
        Storage::disk('local')->put($carpeta . '/nivel_dificil.json', '{"notas":[]}');
        Storage::disk('local')->put($carpeta . '/audio.ogg', 'OGG');

        return PanalCancion::create([
            'user_id' => $de->id, 'titulo' => $titulo, 'artista' => 'Banda', 'archivo_nombre' => 'a.mp3',
            'tamano_bytes' => 3, 'ruta_audio' => $carpeta . '/original.mp3', 'estado' => $estado,
            'bpm' => 120.5, 'duracion_seg' => 181,
        ]);
    }

    public function test_el_catalogo_de_las_gafas_pide_la_clave(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $this->listaParaGafas('Una');

        $this->getJson('/api/panal/canciones')->assertUnauthorized();
        $this->getJson('/api/panal/canciones', ['Authorization' => 'Bearer otra-clave'])->assertUnauthorized();

        // Sin clave configurada nadie pasa, ni con un token vacío.
        config(['panal-ritmico.visor_token' => null]);
        $this->getJson('/api/panal/canciones', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_las_gafas_ven_las_listas_de_todos_y_descargan(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $cabecera = ['Authorization' => 'Bearer clave-de-las-gafas'];
        $lista = $this->listaParaGafas('Lista', $this->persona('uno@test.co'));
        $this->listaParaGafas('Otra lista', $this->persona('dos@test.co'));
        $this->listaParaGafas('Pendiente', null, PanalCancion::PROCESANDO);

        $respuesta = $this->getJson('/api/panal/canciones', $cabecera)->assertOk();
        $this->assertCount(2, $respuesta->json());
        $this->assertSame('listo', $respuesta->json('0.estado'));
        $this->assertEquals(181, $respuesta->json('0.duracion'));
        $this->assertContains('Banda - Lista', array_column($respuesta->json(), 'titulo'));

        $this->get('/api/panal/canciones/' . $lista->id . '/nivel/normal', $cabecera)
            ->assertOk()->assertHeader('Content-Type', 'application/json');
        $this->get('/api/panal/canciones/' . $lista->id . '/audio', $cabecera)->assertOk();
        $this->get('/api/panal/canciones/' . $lista->id . '/nivel/imposible', $cabecera)->assertNotFound();
    }

    public function test_las_gafas_no_descargan_lo_que_no_esta_listo(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $pendiente = $this->listaParaGafas('Pendiente', null, PanalCancion::PROCESANDO);

        $this->get('/api/panal/canciones/' . $pendiente->id . '/audio', ['Authorization' => 'Bearer clave-de-las-gafas'])
            ->assertStatus(409);
        $this->get('/api/panal/canciones/9999/audio', ['Authorization' => 'Bearer clave-de-las-gafas'])
            ->assertNotFound();
    }

    public function test_la_pagina_muestra_a_los_administradores_todas_las_canciones(): void
    {
        $ana = $this->persona();
        $this->listaParaGafas('De Beto', $this->persona('beto@test.co'));
        $this->listaParaGafas('Aun procesando de Beto', null, PanalCancion::PROCESANDO);

        $this->actingAs($ana)->get('/panal-ritmico')
            ->assertOk()
            ->assertSee('De Beto')
            ->assertSee('Aun procesando de Beto')
            ->assertSee('subida por');
    }

    public function test_el_buscador_devuelve_datos_y_portada_y_marca_las_explicitas(): void
    {
        config(['panal-ritmico.spotify_cliente' => 'id', 'panal-ritmico.spotify_secreto' => 'secreto']);
        \Illuminate\Support\Facades\Cache::forget('panal.spotify.acceso');
        Http::fake([
            'accounts.spotify.com/*' => Http::response(['access_token' => 'tok']),
            'api.spotify.com/*'      => Http::response(['tracks' => ['items' => [
                ['name' => 'Master of Puppets', 'explicit' => false, 'duration_ms' => 515000,
                 'artists' => [['name' => 'Metallica']],
                 'album' => ['images' => [['url' => 'https://i.scdn.co/image/grande', 'width' => 640], ['url' => 'https://i.scdn.co/image/media', 'width' => 300]]]],
                ['name' => 'Otra con palabrotas', 'explicit' => true, 'duration_ms' => 1000, 'artists' => [['name' => 'X']], 'album' => ['images' => []]],
            ]]]),
        ]);

        $this->actingAs($this->persona(uniqid() . '@test.co'))
            ->getJson(route('panal.buscar', ['q' => 'master']))
            ->assertOk()
            ->assertJsonCount(2, 'resultados')
            ->assertJsonPath('resultados.0.titulo', 'Master of Puppets')
            ->assertJsonPath('resultados.0.explicita', false)
            ->assertJsonPath('resultados.1.explicita', true)
            ->assertJsonPath('resultados.0.artista', 'Metallica')
            ->assertJsonPath('resultados.0.duracion', 515)
            ->assertJsonPath('resultados.0.portada', 'https://i.scdn.co/image/media');
    }

    public function test_el_buscador_avisa_si_falta_configurar_spotify(): void
    {
        config(['panal-ritmico.spotify_cliente' => null, 'panal-ritmico.spotify_secreto' => null]);

        $this->actingAs($this->persona(uniqid() . '@test.co'))
            ->getJson(route('panal.buscar', ['q' => 'algo']))
            ->assertStatus(503)
            ->assertJsonPath('mensaje', fn ($m) => str_contains($m, 'PANAL_SPOTIFY_CLIENT_ID'));
    }

    public function test_el_buscador_pide_sesion(): void
    {
        $this->getJson(route('panal.buscar', ['q' => 'algo']))->assertUnauthorized();
    }

    public function test_se_suben_varias_canciones_a_la_vez_con_portada_de_spotify(): void
    {
        Storage::fake(config('panal-ritmico.disco'));
        Queue::fake();
        $quien = $this->persona(uniqid() . '@test.co');

        $this->actingAs($quien)->postJson('/panal-ritmico', ['canciones' => [
            ['archivo' => UploadedFile::fake()->createWithContent('uno.mp3', 'contenido de la primera'), 'titulo' => 'Uno', 'artista' => 'Banda', 'portada' => 'https://i.scdn.co/image/ab67616d00001e02abc123'],
            ['archivo' => UploadedFile::fake()->createWithContent('dos.mp3', 'contenido de la segunda')],
        ]])->assertCreated()->assertJsonPath('mensaje', '2 canciones entraron a la cola. Cuando estén listas aparecerán aquí.');

        $this->assertSame(2, PanalCancion::where('user_id', $quien->id)->count());
        $this->assertSame('https://i.scdn.co/image/ab67616d00001e02abc123', PanalCancion::where('titulo', 'Uno')->value('portada_url'));
        $this->assertSame('dos', PanalCancion::where('archivo_nombre', 'dos.mp3')->value('titulo'));
        Queue::assertPushed(ProcesarCancionPanal::class, 2);
    }

    public function test_la_portada_solo_puede_ser_de_spotify(): void
    {
        Storage::fake(config('panal-ritmico.disco'));
        Queue::fake();

        $this->actingAs($this->persona(uniqid() . '@test.co'))->postJson('/panal-ritmico', ['canciones' => [
            ['archivo' => UploadedFile::fake()->create('x.mp3', 100, 'audio/mpeg'), 'portada' => 'https://malo.example/foto.png'],
        ]])->assertStatus(422)->assertJsonValidationErrors('canciones.0.portada');

        $this->assertSame(0, PanalCancion::count());
    }

    public function test_cualquier_administrador_oye_el_audio_de_cualquier_cancion(): void
    {
        $dueno = $this->persona();
        $otro = $this->persona('otro@test.co', User::ROL_SUPERADMIN);
        Storage::disk(config('panal-ritmico.disco'))->put('panal-ritmico/1/x/original.mp3', 'audio');

        $c = PanalCancion::create([
            'user_id' => $dueno->id, 'titulo' => 'T', 'archivo_nombre' => 'a.mp3', 'tamano_bytes' => 5,
            'ruta_audio' => 'panal-ritmico/1/x/original.mp3', 'estado' => PanalCancion::EN_COLA,
        ]);

        $this->actingAs($dueno)->get(route('panal.audio', $c))->assertOk();
        $this->actingAs($otro)->get(route('panal.audio', $c))->assertOk();
    }

    public function test_el_progreso_sigue_el_paso_del_procesamiento(): void
    {
        $c = new PanalCancion(['estado' => PanalCancion::EN_COLA]);
        $this->assertSame(0, $c->progreso()['paso']);

        $c->estado = PanalCancion::PROCESANDO;
        $c->fase = 'separando';
        $this->assertSame(1, $c->progreso()['paso']);
        $this->assertSame(50, $c->progreso()['porcentaje']);

        $c->fase = 'generando';
        $this->assertSame(2, $c->progreso()['paso']);

        $c->estado = PanalCancion::LISTO;
        $this->assertSame(100, $c->progreso()['porcentaje']);
    }

    public function test_subir_muestra_las_ultimas_5_y_mis_canciones_todas(): void
    {
        $quien = $this->persona(uniqid() . '@test.co');

        foreach (range(1, 7) as $n) {
            $c = PanalCancion::create([
                'user_id' => $quien->id, 'titulo' => "Cancion número $n", 'archivo_nombre' => "c$n.mp3", 'tamano_bytes' => 3,
                'ruta_audio' => "panal-ritmico/1/c$n/original.mp3", 'estado' => PanalCancion::LISTO,
            ]);
            // La 1 es la más vieja y la 7 la más nueva.
            \Illuminate\Support\Facades\DB::table('panal_canciones')->where('id', $c->id)
                ->update(['created_at' => now()->subMinutes(100 - $n)->utc()->format('Y-m-d H:i:s')]);
        }

        $r = $this->actingAs($quien)->getJson(route('panal.estado'))->assertOk()->assertJsonPath('total', 7);

        $this->assertStringContainsString('Cancion número 7', $r->json('recientes'));
        $this->assertStringContainsString('Cancion número 3', $r->json('recientes'));
        $this->assertStringNotContainsString('Cancion número 2', $r->json('recientes'));
        $this->assertStringContainsString('Cancion número 1', $r->json('todas'));
    }

    public function test_regenerar_vuelve_a_poner_en_cola_una_cancion_lista(): void
    {
        Queue::fake();
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::LISTO, 'procesador_id' => 'viejo', 'bpm' => 120]);
        $admin = $this->persona('otro@test.co', User::ROL_SUPERADMIN);

        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/regenerar')->assertRedirect(route('panal.index') . '#canciones');

        $cancion->refresh();
        $this->assertSame(PanalCancion::EN_COLA, $cancion->estado);
        $this->assertNull($cancion->procesador_id);
        Queue::assertPushed(ProcesarCancionPanal::class, 1);
    }

    public function test_regenerar_ignora_las_que_no_estan_listas_y_regenerar_todas_toma_solo_las_listas(): void
    {
        Queue::fake();
        $enCola = $this->cancionConAudio();
        $lista = $this->cancionConAudio();
        $lista->update(['estado' => PanalCancion::LISTO]);
        $admin = $this->persona('otro@test.co');

        $this->actingAs($admin)->post('/panal-ritmico/' . $enCola->id . '/regenerar');
        Queue::assertNothingPushed();

        $this->actingAs($admin)->post('/panal-ritmico/regenerar-todas')->assertRedirect(route('panal.index') . '#canciones');
        $this->assertSame(PanalCancion::EN_COLA, $lista->fresh()->estado);
        Queue::assertPushed(ProcesarCancionPanal::class, 1);
    }

    public function test_quien_no_es_administrador_no_puede_regenerar(): void
    {
        Queue::fake();
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::LISTO]);
        $consultor = $this->persona('c@test.co', User::ROL_CONSULTOR);

        $this->actingAs($consultor)->post('/panal-ritmico/' . $cancion->id . '/regenerar')->assertNotFound();
        $this->actingAs($consultor)->post('/panal-ritmico/regenerar-todas')->assertNotFound();
        $this->assertSame(PanalCancion::LISTO, $cancion->fresh()->estado);
    }

    public function test_un_administrador_edita_titulo_artista_y_portada_de_una_cancion_cargada(): void
    {
        Queue::fake();
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::LISTO]);
        $otro = $this->persona('otro@test.co', User::ROL_SUPERADMIN);

        $this->actingAs($otro)->patchJson('/panal-ritmico/' . $cancion->id, [
            'titulo' => '  Welcome to the Jungle ',
            'artista' => "Guns N' Roses",
            'portada' => 'https://i.scdn.co/image/ab67616d00001e02abc123',
        ])->assertOk()->assertJsonStructure(['mensaje']);

        $cancion->refresh();
        $this->assertSame('Welcome to the Jungle', $cancion->titulo);
        $this->assertSame("Guns N' Roses", $cancion->artista);
        $this->assertSame('https://i.scdn.co/image/ab67616d00001e02abc123', $cancion->portada_url);
        $this->assertSame(PanalCancion::LISTO, $cancion->estado);
        Queue::assertNothingPushed();
    }

    public function test_editar_sin_portada_en_la_peticion_la_conserva_y_vacia_la_quita(): void
    {
        $cancion = $this->cancionConAudio();
        $cancion->update(['portada_url' => 'https://i.scdn.co/image/abc']);
        $admin = $this->persona('otro@test.co');

        $this->actingAs($admin)->patchJson('/panal-ritmico/' . $cancion->id, ['titulo' => 'Nuevo'])->assertOk();
        $this->assertSame('https://i.scdn.co/image/abc', $cancion->fresh()->portada_url);

        $this->actingAs($admin)->patchJson('/panal-ritmico/' . $cancion->id, ['titulo' => 'Nuevo', 'portada' => ''])->assertOk();
        $this->assertNull($cancion->fresh()->portada_url);
    }

    public function test_editar_valida_el_titulo_y_que_la_portada_sea_de_spotify(): void
    {
        $cancion = $this->cancionConAudio();
        $admin = $this->persona('otro@test.co');

        $this->actingAs($admin)->patchJson('/panal-ritmico/' . $cancion->id, ['titulo' => ''])->assertStatus(422)->assertJsonValidationErrors('titulo');
        $this->actingAs($admin)->patchJson('/panal-ritmico/' . $cancion->id, ['titulo' => 'X', 'portada' => 'https://malo.example/x.jpg'])
            ->assertStatus(422)->assertJsonValidationErrors('portada');
        $this->assertSame('Prueba', $cancion->fresh()->titulo);
    }

    public function test_quien_no_es_administrador_no_puede_editar(): void
    {
        $cancion = $this->cancionConAudio();
        $consultor = $this->persona('c@test.co', User::ROL_CONSULTOR);

        $this->actingAs($consultor)->patchJson('/panal-ritmico/' . $cancion->id, ['titulo' => 'Hackeada'])->assertNotFound();
        $this->assertSame('Prueba', $cancion->fresh()->titulo);
    }

    public function test_una_cancion_oculta_no_se_ofrece_ni_se_descarga_en_el_juego_pero_sigue_en_la_pagina(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $cabecera = ['Authorization' => 'Bearer clave-de-las-gafas'];
        $visible = $this->listaParaGafas('Visible', $this->persona('uno@test.co'));
        $oculta = $this->listaParaGafas('Escondida', $this->persona('dos@test.co'));
        $admin = $this->persona('admin@test.co');

        $this->actingAs($admin)->post('/panal-ritmico/' . $oculta->id . '/visibilidad', ['oculta' => 1])
            ->assertRedirect(route('panal.index') . '#canciones');
        $this->assertTrue($oculta->fresh()->oculta);

        $lista = $this->getJson('/api/panal/canciones', $cabecera)->assertOk()->json();
        $this->assertCount(1, $lista);
        $this->assertSame((string) $visible->id, $lista[0]['id']);
        $this->get('/api/panal/canciones/' . $oculta->id . '/nivel/normal', $cabecera)->assertNotFound();
        $this->get('/api/panal/canciones/' . $oculta->id . '/audio', $cabecera)->assertNotFound();

        $this->actingAs($admin)->get('/panal-ritmico')->assertOk()->assertSee('Escondida')->assertSee('Oculta');

        $this->actingAs($admin)->post('/panal-ritmico/' . $oculta->id . '/visibilidad', ['oculta' => 0]);
        $this->assertFalse($oculta->fresh()->oculta);
        $this->assertCount(2, $this->getJson('/api/panal/canciones', $cabecera)->json());
    }

    public function test_quien_no_es_administrador_no_puede_ocultar(): void
    {
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::LISTO]);
        $consultor = $this->persona('c@test.co', User::ROL_CONSULTOR);

        $this->actingAs($consultor)->post('/panal-ritmico/' . $cancion->id . '/visibilidad', ['oculta' => 1])->assertNotFound();
        $this->assertFalse($cancion->fresh()->oculta);
    }

    private function conProcesador(): void
    {
        config([
            'panal-ritmico.simulado' => false,
            'panal-ritmico.procesador_url' => 'http://procesador.test',
            'panal-ritmico.procesador_token' => 'secreto',
        ]);
    }

    public function test_regenerar_deja_la_cancion_en_el_juego_con_los_niveles_anteriores_hasta_que_lleguen_los_nuevos(): void
    {
        Queue::fake();
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $cabecera = ['Authorization' => 'Bearer clave-de-las-gafas'];
        $cancion = $this->listaParaGafas('Sigue', $this->persona('uno@test.co'));
        $admin = $this->persona('admin@test.co');

        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/regenerar');

        $cancion->refresh();
        $this->assertSame(PanalCancion::EN_COLA, $cancion->estado);
        $this->assertTrue($cancion->regenerando);
        $this->assertSame('Regenerando', $cancion->etiquetaDeEstado());
        // El juego la sigue ofreciendo y descargando.
        $this->assertCount(1, $this->getJson('/api/panal/canciones', $cabecera)->json());
        $this->get('/api/panal/canciones/' . $cancion->id . '/nivel/normal', $cabecera)->assertOk();
        // Y si está oculta, sigue oculta.
        $cancion->update(['oculta' => true]);
        $this->assertCount(0, $this->getJson('/api/panal/canciones', $cabecera)->json());
    }

    public function test_si_la_regeneracion_falla_vuelve_a_listo_con_aviso_y_sin_perder_los_niveles(): void
    {
        $this->conProcesador();
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::EN_COLA, 'regenerando' => true, 'procesador_id' => 'abcdef012345']);
        Http::fake(['procesador.test/canciones/abcdef012345' => Http::response(['estado' => 'error', 'mensaje' => 'CUDA out of memory'])]);

        $this->pasada($cancion);

        $cancion->refresh();
        $this->assertSame(PanalCancion::LISTO, $cancion->estado);
        $this->assertFalse($cancion->regenerando);
        $this->assertStringContainsString('El juego sigue usando la versión anterior', $cancion->motivo);
        $this->assertStringContainsString('memoria', $cancion->motivo);
    }

    public function test_si_la_regeneracion_sale_bien_deja_de_regenerar(): void
    {
        $this->conProcesador();
        $cancion = $this->cancionConAudio();
        $cancion->update(['estado' => PanalCancion::PROCESANDO, 'regenerando' => true, 'procesador_id' => 'abcdef012345']);
        Http::fake([
            'procesador.test/canciones/abcdef012345' => Http::sequence()->push(['estado' => 'listo', 'bpm' => 100, 'duracion' => 60])->whenEmpty(Http::response(['borrada' => 'x'])),
            'procesador.test/canciones/abcdef012345/nivel/*' => Http::response(['notas' => []]),
            'procesador.test/canciones/abcdef012345/audio' => Http::response('OGG'),
        ]);

        $this->pasada($cancion);

        $this->assertSame(PanalCancion::LISTO, $cancion->fresh()->estado);
        $this->assertFalse($cancion->fresh()->regenerando);
    }

    public function test_los_errores_se_traducen_a_algo_que_se_entiende(): void
    {
        $this->assertStringContainsString('memoria', ErroresAmigables::deTexto('CUDA out of memory. Tried to allocate'));
        $this->assertStringContainsString('No se pudo leer el audio', ErroresAmigables::deTexto('ffmpeg: Invalid data found when processing input'));
        $this->assertStringContainsString('tardó demasiado', ErroresAmigables::deTexto('timed out'));
        $this->assertStringContainsString('no pudo con esta canción', ErroresAmigables::deTexto('algo raro'));
        $this->assertStringContainsString('apagado', ErroresAmigables::deExcepcion(new \Illuminate\Http\Client\ConnectionException('cURL error 7')));
    }

    public function test_el_mismo_archivo_no_se_acepta_dos_veces(): void
    {
        Queue::fake();
        $ana = $this->persona();
        $contenido = str_repeat('a', 2048);

        $subir = fn (string $nombre) => $this->actingAs($ana)->postJson('/panal-ritmico', [
            'canciones' => [['archivo' => UploadedFile::fake()->createWithContent($nombre, $contenido), 'titulo' => 'Una']],
        ]);

        $subir('a.mp3')->assertCreated();
        $subir('copia.mp3')->assertStatus(422)->assertJsonValidationErrors('archivo');
        $this->assertSame(1, PanalCancion::count());

        // Dos iguales en la misma subida: no entra ninguna.
        PanalCancion::query()->delete();
        $this->actingAs($ana)->postJson('/panal-ritmico', ['canciones' => [
            ['archivo' => UploadedFile::fake()->createWithContent('x.mp3', 'otro contenido distinto')],
            ['archivo' => UploadedFile::fake()->createWithContent('y.mp3', 'otro contenido distinto')],
        ]])->assertStatus(422);
        $this->assertSame(0, PanalCancion::count());
    }

    public function test_se_puede_subir_una_portada_propia_y_manda_sobre_la_de_spotify(): void
    {
        $cancion = $this->cancionConAudio();
        $cancion->update(['portada_url' => 'https://i.scdn.co/image/abc']);
        $admin = $this->persona('otro@test.co', User::ROL_SUPERADMIN);

        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/portada', [
            'imagen' => UploadedFile::fake()->image('mia.png', 900, 500),
        ], ['Accept' => 'application/json'])->assertOk();

        $cancion->refresh();
        $this->assertSame('panal-ritmico/1/x/portada.jpg', $cancion->portada_ruta);
        Storage::disk('local')->assertExists($cancion->portada_ruta);
        $this->assertSame('https://i.scdn.co/image/abc', $cancion->portada_url); // la de Spotify se conserva
        $this->assertStringContainsString('/portada', $cancion->portadaSrc());
        [$ancho, $alto] = getimagesizefromstring(Storage::disk('local')->get($cancion->portada_ruta));
        $this->assertSame([400, 400], [$ancho, $alto]);

        $this->actingAs($admin)->get('/panal-ritmico/' . $cancion->id . '/portada')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($admin)->get('/panal-ritmico')->assertOk()->assertSee('/panal-ritmico/' . $cancion->id . '/portada', false);
    }

    public function test_quitar_la_portada_propia_devuelve_la_de_spotify(): void
    {
        $cancion = $this->cancionConAudio();
        $cancion->update(['portada_url' => 'https://i.scdn.co/image/abc']);
        $admin = $this->persona('otro@test.co');
        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/portada', ['imagen' => UploadedFile::fake()->image('mia.jpg', 300, 300)], ['Accept' => 'application/json']);
        $ruta = $cancion->fresh()->portada_ruta;

        $this->actingAs($admin)->patchJson('/panal-ritmico/' . $cancion->id, [
            'titulo' => 'Prueba', 'portada' => 'https://i.scdn.co/image/abc', 'quitar_propia' => true,
        ])->assertOk();

        $cancion->refresh();
        $this->assertNull($cancion->portada_ruta);
        Storage::disk('local')->assertMissing($ruta);
        $this->assertSame('https://i.scdn.co/image/abc', $cancion->portadaSrc());
        $this->actingAs($admin)->get('/panal-ritmico/' . $cancion->id . '/portada')->assertNotFound();
    }

    public function test_la_portada_propia_solo_acepta_imagenes_livianas_y_solo_administradores(): void
    {
        $cancion = $this->cancionConAudio();
        $admin = $this->persona('otro@test.co');
        $cabecera = ['Accept' => 'application/json'];

        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/portada', ['imagen' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $cabecera)
            ->assertStatus(422)->assertJsonValidationErrors('imagen');
        $this->actingAs($admin)->post('/panal-ritmico/' . $cancion->id . '/portada', ['imagen' => UploadedFile::fake()->image('grande.jpg', 100, 100)->size(3000)], $cabecera)
            ->assertStatus(422)->assertJsonValidationErrors('imagen');
        $this->assertNull($cancion->fresh()->portada_ruta);

        $consultor = $this->persona('c@test.co', User::ROL_CONSULTOR);
        $this->actingAs($consultor)->post('/panal-ritmico/' . $cancion->id . '/portada', ['imagen' => UploadedFile::fake()->image('a.jpg')], $cabecera)->assertNotFound();
    }

    public function test_al_subir_una_cancion_se_puede_poner_su_propia_portada(): void
    {
        Queue::fake();
        $ana = $this->persona();

        $this->actingAs($ana)->postJson('/panal-ritmico', ['canciones' => [[
            'archivo' => UploadedFile::fake()->createWithContent('propia.mp3', 'audio de la propia'),
            'titulo' => 'Propia',
            'portada' => 'https://i.scdn.co/image/abc',
            'imagen' => UploadedFile::fake()->image('p.webp', 500, 500),
        ]]])->assertCreated();

        $c = PanalCancion::firstOrFail();
        $this->assertNotNull($c->portada_ruta);
        Storage::disk('local')->assertExists($c->portada_ruta);
        $this->assertSame('https://i.scdn.co/image/abc', $c->portada_url);
    }

    public function test_el_catalogo_de_las_gafas_trae_titulo_artista_y_portada_por_separado(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $cabecera = ['Authorization' => 'Bearer clave-de-las-gafas'];
        $sin = $this->listaParaGafas('Sin portada', $this->persona('uno@test.co'));
        $con = $this->listaParaGafas('Con portada', $this->persona('dos@test.co'));
        $con->update(['portada_url' => 'https://i.scdn.co/image/abc123']);

        $lista = collect($this->getJson('/api/panal/canciones', $cabecera)->assertOk()->json())->keyBy('id');

        $this->assertSame('Banda - Con portada', $lista[(string) $con->id]['titulo']); // compatible con lo de antes
        $this->assertSame('Con portada', $lista[(string) $con->id]['cancion']);
        $this->assertSame('Banda', $lista[(string) $con->id]['artista']);
        $this->assertStringContainsString('/api/panal/canciones/' . $con->id . '/portada', $lista[(string) $con->id]['portada']);
        $this->assertSame('', $lista[(string) $sin->id]['portada']);
    }

    public function test_las_gafas_descargan_la_portada_propia_o_la_de_spotify_con_la_clave(): void
    {
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $cabecera = ['Authorization' => 'Bearer clave-de-las-gafas'];
        $propia = $this->listaParaGafas('Propia', $this->persona('uno@test.co'));
        Storage::disk('local')->put(dirname($propia->ruta_audio) . '/portada.jpg', 'JPEGDATA');
        $propia->update(['portada_ruta' => dirname($propia->ruta_audio) . '/portada.jpg']);
        $spotify = $this->listaParaGafas('De Spotify', $this->persona('dos@test.co'));
        $spotify->update(['portada_url' => 'https://i.scdn.co/image/abc123']);
        $ninguna = $this->listaParaGafas('Ninguna', $this->persona('tres@test.co'));
        Http::fake(['i.scdn.co/*' => Http::response('IMAGENSPOTIFY', 200, ['Content-Type' => 'image/jpeg'])]);

        $this->get('/api/panal/canciones/' . $propia->id . '/portada')->assertUnauthorized();
        $this->get('/api/panal/canciones/' . $propia->id . '/portada', $cabecera)->assertOk();
        $this->get('/api/panal/canciones/' . $spotify->id . '/portada', $cabecera)->assertOk();
        $this->get('/api/panal/canciones/' . $spotify->id . '/portada', $cabecera)->assertOk(); // la segunda sale de la copia guardada
        Http::assertSentCount(1);
        $this->get('/api/panal/canciones/' . $ninguna->id . '/portada', $cabecera)->assertNotFound();

        $propia->update(['oculta' => true]);
        $this->get('/api/panal/canciones/' . $propia->id . '/portada', $cabecera)->assertNotFound();
    }
}
