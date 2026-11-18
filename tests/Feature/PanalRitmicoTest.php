<?php

namespace Tests\Feature;

use App\Jobs\ProcesarCancionPanal;
use App\Models\PanalCancion;
use App\Models\User;
use App\Services\PanalRitmico\ProcesadorDeCanciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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
    }

    protected function tearDown(): void
    {
        putenv('PANAL_RITMICO_ACTIVO');
        unset($_ENV['PANAL_RITMICO_ACTIVO'], $_SERVER['PANAL_RITMICO_ACTIVO']);

        parent::tearDown();
    }

    private function persona(string $correo = 'ana@test.co'): User
    {
        return User::create(['name' => 'Ana', 'email' => $correo, 'status' => 'activo']);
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

    public function test_nadie_borra_la_cancion_de_otra_persona(): void
    {
        Queue::fake();
        $ana = $this->persona();
        $beto = $this->persona('beto@test.co');

        $this->actingAs($ana)->post('/panal-ritmico', [
            'archivo' => UploadedFile::fake()->create('a.mp3', 100, 'audio/mpeg'),
        ]);
        $cancion = PanalCancion::firstOrFail();

        $this->actingAs($beto)->delete('/panal-ritmico/' . $cancion->id)->assertNotFound();
        $this->assertSame(1, PanalCancion::count());

        $this->actingAs($ana)->delete('/panal-ritmico/' . $cancion->id)->assertRedirect(route('panal.index'));
        $this->assertSame(0, PanalCancion::count());
    }

    public function test_el_trabajo_simulado_deja_la_cancion_lista_con_su_nivel(): void
    {
        config(['panal-ritmico.simulado' => true]);
        $cancion = PanalCancion::create([
            'user_id' => $this->persona()->id,
            'titulo' => 'Prueba',
            'archivo_nombre' => 'prueba.mp3',
            'tamano_bytes' => 1000,
            'ruta_audio' => 'panal-ritmico/1/x/original.mp3',
        ]);

        (new ProcesarCancionPanal($cancion))->handle(app(ProcesadorDeCanciones::class));

        $cancion->refresh();
        $this->assertSame(PanalCancion::LISTO, $cancion->estado);
        Storage::disk('local')->assertExists($cancion->ruta_nivel);
    }
}
