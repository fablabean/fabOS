@if ($c->portada_url)
    <img class="panal-portada" src="{{ $c->portada_url }}" alt="" loading="lazy" referrerpolicy="no-referrer">
@else
    <div class="panal-portada panal-sin-portada" aria-hidden="true">♪</div>
@endif
