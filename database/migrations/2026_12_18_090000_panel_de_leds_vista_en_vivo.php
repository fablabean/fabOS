<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paneles_led', function (Blueprint $table) {
            // Hasta cuándo alguien está mirando la vista en vivo: solo entonces el puente manda fotos seguidas.
            $table->timestamp('vista_pedida_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('paneles_led', fn (Blueprint $t) => $t->dropColumn('vista_pedida_at'));
    }
};
