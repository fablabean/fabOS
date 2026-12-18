@php
    $piso = $getRecord();
    $puntos = $piso->pantallas()->whereNotNull('punto_x')->whereNotNull('punto_y')->get()
        ->map(fn ($p) => \App\Filament\Resources\Pantallas\PantallaResource::puntoEnElMapa($p))->all();
@endphp

@include('filament.planos.lienzo', ['piso' => $piso, 'puntos' => $puntos])
