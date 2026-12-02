<?php

namespace App\Services\Impresora;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * La multifuncional del laboratorio (HP Deskjet 4640), por la red.
 *
 * Es la ÚNICA pieza de fabOS que le habla a la impresora. La página nunca le
 * habla directo ni ejecuta comandos: pide aquí, a través de la cola, y aquí
 * solo se hacen operaciones con opciones de una lista cerrada.
 *
 * Tres idiomas, todos sobre HTTP y sin drivers:
 *  · **eSCL** (/eSCL/…): el estándar de escaneo por red (AirScan / Mopria).
 *  · **LEDM** (/DevMgmt/…): el de HP para el estado: lista, puerta abierta,
 *    sin papel, la pregunta de los cartuchos.
 *  · **IPP** (puerto 631): para imprimir. Va en la siguiente etapa.
 *
 * Probado contra la impresora real el 2026-11-25: un escaneo del vidrio a
 * 150 ppp en PDF tarda unos 13 s. Si se le pide escanear mientras imprime
 * responde «ocupado»: por eso todo pasa por una cola de un trabajo a la vez.
 */
class Multifuncional
{
    private const ESCL = 'http://schemas.hp.com/imaging/escl/2011/05/03';

    private const PWG = 'http://www.pwg.org/schemas/2010/12/sm';

    public const CACHE_ESTADO = 'impresora:estado:v2';

    public function configurada(): bool
    {
        return ConfiguracionDeLaImpresora::activa() && ConfiguracionDeLaImpresora::ip() !== null;
    }

    /**
     * Cómo está la impresora ahora mismo.
     *
     * Se guarda unos segundos: la página lo pregunta a menudo y la impresora
     * es un equipo pequeño; no hace falta despertarla en cada vuelta.
     */
    public function estado(bool $fresco = false): EstadoDeLaImpresora
    {
        if (! $this->configurada()) {
            return EstadoDeLaImpresora::sinConfigurar();
        }

        if ($fresco) {
            Cache::forget(self::CACHE_ESTADO);
        }

        // Se guarda como arreglo: el caché del sitio no revive objetos
        // (cache.serializable_classes = false), y un objeto guardado vuelve
        // como __PHP_Incomplete_Class.
        $datos = Cache::remember(self::CACHE_ESTADO, 5, fn () => $this->leerEstado()->comoArreglo());

        return is_array($datos) ? EstadoDeLaImpresora::desdeArreglo($datos) : $this->leerEstado();
    }

    private function leerEstado(): EstadoDeLaImpresora
    {
        try {
            $escaner = $this->pedir()->timeout(6)->get($this->base() . '/eSCL/ScannerStatus');
        } catch (ConnectionException) {
            return EstadoDeLaImpresora::sinConexion();
        }

        if (! $escaner->successful()) {
            return EstadoDeLaImpresora::sinConexion();
        }

        $xml = $this->xml($escaner->body());
        $estadoEscaner = (string) ($this->primero($xml, 'State') ?? '');
        $adf = (string) ($this->primero($xml, 'AdfState') ?? '');

        $avisos = [];

        try {
            $ledm = $this->pedir()->timeout(6)->get($this->base() . '/DevMgmt/ProductStatusDyn.xml');

            if ($ledm->successful()) {
                foreach ($this->todos($this->xml($ledm->body()), 'StatusCategory') as $categoria) {
                    $avisos[] = (string) $categoria;
                }
            }
        } catch (ConnectionException) {
            // El estado del escáner ya llegó; los avisos son un extra.
        }

        return new EstadoDeLaImpresora(
            conectada: true,
            escanerLibre: $estadoEscaner === 'Idle',
            alimentadorConHojas: $adf === 'ScannerAdfLoaded',
            avisos: array_values(array_unique($avisos)),
        );
    }

