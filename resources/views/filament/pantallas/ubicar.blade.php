@php
    $base = \Illuminate\Support\Str::beforeLast($getStatePath(), '.mapa');
@endphp

@if ($piso?->tienePlano())
    @include('filament.planos.lienzo', [
        'piso' => $piso,
        'puntos' => $otras,
        'editable' => ['x' => $base . '.punto_x', 'y' => $base . '.punto_y', 'etiqueta' => $etiqueta],
    ])
@elseif ($piso)
    <p class="text-sm text-gray-500">Este piso aún no tiene plano: súbelo en «Planos de los pisos» y luego ubica aquí la pantalla.</p>
@endif
