<?php

namespace App\Models\Iot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un dato que mandó un sensor LoRaWAN, ya decodificado. */
class LecturaDeSensor extends Model
{
    protected $table = 'iot_lecturas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recibida_at' => 'datetime', 'valores' => 'array', 'snr' => 'float'];
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }
}
