<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NIT del negocio: se muestra en el ticket y el comprobante del parqueadero
        Schema::table('users', function (Blueprint $table) {
            $table->string('nit', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('nit');
        });
    }
};
