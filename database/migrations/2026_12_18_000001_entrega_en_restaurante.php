<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Fase 2.4 (DECISIONES §2.20): rechazos nuevos y tasa leída del ICG. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE', 'FUERA_DE_HORARIO', 'SIN_DERECHO_HOY') NOT NULL");
        DB::statement("ALTER TABLE tasas_cambio MODIFY origen ENUM('API', 'USUARIO', 'ICG') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM escaneos_rechazados WHERE motivo IN ('FUERA_DE_HORARIO', 'SIN_DERECHO_HOY')");
        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE') NOT NULL");
        DB::statement("ALTER TABLE tasas_cambio MODIFY origen ENUM('API', 'USUARIO') NOT NULL");
    }
};
