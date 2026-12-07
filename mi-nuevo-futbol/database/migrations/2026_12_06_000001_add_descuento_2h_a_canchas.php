<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canchas', function (Blueprint $table) {
            // Porcentaje de descuento si el cliente reserva 2 horas o más (0 = sin descuento)
            $table->unsignedTinyInteger('descuento_2h')->default(0)->after('precio_hora');
        });
    }

    public function down(): void
    {
        Schema::table('canchas', function (Blueprint $table) {
            $table->dropColumn('descuento_2h');
        });
    }
};
