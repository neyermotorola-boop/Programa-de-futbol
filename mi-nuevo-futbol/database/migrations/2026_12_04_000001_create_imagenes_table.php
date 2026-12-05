<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imagenes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('mime', 50);
            $table->mediumText('contenido'); // la imagen en base64
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imagenes');
    }
};
