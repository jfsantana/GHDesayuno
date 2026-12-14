<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identificador de cada entrega confirmada en un puesto. Es único: un doble toque
     * o un reintento por mala señal no descuenta dos veces.
     */
    public function up(): void
    {
        Schema::table('entregas_log', function (Blueprint $table) {
            $table->uuid('operacion')->nullable()->unique()->after('cantidad_entregada');
        });
    }

    public function down(): void
    {
        Schema::table('entregas_log', function (Blueprint $table) {
            $table->dropUnique(['operacion']);
            $table->dropColumn('operacion');
        });
    }
};
