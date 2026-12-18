<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4.5 (V0.1 R22): el campo del límite de carta blanca arranca con LIMITE_CARTA,
 * el campo personalizado creado en el ICG (database/icg/03_carta_blanca.sql).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hoteles', fn (Blueprint $table) => $table->string('carta_blanca_limite', 60)->nullable()->default('LIMITE_CARTA')->change());
        DB::table('hoteles')->whereNull('carta_blanca_limite')->orWhere('carta_blanca_limite', '')->update(['carta_blanca_limite' => 'LIMITE_CARTA']);
    }

    public function down(): void
    {
        // El valor guardado no se toca: pudo cambiarlo el administrador después.
        Schema::table('hoteles', fn (Blueprint $table) => $table->string('carta_blanca_limite', 60)->nullable()->default(null)->change());
    }
};