    /**
     * Escanea con las opciones dadas y devuelve las páginas.
     *
     * Del vidrio sale una; del alimentador, una por hoja (o un solo PDF con
     * todas, según el formato). El PNG se arma aquí a partir del JPEG: la
     * impresora solo entrega JPEG y PDF.
     *
     * @return list<array{contenido:string,mime:string,extension:string}>
     *
     * @throws ImpresoraNoDisponible
     */
    public function escanear(OpcionesDeEscaneo $op): array
    {
        if (! $this->configurada()) {
            throw new ImpresoraNoDisponible('La impresora no está configurada en fabOS. Avísale al equipo del laboratorio.');
        }

        $estado = $this->estado(fresco: true);

        if (! $estado->conectada) {
            throw new ImpresoraNoDisponible(
                'La impresora no responde. Revisa que esté prendida y conectada al Wi-Fi del laboratorio.',
                'Sin respuesta de ' . ConfiguracionDeLaImpresora::ip(),
            );
        }

        if (! $estado->escanerLibre) {
            throw new ImpresoraNoDisponible('El escáner está ocupado. Tu solicitud se intentará de nuevo en unos segundos.', 'ocupado');
        }

        if ($op->origen === 'alimentador' && ! $estado->alimentadorConHojas) {
            throw new ImpresoraNoDisponible('No hay hojas en el alimentador. Pon las hojas boca arriba en la bandeja de arriba y vuelve a intentarlo.');
        }

        [, $ancho, $alto] = OpcionesDeEscaneo::TAMANOS[$op->tamano];

        try {
            $creado = $this->pedir()->timeout(30)
                ->withBody($this->ordenDeEscaneo($op, $ancho, $alto), 'text/xml')
                ->post($this->base() . '/eSCL/ScanJobs');
        } catch (ConnectionException $e) {
            throw new ImpresoraNoDisponible('La impresora no responde. Revisa que esté prendida y en el Wi-Fi.', $e->getMessage());
        }

        if ($creado->status() === 503) {
            throw new ImpresoraNoDisponible('El escáner está ocupado. Tu solicitud se intentará de nuevo en unos segundos.', 'ocupado');
        }

        if ($creado->status() === 409) {
            throw new ImpresoraNoDisponible('La impresora no puede escanear ahora: revisa que el alimentador tenga hojas y que la tapa esté cerrada.', 'eSCL 409');
        }

        $trabajo = $creado->header('Location');

        if ($creado->status() !== 201 || $trabajo === '') {
            throw new ImpresoraNoDisponible('La impresora no aceptó el escaneo.', 'eSCL ScanJobs respondió ' . $creado->status());
        }

        if (! str_starts_with($trabajo, 'http')) {
            $trabajo = $this->base() . '/' . ltrim($trabajo, '/');
        }

        return $this->recogerPaginas($trabajo, $op);
    }

    /**
     * Pide documentos hasta que la impresora dice que no hay más (404).
     *
     * Mientras escanea, NextDocument espera o responde 503; se vuelve a
     * preguntar con calma, sin pasarse del tiempo límite.
     *
     * @return list<array{contenido:string,mime:string,extension:string}>
     */
    private function recogerPaginas(string $trabajo, OpcionesDeEscaneo $op): array
    {
        $paginas = [];
        $limite = now()->addSeconds((int) config('fabos.impresora.tiempo_limite', 300));

        while (now()->lessThan($limite)) {
            try {
                $doc = $this->pedir()->timeout(240)->get($trabajo . '/NextDocument');
            } catch (ConnectionException $e) {
                throw new ImpresoraNoDisponible('Se perdió la conexión con la impresora mientras escaneaba.', $e->getMessage());
            }

            if ($doc->status() === 404) {
                break;  // No hay más hojas.
            }

            if ($doc->status() === 503) {
                $this->esperar();

                continue;
            }

            if (! $doc->successful()) {
                throw new ImpresoraNoDisponible('La impresora interrumpió el escaneo. Revisa si hay una hoja atascada.', 'NextDocument respondió ' . $doc->status());
            }

            $paginas[] = $this->comoPagina($doc, $op);

            // Del vidrio sale una sola página; no hace falta preguntar otra vez.
            if ($op->origen === 'vidrio') {
                break;
            }
        }

        if ($paginas === []) {
            throw new ImpresoraNoDisponible('La impresora no entregó ninguna página. Intenta de nuevo.', 'Sin documentos antes del tiempo límite');
        }

        return $paginas;
    }

