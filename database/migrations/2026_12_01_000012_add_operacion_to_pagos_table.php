<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identificador de cada confirmación de caja. Es único: si el mismo pedido llega
     * dos veces (doble toque, reintento por mala señal) solo se registra una.
     */
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->uuid('operacion')->nullable()->unique()->after('referencia');
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropUnique(['operacion']);
            $table->dropColumn('operacion');
        });
    }
};
