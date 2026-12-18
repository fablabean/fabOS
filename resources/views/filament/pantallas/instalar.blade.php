<x-filament-panels::page>
    @if (! $versiones)
        <x-filament::section heading="Falta compilar el programa">
            <p>No hay firmware en <code>public/firmware/pantalla</code>. Se genera con
                <code>herramientas/pantalla-epaper/compilar.sh</code> (ahí está el comando).</p>
        </x-filament::section>
    @else
        <x-filament::section heading="Conecta la pantalla por USB">
            {{-- wire:ignore: pedir la clave no debe borrar lo escrito ni el avance. --}}
            <div wire:ignore style="display:grid;gap:1rem;max-width:32rem"
                 x-data="{ modulo: null, versiones: @js($versiones), version: @js((collect($versiones)->firstWhere('estable', true) ?? $versiones[0])['version']),
                     get elegida() { return this.versiones.find((v) => v.version === this.version) },
                     red: @js($wifi[0]), claveWifi: @js($wifi[1]), estado: '', error: '', ocupado: false,
                     async correr(configurar) {
                         this.error = '';
                         if (! navigator.serial) { this.error = 'Este navegador no puede usar el puerto USB. Usa Chrome o Edge, en https o en localhost.'; return; }
                         if (configurar && ! this.red.trim()) { this.error = 'Escribe el nombre de la red wifi.'; return; }
                         if (configurar && @js($daClave) && ! confirm('Se genera una clave nueva: la anterior de esta pantalla deja de servir. ¿Seguir?')) return;
                         this.ocupado = true;
                         try {
                             await this.modulo.instalar({
                                 manifiesto: this.elegida,
                                 base: @js(asset('firmware/pantalla')) + '/' + this.version,
                                 red: configurar ? this.red.trim() : '',
                                 claveWifi: this.claveWifi,
                                 pedirClave: @js($daClave) ? () => $wire.claveNueva() : null,
                                 decir: (t) => this.estado = t,
                             });
                         } catch (e) { this.error = e.message; this.estado = ''; }
                         this.ocupado = false;
                     } }"
                 x-init="modulo = await import(@js(asset('js/pantalla/instalador.js')))">
                <label>Versión
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model="version" x-bind:disabled="ocupado">
                            @foreach ($versiones as $v)
                                <option value="{{ $v['version'] }}">{{ \App\Models\Iot\Pantalla::nombreDeFirmware($v['version']) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <ul style="list-style:disc;padding-left:1.25rem;font-size:.85rem">
                    <template x-for="cambio in elegida.cambios"><li x-text="cambio"></li></template>
                </ul>

                <p>Funciona en Chrome o Edge: al pulsar, elige el puerto «USB-SERIAL CH340».</p>

                @unless ($daClave)
                    <p><strong>Aquí no se escribe la clave.</strong> La pantalla solo habla con
                        {{ \App\Filament\Resources\Pantallas\Pages\InstalarPantalla::SERVIDOR_DEL_FIRMWARE }}: para dejarla
                        funcionando, haz la instalación desde el panel de ese sitio. «Instalar y configurar» aquí
                        le borra la clave que tenga.</p>
                @endunless

                <label>Red wifi (2,4 GHz)
                    <x-filament::input.wrapper><x-filament::input type="text" x-model="red" maxlength="32" autocomplete="off" /></x-filament::input.wrapper>
                </label>
                <label>Clave del wifi
                    <x-filament::input.wrapper><x-filament::input type="password" x-model="claveWifi" maxlength="64" autocomplete="off" /></x-filament::input.wrapper>
                </label>

                <div style="display:flex;gap:.75rem;flex-wrap:wrap">
                    <x-filament::button x-on:click="correr(true)" x-bind:disabled="ocupado || ! modulo">Instalar y configurar</x-filament::button>
                    <x-filament::button color="gray" x-on:click="correr(false)" x-bind:disabled="ocupado || ! modulo">Solo actualizar el programa</x-filament::button>
                </div>

                <p x-text="estado" role="status"></p>
                <p x-text="error" role="alert" style="color:#dc2626"></p>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
