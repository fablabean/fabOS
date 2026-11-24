@extends('layouts.app')
@section('title', 'Panal Rítmico · ' . config('fabos.lab.name'))

@section('content')
    <style>
        .panal-fila{display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;padding:.7rem 0;border-bottom:1px solid var(--rule)}
        .panal-fila:last-child{border-bottom:0}
        .panal-datos{flex:1;min-width:14rem;display:flex;flex-direction:column}
        .panal-acciones{display:flex;gap:.4rem}
        .panal-estado{font-size:.85rem;padding:.1rem .6rem;border:1px solid var(--rule);border-radius:999px;white-space:nowrap}
        .panal-listo{color:var(--ok);border-color:var(--ok)}
        .panal-procesando,.panal-en_cola{color:var(--warn);border-color:var(--warn)}
        .panal-error{color:var(--bad);border-color:var(--bad)}
        .panal-res{display:flex;gap:.7rem;align-items:center;width:100%;text-align:left;padding:.4rem 0;border:0;border-bottom:1px solid var(--rule);background:none;color:inherit;cursor:pointer}
        .panal-res img{width:40px;height:40px;object-fit:cover;border-radius:4px}
    </style>

    <h1>Panal Rítmico</h1>
    <p class="help">
        Sube una canción y se convierte en un nivel del juego de las gafas. Al terminar,
        la verás aquí como «Listo». Formatos: {{ strtoupper(implode(', ', $formatos)) }} (máximo {{ $maxMb }} MB).
    </p>

    <div class="panel">
        <label for="panal-q">Buscar la canción (opcional)</label>
        <div style="display:flex;gap:.5rem">
            <input id="panal-q" type="search" maxlength="100" placeholder="Título o artista, para rellenar los datos" style="flex:1">
            <button type="button" id="panal-buscar">Buscar</button>
        </div>
        <p class="help" style="margin:.4rem 0 0">
            Busca en Spotify solo para completar el título y el artista. El audio no se descarga:
            adjunta el archivo de la canción abajo.
        </p>
        <div id="panal-resultados" aria-live="polite"></div>
    </div>

    <div class="panel">
        <form method="POST" action="{{ route('panal.store') }}" enctype="multipart/form-data">
            @csrf
            <label for="archivo">Archivo de la canción</label>
            <input id="archivo" name="archivo" type="file" required
                   accept="{{ '.' . implode(',.', $formatos) }}">
            @error('archivo') <div class="msg error">{{ $message }}</div> @enderror

            <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:.6rem">
                <div style="flex:1;min-width:14rem">
                    <label for="titulo">Título (opcional)</label>
                    <input id="titulo" name="titulo" type="text" maxlength="150" value="{{ old('titulo') }}"
                           placeholder="Si lo dejas vacío, usa el nombre del archivo">
                </div>
                <div style="flex:1;min-width:14rem">
                    <label for="artista">Artista (opcional)</label>
                    <input id="artista" name="artista" type="text" maxlength="150" value="{{ old('artista') }}">
                </div>
            </div>
            <p style="margin:.8rem 0 0"><button type="submit">Subir canción</button></p>
        </form>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">Tus canciones</h2>
        <div id="panal-contenedor">@include('panal-ritmico._lista')</div>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">Catálogo</h2>
        <p class="help">
            Las canciones listas de todas las personas. Son las que aparecen en las gafas para elegir y descargar.
        </p>
        @forelse ($catalogo as $c)
            <div class="panal-fila">
                <div class="panal-datos">
                    <strong>{{ $c->titulo }}</strong>
                    <span class="help">
                        {{ $c->artista ?: 'Sin artista' }}
                        @if ($c->bpm) · {{ rtrim(rtrim(number_format($c->bpm, 1, ',', ''), '0'), ',') }} BPM @endif
                        @if ($c->duracion()) · {{ $c->duracion() }} @endif
                        · subida por {{ $c->user?->name ?? 'alguien' }}
                    </span>
                </div>
            </div>
        @empty
            <p class="help" style="margin:0">Todavía no hay canciones listas.</p>
        @endforelse
    </div>

    <script>
        // Mientras haya canciones en cola o procesando, la lista se actualiza sola.
        (function () {
            var url = @json(route('panal.estado'));
            function revisar() {
                var actual = document.getElementById('panal-lista');
                if (!actual || actual.dataset.pendientes !== '1') { return; }
                fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                    .then(function (r) { return r.ok ? r.text() : null; })
                    .then(function (html) {
                        if (html) { document.getElementById('panal-contenedor').innerHTML = html; }
                    })
                    .catch(function () {});
            }
            setInterval(revisar, 5000);
        })();
    </script>
    <script>
        // Buscador de Spotify: al elegir un resultado se rellenan título y artista.
        (function () {
            var url = @json(route('panal.buscar'));
            var q = document.getElementById('panal-q');
            var caja = document.getElementById('panal-resultados');
            function mostrar(msg) { caja.textContent = ''; var p = document.createElement('p'); p.className = 'help'; p.textContent = msg; caja.appendChild(p); }
            function buscar() {
                var texto = q.value.trim();
                if (texto.length < 2) { return; }
                mostrar('Buscando...');
                fetch(url + '?q=' + encodeURIComponent(texto), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
                    .then(function (x) {
                        if (!x.ok) { mostrar(x.d.mensaje || 'No se pudo buscar ahora.'); return; }
                        if (!x.d.resultados.length) { mostrar('No encontré canciones con ese texto.'); return; }
                        caja.textContent = '';
                        x.d.resultados.forEach(function (c) {
                            var b = document.createElement('button'); b.type = 'button'; b.className = 'panal-res';
                            if (c.portada) { var i = document.createElement('img'); i.src = c.portada; i.alt = ''; b.appendChild(i); }
                            var t = document.createElement('span'); t.textContent = c.titulo + ' · ' + c.artista + ' (' + Math.floor(c.duracion / 60) + ':' + ('0' + (c.duracion % 60)).slice(-2) + ')';
                            b.appendChild(t);
                            b.addEventListener('click', function () {
                                document.getElementById('titulo').value = c.titulo;
                                document.getElementById('artista').value = c.artista;
                                mostrar('Listo: ahora adjunta el archivo de «' + c.titulo + '» y pulsa «Subir canción».');
                                document.getElementById('archivo').focus();
                            });
                            caja.appendChild(b);
                        });
                    })
                    .catch(function () { mostrar('No se pudo buscar ahora.'); });
            }
            document.getElementById('panal-buscar').addEventListener('click', buscar);
            q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); buscar(); } });
        })();
    </script>
@endsection
