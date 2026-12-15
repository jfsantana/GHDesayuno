<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1.4 (DECISIONES §2.14): el contacto y el nombre son los del titular de la reserva,
 * no de un "pagador" aparte (en el ICG no hay pagador por reserva).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservas_ref', function (Blueprint $table) {
            $table->dropColumn('id_pagador_icg');
            $table->renameColumn('nombre_pagador', 'nombre_titular');
        });

        Schema::table('contacto_cambios', function (Blueprint $table) {
            $table->renameColumn('id_pagador_icg', 'num_reserva');
            $table->index('num_reserva');
        });
    }

    public function down(): void
    {
        Schema::table('contacto_cambios', function (Blueprint $table) {
            $table->dropIndex(['num_reserva']);
            $table->renameColumn('num_reserva', 'id_pagador_icg');
        });

        Schema::table('reservas_ref', function (Blueprint $table) {
            $table->renameColumn('nombre_titular', 'nombre_pagador');
            $table->string('id_pagador_icg', 50)->default('')->after('estado_icg');
        });
    }
};
