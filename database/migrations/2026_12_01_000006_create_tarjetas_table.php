<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarjetas', function (Blueprint $table) {
            $table->string('codigo', 10)->primary();
            $table->foreignId('evento_id')->constrained('eventos')->restrictOnDelete();
            $table->enum('estado', ['virgen', 'activa', 'completada', 'anulada'])->default('virgen');
            $table->string('nombre_cliente')->nullable()->index();
            $table->foreignId('activado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('activado_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarjetas');
    }
};
