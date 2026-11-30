{{--
    Impresión y escaneo. La misma vista en el panel (menú de la izquierda) y en
    Mi cuenta: los colores salen de las variables del sitio cuando existen
    (--accent, --surface…) y, en el panel, de sus equivalentes. Por eso todo el
    estilo va dentro de .iye y no toca nada de fuera.
--}}
@php
    $tz = config('fabos.lab.timezone');
    $iconos = [
        'impresora' => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/><path d="M17.5 12h.01"/>',
        'escaner' => '<rect x="3" y="11" width="18" height="9" rx="2"/><path d="M3 15h18"/><path d="M6 11l3-7h6l3 7"/><path d="M17 18h.01"/>',
        'lista' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'descargar' => '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
        'vidrio' => '<rect x="3" y="6" width="18" height="12" rx="1.5"/><path d="M7 10h6M7 14h10"/>',
        'alimentador' => '<path d="M6 3h9l3 3v6H6z"/><path d="M4 14h16v6H4z"/><path d="M12 9v8"/><path d="M9 14l3 3 3-3"/>',
        'aviso' => '<path d="M12 3l9.5 17h-19z"/><path d="M12 10v4"/><path d="M12 17h.01"/>',
        'escudo' => '<path d="M12 2l7 3v6c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V5z"/><path d="M9 12l2 2 4-4"/>',
    ];
    $ico = fn (string $n, string $clase = '') => '<svg class="'.$clase.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$iconos[$n].'</svg>';
    $tonoDe = fn (string $e) => match ($e) {
        'completado' => 'verde',
        'error' => 'rojo',
        'cancelado' => 'gris',
        default => 'ambar',
    };
@endphp

