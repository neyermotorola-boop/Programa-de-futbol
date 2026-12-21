<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registro de quién hizo qué en cada parqueadero. Guarda el texto: sigue valiendo aunque el ingreso se borre. */
    public function up(): void
    {
        Schema::create('parqueadero_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();   // el parqueadero (dueño)
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();   // quien lo hizo
            $table->string('accion', 20);
            $table->string('placa', 12)->nullable();
            $table->string('detalle', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parqueadero_historial');
    }
};
