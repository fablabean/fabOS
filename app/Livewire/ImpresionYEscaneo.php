<?php

namespace App\Livewire;

use App\Jobs\ProcesarTrabajoDeImpresion;
use App\Models\TrabajoDeImpresion;
use App\Models\User;
use App\Services\Impresora\Multifuncional;
use App\Services\Impresora\NormasDeUso;
use App\Services\Impresora\OpcionesDeEscaneo;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Impresión y escaneo: lo que ve la persona, igual en el panel y en Mi cuenta.
 *
 * Una sola pieza para los dos lados: el equipo la abre desde el menú de la
 * izquierda del panel y los estudiantes desde su cuenta, y así nunca hay dos
 * versiones con reglas distintas.
 *
 * Aquí solo se piden cosas. Lo que toca la impresora pasa por la cola
 * (ProcesarTrabajoDeImpresion) y la página pregunta cada pocos segundos cómo
 * va. Cada acción vuelve a comprobar, en el servidor, que la persona puede
 * usar la impresora: no basta con no pintar el botón.
 */
class ImpresionYEscaneo extends Component
{
    public string $pestana = 'escanear';

    // Lo que elige la persona para escanear.
    public string $origen = 'vidrio';

    public string $color = 'color';

    public int $ppp = 300;

    public string $formato = 'pdf';

    public string $tamano = 'carta';

    /** La casilla de «Leí y acepto las normas». */
    public bool $aceptoNormas = false;

    /** En el panel la página ya trae su título; en Mi cuenta lo pone el componente. */
    #[Locked]
    public bool $enPanel = false;

    public function mount(bool $enPanel = false): void
    {
        $this->persona();
        $this->enPanel = $enPanel;

        // Si quedó algo en curso, se abre donde se ve cómo va.
        if (TrabajoDeImpresion::de($this->persona())->pendientes()->exists()) {
            $this->pestana = 'mis';
        }
    }

    public function updatedOrigen(): void
    {
        // Lo que el alimentador no sabe hacer se ajusta solo, sin regañar.
        if ($this->origen === 'alimentador') {
            $this->ppp = min($this->ppp, 600);
            if ($this->tamano === 'vidrio') {
                $this->tamano = 'carta';
            }
        } elseif ($this->tamano === 'oficio') {
            $this->tamano = 'carta';
        }
    }

    public function escanear(Multifuncional $impresora): void
    {
        $persona = $this->persona();

        // Sin normas aceptadas no se escanea, aunque alguien se salte la pantalla.
        if (! NormasDeUso::lasAcepto($persona)) {
            $this->addError('escaneo', 'Antes de escanear tienes que aceptar las normas de uso de la impresora.');

            return;
        }

        try {
            $opciones = new OpcionesDeEscaneo($this->origen, $this->color, $this->ppp, $this->formato, $this->tamano);
        } catch (InvalidArgumentException $e) {
            $this->addError('escaneo', $e->getMessage());

            return;
        }

        // Se escanea estando junto a la impresora: una solicitud a la vez por persona.
        if (TrabajoDeImpresion::de($persona)->pendientes()->where('tipo', TrabajoDeImpresion::TIPO_ESCANEAR)->exists()) {
            $this->addError('escaneo', 'Ya tienes un escaneo en curso. Espera a que termine para pedir otro.');
            $this->pestana = 'mis';

            return;
        }

        if (! $impresora->configurada()) {
            $this->addError('escaneo', 'La impresora todavía no está configurada en fabOS. Avísale al equipo del laboratorio.');

            return;
        }

        $trabajo = TrabajoDeImpresion::create([
            'user_id' => $persona->id,
            'tipo' => TrabajoDeImpresion::TIPO_ESCANEAR,
            'estado' => TrabajoDeImpresion::EN_COLA,
            'opciones' => $opciones->comoArreglo(),
        ]);

        dispatch(new ProcesarTrabajoDeImpresion($trabajo->id));

        $this->pestana = 'mis';
    }

    /** «Leí y acepto»: queda la constancia con fecha, hora y desde dónde. */
    public function aceptarNormas(): void
    {
        $persona = $this->persona();

        if (! $this->aceptoNormas) {
            $this->addError('normas', 'Marca la casilla para confirmar que leíste y aceptas las normas.');

            return;
        }

        NormasDeUso::registrar($persona, request());
        $this->resetErrorBag('normas');
        $this->pestana = 'escanear';
    }

    public function cancelar(string $codigo): void
    {
        $trabajo = TrabajoDeImpresion::de($this->persona())->where('codigo', $codigo)->first();

        // Solo lo que todavía no empezó: un escaneo a medias no se puede detener desde aquí.
        if ($trabajo && in_array($trabajo->estado, [TrabajoDeImpresion::RECIBIDO, TrabajoDeImpresion::EN_COLA], true)) {
            $trabajo->update([
                'estado' => TrabajoDeImpresion::CANCELADO,
                'mensaje' => 'Cancelado por ti.',
                'terminado_at' => now(),
            ]);
        }
    }

    public function irA(string $pestana): void
    {
        if (in_array($pestana, ['escanear', 'imprimir', 'mis', 'normas'], true)) {
            $this->pestana = $pestana;
        }
    }

    public function render(Multifuncional $impresora)
    {
        $persona = $this->persona();

        $trabajos = TrabajoDeImpresion::de($persona)->latest('id')->limit(20)->get();

        return view('livewire.impresion-y-escaneo', [
            'estado' => $impresora->estado(),
            'trabajos' => $trabajos,
            'hayPendientes' => $trabajos->contains(fn (TrabajoDeImpresion $t) => ! $t->estaTerminado()),
            'normasAceptadas' => NormasDeUso::fechaDeAceptacion($persona),
            'avisos' => NormasDeUso::AVISOS,
            'responsabilidad' => NormasDeUso::RESPONSABILIDAD,
            'origenes' => OpcionesDeEscaneo::ORIGENES,
            'colores' => OpcionesDeEscaneo::COLORES,
            'resoluciones' => OpcionesDeEscaneo::RESOLUCIONES,
            'formatos' => OpcionesDeEscaneo::FORMATOS,
            'tamanos' => OpcionesDeEscaneo::TAMANOS,
        ]);
    }

    /** Quién está aquí, comprobado en cada vuelta: una cuenta desactivada se queda fuera al instante. */
    private function persona(): User
    {
        $persona = auth()->user();

        abort_unless($persona instanceof User && $persona->puedeUsarLaImpresora(), 403);

        return $persona;
    }
}
