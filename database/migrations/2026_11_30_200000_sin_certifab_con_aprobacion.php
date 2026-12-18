<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipos que exigen certifab, pero que quien no lo tiene igual puede pedir
 * (§10).
 *
 * El robot: casi nadie que llega tiene el certifab, y negarle la reserva solo
 * lleva la conversación a un chat. Con esto la reserva entra como solicitud,
 * el laboratorio la aprueba y asigna quién acompaña.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', fn (Blueprint $t) => $t->boolean('sin_certifab_con_aprobacion')->default(false)->after('exige_certifab'));
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn('sin_certifab_con_aprobacion'));
    }
};
