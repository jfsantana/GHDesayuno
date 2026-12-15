<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fase 2.5 (DECISIONES §2.21): líneas de la planilla de contingencia y rechazos de su carga. */
return new class extends Migration
{
    public function up(): void
    {
        // Una fila por línea aceptada de la planilla; sus desayunos son consumos con contingencia_id.
        Schema::create('contingencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarjeta_id')->constrained('tarjetas')->restrictOnDelete();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->dateTime('entregado_en');
            $table->unsignedSmallInteger('cantidad');
            $table->enum('estado', ['PENDIENTE', 'APROBADO', 'RECHAZADO'])->default('PENDIENTE');
            $table->foreignId('cargado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decidido_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'entregado_en']);
            $table->index(['restaurante_id', 'created_at']);
        });

        DB::statement('ALTER TABLE contingencias ADD CONSTRAINT chk_contingencias_cantidad CHECK (cantidad > 0)');

        Schema::table('consumos', function (Blueprint $table) {
            $table->foreignId('contingencia_id')->nullable()->after('operacion')->constrained('contingencias')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE', 'FUERA_DE_HORARIO', 'SIN_DERECHO_HOY', 'FUERA_DE_PLAZO') NOT NULL");

        Schema::table('escaneos_rechazados', function (Blueprint $table) {
            $table->enum('origen', ['ESCANEO', 'CONTINGENCIA'])->default('ESCANEO')->after('motivo');
            $table->dateTime('entregado_en')->nullable()->after('origen');
            $table->unsignedSmallInteger('cantidad')->nullable()->after('entregado_en');
            $table->index(['origen', 'restaurante_id', 'momento']);
        });
    }

    public function down(): void
    {
        Schema::table('escaneos_rechazados', function (Blueprint $table) {
            $table->dropIndex(['origen', 'restaurante_id', 'momento']);
            $table->dropColumn(['origen', 'entregado_en', 'cantidad']);
        });
        DB::statement("DELETE FROM escaneos_rechazados WHERE motivo = 'FUERA_DE_PLAZO'");
        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE', 'FUERA_DE_HORARIO', 'SIN_DERECHO_HOY') NOT NULL");
        Schema::table('consumos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contingencia_id');
        });
        Schema::dropIfExists('contingencias');
    }
};
