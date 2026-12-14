<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venta_items', function (Blueprint $table) {
            $table->id();
            $table->string('tarjeta_codigo', 10);
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad_comprada');
            $table->unsignedInteger('cantidad_retirada')->default(0);
            $table->decimal('precio_unitario', 10, 2);
            $table->timestamps();

            $table->foreign('tarjeta_codigo')->references('codigo')->on('tarjetas')->restrictOnDelete();
            $table->unique(['tarjeta_codigo', 'producto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_items');
    }
};
