@php
    // $canciones: las que se muestran; $pendientes: si alguna de TODAS las del usuario sigue en proceso.
    $hayPendientes = $pendientes ?? $canciones->contains(fn ($c) => $c->pendiente());
    $pasos = ['En fila', 'Separando', 'Generando', 'Lista'];
@endphp
<div class="panal-lista" data-pendientes="{{ $hayPendientes ? 1 : 0 }}">
    @forelse ($canciones as $c)
        @php $p = $c->progreso(); $editado = $c->estado === \App\Models\PanalCancion::LISTO && app(\App\Services\PanalRitmico\EditorDeNiveles::class)->hayNivelEditado($c); @endphp
        <div class="panal-fila cancion-fila"
             data-titulo="{{ mb_strtolower($c->titulo) }}" data-artista="{{ mb_strtolower((string) $c->artista) }}" data-artista-nombre="{{ $c->artista }}"
             data-bpm="{{ (float) $c->bpm }}" data-fecha="{{ $c->created_at->timestamp }}" data-estado="{{ $c->estado }}" data-oculta="{{ $c->oculta ? 1 : 0 }}"
             data-id="{{ $c->id }}" data-pendiente="{{ $c->pendiente() ? 1 : 0 }}" data-nombre="{{ $c->titulo }}">
            @include('panal-ritmico._portada', ['c' => $c])
            <div class="panal-datos">
                <strong>{{ $c->titulo }}</strong>
                <span class="help">
                    {{ $c->artista ?: 'Sin artista' }} · {{ $c->tamano() }} · subida por {{ $c->user?->name ?? 'alguien' }} ·
                    {{ $c->created_at->copy()->timezone(config('fabos.lab.timezone'))->format('d/m H:i') }}
                </span>
                @if ($c->estado === \App\Models\PanalCancion::LISTO && $c->bpm)
                    <span class="help">{{ rtrim(rtrim(number_format($c->bpm, 1, ',', ''), '0'), ',') }} BPM · {{ $c->duracion() }}</span>
                @endif
                @if ($c->pendiente())
                    <div class="panal-prog" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $p['porcentaje'] }}">
                        <div class="panal-barra"><span style="width:{{ $p['porcentaje'] }}%"></span></div>
                        <ol class="panal-pasos">
                            @foreach ($pasos as $i => $nombre)
                                <li class="{{ $i < $p['paso'] ? 'hecho' : ($i === $p['paso'] ? 'actual' : '') }}">{{ $nombre }}</li>
                            @endforeach
                        </ol>
                        <span class="help">{{ $p['texto'] }}… Suele tardar unos 2 o 3 minutos.{{ $c->regenerando ? ' El juego sigue usando la versión anterior.' : '' }}</span>
                    </div>
                @endif
                @if ($c->motivo && in_array($c->estado, [\App\Models\PanalCancion::ERROR, \App\Models\PanalCancion::LISTO], true))
                    <span class="help" style="color:{{ $c->estado === \App\Models\PanalCancion::ERROR ? 'var(--bad)' : 'var(--warn)' }}">{{ $c->motivo }}</span>
                    @if ($c->detalle)
                        <details class="help"><summary>Detalle técnico</summary><code style="white-space:pre-wrap">{{ $c->detalle }}</code></details>
                    @endif
                @endif
            </div>
            <span class="panal-estado panal-{{ $c->oculta && $c->estado === \App\Models\PanalCancion::LISTO ? 'oculta' : $c->estado }}">{{ $c->etiquetaDeEstado() }}</span>
            @if ($editado)
                <span class="panal-estado" title="El juego usa una ruta que se editó a mano, no la del generador">nivel editado</span>
            @endif
            <div class="panal-acciones">
                <button type="button" data-audio="{{ route('panal.audio', $c) }}" aria-label="Escuchar {{ $c->titulo }}">▶ Escuchar</button>
                <button type="button" data-editar="{{ route('panal.actualizar', $c) }}" data-titulo="{{ $c->titulo }}"
                        data-artista="{{ $c->artista }}" data-portada="{{ $c->portada_url }}" data-propia="{{ $c->portada_ruta ? $c->portadaSrc() : '' }}"
                        data-subir-portada="{{ route('panal.portada.subir', $c) }}" aria-label="Editar {{ $c->titulo }}">✎ Editar</button>
                @if ($c->estado === \App\Models\PanalCancion::ERROR)
                    <form method="POST" action="{{ route('panal.reintentar', $c) }}">
                        @csrf
                        <button type="submit">Reintentar</button>
                    </form>
                @endif
                @if ($c->estado === \App\Models\PanalCancion::LISTO)
                    <form method="GET" action="{{ route('panal.editor') }}">
                        <input type="hidden" name="cancion" value="{{ $c->id }}">
                        <button type="submit" title="Ver la ruta de la canción, modificarla y ponerla en el juego">♫ Editar niveles</button>
                    </form>
                    <form method="POST" action="{{ route('panal.visibilidad', $c) }}">
                        @csrf
                        <input type="hidden" name="oculta" value="{{ $c->oculta ? 0 : 1 }}">
                        <button type="submit" title="{{ $c->oculta ? 'Vuelve a aparecer en el juego' : 'Deja de aparecer en el juego, sin borrarla' }}">{{ $c->oculta ? '👁 Mostrar' : '🚫 Ocultar' }}</button>
                    </form>
                    <form method="POST" action="{{ route('panal.regenerar', $c) }}"
                          data-confirmar="Mientras se procesa (unos minutos) no estará disponible en el juego.{{ $editado ? "\n\nEste nivel tiene una ruta editada puesta en el juego: al terminar, el juego vuelve a usar el nivel nuevo del generador. Tus rutas guardadas se conservan." : '' }}" data-confirmar-titulo="¿Volver a generar el nivel?" data-confirmar-ok="Regenerar">
                        @csrf
                        <button type="submit">↻ Regenerar</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('panal.destroy', $c) }}"
                      data-confirmar="También se borra su nivel. No se puede deshacer." data-confirmar-titulo="¿Borrar esta canción?" data-confirmar-ok="Borrar" data-peligro>
                    @csrf
                    @method('DELETE')
                    <button type="submit">Borrar</button>
                </form>
            </div>
        </div>
    @empty
        <p class="help" style="margin:0">{{ $vacio ?? 'Todavía no se han subido canciones.' }}</p>
    @endforelse
</div>
