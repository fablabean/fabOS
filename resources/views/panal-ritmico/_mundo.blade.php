{{--
    Sección «Modelos del mundo»: los .glb que reemplazan a los objetos de la pista (pestaña
    «Modelos») y los temas que los agrupan (pestaña «Temas»). La vista previa usa
    <model-viewer>, que se carga solo cuando se abre esta sección (ver el script de index).
--}}
<div id="tab-modelos" role="tabpanel" aria-labelledby="pestana-modelos" hidden>
    <div class="panel">
        <h2 style="margin-top:0">Subir un modelo</h2>
        <p class="help">
            Un archivo <strong>.glb</strong> (glTF binario) con todo dentro: texturas PNG o JPG y sin compresión Draco.
            Máximo {{ $modelosMaxMb }} MB y {{ number_format($modelosMaxTri, 0, ',', '.') }} triángulos: el objeto se repite muchas veces en la pista y el Quest lo nota.
            No importa su tamaño ni su posición: el juego lo ajusta al tamaño del objeto que reemplaza.
        </p>
        <label class="panal-zona" id="mod-zona" for="mod-archivo">
            <strong>Arrastra aquí un modelo .glb</strong> o pulsa para elegirlo
            <div class="help" style="margin:.3rem 0 0">En Blender: Archivo → Exportar → glTF 2.0, formato «glTF Binary (.glb)».</div>
            <input id="mod-archivo" type="file" accept=".glb,model/gltf-binary">
        </label>
        <div class="mod-elegido" id="mod-elegido" hidden>
            <model-viewer id="mod-previa" camera-controls auto-rotate shadow-intensity="0.6" alt="Vista previa del modelo elegido"></model-viewer>
            <div class="campos">
                <label>Nombre <input id="mod-nombre" maxlength="120" placeholder="Ej.: Balón de fútbol"></label>
                <span class="help" id="mod-info"></span>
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

    <div class="panel">
        <h2 style="margin-top:0">Modelos <small class="help">{{ $modelos->count() }}</small></h2>
        @if ($modelos->isEmpty())
            <p class="help" style="margin:0">Todavía no hay modelos. Sube el primero arriba.</p>
        @else
            <div class="mod-rejilla">
                @foreach ($modelos as $m)
                    <div class="mod-tarjeta">
                        <model-viewer data-src="{{ route('panal.modelos.archivo', ['modelo' => $m->id, 'v' => substr($m->huella, 0, 8)]) }}"
                                      camera-controls auto-rotate loading="lazy" alt="{{ $m->nombre }}"></model-viewer>
                        <strong>{{ $m->nombre }}</strong>
                        <span class="help" style="margin:0">
                            {{ number_format($m->triangulos, 0, ',', '.') }} triángulos · {{ $m->tamanoLegible() }}
                            @if ($m->user) · {{ $m->user->name }} @endif
                        </span>
                        <span>
                            @if ($m->usos_count > 0)
                                <span class="mod-etiqueta" style="color:var(--ok);border-color:var(--ok)">En {{ $m->usos_count }} {{ $m->usos_count === 1 ? 'objeto' : 'objetos' }} de temas</span>
                            @else
                                <span class="mod-etiqueta">Sin usar</span>
                            @endif
                        </span>
                        <details>
                            <summary>Renombrar</summary>
                            <form method="POST" action="{{ route('panal.modelos.renombrar', $m->id) }}">
                                @csrf @method('PATCH')
                                <input name="nombre" value="{{ $m->nombre }}" maxlength="120" required aria-label="Nuevo nombre">
                                <button type="submit">Guardar</button>
                            </form>
                        </details>
                        <div class="panal-acciones">
                            <form method="POST" action="{{ route('panal.modelos.destroy', $m->id) }}"
                                  onsubmit="return confirm(@js('¿Borrar el modelo «' . $m->nombre . '»? No se puede deshacer.'))">
                                @csrf @method('DELETE')
                                <button type="submit" @disabled($m->usos_count > 0)
                                        title="{{ $m->usos_count > 0 ? 'Está en uso: quítalo de sus temas antes de borrarlo' : 'Borrar el modelo' }}">🗑 Borrar</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div id="tab-temas" role="tabpanel" aria-labelledby="pestana-temas" hidden>
    <div class="panel">
        <h2 style="margin-top:0">Temas de pista</h2>
        <p class="help">
            Un tema dice qué modelo reemplaza a cada objeto de la pista. Los que dejes en «el de siempre» no cambian.
            Las abejas conservan su aro del color del carril para que se sepa a qué carril van; con «Teñir» el modelo además toma ese color.
            El juego solo muestra los temas que no estén ocultos y que cambien al menos un objeto.
        </p>
        <form method="POST" action="{{ route('panal.temas.store') }}" class="panal-filtros" style="margin:0">
            @csrf
            <input name="nombre" maxlength="80" required placeholder="Nombre del tema nuevo (ej.: Fútbol)" aria-label="Nombre del tema nuevo">
            <button type="submit">＋ Crear tema</button>
        </form>
        @if ($modelos->isEmpty())
            <p class="help" style="margin:.6rem 0 0">Para armar un tema, primero <a href="#modelos" data-ir="modelos">sube algún modelo</a>.</p>
        @endif
    </div>

    @forelse ($temas as $tema)
        @php
            $porRol = $tema->objetos->keyBy('rol');
            $estado = $tema->oculto ? ['Oculto', 'panal-oculta'] : ($tema->objetos->isEmpty() ? ['Sin objetos: no sale en el juego', 'panal-oculta'] : ['En el juego', 'panal-listo']);
        @endphp
        <div class="panel" id="tema-{{ $tema->id }}" data-tema>
            <form method="POST" action="{{ route('panal.temas.guardar', $tema->id) }}">
                @csrf @method('PUT')
                <div class="tema-cabeza">
                    <input name="nombre" value="{{ $tema->nombre }}" maxlength="80" required aria-label="Nombre del tema">
                    <span class="panal-estado {{ $estado[1] }}">{{ $estado[0] }}</span>
                </div>
                <div class="tema-cuerpo">
                    <div class="tema-objetos">
                        @foreach ($roles as $rol => $etiqueta)
                            @php $o = $porRol->get($rol); $campo = "objetos[$rol]"; @endphp
                            <fieldset class="tema-objeto" data-rol="{{ $rol }}">
                                <legend>{{ $etiqueta }}</legend>
                                <div class="tema-fila">
                                    <select name="{{ $campo }}[modelo]" data-campo="modelo" aria-label="Modelo para {{ $etiqueta }}">
                                        <option value="">— el de siempre —</option>
                                        @foreach ($modelos as $m)
                                            <option value="{{ $m->id }}" data-url="{{ route('panal.modelos.archivo', ['modelo' => $m->id, 'v' => substr($m->huella, 0, 8)]) }}"
                                                    @selected($o && $o->panal_modelo_id === $m->id)>{{ $m->nombre }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" data-ver title="Ver en la vista previa">👁</button>
                                </div>
                                <div class="tema-ajustes">
                                    <label title="Multiplica el tamaño del objeto original">Escala<input type="number" name="{{ $campo }}[escala]" data-campo="escala" step="0.05" min="0.05" max="10" value="{{ $o ? $o->escala + 0 : 1 }}"></label>
                                    <label title="Sube o baja el modelo, en metros">Altura<input type="number" name="{{ $campo }}[altura]" data-campo="altura" step="0.05" min="-2" max="2" value="{{ $o ? $o->altura + 0 : 0 }}"></label>
                                    <label title="Gira sin parar, en grados por segundo (0 = quieto)">Girar °/s<input type="number" name="{{ $campo }}[girar]" data-campo="girar" step="10" min="-720" max="720" value="{{ $o ? $o->girar + 0 : 0 }}"></label>
                                    <label title="Giro fijo en grados">Rot. X<input type="number" name="{{ $campo }}[rot_x]" data-campo="rot_x" step="15" min="-360" max="360" value="{{ $o ? $o->rot_x + 0 : 0 }}"></label>
                                    <label title="Giro fijo en grados">Rot. Y<input type="number" name="{{ $campo }}[rot_y]" data-campo="rot_y" step="15" min="-360" max="360" value="{{ $o ? $o->rot_y + 0 : 0 }}"></label>
                                    <label title="Giro fijo en grados">Rot. Z<input type="number" name="{{ $campo }}[rot_z]" data-campo="rot_z" step="15" min="-360" max="360" value="{{ $o ? $o->rot_z + 0 : 0 }}"></label>
                                </div>
                                <label class="tema-tenir">
                                    <input type="hidden" name="{{ $campo }}[tenir]" value="0">
                                    <input type="checkbox" name="{{ $campo }}[tenir]" data-campo="tenir" value="1" @checked($o && $o->tenir)>
                                    Teñir del color del carril
                                </label>
                            </fieldset>
                        @endforeach
                    </div>
                    <div class="tema-previa">
                        <model-viewer data-previa camera-controls shadow-intensity="0.6" alt="Vista previa del objeto elegido"></model-viewer>
                        <p class="help" data-previa-texto style="margin:.3rem 0 0">Elige un modelo o pulsa 👁 en un objeto para verlo con su rotación.</p>
                    </div>
                </div>
                <p style="margin:.8rem 0 0"><button type="submit">💾 Guardar tema</button></p>
            </form>
            <div class="panal-acciones" style="margin-top:.6rem">
                <form method="POST" action="{{ route('panal.temas.visibilidad', $tema->id) }}">
                    @csrf
                    <button type="submit">{{ $tema->oculto ? '👁 Mostrar en el juego' : '🙈 Ocultar del juego' }}</button>
                </form>
                <form method="POST" action="{{ route('panal.temas.destroy', $tema->id) }}"
                      onsubmit="return confirm(@js('¿Borrar el tema «' . $tema->nombre . '»? Los modelos no se borran.'))">
                    @csrf @method('DELETE')
                    <button type="submit">🗑 Borrar tema</button>
                </form>
            </div>
        </div>
    @empty
        <div class="panel"><p class="help" style="margin:0">Todavía no hay temas. Crea uno arriba.</p></div>
    @endforelse
</div>
