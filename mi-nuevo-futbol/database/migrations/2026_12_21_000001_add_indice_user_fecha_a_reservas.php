<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** El panel, la semana, el dashboard y el buscador filtran siempre por negocio y fecha. */
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->index(['user_id', 'fecha'], 'reservas_user_fecha_index');
        });
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropIndex('reservas_user_fecha_index');
        });
    }
};
