<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reglas opcionales de cada tipo de vehículo: minutos de gracia, tope por día, noche completa y cupo
        Schema::table('parqueadero_tipos', function (Blueprint $table) {
            $table->unsignedSmallInteger('gracia_minutos')->default(0);
            $table->decimal('tope_diario', 12, 2)->nullable();
            $table->string('noche_desde', 5)->nullable();
            $table->string('noche_hasta', 5)->nullable();
            $table->decimal('noche_valor', 12, 2)->nullable();
            $table->unsignedSmallInteger('cupo')->nullable();
        });

        // Lo que se calculó, el descuento aplicado (con su motivo) y cómo pagó el cliente
        Schema::table('parqueadero_ingresos', function (Blueprint $table) {
            $table->decimal('valor_calculado', 12, 2)->nullable();
            $table->decimal('descuento', 12, 2)->default(0);
            $table->string('motivo_descuento', 120)->nullable();
            $table->string('metodo_pago', 15)->nullable();
        });

        // Si el dueño deja que sus operadores apliquen descuentos y cortesías (por defecto, no)
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('permite_descuento_operadores')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('parqueadero_tipos', fn (Blueprint $t) => $t->dropColumn(['gracia_minutos', 'tope_diario', 'noche_desde', 'noche_hasta', 'noche_valor', 'cupo']));
        Schema::table('parqueadero_ingresos', fn (Blueprint $t) => $t->dropColumn(['valor_calculado', 'descuento', 'motivo_descuento', 'metodo_pago']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('permite_descuento_operadores'));
    }
};
