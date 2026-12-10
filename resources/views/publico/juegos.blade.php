@extends('layouts.publico')
@section('title', 'Juegos · ' . config('fabos.lab.name'))
@section('description', 'Juegos de ' . config('fabos.lab.name') . ' para jugar con el celular, solo o con amigos.')

@section('styles')
    .juegos{display:grid;gap:1.2rem;grid-template-columns:repeat(auto-fill,minmax(22rem,1fr))}
    .juego{
        background:var(--surface);border:1px solid var(--rule);border-radius:8px;
        padding:1.5rem;display:grid;gap:1.2rem;grid-template-columns:1fr auto;align-items:start;
    }
    .juego h2{margin:0 0 .4rem;font-size:1.35rem;letter-spacing:.04em}
    .juego .resumen{color:var(--ink-soft);margin:0 0 .8rem}
    .juego .datos{font-size:.9rem;color:var(--muted);margin:0 0 1.1rem;display:grid;gap:.3rem}
    .juego .datos b{color:var(--ink-soft);font-weight:600}
    .juego .datos svg{width:1rem;height:1rem;vertical-align:-.15rem;margin-right:.35rem}
    {{-- El QR es para el celular: quien ya está en el celular no lo necesita. --}}
    .juego figure{margin:0;text-align:center}
    .juego figure svg{display:block;border-radius:6px;border:1px solid var(--rule)}
    .juego figcaption{font-size:.75rem;color:var(--muted);margin-top:.4rem;max-width:132px}
    @media (max-width:640px){ .juego{grid-template-columns:1fr} .juego figure{display:none} }
@endsection

@section('content')
<main>
    <section>
        <p class="rotulo">Juegos</p>
        <h1>Para jugar con el celular</h1>
        <p class="lead">
            Juegos hechos para jugar en el laboratorio o donde estés, sin instalar nada: se abren
            en el navegador del celular. Algunos se juegan en grupo, con varios teléfonos a la vez.
        </p>

        <div class="juegos">
            @foreach ($juegos as $j)
                <article class="juego">
                    <div>
                        <h2>{{ $j['nombre'] }}</h2>
                        <p class="resumen">{{ $j['resumen'] }}</p>
                        <div class="datos">
                            <span>{{ svg('heroicon-o-device-phone-mobile', '', ['aria-hidden' => 'true']) }}<b>{{ $j['jugadores'] }}</b></span>
                            <span>{{ svg('heroicon-o-hand-raised', '', ['aria-hidden' => 'true']) }}{{ $j['como'] }}</span>
                        </div>
                        <a class="btn" href="{{ $j['enlace'] }}">Jugar</a>
                    </div>
                    <figure>
                        {!! $j['qr'] !!}
                        <figcaption>Escanéalo para abrirlo en el celular</figcaption>
                    </figure>
                </article>
            @endforeach
        </div>
    </section>
</main>
@endsection
