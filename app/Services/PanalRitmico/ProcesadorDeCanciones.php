<?php

namespace App\Services\PanalRitmico;

use App\Models\PanalCancion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Le pide al servicio de procesamiento el nivel de una canción.
 *
 * El servicio (Python: Demucs separa las pistas y el generador arma el nivel)
 * corre aparte, en un equipo con GPU, igual que el servidor de voz de los
 * anuncios. Recibe el audio y devuelve el nivel como JSON, con la forma del
 * generador v9: notas[], esquives[], secciones[], frases[], silencios[]...
 *
 * Mientras ese servicio no exista, `PANAL_PROCESADOR_SIMULADO=true` devuelve un
 * nivel vacío de prueba para poder ver los estados de la página.
 */
class ProcesadorDeCanciones
{
    /** Minutos que se espera al servicio: Demucs tarda. */
    private const ESPERA_SEGUNDOS = 1500;

    /**
     * @return array<string, mixed> el nivel generado
     *
     * @throws ProcesadorException si no se pudo y repetirlo no ayuda
     */
    public function procesar(PanalCancion $cancion): array
    {
        if (config('panal-ritmico.simulado')) {
            return $this->nivelDePrueba($cancion);
        }

        $url = rtrim((string) config('panal-ritmico.procesador_url'), '/');

        if ($url === '') {
            throw new ProcesadorException('El servicio de procesamiento todavía no está configurado.');
        }

        $disco = Storage::disk(config('panal-ritmico.disco'));

        if (! $disco->exists($cancion->ruta_audio)) {
            throw new ProcesadorException('El archivo de audio ya no está en el servidor.');
        }

        // Si el servicio está apagado o no responde, la excepción de conexión
        // sube tal cual: el trabajo se reintenta más tarde.
        $respuesta = Http::timeout(self::ESPERA_SEGUNDOS)
            ->attach('audio', $disco->get($cancion->ruta_audio), $cancion->archivo_nombre)
            ->post($url . '/procesar', [
                'titulo'  => $cancion->titulo,
                'artista' => (string) $cancion->artista,
            ]);

        if ($respuesta->clientError()) {
            throw new ProcesadorException(
                'El servicio no aceptó la canción: ' . ($respuesta->json('detalle') ?? $respuesta->status()),
            );
        }

        $respuesta->throw();

        $nivel = $respuesta->json();

        if (! is_array($nivel) || ! isset($nivel['notas']) || ! is_array($nivel['notas'])) {
            throw new ProcesadorException('El servicio respondió algo que no es un nivel.');
        }

        return $nivel;
    }

    /** Un nivel vacío, solo para ver el recorrido completo sin el servicio. */
    private function nivelDePrueba(PanalCancion $cancion): array
    {
        sleep(3);

        return [
            'version'   => 0,
            'simulado'  => true,
            'titulo'    => $cancion->titulo,
            'artista'   => $cancion->artista,
            'notas'     => [],
            'esquives'  => [],
            'secciones' => [],
            'frases'    => [],
            'silencios' => [],
            'reglas'    => (object) [],
        ];
    }
}
