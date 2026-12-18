{{--
    Sección «Escenarios personalizados»: los modelos 3D que reemplazan a los objetos de la pista (pestaña
    «Modelos»; .glb, o FBX/OBJ/.blend… que el servidor convierte a .glb) y los escenarios que los agrupan
    (pestaña «Escenarios»; en el código y en la API siguen llamándose «temas»). La vista previa usa
    <model-viewer>, que se carga solo cuando se abre esta sección (ver el script de index).
--}}
<div id="tab-modelos" role="tabpanel" aria-labelledby="pestana-modelos" hidden>
    <div class="panel">
        <h2 style="margin-top:0">Subir un modelo</h2>
        <p class="help">
            Sube un <strong>.glb</strong> o un modelo en otro formato
            ({{ collect($modelosFormatos)->map(fn ($e) => '.' . $e)->join(', ') }}).
            Los que no son .glb se <strong>convierten solos</strong> en el servidor (tarda alrededor de un minuto) y se simplifican si pasan de
            {{ number_format($modelosMaxTri, 0, ',', '.') }} triángulos. El .glb final pesa como máximo {{ $modelosMaxMb }} MB, porque cada objeto se repite muchas veces en la pista y el Quest lo nota.
            El tamaño y la posición no importan: el juego lo ajusta al objeto que reemplaza.
        </p>
        <label class="panal-zona" id="mod-zona" for="mod-archivo">
            <strong>Arrastra aquí tu modelo</strong> o pulsa para elegirlo
            <div class="help" style="margin:.3rem 0 0">
                Si tiene texturas, <strong>selecciona todos los archivos juntos</strong> (el modelo, sus imágenes y su .mtl) o arrastra la carpeta entera:
                se empaquetan solos. También puedes subir un .zip. Un .glb exportado desde Blender queda listo al instante.
            </div>
            <input id="mod-archivo" type="file" multiple>
        </label>
        <p class="help" style="margin:.5rem 0 0">
            ¿Tienes una carpeta con el modelo y sus texturas?
            <button type="button" id="mod-carpeta-boton" class="secundario">📁 Elegir carpeta</button>
            <input id="mod-carpeta" type="file" webkitdirectory multiple hidden>
        </p>
        <div class="mod-elegido" id="mod-elegido" hidden>
            <model-viewer id="mod-previa" camera-controls auto-rotate shadow-intensity="0.6" alt="Vista previa del modelo elegido"></model-viewer>
            <div id="mod-sin-previa" class="mod-sin-previa" hidden>Sin vista previa: se verá cuando termine la conversión.</div>
            <div class="campos">
                <label>Nombre <input id="mod-nombre" maxlength="120" placeholder="Ej.: Balón de fútbol"></label>
                <span class="help" id="mod-info"></span>
                <div class="msg mod-aviso" id="mod-aviso" role="status" hidden></div>
                <p id="mod-complemento" style="margin:0" hidden>
                    <button type="button" class="secundario" id="mod-mas-archivos">＋ Añadir texturas u otros archivos</button>
                    <button type="button" class="secundario" id="mod-mas-carpeta">📁 Añadir carpeta</button>
                    <input id="mod-mas-input" type="file" multiple hidden>
                    <input id="mod-mas-dir" type="file" webkitdirectory multiple hidden>
                </p>
                <p style="margin:0">
                    <button type="button" id="mod-subir">Subir modelo</button>
                    <button type="button" id="mod-cancelar">Cancelar</button>
                </p>
                <div class="panal-barra-sube" id="mod-barra"><span></span></div>
            </div>
        </div>
        <div id="mod-error" class="msg error" style="display:none" role="alert"></div>
        <div id="mod-ok" class="msg" style="display:none" role="status"></div>
    </div>

    <div class="panel" id="mod-lista" data-url-estado="{{ route('panal.modelos.estado') }}"
         data-pendientes="{{ $modelos->filter(fn ($m) => $m->pendiente())->mapWithKeys(fn ($m) => [$m->id => $m->estadoVisible()])->toJson() }}">
        <h2 style="margin-top:0">Modelos <small class="help">{{ $modelos->count() }}</small></h2>
        @if ($modelos->isEmpty())
            <p class="help" style="margin:0">Todavía no hay modelos. Sube el primero arriba.</p>
        @else
            @if ($modelos->count() >= 4)
                {{-- Con varios modelos: buscar, filtrar y ordenar (solo cambia lo que se ve, no borra nada). --}}
                <div class="panal-filtros" id="mod-filtros">
                    <input id="mod-q" type="search" placeholder="Buscar modelo por nombre" aria-label="Buscar modelos">
                    <select id="mod-filtro" aria-label="Filtrar modelos">
                        <option value="todos">Todos</option>
                        <option value="sin-usar">Sin usar</option>
                        <option value="en-uso">En uso</option>
                        <option value="avisos">Con advertencias</option>
                        <option value="problema">Con problemas o en proceso</option>
                    </select>
                    <select id="mod-orden" aria-label="Ordenar modelos">
                        <option value="fecha">Más recientes primero</option>
                        <option value="nombre">Nombre (A–Z)</option>
                        <option value="bytes">Más pesados primero</option>
                        <option value="tri">Más triángulos primero</option>
                        <option value="usos">Más usados primero</option>
                    </select>
                </div>
                <p class="help" id="mod-vacio" style="display:none;margin:0">Ningún modelo coincide.</p>
            @endif
            <div class="mod-rejilla">
                @foreach ($modelos as $m)
                    @php
                        $estadoFiltro = $m->estado === \App\Models\PanalModelo::ERROR || $m->pendiente() ? 'problema' : 'listo';
                    @endphp
                    <div class="mod-tarjeta" data-modelo="{{ $m->id }}"
                         data-nombre="{{ mb_strtolower($m->nombre) }}" data-fecha="{{ $m->created_at->timestamp }}" data-bytes="{{ (int) $m->tamano_bytes }}"
                         data-tri="{{ (int) $m->triangulos }}" data-usos="{{ (int) $m->usos_count }}" data-situacion="{{ $estadoFiltro }}"
                         data-avisos="{{ $m->listo() ? count($m->listaDeAvisos()) : 0 }}">
                        @if ($m->listo())
                            <model-viewer data-src="{{ route('panal.modelos.archivo', ['modelo' => $m->id, 'v' => substr($m->huella, 0, 8)]) }}"
                                          camera-controls auto-rotate loading="lazy" alt="{{ $m->nombre }}"></model-viewer>
                        @else
                            <div class="mod-estado mod-estado-{{ $m->estado }}" role="status">
                                @if ($m->estado === \App\Models\PanalModelo::ERROR)
                                    <span aria-hidden="true">⚠</span> No se pudo convertir
                                @elseif ($m->estado === \App\Models\PanalModelo::CONVIRTIENDO)
                                    <span class="mod-giro" aria-hidden="true"></span> Convirtiendo a .glb…
                                @else
                                    <span class="mod-giro" aria-hidden="true"></span> En cola para convertir
                                @endif
                            </div>
                        @endif
                        @if ($m->reconvirtiendo)
                            <div class="mod-estado mod-estado-reconvirtiendo" role="status" style="min-height:0;padding:.4rem .6rem">
                                <span class="mod-giro" aria-hidden="true"></span> Aplicando los archivos nuevos… (mientras tanto sigue la versión anterior)
                            </div>
                        @endif
                        <strong>{{ $m->nombre }}</strong>
                        <span class="help" style="margin:0">
                            @if ($m->listo())
                                {{ number_format($m->triangulos, 0, ',', '.') }} triángulos · {{ $m->tamanoLegible() }}
                            @else
                                {{ $m->archivo_nombre }}
                            @endif
                            @if ($m->convertido() && $m->listo()) · convertido de .{{ $m->formato_origen }} @endif
                            @if ($m->user) · {{ $m->user->name }} @endif
                        </span>
                        @if ($m->estado === \App\Models\PanalModelo::ERROR)
                            <div class="msg error" role="alert" style="margin:0">{{ $m->motivo }}</div>
                        @endif
                        @if ($m->listo() && filled($m->motivo))
                            <div class="msg error" role="alert" style="margin:0">No se pudieron aplicar los archivos nuevos (sigue la versión anterior): {{ $m->motivo }}</div>
                        @endif
                        @if ($m->listo() && $m->listaDeAvisos() !== [])
                            <details class="mod-avisos">
                                <summary>⚠ {{ count($m->listaDeAvisos()) === 1 ? '1 advertencia' : count($m->listaDeAvisos()) . ' advertencias' }}</summary>
                                <ul>
                                    @foreach ($m->listaDeAvisos() as $aviso)
                                        <li>{{ $aviso }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        @if ($m->listo())
                            <span>
                                @if ($m->usos_count > 0)
                                    <span class="mod-etiqueta" style="color:var(--ok);border-color:var(--ok)">En {{ $m->usos_count }} {{ $m->usos_count === 1 ? 'objeto' : 'objetos' }} de escenarios</span>
                                @else
                                    <span class="mod-etiqueta">Sin usar</span>
                                @endif
                            </span>
                        @endif
                        @if ($m->aceptaTexturas())
                            <details class="mod-texturas" data-texturas="{{ route('panal.modelos.texturas', $m->id) }}">
                                <summary>＋ Añadir texturas o archivos</summary>
                                <p class="help" style="margin:.3rem 0">
                                    Elige las imágenes (y el .mtl o .bin si faltan) o la carpeta donde están. Se juntan con el archivo original y el modelo se convierte de nuevo; el escenario donde ya está no cambia hasta que termine.
                                </p>
                                <input type="file" multiple data-tx-archivos aria-label="Archivos que faltan">
                                <button type="button" class="secundario" data-tx-carpeta>📁 Elegir carpeta</button>
                                <input type="file" webkitdirectory multiple hidden data-tx-carpeta-input>
                                <span class="help" data-tx-info></span>
                                <div class="msg error" role="alert" data-tx-error style="display:none"></div>
                                <button type="button" data-tx-enviar disabled>Añadir y convertir de nuevo</button>
                            </details>
                        @endif
                        <details>
                            <summary>Renombrar</summary>
                            <form method="POST" action="{{ route('panal.modelos.renombrar', $m->id) }}">
                                @csrf @method('PATCH')
                                <input name="nombre" value="{{ $m->nombre }}" maxlength="120" required aria-label="Nuevo nombre">
                                <button type="submit">Guardar</button>
                            </form>
                        </details>
                        <div class="panal-acciones">
                            @if ($m->estado === \App\Models\PanalModelo::ERROR && filled($m->ruta_original))
                                <form method="POST" action="{{ route('panal.modelos.reintentar', $m->id) }}">
                                    @csrf
                                    <button type="submit">↻ Reintentar</button>
                                </form>
                            @endif
                            @php
                                $enEscenarios = $m->usos->map(fn ($u) => $u->tema?->nombre)->filter()->unique()->values();
                                $avisoBorrar = 'No se puede deshacer.';
                                if ($enEscenarios->isNotEmpty()) {
                                    $avisoBorrar = 'Está puesto en ' . ($enEscenarios->count() > 1 ? 'los escenarios ' : 'el escenario ')
                                        . $enEscenarios->map(fn ($n) => '«' . $n . '»')->join(', ', ' y ')
                                        . '. Al borrarlo, esos objetos volverán a su modelo de siempre.' . "\n\n" . $avisoBorrar;
                                }
                            @endphp
                            <form method="POST" action="{{ route('panal.modelos.destroy', $m->id) }}"
                                  data-confirmar="{{ $avisoBorrar }}" data-confirmar-titulo="¿Borrar el modelo «{{ $m->nombre }}»?" data-confirmar-ok="Borrar" data-peligro>
                                @csrf @method('DELETE')
                                <button type="submit" title="Borrar el modelo">🗑 Borrar</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div id="tab-temas" role="tabpanel" aria-labelledby="pestana-temas" hidden>
    @php
        // Cómo se ve cada objeto en la página (el juego usa el rol; esto es solo para reconocerlo).
        $iconos = ['normal' => '🐝', 'larga' => '🐝', 'bonus' => '⭐', 'vida' => '❤️', 'espina' => '🌵', 'bomba' => '💣'];
        $notas = [
            'normal' => 'La abeja de cada golpe',
            'larga'  => 'Se mantiene presionada (su estela no cambia)',
            'bonus'  => 'Da puntos extra (conserva su halo)',
            'vida'   => 'Devuelve vida (conserva su halo)',
            'espina' => 'No se debe tocar',
            'bomba'  => 'Hay que esquivarla',
        ];
    @endphp
    {{-- Vista 1: la lista de escenarios. Al abrir uno se esconde y aparece su editor (vista 2). --}}
    <div id="temas-lista">
    <div class="panel">
        <h2 style="margin-top:0">Escenarios personalizados</h2>
        <ol class="tema-pasos">
            <li><strong>Crea un escenario</strong> y ponle nombre.</li>
            <li>En cada objeto, <strong>elige un modelo</strong>. Los que dejes «De siempre» no cambian.</li>
            <li><strong>Guarda.</strong> En las gafas, el jugador descarga el escenario y lo elige en el menú.</li>
        </ol>
        <p class="help" style="margin:.2rem 0 .8rem">
            El tamaño es automático: cada modelo se ajusta al tamaño del objeto que reemplaza. Con «Ajustar» puedes girarlo, hacer que dé vueltas o pintarlo del color del carril.
        </p>
        <form method="POST" action="{{ route('panal.temas.store') }}" class="panal-filtros" style="margin:0">
            @csrf
            <input name="nombre" maxlength="80" required placeholder="Nombre del escenario nuevo (ej.: Fútbol)" aria-label="Nombre del escenario nuevo">
            <button type="submit">＋ Crear escenario</button>
        </form>
        @if ($modelosListos->isEmpty())
            <p class="help" style="margin:.6rem 0 0">Para armar un escenario, primero <a href="#modelos" data-ir="modelos">sube algún modelo</a>.</p>
        @endif
    </div>

    <div class="panel">
        <h2 style="margin-top:0">Tus escenarios <small class="help">{{ $temas->count() }}</small></h2>
        @if ($temas->count() >= 2)
            <div class="panal-filtros" id="tem-filtros">
                <input id="tem-q" type="search" placeholder="Buscar escenario por nombre" aria-label="Buscar escenarios">
                <select id="tem-filtro" aria-label="Filtrar escenarios">
                    <option value="todos">Todos</option>
                    <option value="juego">En el juego</option>
                    <option value="oculto">Ocultos</option>
                    <option value="vacio">Sin objetos cambiados</option>
                </select>
                <select id="tem-orden" aria-label="Ordenar escenarios">
                    <option value="nombre">Nombre (A–Z)</option>
                    <option value="creado">Más recientes primero</option>
                    <option value="modificado">Modificados hace poco</option>
                    <option value="descargas">Más descargados primero</option>
                </select>
            </div>
            {{-- Acciones en grupo: se marcan filas y se aplican a todas (las casillas pertenecen a este formulario). --}}
            <form method="POST" action="{{ route('panal.temas.lote') }}" id="tem-lote" class="tem-lote">
                @csrf
                <input type="hidden" name="accion" value="">
                <label class="tem-todos"><input type="checkbox" id="tem-todos"> Marcar todos</label>
                <span class="help" id="tem-cuenta" style="margin:0" role="status"></span>
                <button type="button" class="secundario" data-lote="mostrar">👁 Mostrar</button>
                <button type="button" class="secundario" data-lote="ocultar">🙈 Ocultar</button>
                <button type="button" class="secundario peligro" data-lote="borrar">🗑 Borrar</button>
            </form>
        @endif
        <div id="tem-filas">
        @forelse ($temas as $tema)
            @php
                $cambia = collect($roles)->only($tema->objetos->pluck('rol'))->values();
                $situacion = $tema->oculto ? 'oculto' : ($cambia->isEmpty() ? 'vacio' : 'juego');
                $estado = $tema->oculto ? ['Oculto en el juego', 'panal-oculta'] : ($cambia->isEmpty() ? ['Aún no cambia nada', 'panal-oculta'] : ['Disponible en el juego', 'panal-listo']);
            @endphp
            <div class="tema-item" data-nombre="{{ mb_strtolower($tema->nombre) }}" data-situacion="{{ $situacion }}"
                 data-creado="{{ $tema->created_at->timestamp }}" data-modificado="{{ $tema->updated_at->timestamp }}" data-descargas="{{ (int) $tema->descargas }}">
                @if ($temas->count() >= 2)
                    <input type="checkbox" class="tem-marca" value="{{ $tema->id }}" data-nombre-real="{{ $tema->nombre }}" aria-label="Marcar «{{ $tema->nombre }}»">
                @endif
                <div class="tema-item-datos">
                    <strong>{{ $tema->nombre }}</strong>
                    <span class="help" style="margin:0">{{ $cambia->isEmpty() ? 'Todavía no cambia ningún objeto' : 'Cambia: ' . $cambia->join(', ', ' y ') }}</span>
                    <span class="help" style="margin:0">
                        Modificado {{ $tema->updated_at->diffForHumans() }} ·
                        @if ($tema->descargas > 0)
                            Descargado por las gafas {{ $tema->descargas }} {{ $tema->descargas === 1 ? 'vez' : 'veces' }}, la última {{ $tema->ultima_descarga?->diffForHumans() }}
                        @else
                            Ninguna gafa lo ha descargado todavía
                        @endif
                    </span>
                </div>
                <span class="panal-estado {{ $estado[1] }}">{{ $estado[0] }}</span>
                <div class="panal-acciones" style="margin:0">
                    <form method="POST" action="{{ route('panal.temas.visibilidad', $tema->id) }}">
                        @csrf
                        <input type="hidden" name="desde" value="lista">
                        <button type="submit" class="secundario" title="{{ $tema->oculto ? 'Vuelve a aparecer en el juego' : 'Deja de aparecer en el juego, sin borrarlo' }}">{{ $tema->oculto ? '👁 Mostrar' : '🙈 Ocultar' }}</button>
                    </form>
                    <form method="POST" action="{{ route('panal.temas.duplicar', $tema->id) }}">
                        @csrf
                        <button type="submit" class="secundario" title="Hace una copia (oculta en el juego) para probar variaciones">⧉ Duplicar</button>
                    </form>
                    <form method="POST" action="{{ route('panal.temas.destroy', $tema->id) }}"
                          data-confirmar="Los modelos no se borran, solo este escenario." data-confirmar-titulo="¿Borrar el escenario «{{ $tema->nombre }}»?" data-confirmar-ok="Borrar escenario" data-peligro>
                        @csrf @method('DELETE')
                        <button type="submit" class="secundario peligro" title="Borrar el escenario">🗑 Borrar</button>
                    </form>
                    <a href="#tema-{{ $tema->id }}" class="boton" data-abrir-tema="{{ $tema->id }}">Abrir escenario →</a>
                </div>
            </div>
        @empty
            <p class="help" style="margin:0">Todavía no hay escenarios. Crea uno arriba.</p>
        @endforelse
        </div>
        <p class="help" id="tem-vacio" style="display:none;margin:0">Ningún escenario coincide.</p>
    </div>
    </div>

    {{-- Vista 2: el editor de un escenario (uno a la vez). --}}
    @foreach ($temas as $tema)
        @php
            $porRol = $tema->objetos->keyBy('rol');
            $estado = $tema->oculto ? ['Oculto en el juego', 'panal-oculta'] : ($tema->objetos->isEmpty() ? ['Aún no cambia nada', 'panal-oculta'] : ['Disponible en el juego', 'panal-listo']);
        @endphp
        <div class="panel tema-pista" id="tema-{{ $tema->id }}" data-tema-pista hidden>
            <p style="margin:0 0 .8rem"><a href="#temas" data-volver-temas>← Todos los escenarios</a></p>
            <form method="POST" action="{{ route('panal.temas.guardar', $tema->id) }}" data-tema-form>
                @csrf @method('PUT')
                <div class="tema-cabeza">
                    <label class="tema-nombre">
                        <span class="help">Nombre del escenario</span>
                        <input name="nombre" value="{{ $tema->nombre }}" maxlength="80" required>
                    </label>
                    <span class="panal-estado {{ $estado[1] }}">{{ $estado[0] }}</span>
                </div>

                <div class="tema-objetos">
                    @foreach ($roles as $rol => $etiqueta)
                        @php $o = $porRol->get($rol); $campo = "objetos[$rol]"; @endphp
                        <div class="tema-objeto" data-rol="{{ $rol }}">
                            <div class="tema-objeto-cabeza">
                                <span class="tema-icono" aria-hidden="true">{{ $iconos[$rol] }}</span>
                                <span><strong>{{ $etiqueta }}</strong><small>{{ $notas[$rol] }}</small></span>
                            </div>
                            <div class="tema-vista">
                                <model-viewer data-vista camera-controls disable-zoom interaction-prompt="none" alt="{{ $etiqueta }}"></model-viewer>
                                <div class="tema-defecto" data-defecto>
                                    <span aria-hidden="true">{{ $iconos[$rol] }}</span>
                                    <small>De siempre</small>
                                </div>
                            </div>
                            <select name="{{ $campo }}[modelo]" data-campo="modelo" aria-label="Modelo para {{ $etiqueta }}">
                                <option value="">De siempre</option>
                                @foreach ($modelosListos as $m)
                                    <option value="{{ $m->id }}" data-url="{{ route('panal.modelos.archivo', ['modelo' => $m->id, 'v' => substr($m->huella, 0, 8)]) }}"
                                            @selected($o && $o->panal_modelo_id === $m->id)>{{ $m->nombre }}</option>
                                @endforeach
                            </select>
                            <div class="tema-acciones">
                                <button type="button" class="secundario" data-ajustar>⚙ Ajustar</button>
                                <span class="tema-resumen" data-resumen></span>
                            </div>
                            {{-- Los ajustes viajan en campos ocultos; se cambian en la ventana «Ajustar». --}}
                            <input type="hidden" name="{{ $campo }}[escala]" data-campo="escala" value="{{ $o ? $o->escala + 0 : 1 }}">
                            <input type="hidden" name="{{ $campo }}[rot_x]" data-campo="rot_x" value="{{ $o ? $o->rot_x + 0 : 0 }}">
                            <input type="hidden" name="{{ $campo }}[rot_y]" data-campo="rot_y" value="{{ $o ? $o->rot_y + 0 : 0 }}">
                            <input type="hidden" name="{{ $campo }}[rot_z]" data-campo="rot_z" value="{{ $o ? $o->rot_z + 0 : 0 }}">
                            <input type="hidden" name="{{ $campo }}[altura]" data-campo="altura" value="{{ $o ? $o->altura + 0 : 0 }}">
                            <input type="hidden" name="{{ $campo }}[girar]" data-campo="girar" value="{{ $o ? $o->girar + 0 : 0 }}">
                            <input type="hidden" name="{{ $campo }}[tenir]" data-campo="tenir" value="{{ $o && $o->tenir ? 1 : 0 }}">
                        </div>
                    @endforeach
                </div>

                <div class="tema-pie">
                    <button type="submit" class="tema-guardar">💾 Guardar escenario</button>
                    <span class="help" data-sin-guardar hidden>Tienes cambios sin guardar.</span>
                </div>
            </form>
            <div class="panal-acciones tema-extra">
                <form method="POST" action="{{ route('panal.temas.visibilidad', $tema->id) }}">
                    @csrf
                    <button type="submit" class="secundario">{{ $tema->oculto ? '👁 Mostrar en el juego' : '🙈 Ocultar del juego' }}</button>
                </form>
                <form method="POST" action="{{ route('panal.temas.destroy', $tema->id) }}"
                      data-confirmar="Los modelos no se borran, solo este escenario." data-confirmar-titulo="¿Borrar el escenario «{{ $tema->nombre }}»?" data-confirmar-ok="Borrar escenario" data-peligro>
                    @csrf @method('DELETE')
                    <button type="submit" class="secundario peligro">🗑 Borrar escenario</button>
                </form>
            </div>
        </div>
    @endforeach

    {{-- Ventana para ajustar un objeto del escenario, con vista previa grande. Una sola para toda la página. --}}
    <dialog id="tema-ajustes" aria-labelledby="aj-titulo">
        <form method="dialog" class="aj-cuerpo">
            <h2 id="aj-titulo" style="margin:0">Ajustar</h2>
            <div class="aj-columnas">
                <model-viewer id="aj-vista" camera-controls auto-rotate-delay="0" shadow-intensity="0.6" alt="Vista previa"></model-viewer>
                <div class="aj-controles">
                    <fieldset>
                        <legend>Orientación</legend>
                        <p class="help" style="margin:0 0 .3rem">Si el modelo sale acostado o de espaldas, gíralo aquí.</p>
                        <div class="aj-giros">
                            <span>Adelante / atrás</span><button type="button" data-girar="rot_x:-90">↶ 90°</button><button type="button" data-girar="rot_x:90">↷ 90°</button><output data-ver="rot_x"></output>
                            <span>Izquierda / derecha</span><button type="button" data-girar="rot_y:-90">↶ 90°</button><button type="button" data-girar="rot_y:90">↷ 90°</button><output data-ver="rot_y"></output>
                            <span>Ladear</span><button type="button" data-girar="rot_z:-90">↶ 90°</button><button type="button" data-girar="rot_z:90">↷ 90°</button><output data-ver="rot_z"></output>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend>Movimiento</legend>
                        <label class="aj-check"><input type="checkbox" id="aj-gira"> Que dé vueltas</label>
                        <label class="aj-rango" id="aj-vel-caja">Velocidad <input type="range" id="aj-vel" min="30" max="360" step="30"><output id="aj-vel-ver"></output></label>
                    </fieldset>
                    <fieldset>
                        <legend>Color</legend>
                        <label class="aj-check"><input type="checkbox" id="aj-tenir"> Pintarlo del color del carril</label>
                        <p class="help" style="margin:.2rem 0 0">Las abejas siempre llevan un aro del color del carril; esto pinta además el modelo.</p>
                    </fieldset>
                    <details>
                        <summary>Más ajustes</summary>
                        <label class="aj-rango">Tamaño <input type="range" id="aj-escala" min="0.5" max="1.5" step="0.05"><output id="aj-escala-ver"></output></label>
                        <p class="help" style="margin:0 0 .4rem">100 % = igual de grande que el objeto original.</p>
                        <label class="aj-rango">Altura <input type="range" id="aj-altura" min="-0.1" max="0.1" step="0.01"><output id="aj-altura-ver"></output></label>
                    </details>
                </div>
            </div>
            <div class="panal-acciones" style="justify-content:space-between">
                <button type="button" class="secundario" id="aj-restablecer">Restablecer</button>
                <button type="submit" id="aj-listo">Listo</button>
            </div>
        </form>
    </dialog>
</div>
