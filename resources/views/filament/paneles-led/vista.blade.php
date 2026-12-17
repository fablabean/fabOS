@php
    use Illuminate\Support\Facades\Storage;

    $r = $panel?->reportado ?? [];
    $lista = $r['lista'] ?? [];
    $url = $panel?->vista_at ? Storage::disk('public')->url("paneles-led/vista-{$panel->id}.png") : null;
    $tipos = ['text' => 'Texto', 'image' => 'Imagen', 'clock' => 'Reloj'];
@endphp

<div style="display:flex; gap:1.5rem; flex-wrap:wrap; align-items:flex-start">
    <div style="width:260px; max-width:100%">
        @if ($url)
            <div x-data="{ t: Date.now() }"
                 x-init="$wire.mirando(); setInterval(() => t = Date.now(), 3000); setInterval(() => $wire.mirando(), 15000)">
                <img :src="'{{ route('paneles-led.foto', $panel) }}?t=' + t" src="{{ route('paneles-led.foto', $panel) }}"
                     alt="Lo que muestra el panel"
                     style="width:100%; aspect-ratio:1; image-rendering:pixelated; background:#000; border-radius:.5rem">
            </div>
            <p style="font-size:.75rem; opacity:.7; margin-top:.35rem">
                En vivo: la foto se renueva cada pocos segundos mientras tengas esta página abierta.
            </p>
        @else
            <p style="font-size:.875rem; opacity:.7">Aún no hay foto: el programa de la Raspberry la envía cuando está conectado.</p>
        @endif
    </div>

    <div style="flex:1; min-width:260px; font-size:.875rem">
        @if ($r)
            <p><strong>En pantalla:</strong> {{ $r['ahora'] ?? '—' }}</p>
            <p style="margin-top:.35rem; opacity:.7">{{ count($lista) }} elemento(s) en la lista; el orden se cambia en «Orden de la lista».</p>
        @else
            <p style="opacity:.7">El panel todavía no ha contado qué muestra.</p>
        @endif
    </div>
</div>
