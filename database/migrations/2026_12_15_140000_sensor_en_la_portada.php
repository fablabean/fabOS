<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El sensor cuya temperatura se muestra en la portada del sitio público. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iot_sensores', function (Blueprint $t) {
            $t->boolean('en_portada')->default(false)->after('activo');
        });
    }

    public function down(): void
    {
        Schema::table('iot_sensores', fn (Blueprint $t) => $t->dropColumn('en_portada'));
    }
};
