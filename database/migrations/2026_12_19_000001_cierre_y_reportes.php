<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fase 3.2 (DECISIONES §2.23): los 5 reportes del cierre y los desayunos no consumidos al vencer. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE cortes_reporte MODIFY tipo ENUM('RESTAURANTE_CONSOLIDADO', 'RESTAURANTE_DETALLE', 'HOTEL_CONCILIACION', 'HOTEL_CANTIDADES', 'HOTEL_DINERO') NOT NULL");

        Schema::table('cortes_reporte', function (Blueprint $table) {
            $table->unsignedInteger('desayunos')->default(0)->after('tipo');
            $table->index(['periodo_id', 'tipo']);
        });

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->dateTime('vencida_en')->nullable()->after('anulada_en');
            $table->unsignedInteger('desayunos_no_consumidos')->nullable()->after('vencida_en');
            $table->index('vencida_en');
        });
    }

    public function down(): void
    {
        Schema::table('tarjetas', function (Blueprint $table) {
            $table->dropIndex(['vencida_en']);
            $table->dropColumn(['vencida_en', 'desayunos_no_consumidos']);
        });

        Schema::table('cortes_reporte', function (Blueprint $table) {
            $table->dropIndex(['periodo_id', 'tipo']);
            $table->dropColumn('desayunos');
        });

        DB::statement("ALTER TABLE cortes_reporte MODIFY tipo ENUM('RESTAURANTE', 'HOTEL') NOT NULL");
    }
};
