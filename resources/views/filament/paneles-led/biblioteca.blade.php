@php
    use Illuminate\Support\Facades\Storage;

    $medios = $panel?->reportado['medios'] ?? [];
@endphp

@if ($medios === [])
    <p style="font-size:.875rem; opacity:.7">El panel todavía no ha contado su biblioteca.</p>
@else
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(110px, 1fr)); gap:.75rem">
        @foreach ($medios as $m)
            @php($ruta = $panel->miniatura($m))
            <div style="font-size:.7rem; text-align:center">
                <div style="aspect-ratio:1; background:#000; border-radius:.4rem; overflow:hidden; display:flex; align-items:center; justify-content:center">
                    @if ($ruta)
                        <img src="{{ Storage::disk('public')->url($ruta) }}?v={{ $panel->biblioteca[$m][0] }}" alt="{{ $m }}" loading="lazy"
                             style="width:100%; height:100%; object-fit:cover">
                    @else
                        <span style="opacity:.5; padding:.25rem">cargando…</span>
                    @endif
                </div>
                <div style="margin:.2rem 0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $m }}">{{ $m }}</div>
                <button type="button" wire:click="agregarMedio(@js($m))"
                        style="font-size:.7rem; padding:.15rem .5rem; border:1px solid currentColor; border-radius:.3rem; opacity:.8">
                    + A la lista
                </button>
                @if ($panel->medioEnUso($m))
                    <div style="opacity:.6; margin-top:.2rem">en uso</div>
                @elseif (in_array($m, $panel->borrar_medios ?? [], true))
                    <div style="opacity:.6; margin-top:.2rem">borrando…</div>
                @else
                    <button type="button" wire:click="borrarMedio(@js($m))" wire:confirm="¿Borrar {{ $m }} de la biblioteca del panel? No se puede deshacer."
                            style="font-size:.7rem; padding:.15rem .5rem; margin-top:.2rem; color:#ef4444; opacity:.9">
                        Borrar
                    </button>
                @endif
            </div>
        @endforeach
    </div>
@endif
