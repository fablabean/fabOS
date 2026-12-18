<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * Lo que se les dice a los postulados a prácticas cuando se decide (§5).
 *
 * Una plantilla por grupo, porque a cada uno se le cuenta algo distinto. Se
 * envían a mano desde la convocatoria, con el texto a la vista y editable, y
 * por eso son esenciales: nadie se suscribe a saber si quedó.
 *
 * Se siembran aquí y no solo en el seeder porque el despliegue migra pero no
 * siembra.
 */
return new class extends Migration
{
    private const VARIABLES = ['nombre_pila', 'nombre', 'convocatoria', 'periodo', 'sitio', 'quien', 'laboratorio'];

    public function up(): void
    {
        foreach ($this->plantillas() as $clave => $plantilla) {
            NotificationTemplate::firstOrCreate(['key' => $clave], $plantilla + [
                'channel'      => 'email',
                'is_essential' => true,
                'is_active'    => true,
                'variables'    => self::VARIABLES,
            ]);
        }
    }

    public function down(): void
    {
        NotificationTemplate::whereIn('key', array_keys($this->plantillas()))->delete();
    }

    private function plantillas(): array
    {
        return [
            'practicas.resultado_aceptado' => [
                'name'        => 'Prácticas: quedaste',
                'description' => 'A quienes se aceptaron en una convocatoria de prácticas. Se envía desde la convocatoria, con el botón «Avisar a los postulados».',
                'subject'     => '¡Quedaste! Prácticas {periodo} en el {laboratorio}',
                'body'        => <<<'TXT'
                    Hola {nombre_pila},

                    Nos alegra mucho contarte que tu postulación a {convocatoria} fue aceptada: en el periodo {periodo} haces parte del equipo de practicantes del {laboratorio}.

                    Revisamos todas las postulaciones juntas, y lo que nos contaste —lo que estudias, lo que te mueve y lo que quieres construir— encaja con lo que estamos haciendo en el laboratorio.

                    Lo que sigue:

                    • Te escribiremos para acordar la fecha de inicio y tu horario.
                    • Te llegará un correo para entrar a la plataforma del laboratorio con tu cuenta de practicante.
                    • El primer día hacemos la inducción: seguridad, máquinas y cómo trabajamos.

                    Si tienes preguntas antes, responde este correo y te contestamos.

                    ¡Nos vemos en el taller!

                    — {quien}, {laboratorio}
                    TXT,
            ],

            'practicas.resultado_espera' => [
                'name'        => 'Prácticas: lista de espera',
                'description' => 'A quienes quedaron en lista de espera en una convocatoria de prácticas.',
                'subject'     => 'Tu postulación a las prácticas {periodo}: estás en lista de espera',
                'body'        => <<<'TXT'
                    Hola {nombre_pila},

                    Gracias por postularte a {convocatoria}. Tu postulación nos gustó, y quedaste en lista de espera: los cupos de esta tanda ya están asignados, pero si alguno se libera durante el periodo {periodo}, te escribimos primero a ti.

                    Mientras tanto, nos encantaría tenerte cerca: puedes conocer los cursos y actividades del laboratorio en {sitio}

                    Si tienes preguntas, responde este correo.

                    — {quien}, {laboratorio}
                    TXT,
            ],

            'practicas.resultado_descartado' => [
                'name'        => 'Prácticas: esta vez no',
                'description' => 'A quienes no quedaron en una convocatoria de prácticas.',
                'subject'     => 'Tu postulación a las prácticas {periodo} en el {laboratorio}',
                'body'        => <<<'TXT'
                    Hola {nombre_pila},

                    Gracias por postularte a {convocatoria} y por el tiempo que le dedicaste.

                    Recibimos postulaciones muy buenas y los cupos son pocos, así que esta vez no pudimos incluirte en la tanda del periodo {periodo}. No es un juicio sobre tu talento: es cuestión de cupos y de los proyectos que tenemos en marcha ahora.

                    Nos gustaría que sigas cerca del laboratorio. Puedes tomar nuestros cursos, reservar las máquinas para tus proyectos y volver a postularte en la próxima convocatoria. Todo está en {sitio}

                    Te deseamos lo mejor en lo que sigue.

                    — {quien}, {laboratorio}
                    TXT,
            ],

            'practicas.aviso' => [
                'name'        => 'Prácticas: seguimos revisando',
                'description' => 'A quienes todavía no se han evaluado en una convocatoria de prácticas.',
                'subject'     => 'Recibimos tu postulación a {convocatoria}',
                'body'        => <<<'TXT'
                    Hola {nombre_pila},

                    Gracias por postularte a {convocatoria}. Recibimos tu postulación y la estamos revisando junto con las demás, para comparar a todos con el mismo criterio.

                    Te escribiremos con el resultado en cuanto terminemos. Si mientras tanto quieres contarnos algo más o enviarnos tu portafolio, responde este correo.

                    — {quien}, {laboratorio}
                    TXT,
            ],
        ];
    }
};
