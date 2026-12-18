<?php

namespace Tests\Feature;

use App\Models\PanalCancion;
use App\Models\User;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panal Rítmico, «Editar niveles»: abrir el nivel de una canción, guardar rutas con nombre,
 * ponerlas en el juego y volver al nivel del generador. Los niveles viven en el disco de
 * fabOS; el procesador (Http::fake) solo los normaliza y dice qué avisos tienen.
 * Igual que PanalRitmicoTest, la sección se enciende ANTES de arrancar la aplicación.
 */
class PanalEditorNivelesTest extends TestCase
{
    use RefreshDatabase;

    private const CARPETA = 'panal-ritmico/7/x';

    protected function setUp(): void
    {
        putenv('PANAL_RITMICO_ACTIVO=true');
        $_ENV['PANAL_RITMICO_ACTIVO'] = $_SERVER['PANAL_RITMICO_ACTIVO'] = 'true';

        parent::setUp();

        Storage::fake('local');
        config([
            'panal-ritmico.simulado'       => false,
            'panal-ritmico.procesador_url' => 'http://panal-procesador:8000',
            'panal-ritmico.procesador_token' => 'clave-del-procesador',
        ]);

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

    /** Una canción lista, con su nivel Normal y Difícil del generador ya en el disco. */
    private function cancion(array $extra = []): PanalCancion
    {
        $disco = Storage::disk('local');
        $disco->put(self::CARPETA . '/original.mp3', 'audio');
        $disco->put(self::CARPETA . '/audio.ogg', 'OGG');
        $disco->put(self::CARPETA . '/nivel_normal.json', $this->generado('normal'));
        $disco->put(self::CARPETA . '/nivel_dificil.json', $this->generado('dificil'));

        return PanalCancion::create($extra + [
            'user_id' => $this->admin()->id, 'titulo' => 'Zumbido', 'artista' => 'Banda', 'archivo_nombre' => 'a.mp3',
            'tamano_bytes' => 5, 'ruta_audio' => self::CARPETA . '/original.mp3', 'estado' => PanalCancion::LISTO,
            'bpm' => 120, 'duracion_seg' => 60,
        ]);
    }

    private function generado(string $dificultad): string
    {
        return json_encode(['dificultad' => $dificultad, 'origen' => 'generador', 'notas' => [['t' => 1.0, 'carril' => 1, 'tipo' => 'normal']], 'esquives' => [], 'reglas' => new \stdClass()]);
    }

    /** Lo que el editor manda al guardar: un nivel con una abeja de más. */
    private function editado(string $dificultad = 'normal'): array
    {
        return ['dificultad' => $dificultad, 'rutaEditada' => true, 'notas' => [['t' => 1.0, 'carril' => 1, 'tipo' => 'normal'], ['t' => 2.0, 'carril' => 0, 'tipo' => 'normal']], 'esquives' => []];
    }

    /** Lo que responde el procesador: el nivel normalizado (con `{}` de verdad) y sus avisos. */
    private function procesadorRevisa(array $problemas = []): void
    {
        Http::fake([
            'panal-procesador:8000/rutas/revisar' => Http::response([
                'nivel'     => ['dificultad' => 'normal', 'origen' => 'editado', 'notas' => [['t' => 1.0, 'carril' => 1, 'tipo' => 'normal'], ['t' => 2.0, 'carril' => 0, 'tipo' => 'normal']], 'esquives' => [], 'reglas' => new \stdClass(), 'cuenta' => 2.0],
                'problemas' => $problemas,
            ]),
        ]);
    }

    private function url(string $camino, PanalCancion $c): string
    {
        return url("/panal-ritmico/editor/api/canciones/{$c->id}/{$camino}");
    }

    // ------------------------------------------------------------------ acceso y entrada

    public function test_la_pantalla_la_ven_administradores_y_nadie_mas(): void
    {
        $this->actingAs($this->admin())->get(route('panal.editor'))->assertOk()->assertSee('Editar niveles');

        $otra = User::create(['name' => 'Beto', 'email' => 'beto@test.co', 'status' => 'activo']);
        $otra->assignRole(User::ROL_CONSULTOR);

        $this->actingAs($otra)->get(route('panal.editor'))->assertNotFound();
        $this->actingAs($otra)->getJson(route('panal.editor.canciones'))->assertNotFound();
    }

    public function test_la_lista_de_canciones_trae_el_boton_de_editar_niveles(): void
    {
        $c = $this->cancion();

        $this->actingAs($c->user)->get(route('panal.index'))
            ->assertOk()
            ->assertSee('Editar niveles')
            ->assertSee('name="cancion" value="' . $c->id . '"', false);
    }

    public function test_la_pantalla_abre_la_cancion_que_se_pidio(): void
    {
        $c = $this->cancion();

        $this->actingAs($c->user)->get(route('panal.editor', ['cancion' => $c->id]))
            ->assertOk()
            ->assertSee('data-inicial="' . $c->id . '"', false);
    }

    public function test_las_canciones_que_ofrece_son_las_listas_incluidas_las_ocultas(): void
    {
        $c = $this->cancion(['oculta' => true]);
        PanalCancion::create([
            'user_id' => $c->user_id, 'titulo' => 'Pendiente', 'archivo_nombre' => 'b.mp3', 'tamano_bytes' => 1,
            'ruta_audio' => 'panal-ritmico/8/x/original.mp3', 'estado' => PanalCancion::EN_COLA,
        ]);

        $this->actingAs($c->user)->getJson(route('panal.editor.canciones'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', (string) $c->id)
            ->assertJsonPath('0.titulo', 'Banda - Zumbido')
            ->assertJsonPath('0.estado', 'listo');
    }

    // ------------------------------------------------------------------ abrir

    public function test_abre_el_nivel_tal_cual_esta_y_el_del_generador_cuando_hay_una_ruta_en_uso(): void
    {
        $c = $this->cancion();

        $this->actingAs($c->user)->get($this->url('nivel/normal', $c))
            ->assertOk()
            ->assertJsonPath('origen', 'generador');

        // Con una ruta puesta en el juego, `?generado=1` trae el respaldo del generador.
        Storage::disk('local')->put(self::CARPETA . '/nivel_normal_generado.json', $this->generado('normal'));
        Storage::disk('local')->put(self::CARPETA . '/nivel_normal.json', json_encode(['dificultad' => 'normal', 'origen' => 'editado', 'rutaEnUso' => 'mia', 'notas' => []]));

        $this->get($this->url('nivel/normal', $c))->assertJsonPath('origen', 'editado');
        $this->get($this->url('nivel/normal?generado=1', $c))->assertJsonPath('origen', 'generador');
        $this->get($this->url('nivel/dificil?generado=1', $c))->assertOk()->assertJsonPath('origen', 'generador');
        $this->get($this->url('nivel/medio', $c))->assertNotFound();
    }

    public function test_una_cancion_que_no_esta_lista_no_se_edita(): void
    {
        $c = $this->cancion(['estado' => PanalCancion::PROCESANDO]);

        $this->actingAs($c->user)->getJson($this->url('nivel/normal', $c))
            ->assertStatus(409)->assertJsonPath('detail', 'La canción todavía no está lista.');
    }

    // ------------------------------------------------------------------ guardar, abrir y borrar rutas

    public function test_guarda_la_ruta_con_lo_que_devuelve_el_procesador_y_cuenta_sus_avisos(): void
    {
        $c = $this->cancion();
        $this->procesadorRevisa([['t' => 1.5, 'txt' => 'Dos abejas muy juntas']]);

        $this->actingAs($c->user)->putJson($this->url('rutas/mi-ruta', $c), $this->editado())
            ->assertOk()
            ->assertJsonPath('guardada', 'mi-ruta')
            ->assertJsonCount(1, 'problemas');

        // El procesador recibió la ruta y la clave de fabOS.
        Http::assertSent(fn ($r) => $r->url() === 'http://panal-procesador:8000/rutas/revisar'
            && $r->hasHeader('Authorization', 'Bearer clave-del-procesador')
            && ($r->data()['rutaEditada'] ?? null) === true);

        // Lo guardado es lo que normalizó el procesador, con su nombre y sus `{}` intactos.
        $guardada = Storage::disk('local')->get(self::CARPETA . '/rutas/mi-ruta.json');
        $this->assertStringContainsString('"origen":"editado"', $guardada);
        $this->assertStringContainsString('"reglas":{}', $guardada);
        $this->assertStringContainsString('"cuenta":2.0', $guardada);
        $this->assertSame('mi-ruta', json_decode($guardada, true)['rutaNombre']);
        $this->assertGreaterThan(0, json_decode($guardada, true)['rutaGuardada']);
    }

    public function test_lista_abre_y_borra_las_rutas_guardadas(): void
    {
        $c = $this->cancion();
        $this->procesadorRevisa();

        $this->actingAs($c->user)->putJson($this->url('rutas/una', $c), $this->editado())->assertOk();
        $this->putJson($this->url('rutas/otra', $c), $this->editado())->assertOk();

        $this->getJson($this->url('rutas', $c))->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['nombre' => 'una', 'dificultad' => 'normal', 'objetos' => 2]);

        $this->get($this->url('rutas/una', $c))->assertOk()->assertJsonPath('rutaNombre', 'una');
        $this->get($this->url('rutas/no-existe', $c))->assertNotFound()->assertJsonPath('detail', 'Ruta no encontrada.');

        $this->deleteJson($this->url('rutas/una', $c))->assertOk()->assertJsonPath('borrada', 'una');
        $this->getJson($this->url('rutas', $c))->assertJsonCount(1);
        $this->deleteJson($this->url('rutas/una', $c))->assertNotFound();
    }

    public function test_un_nombre_de_ruta_raro_no_llega_al_disco(): void
    {
        $c = $this->cancion();
        $this->procesadorRevisa();

        $this->actingAs($c->user)->putJson($this->url('rutas/Mala%20Ruta', $c), $this->editado())->assertNotFound();
        $this->putJson($this->url('rutas/..%2Fnivel_normal', $c), $this->editado())->assertNotFound();
        $this->putJson($this->url('rutas/' . str_repeat('a', 41), $c), $this->editado())->assertNotFound();

        $this->assertSame([], Storage::disk('local')->files(self::CARPETA . '/rutas'));
        $this->assertSame($this->generado('normal'), Storage::disk('local')->get(self::CARPETA . '/nivel_normal.json'));
    }

    public function test_sin_procesador_no_se_guarda_y_lo_dice(): void
    {
        $c = $this->cancion();

        Http::fake(fn () => throw new ConnectionException('sin conexión'));
        $this->actingAs($c->user)->putJson($this->url('rutas/mia', $c), $this->editado())
            ->assertStatus(503)->assertJsonPath('detail', 'No se pudo hablar con el procesador: sin él no se puede revisar la ruta.');

        config(['panal-ritmico.simulado' => true]);
        $this->putJson($this->url('rutas/mia', $c), $this->editado())->assertStatus(503);

        $this->assertSame([], Storage::disk('local')->files(self::CARPETA . '/rutas'));
    }

    public function test_si_el_procesador_rechaza_la_ruta_se_le_cuenta_a_quien_edita(): void
    {
        $c = $this->cancion();
        Http::fake(['panal-procesador:8000/rutas/revisar' => Http::response(['detail' => 'El cuerpo no es un nivel válido: no es un nivel'], 422)]);

        $this->actingAs($c->user)->putJson($this->url('rutas/mia', $c), ['hola' => 'mundo'])
            ->assertStatus(503)
            ->assertJsonPath('detail', 'El procesador no aceptó la ruta: El cuerpo no es un nivel válido: no es un nivel');
    }

    // ------------------------------------------------------------------ poner en el juego y volver

    public function test_poner_una_ruta_en_el_juego_guarda_el_generado_y_volver_lo_devuelve(): void
    {
        $c = $this->cancion();
        $this->procesadorRevisa([['t' => 1.5, 'txt' => 'aviso']]);
        $original = Storage::disk('local')->get(self::CARPETA . '/nivel_normal.json');

        $this->actingAs($c->user)->putJson($this->url('rutas/mia', $c), $this->editado())->assertOk();

        $this->postJson($this->url('rutas/mia/usar', $c))
            ->assertOk()
            ->assertJsonPath('enUso', 'mia')
            ->assertJsonPath('dificultad', 'normal')
            ->assertJsonCount(1, 'problemas');

        // Lo que bajan las gafas ahora es la ruta; el generado quedó aparte.
        $enUso = json_decode(Storage::disk('local')->get(self::CARPETA . '/nivel_normal.json'), true);
        $this->assertSame('editado', $enUso['origen']);
        $this->assertSame('mia', $enUso['rutaEnUso']);
        $this->assertSame($original, Storage::disk('local')->get(self::CARPETA . '/nivel_normal_generado.json'));
        // El otro nivel no se tocó.
        $this->assertSame($this->generado('dificil'), Storage::disk('local')->get(self::CARPETA . '/nivel_dificil.json'));

        // Ponerla otra vez no pisa el respaldo del generador con la ruta.
        $this->postJson($this->url('rutas/mia/usar', $c))->assertOk();
        $this->assertSame($original, Storage::disk('local')->get(self::CARPETA . '/nivel_normal_generado.json'));

        // Las gafas lo ven por su API de siempre.
        config(['panal-ritmico.visor_token' => 'clave-de-las-gafas']);
        $gafas = $this->get('/api/panal/canciones/' . $c->id . '/nivel/normal', ['Authorization' => 'Bearer clave-de-las-gafas']);
        $gafas->assertOk();
        $this->assertSame('mia', json_decode($gafas->streamedContent(), true)['rutaEnUso']);

        $this->postJson($this->url('nivel/normal/restaurar', $c))
            ->assertOk()->assertJsonPath('restaurado', true);

        $this->assertSame($original, Storage::disk('local')->get(self::CARPETA . '/nivel_normal.json'));
        $this->assertFalse(Storage::disk('local')->exists(self::CARPETA . '/nivel_normal_generado.json'));
        // La ruta guardada sigue ahí.
        $this->getJson($this->url('rutas', $c))->assertJsonCount(1);

        $this->postJson($this->url('nivel/normal/restaurar', $c))
            ->assertOk()->assertJsonPath('restaurado', false)->assertJsonPath('mensaje', 'El nivel en uso ya es el generado.');
    }

    public function test_no_se_pone_una_ruta_mientras_la_cancion_se_regenera(): void
    {
        $c = $this->cancion();
        $this->procesadorRevisa();
        $this->actingAs($c->user)->putJson($this->url('rutas/mia', $c), $this->editado())->assertOk();

        $c->update(['regenerando' => true]);

        $this->postJson($this->url('rutas/mia/usar', $c))->assertStatus(409);
        $this->postJson($this->url('nivel/normal/restaurar', $c))->assertStatus(409);
        $this->assertSame($this->generado('normal'), Storage::disk('local')->get(self::CARPETA . '/nivel_normal.json'));
    }

    // ------------------------------------------------------------------ regenerar

    public function test_la_lista_avisa_cuando_el_juego_usa_un_nivel_editado(): void
    {
        $c = $this->cancion();

        $this->actingAs($c->user)->get(route('panal.index'))
            ->assertOk()->assertDontSee('nivel editado')->assertDontSee('tiene una ruta editada puesta en el juego');

        Storage::disk('local')->put(self::CARPETA . '/nivel_dificil_generado.json', $this->generado('dificil'));

        $this->get(route('panal.index'))
            ->assertOk()->assertSee('nivel editado')->assertSee('tiene una ruta editada puesta en el juego');
    }

    public function test_al_traer_un_nivel_nuevo_se_descarta_el_respaldo_del_generado_anterior(): void
    {
        $c = $this->cancion();
        $disco = Storage::disk('local');
        $disco->put(self::CARPETA . '/nivel_normal_generado.json', 'viejo');
        $disco->put(self::CARPETA . '/nivel_dificil_generado.json', 'viejo');
        $disco->put(self::CARPETA . '/rutas/mia.json', '{"dificultad":"normal","notas":[]}');

        Http::fake([
            'panal-procesador:8000/canciones/abc/nivel/*' => Http::response(['dificultad' => 'normal', 'origen' => 'nuevo', 'notas' => []]),
            'panal-procesador:8000/canciones/abc/audio'   => Http::response('OGG-NUEVO'),
        ]);

        app(ProcesadorDeCanciones::class)->traer($c, 'abc');

        $this->assertStringContainsString('"origen":"nuevo"', $disco->get(self::CARPETA . '/nivel_normal.json'));
        $this->assertFalse($disco->exists(self::CARPETA . '/nivel_normal_generado.json'));
        $this->assertFalse($disco->exists(self::CARPETA . '/nivel_dificil_generado.json'));
        // Lo que se había guardado a mano se conserva.
        $this->assertTrue($disco->exists(self::CARPETA . '/rutas/mia.json'));
    }
}