    /** @return array{contenido:string,mime:string,extension:string} */
    private function comoPagina(Response $doc, OpcionesDeEscaneo $op): array
    {
        $contenido = $doc->body();

        if ($op->formato === 'pdf') {
            return ['contenido' => $contenido, 'mime' => 'application/pdf', 'extension' => 'pdf'];
        }

        if ($op->formato === 'png') {
            $imagen = @imagecreatefromstring($contenido);

            if ($imagen === false) {
                throw new ImpresoraNoDisponible('La imagen escaneada llegó dañada. Intenta de nuevo.', 'JPEG ilegible');
            }

            ob_start();
            imagepng($imagen, null, 6);

            return ['contenido' => (string) ob_get_clean(), 'mime' => 'image/png', 'extension' => 'png'];
        }

        return ['contenido' => $contenido, 'mime' => 'image/jpeg', 'extension' => 'jpg'];
    }

    private function ordenDeEscaneo(OpcionesDeEscaneo $op, int $ancho, int $alto): string
    {
        $fuente = $op->origen === 'vidrio' ? 'Platen' : 'Feeder';
        $color = $op->color === 'color' ? 'RGB24' : 'Grayscale8';

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <scan:ScanSettings xmlns:scan="{$this->escl()}" xmlns:pwg="{$this->pwg()}">
              <pwg:Version>2.0</pwg:Version>
              <pwg:ScanRegions>
                <pwg:ScanRegion>
                  <pwg:ContentRegionUnits>escl:ThreeHundredthsOfInches</pwg:ContentRegionUnits>
                  <pwg:XOffset>0</pwg:XOffset>
                  <pwg:YOffset>0</pwg:YOffset>
                  <pwg:Width>{$ancho}</pwg:Width>
                  <pwg:Height>{$alto}</pwg:Height>
                </pwg:ScanRegion>
              </pwg:ScanRegions>
              <pwg:InputSource>{$fuente}</pwg:InputSource>
              <scan:ColorMode>{$color}</scan:ColorMode>
              <scan:XResolution>{$op->ppp}</scan:XResolution>
              <scan:YResolution>{$op->ppp}</scan:YResolution>
              <pwg:DocumentFormat>{$op->formatoDelEscaner()}</pwg:DocumentFormat>
            </scan:ScanSettings>
            XML;
    }

    /** Una pausa corta entre preguntas; en las pruebas no se espera. */
    protected function esperar(): void
    {
        if (! app()->runningUnitTests()) {
            sleep(2);
        }
    }

    private function pedir()
    {
        return Http::withHeaders(['User-Agent' => 'fabOS'])->connectTimeout(5);
    }

    private function base(): string
    {
        return 'http://' . ConfiguracionDeLaImpresora::ip();
    }

    private function escl(): string
    {
        return self::ESCL;
    }

    private function pwg(): string
    {
        return self::PWG;
    }

    private function xml(string $cuerpo): ?\SimpleXMLElement
    {
        $previo = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($cuerpo, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previo);

        // Comparar con false y no con `?:`: un elemento cuyos hijos van todos
        // con espacio de nombres (como los de eSCL) vale «falso» en PHP.
        return $xml === false ? null : $xml;
    }

    /** El primer elemento con ese nombre, sin importar el espacio de nombres. */
    private function primero(?\SimpleXMLElement $xml, string $nombre): ?string
    {
        $r = $this->todos($xml, $nombre);

        return $r[0] ?? null;
    }

    /** @return list<string> */
    private function todos(?\SimpleXMLElement $xml, string $nombre): array
    {
        if ($xml === null) {
            return [];
        }

        return array_map('strval', $xml->xpath("//*[local-name()='{$nombre}']") ?: []);
    }
}
