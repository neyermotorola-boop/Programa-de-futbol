<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precio del minuto suelto para quien cobra por hora (vacío: cada fracción cuenta como hora completa)
        Schema::table('parqueadero_tipos', function (Blueprint $table) {
            $table->decimal('tarifa_minuto', 12, 2)->nullable();
        });

        // Con qué precio de minuto se cobró y la cuenta renglón por renglón, para reimprimir el comprobante igual
        Schema::table('parqueadero_ingresos', function (Blueprint $table) {
            $table->decimal('tarifa_minuto', 12, 2)->nullable();
            $table->text('detalle_cobro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parqueadero_tipos', fn (Blueprint $t) => $t->dropColumn('tarifa_minuto'));
        Schema::table('parqueadero_ingresos', fn (Blueprint $t) => $t->dropColumn(['tarifa_minuto', 'detalle_cobro']));
    }
};
