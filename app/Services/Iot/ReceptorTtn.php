<?php

namespace App\Services\Iot;

use App\Models\Iot\LecturaDeSensor;
use App\Models\Iot\Sensor;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Lo que llega del webhook de The Things Network (TTN v3) y se vuelve una
 * lectura (docs/IOT-TTN.md).
 *
 * Si la aplicación de TTN ya decodifica (`decoded_payload`), se usa eso: vale
 * para cualquier sensor con su formateador. Si no, se prueba con el formato de
 * Milesight, que es el del AM107.
 */
class ReceptorTtn
{
    public function __construct(private DecodificadorMilesight $milesight) {}

    /**
     * @param  array<string,mixed>  $mensaje
     * @return array{estado:'guardada'|'repetida'|'ignorada', sensor?:Sensor, lectura?:LecturaDeSensor}
     */
    public function recibir(array $mensaje): array
    {
        $uplink = $mensaje['uplink_message'] ?? null;

        // Solo los datos que manda el nodo; los avisos de unión, entregas, etc. no son lecturas.
        if (! is_array($uplink)) {
            return ['estado' => 'ignorada'];
        }

        $ids = (array) ($mensaje['end_device_ids'] ?? []);
        $devEui = strtoupper((string) ($ids['dev_eui'] ?? ''));

        if (! preg_match('/^[0-9A-F]{16}$/', $devEui)) {
            throw new InvalidArgumentException('Falta el dev_eui del nodo en end_device_ids.');
        }

        $sensor = $this->sensor($devEui, $ids, (array) ($uplink['version_ids'] ?? []));

        if (! $sensor->activo) {
            return ['estado' => 'ignorada', 'sensor' => $sensor];
        }

        $recibida = Carbon::parse($uplink['received_at'] ?? $mensaje['received_at'] ?? now())->utc();
        $fCnt = isset($uplink['f_cnt']) ? (int) $uplink['f_cnt'] : null;

        // TTN reintenta si no contestamos a tiempo: el mismo dato no se guarda dos veces.
        $repetida = $sensor->lecturas()->where('recibida_at', $recibida)->where('f_cnt', $fCnt)->first();

        if ($repetida) {
            return ['estado' => 'repetida', 'sensor' => $sensor, 'lectura' => $repetida];
        }

        $crudo = is_string($uplink['frm_payload'] ?? null) ? $uplink['frm_payload'] : null;
        $radio = $this->mejorGateway((array) ($uplink['rx_metadata'] ?? []));

        $lectura = $sensor->lecturas()->create([
            'recibida_at' => $recibida,
            'valores' => $this->valores($uplink, $crudo),
            'f_port' => isset($uplink['f_port']) ? (int) $uplink['f_port'] : null,
            'f_cnt' => $fCnt,
            'crudo' => $crudo !== null ? substr($crudo, 0, 512) : null,
        ] + $radio);

        // Un dato atrasado (TTN puede entregarlos fuera de orden) no pisa al último.
        if (! $sensor->ultima_lectura_at || $recibida->gte($sensor->ultima_lectura_at)) {
            $sensor->forceFill([
                'ultimos_valores' => array_merge($sensor->ultimos_valores ?? [], Magnitudes::ordenar($lectura->valores)),
                'ultima_lectura_at' => $recibida,
            ] + $radio)->save();
        }

        return ['estado' => 'guardada', 'sensor' => $sensor, 'lectura' => $lectura];
    }

    /**
     * @param  array<string,mixed>  $ids
     * @param  array<string,mixed>  $version
     */
    private function sensor(string $devEui, array $ids, array $version): Sensor
    {
        $sensor = Sensor::where('dev_eui', $devEui)->first() ?? new Sensor;
        $deviceId = isset($ids['device_id']) ? substr((string) $ids['device_id'], 0, 64) : null;

        if (! $sensor->exists) {
            $sensor->forceFill(['dev_eui' => $devEui, 'nombre' => $deviceId ?: 'Sensor ' . $devEui]);
        }

        $sensor->forceFill([
            'ttn_device_id' => $deviceId ?? $sensor->ttn_device_id,
            'ttn_application_id' => isset($ids['application_ids']['application_id'])
                ? substr((string) $ids['application_ids']['application_id'], 0, 64)
                : $sensor->ttn_application_id,
            'marca' => isset($version['brand_id']) ? substr((string) $version['brand_id'], 0, 60) : $sensor->marca,
            'modelo' => isset($version['model_id']) ? substr((string) $version['model_id'], 0, 60) : $sensor->modelo,
        ]);

        if ($sensor->isDirty()) {
            $sensor->save();
        }

        return $sensor;
    }

    /**
     * Las medidas, sin anidar y solo valores simples.
     *
     * @param  array<string,mixed>  $uplink
     * @return array<string,int|float|string|bool>
     */
    private function valores(array $uplink, ?string $crudo): array
    {
        $decodificado = $uplink['decoded_payload'] ?? null;

        if (is_array($decodificado) && $decodificado !== []) {
            return array_slice(array_filter($decodificado, 'is_scalar'), 0, 40, true);
        }

        $bytes = $crudo !== null ? base64_decode($crudo, true) : false;

        return $bytes !== false && $bytes !== '' ? ($this->milesight->decodificar($bytes) ?? []) : [];
    }

    /**
     * El gateway que mejor lo oyó.
     *
     * @param  list<array<string,mixed>>  $rx
     * @return array{rssi:?int, snr:?float, gateway:?string}
     */
    private function mejorGateway(array $rx): array
    {
        $mejor = collect($rx)
            ->filter(fn ($g) => is_array($g))
            ->sortByDesc(fn (array $g) => $g['rssi'] ?? $g['channel_rssi'] ?? -999)
            ->first();

        if (! $mejor) {
            return ['rssi' => null, 'snr' => null, 'gateway' => null];
        }

        $rssi = $mejor['rssi'] ?? $mejor['channel_rssi'] ?? null;

        return [
            'rssi' => is_numeric($rssi) ? (int) $rssi : null,
            'snr' => is_numeric($mejor['snr'] ?? null) ? round((float) $mejor['snr'], 2) : null,
            'gateway' => isset($mejor['gateway_ids']['gateway_id']) ? substr((string) $mejor['gateway_ids']['gateway_id'], 0, 64) : null,
        ];
    }
}
