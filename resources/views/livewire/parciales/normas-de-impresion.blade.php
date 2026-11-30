{{-- Las normas de uso de la impresora: en la aceptación y en su pestaña. --}}
<div class="normas">
    <section>
        <h4>{!! $ico('aviso') !!}Cuida la impresora</h4>
        <ul>
            @foreach ($avisos as $aviso)
                <li>{{ $aviso }}</li>
            @endforeach
        </ul>
    </section>
    <section class="responsabilidad">
        <h4>{!! $ico('escudo') !!}Tu responsabilidad</h4>
        <ul>
            @foreach ($responsabilidad as $punto)
                <li>{{ $punto }}</li>
            @endforeach
        </ul>
    </section>
</div>
