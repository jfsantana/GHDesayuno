<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4.6 (V0.1 R34 a R39): cierre de pago por restaurante y días, con tasa acordada y reverso.
 * Las entregas y los ajustes de los días cerrados quedan ligados al cierre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->date('desde');
            $table->date('hasta');
            $table->unsignedInteger('desayunos');
            $table->decimal('consumos_usd', 14, 2);
            $table->decimal('ajustes_usd', 14, 2);
            $table->decimal('total_usd', 14, 2);
            $table->decimal('tasa_acordada', 18, 8);
            $table->decimal('tasa_referencia', 18, 8)->nullable();
            $table->decimal('total_bs', 20, 2);
            $table->boolean('aviso_restaurante')->default(false);
            $table->enum('estado', ['VIGENTE', 'REVERTIDO'])->default('VIGENTE');
            $table->string('archivo')->nullable();
            $table->char('huella', 64)->nullable();
            $table->foreignId('cerrado_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('cerrado_en');
            $table->foreignId('revertido_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('revertido_en')->nullable();
            $table->string('motivo_reverso', 500)->nullable();
            $table->timestamps();
            $table->index(['restaurante_id', 'estado', 'desde', 'hasta']);
        });
        DB::statement('ALTER TABLE cierres_pago ADD CONSTRAINT chk_cierres_rango CHECK (hasta >= desde)');
        DB::statement('ALTER TABLE cierres_pago ADD CONSTRAINT chk_cierres_tasa CHECK (tasa_acordada > 0)');

        Schema::table('consumos', function (Blueprint $table) {
            $table->foreignId('cierre_pago_id')->nullable()->after('estado_aprobacion')->constrained('cierres_pago')->nullOnDelete();
        });

        Schema::table('ajustes', function (Blueprint $table) {
            $table->date('dia')->nullable()->after('restaurante_id');
            $table->foreignId('cierre_pago_id')->nullable()->after('motivo')->constrained('cierres_pago')->nullOnDelete();
            $table->index(['restaurante_id', 'dia']);
        });

        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE', 'FUERA_DE_HORARIO', 'SIN_DERECHO_HOY', 'FUERA_DE_PLAZO', 'DIA_PAGADO') NOT NULL");
    }

    public function down(): void
    {
        DB::table('escaneos_rechazados')->where('motivo', 'DIA_PAGADO')->update(['motivo' => 'FUERA_DE_PLAZO']);
        DB::statement("ALTER TABLE escaneos_rechazados MODIFY motivo ENUM('AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE', 'FUERA_DE_HORARIO', 'SIN_DERECHO_HOY', 'FUERA_DE_PLAZO') NOT NULL");

        // MySQL puede usar el índice compuesto para la llave de restaurante_id: primero se le devuelve el suyo.
        if (! Schema::hasIndex('ajustes', 'ajustes_restaurante_id_foreign')) {
            Schema::table('ajustes', fn (Blueprint $table) => $table->index('restaurante_id', 'ajustes_restaurante_id_foreign'));
        }

        Schema::table('ajustes', function (Blueprint $table) {
            $table->dropIndex(['restaurante_id', 'dia']);
            $table->dropConstrainedForeignId('cierre_pago_id');
            $table->dropColumn('dia');
        });

        Schema::table('consumos', fn (Blueprint $table) => $table->dropConstrainedForeignId('cierre_pago_id'));
        Schema::dropIfExists('cierres_pago');
    }
};
