@php
    /** @var \App\Models\Iot\Pantalla $pantalla */
    $pantalla = $getRecord();
    $dibujo = app(\App\Services\Iot\DibujoDePantalla::class);
    $momento = isset($momento) ? $momento : null;
    $png = base64_encode($dibujo->png($pantalla, $momento));
    $despertar = $dibujo->despertarEn($pantalla, $momento);
    $mostrada = $pantalla->version_mostrada;
    $version = $dibujo->version($pantalla, $momento);
    // Con la agenda del día, lo que toca ahora puede estar entre las imágenes que ya se llevó.
    $conPlan = \App\Models\Iot\Pantalla::usaPlanDelDia($pantalla->firmware);
    $loTiene = $conPlan ? in_array($version, $pantalla->plan_versiones ?? [], true) : $mostrada === $version;
@endphp

<div style="display:flex;gap:1.25rem;flex-wrap:wrap;align-items:flex-start">
    {{-- Al doble de tamaño y sin suavizar: así se ve cada punto como en la tinta. --}}
    <img src="data:image/png;base64,{{ $png }}" alt="Vista previa de la pantalla del salón {{ $pantalla->salon }}"
         width="400" height="300"
         style="width:100%;max-width:600px;height:auto;image-rendering:pixelated;border:10px solid #2b2b2b;border-radius:10px;background:#fff">

    @unless ($momento)
        <div style="font-size:.85rem;line-height:1.6;max-width:22rem">
            <p><strong>Resolución:</strong> 400 × 300, blanco y negro.</p>
            <p><strong>¿La pantalla ya lo muestra?</strong>
                @if (! $pantalla->visto_at)
                    Todavía no se ha conectado.
                @elseif ($loTiene)
                    Sí.
                @else
                    Todavía no: lo mostrará {{ $conPlan ? 'a las 6:00 (o al pulsar su botón «salir»)' : 'la próxima vez que se actualice (o al pulsar su botón)' }}.
                @endif
            </p>
            @if ($conPlan)
                <p><strong>Se conecta sola:</strong> a las 6:00. Lo que se agende después se ve al pulsar «salir».</p>
            @else
                <p><strong>Próxima actualización sola:</strong> en {{ \Carbon\CarbonInterval::seconds($despertar)->cascade()->locale('es')->forHumans(['parts' => 2]) }}, cuando cambie lo que muestra.</p>
            @endif
        </div>
    @endunless
</div>
