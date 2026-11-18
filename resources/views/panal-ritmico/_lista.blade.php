@php
    $hayPendientes = $canciones->contains(fn ($c) => $c->pendiente());
@endphp
<div id="panal-lista" data-pendientes="{{ $hayPendientes ? 1 : 0 }}">
    @forelse ($canciones as $c)
        <div class="panal-fila">
            <div class="panal-datos">
                <strong>{{ $c->titulo }}</strong>
                <span class="help">
                    {{ $c->artista ?: 'Sin artista' }} · {{ $c->tamano() }} ·
                    {{ $c->created_at->copy()->timezone(config('fabos.lab.timezone'))->format('d/m H:i') }}
                </span>
                @if ($c->pendiente() && $c->detalle)
                    <span class="help">{{ $c->detalle }}…</span>
                @endif
                @if ($c->estado === \App\Models\PanalCancion::LISTO && $c->bpm)
                    <span class="help">{{ rtrim(rtrim(number_format($c->bpm, 1, ',', ''), '0'), ',') }} BPM · {{ $c->duracion() }}</span>
                @endif
                @if ($c->estado === \App\Models\PanalCancion::ERROR && $c->motivo)
                    <span class="help" style="color:var(--bad)">{{ $c->motivo }}</span>
                @endif
            </div>
            <span class="panal-estado panal-{{ $c->estado }}">{{ $c->etiquetaDeEstado() }}</span>
            <div class="panal-acciones">
                @if ($c->estado === \App\Models\PanalCancion::ERROR)
                    <form method="POST" action="{{ route('panal.reintentar', $c) }}">
                        @csrf
                        <button type="submit">Reintentar</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('panal.destroy', $c) }}"
                      onsubmit="return confirm('¿Borrar esta canción? También se borra su nivel.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit">Borrar</button>
                </form>
            </div>
        </div>
    @empty
        <p class="help" style="margin:0">Todavía no has subido canciones.</p>
    @endforelse
</div>
