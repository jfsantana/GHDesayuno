<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tasa vigente del día, leída a las 00:01 del API BCV o registrada a mano.
        Schema::create('tasas_cambio', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->unique();
            $table->decimal('tasa', 18, 8);
            $table->enum('origen', ['API', 'USUARIO']);
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE tasas_cambio ADD CONSTRAINT chk_tasas_cambio_tasa CHECK (tasa > 0)');

        // Cada unidad entregada. El cobro del restaurante se arma con costo_usd y costo_bs.
        Schema::create('consumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarjeta_linea_id')->constrained('tarjeta_lineas')->restrictOnDelete();
            $table->foreignId('periodo_id')->constrained('periodos')->restrictOnDelete();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->decimal('precio_venta_usd', 10, 2);
            $table->decimal('costo_usd', 10, 2);
            $table->foreignId('tasa_id')->constrained('tasas_cambio')->restrictOnDelete();
            $table->decimal('costo_bs', 14, 2);
            $table->foreignId('escaneado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('entregado_en');
            $table->dateTime('escaneado_en');
            $table->uuid('operacion')->unique();
            $table->enum('origen', ['ESCANEO', 'CONTINGENCIA'])->default('ESCANEO');
            $table->enum('estado_aprobacion', ['APROBADO', 'PENDIENTE', 'RECHAZADO'])->default('APROBADO');
            $table->foreignId('cargado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('aprobado_en')->nullable();
            $table->timestamps();

            $table->index(['periodo_id', 'restaurante_id', 'estado_aprobacion']);
        });

        DB::statement('ALTER TABLE consumos ADD CONSTRAINT chk_consumos_montos CHECK (precio_venta_usd >= 0 AND costo_usd >= 0 AND costo_bs >= 0)');

        Schema::create('escaneos_rechazados', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_leido', 100);
            $table->enum('motivo', ['AGOTADO', 'VENCIDO', 'EN_ANULACION', 'ANULADO', 'INEXISTENTE']);
            $table->foreignId('tarjeta_id')->nullable()->constrained('tarjetas')->restrictOnDelete();
            $table->foreignId('restaurante_id')->nullable()->constrained('restaurantes')->restrictOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('momento');

            $table->index('momento');
        });

        // Corrección de dinero, no de comidas: sin tarjeta ni comida. Solo gerente_hotel.
        Schema::create('ajustes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_id')->constrained('periodos')->restrictOnDelete();
            $table->foreignId('periodo_ajustado_id')->constrained('periodos')->restrictOnDelete();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->decimal('monto_usd', 12, 2);
            $table->foreignId('tasa_id')->constrained('tasas_cambio')->restrictOnDelete();
            $table->decimal('monto_bs', 16, 2);
            $table->text('motivo');
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE ajustes ADD CONSTRAINT chk_ajustes_monto CHECK (monto_usd <> 0)');

        Schema::create('cortes_reporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_id')->constrained('periodos')->restrictOnDelete();
            $table->foreignId('restaurante_id')->nullable()->constrained('restaurantes')->restrictOnDelete();
            $table->enum('tipo', ['RESTAURANTE', 'HOTEL']);
            $table->decimal('total_usd', 14, 2);
            $table->decimal('total_bs', 18, 2);
            $table->string('archivo')->nullable();
            $table->char('huella', 64);
            $table->foreignId('generado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('generado_en');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cortes_reporte');
        Schema::dropIfExists('ajustes');
        Schema::dropIfExists('escaneos_rechazados');
        Schema::dropIfExists('consumos');
        Schema::dropIfExists('tasas_cambio');
    }
};
