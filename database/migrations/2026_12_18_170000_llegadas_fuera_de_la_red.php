<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantalla_llegadas', function (Blueprint $table) {
            // Quien está a cargo marcó desde otra red y confirmó «de todos modos».
            $table->boolean('fuera_de_red')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pantalla_llegadas', function (Blueprint $table) {
            $table->dropColumn('fuera_de_red');
        });
    }
};
