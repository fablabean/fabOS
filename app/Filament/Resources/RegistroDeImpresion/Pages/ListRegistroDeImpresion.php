<?php

namespace App\Filament\Resources\RegistroDeImpresion\Pages;

use App\Filament\Resources\RegistroDeImpresion\RegistroDeImpresionResource;
use Filament\Resources\Pages\ListRecords;

class ListRegistroDeImpresion extends ListRecords
{
    protected static string $resource = RegistroDeImpresionResource::class;

    public function getSubheading(): ?string
    {
        return 'Quién usó la impresora, cuándo y cuántas hojas. Los documentos no se guardan aquí: '
            . 'cada persona descarga lo suyo y se borra a las '
            . config('fabos.impresora.horas_archivos') . ' horas.';
    }
}
