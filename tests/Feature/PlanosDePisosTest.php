<?php

namespace Tests\Feature;

use App\Console\Commands\ImportarPlanos;
use App\Filament\Resources\Pantallas\Pages\EditPantalla;
use App\Filament\Resources\Pantallas\Pages\MapaDePantallas;
use App\Filament\Resources\Pisos\Pages\CreatePiso;
use App\Models\Edificio;
use App\Models\Iot\Pantalla;
use App\Models\Piso;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Planos\ProcesadorDePlano;
use App\Support\FactoresDeSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Imagick;
use ImagickPixel;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Los planos isométricos de los pisos y el punto de cada pantalla sobre ellos.
 */
class PlanosDePisosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function superadmin(): User
    {
        $u = User::create(['name' => 'Coordinación', 'email' => uniqid() . '@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        return $u;
    }

    /** Un «render» pequeño con fondo transparente y un rectángulo de color. */
    private function render(int $ancho = 400, int $alto = 280): string
    {
        $im = new Imagick();
        $im->newImage($ancho, $alto, new ImagickPixel('transparent'), 'png');
        $dibujo = new \ImagickDraw();
        $dibujo->setFillColor(new ImagickPixel('#C0502A'));
        $dibujo->setStrokeColor(new ImagickPixel('#222'));
        $dibujo->rectangle(60, 50, 340, 230);
        $im->drawImage($dibujo);

        $ruta = tempnam(sys_get_temp_dir(), 'plano') . '.png';
        $im->writeImage($ruta);

        return $ruta;
    }

    private function pisoConPlano(string $edificio = 'Fundadores', string $nombre = 'Piso 3', int $nivel = 3): Piso
    {
        $piso = Piso::create(['edificio_id' => Edificio::firstOrCreate(['nombre' => $edificio])->id, 'nombre' => $nombre, 'nivel' => $nivel]);

        return app(ProcesadorDePlano::class)->procesar($this->render(), $piso);
    }

    public function test_el_nombre_del_archivo_dice_edificio_y_piso(): void
    {
        $this->assertSame(['edificio' => 'Fundadores', 'piso' => 'Piso 3', 'nivel' => 3],
            ImportarPlanos::leerNombre('EAN_PlanoIsometrico_Fundadores_Piso-03_3840x2715.png'));
        $this->assertSame(['edificio' => 'Legacy', 'piso' => 'Piso 8 · Terraza', 'nivel' => 8],
            ImportarPlanos::leerNombre('EAN_PlanoIsometrico_Legacy_Piso-08_Terraza_3840x2715.png'));
        $this->assertSame(['edificio' => 'Sótanos', 'piso' => 'Sótano 1', 'nivel' => -1],
            ImportarPlanos::leerNombre('EAN_PlanoIsometrico_Sotano-01_3840x2715.png'));
        $this->assertNull(ImportarPlanos::leerNombre('EAN_PlanoIsometrico_Borrador_Plano-prueba_3840x2715.png'));
        $this->assertNull(ImportarPlanos::leerNombre('foto-cualquiera.png'));
    }

    public function test_el_plano_queda_en_foto_y_en_boceto_con_su_transparencia(): void
    {
        $piso = $this->pisoConPlano();

        $this->assertSame([400, 280], [$piso->ancho, $piso->alto]);
        Storage::disk('local')->assertExists(["pisos/{$piso->id}/foto.webp", "pisos/{$piso->id}/boceto.webp"]);

        $boceto = new Imagick();
        $boceto->readImageBlob(Storage::disk('local')->get($piso->boceto));
        $this->assertSame('WEBP', $boceto->getImageFormat());
        // Fuera del edificio sigue transparente; el borde del rectángulo queda a lápiz (oscuro, sin color).
        $this->assertEqualsWithDelta(0.0, $boceto->getImagePixelColor(5, 5)->getColorValue(Imagick::COLOR_ALPHA), 0.05);
        $borde = $boceto->getImagePixelColor(60, 140)->getColor();
        $this->assertLessThan(160, $borde['r']);
        $this->assertLessThan(12, abs($borde['r'] - $borde['b']));

        // Borrar el piso borra sus imágenes.
        $piso->delete();
        Storage::disk('local')->assertMissing("pisos/{$piso->id}/boceto.webp");
    }

    public function test_si_el_servidor_reconstruye_en_lineas_ese_es_el_boceto(): void
    {
        // El script de OpenCV deja su PNG en la ruta de salida; aquí, uno azul.
        \Illuminate\Support\Facades\Process::fake(function ($proceso) {
            [$python, $script, $entrada, $salida] = $proceso->command;
            $this->assertSame([base_path('herramientas/planos/lineas.py'), true], [$script, is_file($entrada)]);
            $im = new Imagick();
            $im->newImage(400, 280, new ImagickPixel('#2040C0'), 'png');
            $im->writeImage($salida);

            return \Illuminate\Support\Facades\Process::result();
        });

        $piso = $this->pisoConPlano();

        $boceto = new Imagick();
        $boceto->readImageBlob(Storage::disk('local')->get($piso->boceto));
        $this->assertGreaterThan(150, $boceto->getImagePixelColor(200, 140)->getColor()['b']);
    }

    public function test_el_plano_solo_lo_ve_quien_administra(): void
    {
        $piso = $this->pisoConPlano();

        $this->get($piso->urlDelPlano())->assertRedirect();

        $this->actingAs(User::create(['name' => 'Sin rol', 'email' => 'x@lab.co', 'status' => 'activo']));
        $this->get($piso->urlDelPlano())->assertForbidden();

        $this->superadmin();
        $this->get($piso->urlDelPlano())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($piso->urlDelPlano('foto'))->assertOk();
    }

    public function test_se_sube_un_plano_desde_el_panel(): void
    {
        $this->superadmin();
        $edificio = Edificio::create(['nombre' => 'Legacy']);

        Livewire::test(CreatePiso::class)
            ->fillForm([
                'edificio_id' => $edificio->id,
                'nombre' => 'Piso 2',
                'nivel' => 2,
                'archivo' => UploadedFile::fake()->createWithContent('legacy-2.png', file_get_contents($this->render(300, 200))),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $piso = Piso::sole();
        $this->assertTrue($piso->tienePlano());
        $this->assertSame([300, 200], [$piso->ancho, $piso->alto]);
        $this->assertSame([], Storage::disk('local')->files('pisos/subidas'));
    }

    public function test_la_pantalla_se_ubica_con_un_punto_y_sale_en_el_mapa(): void
    {
        $this->superadmin();
        $piso = $this->pisoConPlano();
        $otro = $this->pisoConPlano('Legacy', 'Piso 2', 2);
        $p = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $sinUbicar = Pantalla::create(['nombre' => 'Pantalla 410', 'salon' => '410']);

        Livewire::test(EditPantalla::class, ['record' => $p->id])
            ->assertDontSee('Haz clic sobre el plano')
            ->fillForm(['piso_id' => $piso->id])
            ->assertSee('Haz clic sobre el plano')
            ->assertSee($piso->urlDelPlano(), false)
            ->set('data.punto_x', 42.5)
            ->set('data.punto_y', 61.25)
            ->call('save')
            ->assertHasNoFormErrors();

        $p->refresh();
        $this->assertSame([$piso->id, 42.5, 61.25], [$p->piso_id, $p->punto_x, $p->punto_y]);
        $this->assertSame('nunca', $p->estadoEnElMapa());

        // Cambiar de piso borra el punto: no tiene sentido en otro plano.
        Livewire::test(EditPantalla::class, ['record' => $p->id])
            ->fillForm(['piso_id' => $otro->id])
            ->assertSet('data.punto_x', null)
            ->assertSet('data.punto_y', null);

        // Con batería baja sale en el mapa como «cargar».
        $p->forceFill(['visto_at' => now(), 'bateria_pct' => 9])->save();

        Livewire::test(MapaDePantallas::class)
            ->assertOk()
            ->assertSet('pisoId', $piso->id)
            ->assertSee('Fundadores · Piso 3')
            ->assertSee('left:42.5%; top:61.25%', false)
            ->assertSee('data-estado="bateria"', false)
            ->assertSee('Cargar: batería al 9 %')
            ->assertSee('Sin ubicar (1)')
            ->call('elegirPiso', $otro->id)
            ->assertSet('pisoId', $otro->id)
            ->assertSee('Legacy · Piso 2')
            ->assertDontSee('left:42.5%', false);

        $this->get(\App\Filament\Resources\Pantallas\PantallaResource::getUrl('mapa'))->assertOk();
        $this->get(\App\Filament\Resources\Pisos\PisoResource::getUrl())->assertOk()->assertSee('Piso 3');
        $this->get(\App\Filament\Resources\Pisos\PisoResource::getUrl('edit', ['record' => $piso]))->assertOk();
        $this->assertNotNull($sinUbicar->fresh());
    }
}
