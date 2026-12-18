{{-- El «termómetro» de la portada: un display de siete segmentos con un
     termómetro en píxeles. Se pide de nuevo cada minuto (ruta publico.clima);
     sin dato reciente no se pinta nada. --}}
@if ($clima)
    @php
        $digitos = \App\Support\SieteSegmentos::temperatura($clima['temperatura']);
        $legible = number_format($clima['temperatura'], 1, ',', '.') . ' °C';
    @endphp
    <div class="clima" role="img"
         aria-label="Temperatura en el FabLab: {{ $legible }}{{ $clima['humedad'] !== null ? ', humedad ' . round($clima['humedad']) . ' %' : '' }}, medida {{ $clima['cuando']->locale('es')->diffForHumans() }}">
        <div class="lcd">
            <svg class="pix" viewBox="0 0 8 16" aria-hidden="true" shape-rendering="crispEdges">{!! \App\Support\SieteSegmentos::termometro($clima['temperatura']) !!}</svg>
            <svg class="dig" viewBox="0 0 {{ $digitos['ancho'] }} {{ $digitos['alto'] }}" aria-hidden="true">{!! $digitos['svg'] !!}</svg>
            <span class="unidad" aria-hidden="true">°C</span>
        </div>
        <div class="lcd-pie" aria-hidden="true">
            <span class="vivo"><i></i>EN VIVO</span>
            @if ($clima['humedad'] !== null)<span>HR {{ round($clima['humedad']) }}%</span>@endif
            <span>{{ $clima['cuando']->timezone(config('fabos.lab.timezone'))->format('H:i') }}</span>
        </div>
    </div>
@endif
