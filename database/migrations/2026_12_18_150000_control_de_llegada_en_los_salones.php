<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantalla_actividades', function (Blueprint $table) {
            // La persona a cargo, con su cuenta: si la hay, su llegada se controla.
            $table->foreignId('responsable_id')->nullable()->after('responsable')->constrained('users')->nullOnDelete();
        });

        Schema::table('pantalla_llegadas', function (Blueprint $table) {
            // Desde dónde se marcó: para revisar una llegada dudosa.
            $table->string('ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pantalla_actividades', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responsable_id');
        });

        Schema::table('pantalla_llegadas', function (Blueprint $table) {
            $table->dropColumn('ip');
        });
    }
};
