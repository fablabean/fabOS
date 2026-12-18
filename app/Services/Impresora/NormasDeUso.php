<?php

namespace App\Services\Impresora;

use App\Models\AceptacionDeNormasDeImpresion;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Las normas de uso de la multifuncional y la responsabilidad de quien la usa.
 *
 * Nadie escanea (ni imprimirá) sin haberlas aceptado, y la aceptación queda
 * registrada con fecha, hora y desde dónde: es la constancia de que la persona
 * las leyó. Cada uso, además, queda a su nombre en trabajos_de_impresion.
 *
 * Si se cambia el texto de fondo, se sube VERSION: así todos tienen que
 * volver a aceptarlas, porque lo que aceptaron antes ya no es lo mismo.
 */
final class NormasDeUso
{
    public const VERSION = '2026-11-27';

    /** Cómo cuidar la impresora. */
    public const AVISOS = [
        'Quita grapas, clips, ganchos y notas adhesivas antes de escanear: rayan el vidrio y atascan el alimentador.',
        'En el alimentador van hasta 35 hojas sueltas, sin dobleces ni arrugas. Fotos, papel muy delgado, recibos, cartulina o documentos rotos van por el vidrio.',
        'No pongas libros pesados ni objetos sobre el vidrio, no lo presiones y cierra la tapa con suavidad.',
        'No abras la impresora, no muevas los cartuchos ni la desconectes. Si se atasca el papel o sale un aviso, detente y avísale al equipo del laboratorio.',
        'No dejes tus documentos en el vidrio ni en la bandeja al terminar: el laboratorio no responde por documentos olvidados.',
        'La impresora es para uso académico del laboratorio.',
    ];

    /** Lo que la persona asume al usarla. */
    public const RESPONSABILIDAD = [
        'Cada uso queda registrado con tu cuenta, la fecha y la hora.',
        'Si la impresora o el escáner se daña por mal uso o descuido mientras lo usas, respondes por su reparación o reposición, según el reglamento del laboratorio.',
        'Si encuentras la impresora dañada o con un aviso antes de usarla, avísale al equipo antes de empezar: así no queda a tu nombre.',
    ];

    public static function lasAcepto(User $persona): bool
    {
        return AceptacionDeNormasDeImpresion::where('user_id', $persona->id)
            ->where('version', self::VERSION)
            ->exists();
    }

    public static function fechaDeAceptacion(User $persona): ?\Illuminate\Support\Carbon
    {
        return AceptacionDeNormasDeImpresion::where('user_id', $persona->id)
            ->where('version', self::VERSION)
            ->first()?->created_at;
    }

    public static function registrar(User $persona, ?Request $peticion = null): void
    {
        AceptacionDeNormasDeImpresion::firstOrCreate(
            ['user_id' => $persona->id, 'version' => self::VERSION],
            [
                'ip' => $peticion?->ip(),
                'navegador' => mb_substr((string) $peticion?->userAgent(), 0, 255) ?: null,
            ],
        );
    }
}
