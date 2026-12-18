<?php

namespace Tests\Feature;

use App\Filament\Resources\Sensores\Pages\ListSensores;
use App\Filament\Resources\Sensores\Pages\VerSensor;
use App\Models\Iot\Sensor;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Iot\DecodificadorMilesight;
use App\Support\FactoresDeSesion;
use App\Support\GraficaDeLinea;
use App\Support\SieteSegmentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sensores LoRaWAN por The Things Network: el webhook, el formato de Milesight
 * (AM107) y la página en vivo del panel.
 */
class SensoresTtnTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'clave-de-prueba-ttn';

    /**
     * Un dato del AM107 tal como lo manda: batería 95 %, 27,2 °C, 52 % de
     * humedad, 3 movimientos, luz 120/250/40, 600 ppm de CO₂, 180 de TVOC y
     * 1013,2 hPa.
     */
    private const AM107 = '0175' . '5F' . '0367' . '1001' . '0468' . '68' . '056A' . '0300'
        . '0665' . '7800' . 'FA00' . '2800' . '077D' . '5802' . '087D' . 'B400' . '0973' . '9427';

    protected function setUp(): void
    {
        parent::setUp();

        config(['fabos.iot.ttn_clave' => self::CLAVE]);
        $this->travelTo(Carbon::parse('2026-12-15 10:00', config('fabos.lab.timezone')));
    }

    /** @return array<string,mixed> */
    private function mensaje(string $hex = self::AM107, ?array $decodificado = null, int $fCnt = 12, ?string $hora = null): array
    {
        return [
            'end_device_ids' => [
                'device_id' => 'am107-laboratorio',
                'application_ids' => ['application_id' => 'fablab-ean'],
                'dev_eui' => '24e124710c123456',
            ],
            'received_at' => $hora ?? now()->toIso8601ZuluString(),
            'uplink_message' => array_filter([
                'f_port' => 85,
                'f_cnt' => $fCnt,
                'frm_payload' => base64_encode(hex2bin($hex)),
                'decoded_payload' => $decodificado,
                'received_at' => $hora ?? now()->toIso8601ZuluString(),
                'rx_metadata' => [
                    ['gateway_ids' => ['gateway_id' => 'lejos'], 'rssi' => -110, 'snr' => -3.5],
                    ['gateway_ids' => ['gateway_id' => 'gw-fundadores'], 'rssi' => -71, 'snr' => 9.25],
                ],
                'version_ids' => ['brand_id' => 'milesight-iot', 'model_id' => 'am107'],
            ], fn ($v) => $v !== null),
        ];
    }

    private function enviar(array $mensaje, string $clave = self::CLAVE)
    {
        return $this->postJson('/api/iot/ttn/uplink', $mensaje, ['Authorization' => 'Bearer ' . $clave]);
    }

    public function test_el_formato_de_milesight_se_decodifica_entero_o_nada(): void
    {
        $d = app(DecodificadorMilesight::class);

        $this->assertSame([
            'battery' => 95, 'temperature' => 27.2, 'humidity' => 52, 'activity' => 3,
            'illumination' => 120, 'infrared_and_visible' => 250, 'infrared' => 40,
            'co2' => 600, 'tvoc' => 180, 'pressure' => 1013.2,
        ], $d->decodificar(hex2bin(self::AM107)));

        // Bajo cero, y los datos del aparato al encender no son medidas.
        $this->assertSame(['temperature' => -5.5], $d->decodificar(hex2bin('FF0101' . 'FF0A0110' . '0367C9FF')));

        // Un canal desconocido o un dato cortado: nada, en vez de inventar.
        $this->assertNull($d->decodificar(hex2bin('0367' . '10')));
        $this->assertNull($d->decodificar(hex2bin('0B99' . '1234')));
    }

    public function test_el_webhook_pide_la_clave(): void
    {
        $this->enviar($this->mensaje(), 'otra')->assertStatus(401);
        $this->postJson('/api/iot/ttn/uplink', $this->mensaje())->assertStatus(401);

        config(['fabos.iot.ttn_clave' => '']);
        $this->enviar($this->mensaje(), '')->assertStatus(503);

        $this->assertSame(0, Sensor::count());
    }

    public function test_un_nodo_nuevo_aparece_solo_y_guarda_su_lectura(): void
    {
        $this->enviar($this->mensaje())->assertOk()->assertJsonPath('estado', 'guardada');

        $s = Sensor::sole();
        $this->assertSame(['24E124710C123456', 'am107-laboratorio', 'fablab-ean', 'milesight-iot', 'am107'],
            [$s->dev_eui, $s->nombre, $s->ttn_application_id, $s->marca, $s->modelo]);
        // El gateway que mejor lo oyó.
        $this->assertSame([-71, 9.25, 'gw-fundadores'], [$s->rssi, $s->snr, $s->gateway]);
        $this->assertSame(27.2, $s->ultimos_valores['temperature']);
        $this->assertSame(600, $s->ultimos_valores['co2']);
        $this->assertFalse($s->sinSenal());

        // TTN reintenta: el mismo dato no se guarda dos veces.
        $this->enviar($this->mensaje())->assertOk()->assertJsonPath('estado', 'repetida');
        $this->assertSame(1, $s->lecturas()->count());

        // Renombrarlo en el panel no lo pierde: se reconoce por el DevEUI.
        $s->update(['nombre' => 'Ambiente · impresión 3D']);
        $this->travel(10)->minutes();
        $this->enviar($this->mensaje(fCnt: 13))->assertOk();
        $this->assertSame(['Ambiente · impresión 3D', 2], [$s->refresh()->nombre, $s->lecturas()->count()]);
    }

    public function test_si_ttn_ya_decodifica_se_usa_eso_y_un_dato_atrasado_no_pisa_al_ultimo(): void
    {
        $this->enviar($this->mensaje(decodificado: ['temperature' => 22.5, 'humidity' => 40, 'nota' => ['anidado' => 1]]))->assertOk();
        $s = Sensor::sole();
        $this->assertSame(['temperature' => 22.5, 'humidity' => 40], $s->lecturas()->sole()->valores);

        $this->enviar($this->mensaje(decodificado: ['temperature' => 19.0], fCnt: 5, hora: now()->subHour()->toIso8601ZuluString()))->assertOk();
        $this->assertSame(22.5, $s->refresh()->ultimos_valores['temperature']);
        $this->assertSame(2, $s->lecturas()->count());
    }

    public function test_apagado_se_ignora_y_lo_que_no_es_un_dato_tambien(): void
    {
        $this->enviar(['end_device_ids' => ['dev_eui' => '24E124710C123456'], 'join_accept' => []])->assertStatus(202);
        $this->enviar(['uplink_message' => ['f_cnt' => 1]])->assertStatus(422);

        $this->enviar($this->mensaje())->assertOk();
        Sensor::sole()->update(['activo' => false]);
        $this->enviar($this->mensaje(fCnt: 99))->assertStatus(202)->assertJsonPath('estado', 'ignorada');
        $this->assertSame(1, Sensor::sole()->lecturas()->count());
    }

    public function test_la_escala_de_la_grafica_es_redonda_y_corta_los_huecos(): void
    {
        $this->assertSame([20.0, 30.0, 2.5], GraficaDeLinea::escala(21.3, 29.8));
        $this->assertSame([400.0, 1000.0, 200.0], GraficaDeLinea::escala(412, 980));

        $t = now();
        $g = GraficaDeLinea::calcular(
            [[$t->copy()->subHours(5), 20], [$t->copy()->subHours(4)->subMinutes(50), 21], [$t->copy()->subHour(), 22]],
            $t->copy()->subHours(6), $t, fn ($v) => $v . ' °C', 1800, config('fabos.lab.timezone'),
        );
        // Dos tramos: el último punto quedó solo tras un hueco de casi 4 horas.
        $this->assertSame(2, substr_count($g['trazo'], 'M'));
        $this->assertSame([false, false, true], array_column($g['puntos'], 'solo'));
        $this->assertSame(['20 °C', '22 °C'], [$g['minimo'], $g['maximo']]);
    }

    public function test_el_panel_muestra_el_sensor_en_vivo(): void
    {
        $this->enviar($this->mensaje())->assertOk();
        $this->travel(10)->minutes();
        $this->enviar($this->mensaje(fCnt: 13))->assertOk();
        $s = Sensor::sole();

        $u = User::create(['name' => 'Coordinación', 'email' => uniqid() . '@lab.co', 'status' => 'activo']);
        $u->assignRole(Role::findOrCreate(User::ROL_SUPERADMIN, 'web'));
        $servicio = app(TwoFactorService::class);
        $servicio->confirmar($u, app(Google2FA::class)->getCurrentOtp($servicio->generarSecreto($u)));
        $this->actingAs($u->fresh())->withSession([FactoresDeSesion::CLAVE_PRUEBAS => ['correo' => true, 'app' => true]]);

        Livewire::test(ListSensores::class)
            ->assertCanSeeTableRecords([$s])
            ->assertSee('27,2 °C')
            ->mountAction('conectar')
            ->assertMountedActionModalSee([route('api.iot.ttn'), 'Bearer ' . self::CLAVE]);

        Livewire::test(VerSensor::class, ['record' => $s->id])
            ->assertOk()
            ->assertSee('Recibiendo')
            ->assertSee('600 ppm')
            ->assertSee('1.013,2 hPa')
            ->assertSee('<path d="M', false)
            ->call('elegirRango', '7d')
            ->assertSet('rango', '7d')
            ->call('elegirRango', 'cualquiera')
            ->assertSet('rango', '24h');

        $this->get(\App\Filament\Resources\Sensores\SensorResource::getUrl('ver', ['record' => $s]))->assertOk();

        // Sin rol, no entra.
        $this->actingAs(User::create(['name' => 'Sin rol', 'email' => 'x@lab.co', 'status' => 'activo']));
        Livewire::test(VerSensor::class, ['record' => $s->id])->assertForbidden();
    }

    public function test_la_portada_muestra_la_temperatura_del_sensor_marcado(): void
    {
        $this->enviar($this->mensaje())->assertOk();
        $s = Sensor::sole();

        // Sin marcar, la portada no la muestra.
        $this->get('/')->assertOk()->assertDontSee('Ahora en el FabLab');
        $this->get(route('publico.clima'))->assertOk()->assertDontSee('class="clima"', false);

        $s->update(['en_portada' => true]);
        $this->get('/')->assertOk()
            ->assertSee('Ahora en el FabLab')
            ->assertSee('Temperatura en el FabLab: 27,2 °C, humedad 52 %', false);
        $this->get(route('publico.clima'))->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertSee('class="clima"', false);

        // Un dato de hace tres horas ya no sale.
        $this->travel(3)->hours();
        $this->get('/')->assertOk()->assertDontSee('Ahora en el FabLab');

        // Apagado tampoco.
        $this->travelBack();
        $s->update(['activo' => false]);
        $this->get('/')->assertOk()->assertDontSee('Ahora en el FabLab');
    }

    public function test_los_siete_segmentos(): void
    {
        $encendidos = fn (float $t) => substr_count(SieteSegmentos::temperatura($t)['svg'], 'class="on"');
        // « 23.4»: 2(5) + 3(5) + 4(4) + punto; el blanco de las decenas no enciende nada.
        $this->assertSame(5 + 4 + 1, $encendidos(3.4));
        $this->assertSame(5 + 5 + 4 + 1, $encendidos(23.4));
        $this->assertSame(1 + 7 + 6 + 1, $encendidos(-8.0));
        $this->assertSame(3, $encendidos(150));
        // El mercurio sube con la temperatura.
        $this->assertGreaterThan(
            substr_count(SieteSegmentos::termometro(12), 'mercurio'),
            substr_count(SieteSegmentos::termometro(28), 'mercurio'),
        );
    }
}
