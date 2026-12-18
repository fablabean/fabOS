<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantallas', function (Blueprint $table) {
            // La versión que se le pidió instalar y cuántas veces se le ha ofrecido.
            $table->string('firmware_objetivo', 40)->nullable();
            $table->unsignedTinyInteger('firmware_intentos')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pantallas', function (Blueprint $table) {
            $table->dropColumn(['firmware_objetivo', 'firmware_intentos']);
        });
    }
};
