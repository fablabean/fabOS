{{--
    Antes de revisar los objetos: si dos fotos pueden ser el mismo lugar desde
    otro ángulo, se le pregunta a la persona. Con un «sí» lo repetido se cuenta
    una vez y se usa la foto en que mejor se ve; con un «no», todo va aparte.
--}}
@php
    $q = $msg['angulos'][$n];
    $esperaFoto = $q['respuesta'] === 'si';
@endphp

<div class="tarjeta filtro" wire:key="angulo-{{ $i }}-{{ $n }}">
    <h4 style="margin-bottom:.15rem">
        @if ($esperaFoto)
            ¿Cuál foto uso para el inventario?
        @else
            ¿La foto {{ $q['foto'] }} es lo mismo que la foto {{ $q['con'] }}, desde otro ángulo?
        @endif
    </h4>
    <p class="gris" style="font-size:.8rem;margin-top:0">
        @if ($esperaFoto)
            En las dos se ven igual de bien. La que elijas se usa para buscar en el inventario; la otra queda como otro ángulo.
        @else
            Si es lo mismo, cuento una sola vez lo que se repite y uso la foto en que mejor se ve.
        @endif
    </p>

    <div class="fila" style="gap:.8rem;flex-wrap:wrap;margin:.4rem 0 .7rem">
        @foreach ([$q['con'], $q['foto']] as $numero)
            @php($mini = $msg['fotos_filtro'][$numero]['miniatura'] ?? null)
            <div style="text-align:center">
                @if ($mini)
                    <img src="{{ $mini }}" alt="Foto {{ $numero }}" style="height:7rem;border-radius:.4rem;display:block">
                @endif
                <span class="gris" style="font-size:.76rem">Foto {{ $numero }}</span>
                @if ($esperaFoto)
                    <div style="margin-top:.25rem">
                        <x-filament::button size="xs" wire:click="elegirFotoPrincipal({{ $i }}, {{ $n }}, {{ $numero }})">Usar la foto {{ $numero }}</x-filament::button>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @unless ($esperaFoto)
        <div class="fila" style="gap:.5rem;flex-wrap:wrap">
            <x-filament::button size="sm" icon="heroicon-m-check" wire:click="responderAngulo({{ $i }}, {{ $n }}, true)">Sí, es lo mismo</x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-m-x-mark" wire:click="responderAngulo({{ $i }}, {{ $n }}, false)">No, son cosas distintas</x-filament::button>
        </div>
    @endunless
</div>
