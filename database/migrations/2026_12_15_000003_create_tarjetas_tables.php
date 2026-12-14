<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Foto de lo leído del ICG; no es fuente de verdad. Sin teléfono ni correo (CLAUDE.md §3 regla 13c).
        Schema::create('reservas_ref', function (Blueprint $table) {
            $table->id();
            $table->string('num_reserva', 30)->unique();
            $table->date('check_in');
            $table->date('check_out');
            $table->smallInteger('estado_icg');
            $table->string('id_pagador_icg', 50);
            $table->string('nombre_pagador', 150);
            $table->dateTime('leida_en');
            $table->dateTime('revisada_en')->nullable();
            $table->dateTime('alerta_cancelacion_en')->nullable();
            $table->timestamps();
        });

        Schema::create('tarjetas', function (Blueprint $table) {
            $table->id();
            $table->char('codigo', 6)->unique();
            $table->string('token_qr', 64)->unique();
            $table->foreignId('reserva_ref_id')->constrained('reservas_ref')->restrictOnDelete();
            $table->date('valido_desde');
            $table->date('valido_hasta');
            $table->decimal('total_usd', 10, 2)->default(0);
            $table->enum('estado', ['ACTIVA', 'CONSUMIDA', 'VENCIDA', 'ANULACION_SOLICITADA', 'ANULADA'])->default('ACTIVA');
            $table->enum('origen', ['RECEPCION', 'API_ICG'])->default('RECEPCION');
            $table->foreignId('emitida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('emitida_en');
            $table->text('motivo_anulacion')->nullable();
            $table->foreignId('anulacion_solicitada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('anulacion_solicitada_en')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('anulada_en')->nullable();
            // Una sola tarjeta activa (o en anulación) por reserva (CLAUDE.md §3 regla 5).
            $table->unsignedBigInteger('reserva_activa_id')->nullable()
                ->storedAs("IF(estado IN ('ACTIVA', 'ANULACION_SOLICITADA'), reserva_ref_id, NULL)");
            $table->timestamps();

            $table->unique('reserva_activa_id');
            $table->index('estado');
        });

        DB::statement('ALTER TABLE tarjetas ADD CONSTRAINT chk_tarjetas_vigencia CHECK (valido_hasta >= valido_desde)');
        DB::statement('ALTER TABLE tarjetas ADD CONSTRAINT chk_tarjetas_total CHECK (total_usd >= 0)');

        Schema::create('tarjeta_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarjeta_id')->constrained('tarjetas')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->unsignedInteger('consumidos')->default(0);
            // El costo no va aquí: se fija al entregar, con el del restaurante que entrega.
            $table->decimal('precio_venta_usd', 10, 2);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_consumidos CHECK (consumidos <= cantidad)');
        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_cantidad CHECK (cantidad > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tarjeta_lineas');
        Schema::dropIfExists('tarjetas');
        Schema::dropIfExists('reservas_ref');
    }
};
