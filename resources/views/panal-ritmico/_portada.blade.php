@if ($src = $c->portadaSrc())
    <img class="panal-portada" src="{{ $src }}" alt="" loading="lazy" referrerpolicy="no-referrer">
@else
    <div class="panal-portada panal-sin-portada" aria-hidden="true">♪</div>
@endif