<div class="iye" @if ($hayPendientes) wire:poll.3s @else wire:poll.30s @endif>
    <style>
        .iye{--iye-acento:var(--accent,#0D6E63);--iye-acento-suave:color-mix(in srgb,var(--iye-acento) 12%,transparent);--iye-borde:rgba(128,128,128,.26);--iye-suave:rgba(128,128,128,.07);--iye-fondo:var(--surface,#fff);--iye-tenue:var(--muted,rgb(107 114 128));--iye-ok:var(--ok,#0D6E63);--iye-warn:var(--warn,#A45A17);--iye-bad:var(--bad,#9B2C2C);display:flex;flex-direction:column;gap:1.1rem;color:inherit}
        .dark .iye{--iye-acento:#5CC9B8;--iye-fondo:rgb(24 24 27);--iye-ok:#5CC9B8;--iye-warn:#DFA163;--iye-bad:#E08585}
        .iye svg{width:1.15rem;height:1.15rem;flex:none}
        .iye .tarjeta{border:1px solid var(--iye-borde);border-radius:.9rem;background:var(--iye-fondo);box-shadow:0 1px 2px rgba(0,0,0,.04)}
        .iye .tenue{color:var(--iye-tenue);font-size:.84rem}
        .iye h2.titulo{display:flex;align-items:center;gap:.55rem;margin:0 0 .2rem;font-size:1.35rem}
        .iye h2.titulo svg{width:1.5rem;height:1.5rem;color:var(--iye-acento)}

        /* Estado de la impresora */
        .iye .estado{display:flex;flex-wrap:wrap;align-items:center;gap:.9rem 1.4rem;padding:.9rem 1.1rem}
        .iye .estado .equipo{display:flex;align-items:center;gap:.7rem;font-weight:600}
        .iye .estado .equipo .caja{display:inline-flex;align-items:center;justify-content:center;width:2.3rem;height:2.3rem;border-radius:.7rem;background:var(--iye-acento-suave);color:var(--iye-acento)}
        .iye .punto{display:inline-flex;align-items:center;gap:.4rem;font-size:.86rem;font-weight:600}
        .iye .punto::before{content:"";width:.6rem;height:.6rem;border-radius:999px;background:currentColor;box-shadow:0 0 0 3px color-mix(in srgb,currentColor 20%,transparent)}
        .iye .verde{color:var(--iye-ok)} .iye .ambar{color:var(--iye-warn)} .iye .rojo{color:var(--iye-bad)} .iye .gris{color:var(--iye-tenue)}
        .iye .dato{font-size:.84rem;color:var(--iye-tenue)} .iye .dato b{color:inherit;font-weight:600}
        .iye .avisos{width:100%;display:flex;flex-direction:column;gap:.3rem;font-size:.85rem;color:var(--iye-warn)}
        .iye .avisos span{display:flex;gap:.4rem;align-items:center}

        /* Pestañas */
        .iye .pestanas{display:flex;flex-wrap:wrap;gap:.4rem;border-bottom:1px solid var(--iye-borde);padding:0 .2rem}
        .iye .pestanas button{display:inline-flex;align-items:center;gap:.45rem;padding:.65rem .95rem;border:0;background:none;color:var(--iye-tenue);font:inherit;font-size:.92rem;font-weight:600;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-1px}
        .iye .pestanas button:hover{color:inherit}
        .iye .pestanas button.activa{color:var(--iye-acento);border-bottom-color:var(--iye-acento)}
        .iye .contador{display:inline-flex;min-width:1.3rem;height:1.3rem;padding:0 .35rem;align-items:center;justify-content:center;border-radius:999px;background:var(--iye-acento);color:#fff;font-size:.72rem}

        /* Formulario de escaneo */
        .iye .formulario{display:grid;gap:1.2rem;grid-template-columns:minmax(0,1fr) 19rem;align-items:start}
        @media (max-width:980px){.iye .formulario{grid-template-columns:minmax(0,1fr)}}
        .iye .opciones{padding:1.1rem;display:flex;flex-direction:column;gap:1.15rem}
        .iye fieldset{border:0;margin:0;padding:0;min-width:0}
        .iye legend{font-weight:600;font-size:.9rem;margin-bottom:.5rem;padding:0}
        .iye legend small{font-weight:400;color:var(--iye-tenue);margin-left:.35rem}
        .iye .chips{display:grid;gap:.5rem;grid-template-columns:repeat(auto-fill,minmax(11.5rem,1fr))}
        .iye .chip{position:relative;display:flex;gap:.6rem;align-items:flex-start;padding:.65rem .75rem;border:1px solid var(--iye-borde);border-radius:.7rem;cursor:pointer;font-size:.87rem;line-height:1.3;transition:border-color .15s,background .15s}
        .iye .chip:hover{border-color:var(--iye-acento)}
        .iye .chip input{position:absolute;opacity:0;pointer-events:none}
        .iye .chip .marca{flex:none;width:1rem;height:1rem;margin-top:.1rem;border-radius:999px;border:2px solid var(--iye-borde)}
        .iye .chip:has(input:checked){border-color:var(--iye-acento);background:var(--iye-acento-suave)}
        .iye .chip:has(input:checked) .marca{border-color:var(--iye-acento);background:radial-gradient(circle,var(--iye-acento) 45%,transparent 50%)}
        .iye .chip:has(input:disabled){opacity:.45;cursor:not-allowed}
        .iye .chip:has(input:focus-visible){outline:2px solid var(--iye-acento);outline-offset:2px}
        .iye .chip .pista{display:block;color:var(--iye-tenue);font-size:.78rem;margin-top:.1rem}
        .iye .chip.grande{align-items:center;gap:.75rem;padding:.8rem .9rem}
        .iye .chip.grande svg{width:1.6rem;height:1.6rem;color:var(--iye-acento)}

        /* Lateral: resumen y botón */
        .iye .lateral{padding:1.1rem;display:flex;flex-direction:column;gap:.85rem;position:sticky;top:5rem}
        .iye .lateral h3{margin:0;font-size:1rem}
        .iye .pasos{margin:0;padding-left:1.15rem;font-size:.86rem;display:flex;flex-direction:column;gap:.35rem}
        .iye .resumen{font-size:.82rem;color:var(--iye-tenue);background:var(--iye-suave);border-radius:.6rem;padding:.55rem .7rem}
        .iye .boton{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;width:100%;padding:.8rem 1rem;border:0;border-radius:.7rem;background:var(--iye-acento);color:#fff;font:inherit;font-weight:700;font-size:.98rem;cursor:pointer;transition:filter .15s,transform .05s}
        .iye .boton:hover{filter:brightness(1.08)} .iye .boton:active{transform:translateY(1px)}
        .iye .boton[disabled]{opacity:.5;cursor:not-allowed;filter:none}
        .iye .error{border:1px solid color-mix(in srgb,var(--iye-bad) 50%,transparent);background:color-mix(in srgb,var(--iye-bad) 8%,transparent);color:var(--iye-bad);border-radius:.6rem;padding:.55rem .7rem;font-size:.85rem}

        /* Mis solicitudes */
        .iye .solicitudes{display:flex;flex-direction:column}
        .iye .solicitud{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:.4rem 1rem;align-items:center;padding:.9rem 1.1rem;border-top:1px solid var(--iye-borde)}
        .iye .solicitud:first-child{border-top:0}
        .iye .solicitud .tipo{display:inline-flex;align-items:center;justify-content:center;width:2.2rem;height:2.2rem;border-radius:.65rem;background:var(--iye-suave);color:var(--iye-acento)}
        .iye .solicitud .que{font-weight:600;font-size:.92rem}
        .iye .solicitud .acciones{display:flex;flex-wrap:wrap;gap:.4rem;justify-content:flex-end}
        .iye .solicitud .archivos{grid-column:2 / -1;display:flex;flex-wrap:wrap;gap:.4rem}
        @media (max-width:640px){.iye .solicitud{grid-template-columns:auto minmax(0,1fr)}.iye .solicitud .acciones{grid-column:2;justify-content:flex-start}}
        .iye .pildora{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .6rem;border-radius:999px;font-size:.76rem;font-weight:700;background:color-mix(in srgb,currentColor 12%,transparent)}
        .iye .enlace{display:inline-flex;align-items:center;gap:.35rem;padding:.4rem .7rem;border:1px solid var(--iye-borde);border-radius:.55rem;font-size:.82rem;font-weight:600;color:inherit;text-decoration:none;background:none;cursor:pointer;font-family:inherit}
        .iye .enlace:hover{border-color:var(--iye-acento);color:var(--iye-acento)}
        .iye .enlace svg{width:1rem;height:1rem}
        .iye .vacio{padding:2rem 1rem;text-align:center;color:var(--iye-tenue);font-size:.9rem}
        .iye .puntos{display:inline-flex;gap:.2rem;margin-left:.1rem}
        .iye .puntos i{width:.3rem;height:.3rem;border-radius:999px;background:currentColor;animation:iye-salto 1s infinite ease-in-out}
        .iye .puntos i:nth-child(2){animation-delay:.15s}.iye .puntos i:nth-child(3){animation-delay:.3s}
        @keyframes iye-salto{0%,80%,100%{opacity:.25}40%{opacity:1}}
        @media (prefers-reduced-motion:reduce){.iye .puntos i{animation:none}}
        .iye .proximo{padding:1.6rem 1.2rem;display:flex;gap:1rem;align-items:flex-start}
        .iye .proximo svg{width:2rem;height:2rem;color:var(--iye-acento)}

        /* Normas de uso */
        .iye .aceptar{padding:1.3rem 1.3rem 1.2rem;display:flex;flex-direction:column;gap:1rem;max-width:52rem}
        .iye .aceptar h3{margin:0;font-size:1.1rem}
        .iye .normas{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))}
        .iye .normas section{border:1px solid var(--iye-borde);border-radius:.75rem;padding:.9rem 1rem;background:var(--iye-suave)}
        .iye .normas h4{display:flex;align-items:center;gap:.45rem;margin:0 0 .5rem;font-size:.95rem}
        .iye .normas h4 svg{color:var(--iye-warn)}
        .iye .normas .responsabilidad{border-color:color-mix(in srgb,var(--iye-acento) 45%,transparent);background:var(--iye-acento-suave)}
        .iye .normas .responsabilidad h4 svg{color:var(--iye-acento)}
        .iye .normas ul{margin:0;padding-left:1.1rem;display:flex;flex-direction:column;gap:.4rem;font-size:.87rem;line-height:1.4}
        .iye .casilla{display:flex;gap:.6rem;align-items:flex-start;font-size:.9rem;font-weight:600;cursor:pointer}
        .iye .casilla input{width:1.1rem;height:1.1rem;margin-top:.1rem;accent-color:var(--iye-acento);flex:none}
        .iye .aceptar .boton{width:auto;align-self:flex-start;padding:.75rem 1.4rem}
        .iye .constancia{font-size:.8rem;color:var(--iye-tenue)}
        .iye .constancia button{border:0;background:none;padding:0;color:var(--iye-acento);font:inherit;font-weight:600;cursor:pointer;text-decoration:underline}
    </style>

    @unless ($enPanel)
        <div>
            <h2 class="titulo">{!! $ico('impresora') !!}Impresión y escaneo</h2>
            <p class="tenue" style="margin:0">Escanea tus documentos en la multifuncional del laboratorio y descárgalos aquí.</p>
        </div>
    @endunless

    {{-- ------------------------------------------------ estado de la impresora --}}
    <div class="tarjeta estado" role="status">
        <span class="equipo"><span class="caja">{!! $ico('impresora') !!}</span>{{ config('fabos.impresora.nombre') }}</span>
        <span class="punto {{ $estado->tono() }}">{{ $estado->titulo() }}</span>
        @if ($estado->conectada)
            <span class="dato">Alimentador: <b>{{ $estado->alimentadorConHojas ? 'con hojas' : 'vacío' }}</b></span>
        @elseif ($estado->configurada)
            <span class="dato">Revisa que esté prendida y en el Wi-Fi del laboratorio.</span>
        @else
            <span class="dato">Todavía no está configurada en fabOS.</span>
        @endif
        @if ($estado->avisosParaMostrar())
            <div class="avisos">
                @foreach ($estado->avisosParaMostrar() as $aviso)
                    <span>{!! $ico('aviso') !!}{{ $aviso }}</span>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ------------------------------------------------ pestañas --}}
    @php $pendientes = $trabajos->reject->estaTerminado()->count(); @endphp
    <nav class="pestanas" role="tablist">
        <button type="button" role="tab" wire:click="irA('escanear')" @class(['activa' => $pestana === 'escanear']) aria-selected="{{ $pestana === 'escanear' ? 'true' : 'false' }}">
            {!! $ico('escaner') !!}Escanear documento
        </button>
        <button type="button" role="tab" wire:click="irA('imprimir')" @class(['activa' => $pestana === 'imprimir']) aria-selected="{{ $pestana === 'imprimir' ? 'true' : 'false' }}">
            {!! $ico('impresora') !!}Imprimir documento
        </button>
        <button type="button" role="tab" wire:click="irA('mis')" @class(['activa' => $pestana === 'mis']) aria-selected="{{ $pestana === 'mis' ? 'true' : 'false' }}">
            {!! $ico('lista') !!}Mis solicitudes
            @if ($pendientes) <span class="contador">{{ $pendientes }}</span> @endif
        </button>
        <button type="button" role="tab" wire:click="irA('normas')" @class(['activa' => $pestana === 'normas']) aria-selected="{{ $pestana === 'normas' ? 'true' : 'false' }}">
            {!! $ico('escudo') !!}Normas de uso
        </button>
    </nav>

    {{-- ------------------------------------------------ normas: aceptarlas antes del primer uso --}}
    @if ($pestana === 'escanear' && ! $normasAceptadas)
        <div class="tarjeta aceptar">
            <div>
                <h3>Antes de usar la impresora</h3>
                <p class="tenue" style="margin:.2rem 0 0">Lee las normas y acéptalas. Solo se pide una vez; puedes volver a leerlas cuando quieras en «Normas de uso».</p>
            </div>
            @include('livewire.parciales.normas-de-impresion')
            <label class="casilla">
                <input type="checkbox" wire:model="aceptoNormas">
                <span>Leí las normas de uso y acepto que, si la impresora o el escáner se daña por mal uso o descuido mientras lo uso, respondo por su reparación o reposición.</span>
            </label>
            @error('normas') <div class="error" role="alert">{{ $message }}</div> @enderror
            <button type="button" class="boton" wire:click="aceptarNormas" wire:loading.attr="disabled" wire:target="aceptarNormas">Aceptar y continuar</button>
        </div>
    @endif

    @if ($pestana === 'normas')
        <div class="tarjeta aceptar">
            <h3>Normas de uso de la impresora</h3>
            @include('livewire.parciales.normas-de-impresion')
            @if ($normasAceptadas)
                <span class="constancia">Las aceptaste el {{ $normasAceptadas->timezone($tz)->translatedFormat('j \d\e F \d\e Y, g:i a') }}.</span>
            @else
                <button type="button" class="boton" wire:click="irA('escanear')">Ir a aceptarlas</button>
            @endif
        </div>
    @endif

    {{-- ------------------------------------------------ escanear --}}
    @if ($pestana === 'escanear' && $normasAceptadas)
        <form class="formulario" wire:submit="escanear">
            <div class="tarjeta opciones">
                <fieldset>
                    <legend>¿Dónde pones el documento?</legend>
                    <div class="chips">
                        @foreach ($origenes as $valor => $etiqueta)
                            <label class="chip grande">
                                <input type="radio" wire:model.live="origen" value="{{ $valor }}">
                                {!! $ico($valor) !!}
                                <span>{{ explode(' (', $etiqueta)[0] }}<span class="pista">{{ trim(explode(' (', $etiqueta)[1] ?? '', ')') }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Color</legend>
                    <div class="chips">
                        @foreach ($colores as $valor => $etiqueta)
                            <label class="chip"><input type="radio" wire:model.live="color" value="{{ $valor }}"><span class="marca"></span><span>{{ $etiqueta }}</span></label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Calidad <small>más ppp = más detalle, más tiempo y archivos más pesados</small></legend>
                    <div class="chips">
                        @foreach ($resoluciones as $valor => $etiqueta)
                            @php [$cifra, $pista] = array_pad(explode(' · ', $etiqueta, 2), 2, ''); @endphp
                            <label class="chip">
                                <input type="radio" wire:model.live="ppp" value="{{ $valor }}" @disabled($origen === 'alimentador' && $valor > 600)>
                                <span class="marca"></span><span>{{ $cifra }}<span class="pista">{{ $pista }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Tamaño</legend>
                    <div class="chips">
                        @foreach ($tamanos as $valor => [$etiqueta])
                            <label class="chip">
                                <input type="radio" wire:model.live="tamano" value="{{ $valor }}"
                                       @disabled(($origen === 'vidrio' && $valor === 'oficio') || ($origen === 'alimentador' && $valor === 'vidrio'))>
                                <span class="marca"></span><span>{{ explode(' (', $etiqueta)[0] }}@if (str_contains($etiqueta, '('))<span class="pista">{{ trim(explode(' (', $etiqueta)[1], ')') }}</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Formato del archivo</legend>
                    <div class="chips">
                        @foreach ($formatos as $valor => $etiqueta)
                            <label class="chip"><input type="radio" wire:model.live="formato" value="{{ $valor }}"><span class="marca"></span><span>{{ explode(' (', $etiqueta)[0] }}<span class="pista">{{ trim(explode(' (', $etiqueta)[1] ?? '', ')') }}</span></span></label>
                        @endforeach
                    </div>
                </fieldset>
            </div>

            <aside class="tarjeta lateral">
                <h3>Antes de escanear</h3>
                <ol class="pasos">
                    @if ($origen === 'vidrio')
                        <li>Levanta la tapa de la impresora.</li>
                        <li>Pon el documento <b>boca abajo</b> en el vidrio, contra la esquina marcada.</li>
                        <li>Cierra la tapa y presiona <b>Escanear ahora</b>.</li>
                    @else
                        <li>Quita grapas, clips y notas adhesivas.</li>
                        <li>Pon las hojas <b>boca arriba</b> en la bandeja de arriba (hasta 35).</li>
                        <li>Ajusta las guías a lo ancho de las hojas.</li>
                        <li>Presiona <b>Escanear ahora</b>. Fotos antiguas, mejor por el vidrio.</li>
                    @endif
                </ol>
                <div class="resumen">
                    {{ $origen === 'vidrio' ? 'Vidrio' : 'Alimentador' }} · {{ $color === 'color' ? 'Color' : 'Gris' }} · {{ $ppp }} ppp ·
                    {{ explode(' (', $tamanos[$tamano][0])[0] }} · {{ strtoupper($formato) }}
                </div>
                @error('escaneo') <div class="error" role="alert">{{ $message }}</div> @enderror
                <button type="submit" class="boton" wire:loading.attr="disabled" wire:target="escanear" @disabled(! $estado->conectada)>
                    {!! $ico('escaner') !!}
                    <span wire:loading.remove wire:target="escanear">Escanear ahora</span>
                    <span wire:loading wire:target="escanear">Enviando…</span>
                </button>
                @unless ($estado->conectada)
                    <span class="tenue">El botón se activa cuando la impresora esté en línea.</span>
                @endunless
                <span class="constancia">Al escanear quedas a cargo de la impresora mientras la usas. <button type="button" wire:click="irA('normas')">Ver normas de uso</button></span>
            </aside>
        </form>
    @endif

    {{-- ------------------------------------------------ imprimir --}}
    @if ($pestana === 'imprimir')
        <div class="tarjeta proximo">
            {!! $ico('impresora') !!}
            <div>
                <h3 style="margin:0 0 .3rem">Imprimir documento</h3>
                <p class="tenue" style="margin:0">Pronto podrás subir tu PDF, Word, Excel, PowerPoint o imagen, elegir copias, color, calidad, doble cara y páginas, y mandarlo a la impresora desde aquí. Mientras tanto, el escáner ya está disponible.</p>
            </div>
        </div>
    @endif

    {{-- ------------------------------------------------ mis solicitudes --}}
    @if ($pestana === 'mis')
        <div class="tarjeta solicitudes">
            @forelse ($trabajos as $t)
                @php $op = $t->opciones ?? []; @endphp
                <div class="solicitud" wire:key="t-{{ $t->codigo }}">
                    <span class="tipo">{!! $ico($t->tipo === 'escanear' ? 'escaner' : 'impresora') !!}</span>
                    <div>
                        <div class="que">
                            {{ $t->tipo === 'escanear' ? 'Escaneo' : 'Impresión' }}
                            <span class="tenue">· {{ $t->created_at->timezone($tz)->translatedFormat('j M, g:i a') }}</span>
                        </div>
                        <div class="tenue">
                            @if ($t->tipo === 'escanear' && $op)
                                {{ \App\Services\Impresora\OpcionesDeEscaneo::desde($op)->resumen() }}
                            @elseif ($t->nombre_original)
                                {{ $t->nombre_original }}
                            @endif
                            @if ($t->mensaje) · {{ $t->mensaje }} @endif
                        </div>
                    </div>
                    <div class="acciones">
                        <span class="pildora {{ $tonoDe($t->estado) }}">
                            {{ $t->etiquetaDelEstado() }}
                            @unless ($t->estaTerminado()) <span class="puntos"><i></i><i></i><i></i></span> @endunless
                        </span>
                        @if (in_array($t->estado, ['recibido', 'en_cola'], true))
                            <button type="button" class="enlace" wire:click="cancelar('{{ $t->codigo }}')" wire:confirm="¿Cancelar esta solicitud?">Cancelar</button>
                        @endif
                    </div>
                    @if ($t->estado === 'completado' && $t->resultados && ! $t->archivos_borrados_at)
                        <div class="archivos">
                            @foreach ($t->resultados as $i => $r)
                                <a class="enlace" href="{{ route('impresion.descargar', [$t, $i]) }}">{!! $ico('descargar') !!}{{ $r['nombre'] }} <span class="tenue">{{ \Illuminate\Support\Number::fileSize($r['tamano'] ?? 0) }}</span></a>
                            @endforeach
                            @if ($hasta = $t->archivosDisponiblesHasta())
                                <span class="tenue" style="align-self:center">Descárgalo antes del {{ $hasta->timezone($tz)->translatedFormat('j M, g:i a') }}; después se borra.</span>
                            @endif
                        </div>
                    @elseif ($t->archivos_borrados_at)
                        <div class="archivos"><span class="tenue">El archivo ya se borró del laboratorio.</span></div>
                    @endif
                </div>
            @empty
                <div class="vacio">Todavía no has pedido nada. Empieza por <a href="#" wire:click.prevent="irA('escanear')">escanear un documento</a>.</div>
            @endforelse
        </div>
    @endif
</div>
