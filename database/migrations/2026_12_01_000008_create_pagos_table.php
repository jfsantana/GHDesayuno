<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->string('tarjeta_codigo', 10);
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->decimal('monto', 10, 2);
            $table->enum('metodo_pago', ['efectivo', 'divisas', 'pago_movil', 'punto']);
            $table->string('referencia', 100)->nullable();
            $table->timestamps();

            $table->foreign('tarjeta_codigo')->references('codigo')->on('tarjetas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
