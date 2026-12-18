<?php

namespace Tests\Feature;

use App\Filament\Resources\Pantallas\Pages\EditPantalla;
use App\Filament\Resources\Pantallas\Pages\MapaDePantallas;
use App\Filament\Resources\Pantallas\RelationManagers\ActividadesRelationManager;
use Filament\Actions\Testing\TestAction;
use App\Models\Edificio;
use App\Models\Iot\ActividadDePantalla;
use App\Models\Iot\LlegadaDePantalla;
use App\Models\Iot\Pantalla;
use App\Models\Piso;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Iot\ControlDeLlegada;
use App\Services\Iot\ImportadorDeAgenda;
use App\Support\FactoresDeSesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * La llegada de quien está a cargo de una actividad: solo desde la red de la
 * universidad, y en el mapa se ve si llegó a tiempo.
 */
class ControlDeLlegadaTest extends TestCase
{
    use RefreshDatabase;

    private const CAMPUS = '200.69.100.0/24';

    private string $tz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tz = config('fabos.lab.timezone');
        $this->travelTo(Carbon::parse('2026-11-25 09:55', $this->tz));
        Setting::put(ControlDeLlegada::REDES, [self::CAMPUS], 'salones');
    }

    private function persona(string $nombre = 'Ana Pérez'): User
    {
        return User::create(['name' => $nombre, 'email' => uniqid() . '@ean.edu.co', 'status' => 'activo']);
    }

    private function actividad(Pantalla $p, ?User $aCargo, string $hora = '10:00'): ActividadDePantalla
    {
        return ActividadDePantalla::create([
            'pantalla_id' => $p->id, 'titulo' => 'Fabricación digital', 'responsable' => $aCargo?->name,
            'responsable_id' => $aCargo?->id, 'inicia_at' => Carbon::parse('2026-11-25 ' . $hora, $this->tz), 'minutos' => 120,
        ]);
    }

    private function marcar(Pantalla $p, string $ip, string $rol = 'asiste')
    {
        return $this->withHeader('CF-Connecting-IP', $ip)->post('/salon/' . $p->codigo . '/llegada', ['rol' => $rol]);
    }

    public function test_quien_esta_a_cargo_llega_con_solo_leer_el_qr_desde_la_red_de_la_universidad(): void
    {
        $p = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $ana = $this->persona();
        $a = $this->actividad($p, $ana);
        $this->travelTo(Carbon::parse('2026-11-25 10:07', $this->tz));

        // Sin sesión solo ve la página; al ingresar, el paso de elegir la devuelve al salón, que la marca.
        $this->withHeader('CF-Connecting-IP', '200.69.100.42')->get('/salon/' . $p->codigo)->assertOk()->assertSee('Ingresar y marcar mi llegada');
        $this->assertSame(0, LlegadaDePantalla::count());
        $this->actingAs($ana)->get('/salon/' . $p->codigo . '/llegada')->assertRedirect('/salon/' . $p->codigo);

        $this->withHeader('CF-Connecting-IP', '200.69.100.42')->get('/salon/' . $p->codigo)
            ->assertOk()
            ->assertSee('Listo: quedó registrada tu llegada a «Fabricación digital» a las 10:07 (unos minutos tarde (+7 min)).', false)
            ->assertSee('Ya registraste tu llegada');
        $llegada = $a->llegadas()->sole();
        $this->assertSame(['dirige', '200.69.100.42', false], [$llegada->rol, $llegada->ip, $llegada->fuera_de_red]);

        // Volver a leer el QR no la duplica ni le cambia la hora.
        $this->travelTo(Carbon::parse('2026-11-25 10:30', $this->tz));
        $this->withHeader('CF-Connecting-IP', '200.69.100.42')->get('/salon/' . $p->codigo)->assertSee('a las 10:07');
        $this->assertSame(1, LlegadaDePantalla::count());

        // Un estudiante con datos móviles marca igual, eligiendo: el control es solo para quien está a cargo.
        $this->actingAs($this->persona('Laura Ruiz'));
        $this->withHeader('CF-Connecting-IP', '181.50.3.8')->get('/salon/' . $p->codigo)->assertSee('Marcar mi llegada')->assertDontSee('Estás en otra red');
        $this->assertSame(1, LlegadaDePantalla::count());
        $this->marcar($p, '181.50.3.8')->assertSessionHas('status');
        $this->assertSame(2, LlegadaDePantalla::count());
    }

    public function test_desde_otra_red_se_le_pregunta_y_si_confirma_queda_anotado(): void
    {
        $p = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $ana = $this->persona();
        $a = $this->actividad($p, $ana);
        $this->actingAs($ana);

        // Con los datos del celular: no se marca sola, se pregunta.
        $this->withHeader('CF-Connecting-IP', '181.50.3.7')->get('/salon/' . $p->codigo)
            ->assertOk()
            ->assertSee('Estás en otra red, no en la de la universidad (tu conexión sale por 181.50.3.7).', false)
            ->assertSee('¿Deseas marcarla de todos modos?', false)
            ->assertSee('Sí, marcar mi llegada de todos modos');
        $this->assertSame(0, LlegadaDePantalla::count());

        // Sin confirmar, el formulario no marca: devuelve a la pregunta.
        $this->marcar($p, '181.50.3.7', 'dirige')->assertRedirect('/salon/' . $p->codigo);
        $this->assertSame(0, LlegadaDePantalla::count());

        // Confirmando, sí, y queda anotado que fue desde otra red.
        $this->travelTo(Carbon::parse('2026-11-25 10:02', $this->tz));
        $this->withHeader('CF-Connecting-IP', '181.50.3.7')
            ->post('/salon/' . $p->codigo . '/llegada', ['rol' => 'dirige', 'de_todos_modos' => '1'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '(a tiempo, desde otra red)'));
        $llegada = $a->llegadas()->sole();
        $this->assertSame(['dirige', '181.50.3.7', true], [$llegada->rol, $llegada->ip, $llegada->fuera_de_red]);
        $this->assertTrue(ControlDeLlegada::estado($a->fresh())['fuera_de_red']);
    }

    public function test_sin_persona_asignada_no_hay_control(): void
    {
        $p = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $a = $this->actividad($p, null);
        $this->assertNull(ControlDeLlegada::estado($a));

        $this->actingAs($this->persona());
        $this->marcar($p, '181.50.3.7', 'dirige')->assertSessionHas('status');
        $this->assertSame('181.50.3.7', $a->llegadas()->sole()->ip);
    }

    public function test_la_ventana_dice_si_llego_a_tiempo(): void
    {
        $p = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $ana = $this->persona();
        $a = $this->actividad($p, $ana);
        $en = fn (string $hora) => Carbon::parse('2026-11-25 ' . $hora, $this->tz);

        $this->assertSame('por_empezar', ControlDeLlegada::estado($a, $en('09:55'))['clave']);
        $this->assertSame('esperando', ControlDeLlegada::estado($a, $en('10:12'))['clave']);
        $this->assertSame('no_llego', ControlDeLlegada::estado($a, $en('10:16'))['clave']);

        foreach (['09:50' => 'a_tiempo', '10:05' => 'a_tiempo', '10:09' => 'medio', '10:14' => 'tarde', '10:22' => 'fuera'] as $hora => $clave) {
            LlegadaDePantalla::query()->delete();
            $l = LlegadaDePantalla::create(['actividad_id' => $a->id, 'user_id' => $ana->id, 'rol' => 'dirige']);
            $l->forceFill(['created_at' => $en($hora)->utc()])->save();
            $this->assertSame($clave, ControlDeLlegada::estado($a->fresh(), $en('11:00'))['clave'], 'llegó a las ' . $hora);
        }

        // Otro que marca no cuenta como la llegada de quien está a cargo.
        LlegadaDePantalla::query()->delete();
        LlegadaDePantalla::create(['actividad_id' => $a->id, 'user_id' => $this->persona('Otro')->id, 'rol' => 'dirige']);
        $this->assertSame('no_llego', ControlDeLlegada::estado($a->fresh(), $en('11:00'))['clave']);

        // La ventana se ajusta.
        Setting::put(ControlDeLlegada::UMBRALES, [2, 4, 30], 'salones');
        $this->assertSame('esperando', ControlDeLlegada::estado($a->fresh(), $en('10:20'))['clave']);
    }

    public function test_las_redes_se_leen_con_ipv6_y_la_red_propia_se_agrega(): void
    {
        [$validas, $malas] = ControlDeLlegada::leerRedes("200.69.100.0/24, 2800:e2:1234::/48\n10.0.0.300\nfoo 1.2.3.4");
        $this->assertSame(['200.69.100.0/24', '2800:e2:1234::/48', '1.2.3.4'], $validas);
        $this->assertSame(['10.0.0.300', 'foo'], $malas);

        $this->assertSame('2800:e2:1234:5::/64', ControlDeLlegada::redDe('2800:e2:1234:5:a:b:c:d'));
        $this->assertSame('200.69.100.42', ControlDeLlegada::redDe('200.69.100.42'));

        Setting::put(ControlDeLlegada::REDES, ['2800:e2:1234::/48'], 'salones');
        $this->assertTrue(ControlDeLlegada::desdeElCampus('2800:e2:1234:5::9'));
        $this->assertFalse(ControlDeLlegada::desdeElCampus('200.69.100.42'));

        // Sin redes no hay cómo controlar: se acepta (y el mapa lo avisa).
        Setting::put(ControlDeLlegada::REDES, [], 'salones');
        $this->assertTrue(ControlDeLlegada::desdeElCampus('181.50.3.7'));
    }

    public function test_la_agenda_importada_asigna_la_persona_por_su_correo(): void
    {
        Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305']);
        $ana = $this->persona();
        $ruta = tempnam(sys_get_temp_dir(), 'csv');

        file_put_contents($ruta, "salon;fecha;hora_inicio;duracion_min;actividad;correo_responsable\n305;2026-11-26;08:00;120;Fabricación digital;" . strtoupper($ana->email) . "\n");
        $r = app(ImportadorDeAgenda::class)->importar($ruta, 'agenda.csv');
        $this->assertSame(1, $r['creadas'], implode(' ', $r['errores']));
        $this->assertSame([$ana->id, 'Ana Pérez'], [ActividadDePantalla::sole()->responsable_id, ActividadDePantalla::sole()->responsable]);

        file_put_contents($ruta, "salon;fecha;hora_inicio;duracion_min;actividad;correo_responsable\n305;2026-11-27;08:00;120;Otra;nadie@ean.edu.co\n");
        $r = app(ImportadorDeAgenda::class)->importar($ruta, 'agenda.csv');
        $this->assertSame(['Fila 2: no hay una cuenta con el correo «nadie@ean.edu.co».'], array_values($r['errores']));
    }

    public function test_el_mapa_muestra_las_asignaciones_activas_y_como_van(): void
    {
        $u = User::create(['name' => 'Coordinación', 'email' => uniqid() . '@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        $piso = Piso::create(['edificio_id' => Edificio::create(['nombre' => 'Fundadores'])->id, 'nombre' => 'Piso 3', 'nivel' => 3]);
        $piso->forceFill(['foto' => 'pisos/1/foto.webp', 'boceto' => 'pisos/1/boceto.webp', 'ancho' => 1920, 'alto' => 1357])->save();
        $p305 = Pantalla::create(['nombre' => 'Pantalla 305', 'salon' => '305', 'piso_id' => $piso->id, 'punto_x' => 40, 'punto_y' => 50]);
        $p306 = Pantalla::create(['nombre' => 'Pantalla 306', 'salon' => '306', 'piso_id' => $piso->id, 'punto_x' => 60, 'punto_y' => 50]);
        $p410 = Pantalla::create(['nombre' => 'Pantalla 410', 'salon' => '410']);

        $ana = $this->persona('Ana Pérez');
        $luis = $this->persona('Luis Gómez');
        $a = $this->actividad($p305, $ana, '10:00');
        $b = $this->actividad($p306, $luis, '10:00');
        $this->actividad($p410, null, '10:00');
        $this->actividad($p410, $this->persona('Marta Díaz'), '16:00');
        $l = LlegadaDePantalla::create(['actividad_id' => $a->id, 'user_id' => $ana->id, 'rol' => 'dirige']);
        $l->forceFill(['created_at' => Carbon::parse('2026-11-25 10:03', $this->tz)->utc()])->save();
        $m = LlegadaDePantalla::create(['actividad_id' => $b->id, 'user_id' => $luis->id, 'rol' => 'dirige', 'fuera_de_red' => true]);
        $m->forceFill(['created_at' => Carbon::parse('2026-11-25 10:12', $this->tz)->utc()])->save();

        $this->travelTo(Carbon::parse('2026-11-25 10:20', $this->tz));

        Livewire::test(MapaDePantallas::class)
            ->assertOk()
            ->assertDontSee('Asignaciones activas')
            ->call('verComo', 'llegadas')
            ->assertSee('Asignaciones activas')
            ->assertSee('Ana Pérez')
            ->assertSee('A tiempo')
            ->assertSee('Marcó a las 10:03')
            ->assertSee('Luis Gómez')
            ->assertSee('Tarde (+12 min)')
            ->assertSee('Desde otra red, no la de la U')
            ->assertDontSee('Marta Díaz')
            ->assertSee('--color:#22A05A', false)
            ->assertSee('--color:#E0483E', false)
            ->call('verCuando', 'hoy')
            ->assertSee('Asignaciones de hoy')
            ->assertSee('Marta Díaz')
            ->assertSee('Por empezar');

        // Desde la agenda de la pantalla se asigna la persona, y se ve cómo va su llegada.
        Livewire::test(ActividadesRelationManager::class, ['ownerRecord' => $p306, 'pageClass' => EditPantalla::class])
            ->assertSee('Tarde (+12 min)')
            ->callAction(TestAction::make('create')->table(), [
                'titulo' => 'Robótica', 'responsable_id' => $ana->id,
                'inicia_at' => '2026-11-25 14:00', 'minutos' => 90,
            ])
            ->assertHasNoFormErrors();
        $nueva = ActividadDePantalla::where('titulo', 'Robótica')->sole();
        $this->assertSame([$ana->id, 'Ana Pérez'], [$nueva->responsable_id, $nueva->responsable]);

        // Sin redes, el mapa avisa que no hay control de red.
        Setting::put(ControlDeLlegada::REDES, [], 'salones');
        Livewire::test(MapaDePantallas::class)->call('verComo', 'llegadas')->assertSee('Aún no están definidas las redes de la universidad');

        // Las redes y la ventana se guardan desde el mapa; una red mal escrita no.
        Livewire::test(MapaDePantallas::class)
            ->callAction('control', ['redes' => "200.69.100.0/24\n2800:e2:1234::/48", 'bien' => 5, 'medio' => 10, 'tarde' => 15])
            ->assertHasNoActionErrors();
        $this->assertSame(['200.69.100.0/24', '2800:e2:1234::/48'], ControlDeLlegada::redes());

        Livewire::test(MapaDePantallas::class)
            ->callAction('control', ['redes' => 'la red de la U', 'bien' => 5, 'medio' => 10, 'tarde' => 15]);
        $this->assertSame(['200.69.100.0/24', '2800:e2:1234::/48'], ControlDeLlegada::redes());
    }
}
