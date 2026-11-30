<?php

namespace App\Services\Personas;

use App\Mail\PlantillaMail;
use App\Models\InternshipApplication;
use App\Models\InternshipCall;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Support\ResponderA;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Contarles a los postulados cómo les fue (§5).
 *
 * Un correo por grupo —aceptados, lista de espera, descartados, sin evaluar—,
 * porque a cada uno se le dice algo distinto. El texto parte de una plantilla
 * y se puede corregir en el momento: la tanda de este semestre puede necesitar
 * una fecha o un detalle que la plantilla no sabe.
 *
 * Los postulados no tienen cuenta, así que se les escribe a su correo y queda
 * en la bitácora con la postulación como referencia. De ahí sale quién ya
 * recibió el aviso, para no mandarlo dos veces sin querer.
 */
class AvisoDeConvocatoria
{
    /** La plantilla de cada grupo. */
    public const PLANTILLAS = [
        'aceptado'   => 'practicas.resultado_aceptado',
        'espera'     => 'practicas.resultado_espera',
        'descartado' => 'practicas.resultado_descartado',
        'pendiente'  => 'practicas.aviso',
    ];

    public const VARIABLES = ['nombre_pila', 'nombre', 'convocatoria', 'periodo', 'sitio', 'quien', 'laboratorio'];

    public function plantilla(string $estado): ?NotificationTemplate
    {
        return NotificationTemplate::where('key', self::PLANTILLAS[$estado] ?? '')->first();
    }

    /** @return Collection<int,InternshipApplication> */
    public function delGrupo(InternshipCall $convocatoria, string $estado): Collection
    {
        return InternshipApplication::where('call_id', $convocatoria->id)
            ->where('status', $estado)
            ->whereNotNull('email')
            ->orderBy('name')
            ->get();
    }

    /** Los del grupo que ya recibieron este aviso. @return list<int> */
    public function yaAvisados(InternshipCall $convocatoria, string $estado): array
    {
        return NotificationLog::where('key', self::PLANTILLAS[$estado] ?? '')
            ->where('reference_type', InternshipApplication::class)
            ->whereIn('reference_id', $this->delGrupo($convocatoria, $estado)->modelKeys())
            ->where('status', 'enviado')
            ->distinct()
            ->pluck('reference_id')
            ->all();
    }

    /** A quiénes les llegaría. @return Collection<int,InternshipApplication> */
    public function destinatarios(InternshipCall $convocatoria, string $estado, bool $tambienAvisados = false): Collection
    {
        $grupo = $this->delGrupo($convocatoria, $estado);

        if ($tambienAvisados) {
            return $grupo;
        }

        $ya = $this->yaAvisados($convocatoria, $estado);

        return $grupo->reject(fn (InternshipApplication $p) => in_array($p->id, $ya, true))->values();
    }

    /** @return array<string,string> */
    public function datos(InternshipCall $convocatoria, string $nombre, ?User $quien): array
    {
        return [
            'nombre'       => $nombre,
            'nombre_pila'  => (string) str($nombre)->trim()->explode(' ')->first(),
            'convocatoria' => $convocatoria->name,
            'periodo'      => (string) $convocatoria->period,
            'sitio'        => url('/'),
            'quien'        => $quien?->name ?? config('fabos.lab.name'),
            'laboratorio'  => (string) config('fabos.lab.name'),
        ];
    }

    /**
     * Cómo le llega a una persona: el asunto, el texto y el correo maquetado.
     *
     * @return array{asunto:string,cuerpo:string,html:string}
     */
    public function vistaPrevia(InternshipCall $convocatoria, string $nombre, string $asunto, string $cuerpo, ?User $quien): array
    {
        $datos = $this->datos($convocatoria, $nombre, $quien);
        $asunto = NotificationTemplate::reemplazar($asunto, $datos);
        $cuerpo = NotificationTemplate::reemplazar($cuerpo, $datos);

        return ['asunto' => $asunto, 'cuerpo' => $cuerpo, 'html' => (new PlantillaMail($asunto, $cuerpo))->render()];
    }

    /** Una prueba a quien está redactando. Nadie más la recibe ni queda como avisado. */
    public function prueba(InternshipCall $convocatoria, string $asunto, string $cuerpo, User $quien): void
    {
        $v = $this->vistaPrevia($convocatoria, $quien->name, $asunto, $cuerpo, $quien);

        Mail::to($quien->email)->send(new PlantillaMail('[Prueba] ' . $v['asunto'], $v['cuerpo'], [], ResponderA::para(null, $quien->email)));
    }

    /**
     * Manda el aviso al grupo, uno por uno.
     *
     * Un correo que falla no detiene a los demás: queda en la bitácora como
     * fallido y se cuenta, para volver a intentarlo con el mismo botón (los que
     * ya lo recibieron no se repiten).
     *
     * @return array{enviados:int,fallidos:int,omitidos:int}
     */
    public function enviar(
        InternshipCall $convocatoria,
        string $estado,
        string $asunto,
        string $cuerpo,
        ?User $quien,
        bool $tambienAvisados = false,
        bool $guardarComoPlantilla = false,
    ): array {
        if (! isset(self::PLANTILLAS[$estado])) {
            throw new PracticaException('Ese grupo no tiene aviso.');
        }

        if (blank($asunto) || blank($cuerpo)) {
            throw new PracticaException('Falta el asunto o el texto del correo.');
        }

        if ($guardarComoPlantilla && ($plantilla = $this->plantilla($estado))) {
            $plantilla->update(['subject' => $asunto, 'body' => $cuerpo]);
        }

        $clave = self::PLANTILLAS[$estado];
        $r = ['enviados' => 0, 'fallidos' => 0, 'omitidos' => 0];

        foreach ($this->destinatarios($convocatoria, $estado, $tambienAvisados) as $postulacion) {
            $datos = $this->datos($convocatoria, $postulacion->name, $quien);
            $a = NotificationTemplate::reemplazar($asunto, $datos);
            $c = NotificationTemplate::reemplazar($cuerpo, $datos);

            if (! filter_var($postulacion->email, FILTER_VALIDATE_EMAIL)) {
                $this->anotar($clave, $postulacion, 'omitido', 'El correo no es válido', $a, $c);
                $r['omitidos']++;

                continue;
            }

            try {
                Mail::to($postulacion->email)->send(new PlantillaMail(
                    $a, $c, [], ResponderA::para(null, $postulacion->email, $quien?->email ? [$quien->email => $quien->name] : []),
                ));
            } catch (\Throwable $e) {
                $this->anotar($clave, $postulacion, 'fallido', $e->getMessage(), $a, $c);
                $r['fallidos']++;

                continue;
            }

            $this->anotar($clave, $postulacion, 'enviado', null, $a, $c);
            $r['enviados']++;
        }

        return $r;
    }

    private function anotar(string $clave, InternshipApplication $postulacion, string $estado, ?string $razon, string $asunto, string $cuerpo): void
    {
        NotificationLog::create([
            'user_id'        => $postulacion->user_id,
            'key'            => $clave,
            'channel'        => 'email',
            'to'             => $postulacion->email,
            'subject'        => $asunto,
            'body'           => $cuerpo,
            'status'         => $estado,
            'reason'         => $razon,
            'reference_type' => InternshipApplication::class,
            'reference_id'   => $postulacion->id,
            'sent_at'        => $estado === 'enviado' ? now() : null,
        ]);
    }
}
