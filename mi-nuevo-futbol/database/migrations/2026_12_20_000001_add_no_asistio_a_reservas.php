<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Por defecto una reserva confirmada cuenta como asistida; el dueño marca solo a quien faltó. */
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->boolean('no_asistio')->default(false)->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropColumn('no_asistio');
        });
    }
};
