<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2.1 (DECISIONES §2.17): la tarjeta de desayunos no tiene cantidad (el tope es diario),
 * la foto de la reserva guarda sus habitaciones y el envío guarda el destino cifrado hasta enviarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE tarjeta_lineas DROP CHECK chk_tarjeta_lineas_consumidos');
        DB::statement('ALTER TABLE tarjeta_lineas DROP CHECK chk_tarjeta_lineas_cantidad');

        Schema::table('tarjeta_lineas', function (Blueprint $table) {
            $table->unsignedInteger('cantidad')->nullable()->change();
        });

        // Nula = sin tope total. Si hay cantidad, se respeta como antes.
        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_consumidos CHECK (cantidad IS NULL OR consumidos <= cantidad)');
        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_cantidad CHECK (cantidad IS NULL OR cantidad > 0)');

        Schema::table('reservas_ref', function (Blueprint $table) {
            // Habitaciones leídas del ICG (estado, número, régimen, pax, fechas y horas). Sin teléfono ni correo.
            $table->json('habitaciones')->nullable()->after('nombre_titular');
        });

        Schema::table('envios', function (Blueprint $table) {
            // Destino cifrado con la clave de la app, solo mientras el envío está pendiente; se borra al enviarse.
            $table->text('destino_cifrado')->nullable()->after('destino_enmascarado');
        });
    }

    public function down(): void
    {
        Schema::table('envios', fn (Blueprint $table) => $table->dropColumn('destino_cifrado'));
        Schema::table('reservas_ref', fn (Blueprint $table) => $table->dropColumn('habitaciones'));

        DB::statement('ALTER TABLE tarjeta_lineas DROP CHECK chk_tarjeta_lineas_consumidos');
        DB::statement('ALTER TABLE tarjeta_lineas DROP CHECK chk_tarjeta_lineas_cantidad');
        DB::statement('UPDATE tarjeta_lineas SET cantidad = GREATEST(consumidos, 1) WHERE cantidad IS NULL');

        Schema::table('tarjeta_lineas', function (Blueprint $table) {
            $table->unsignedInteger('cantidad')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_consumidos CHECK (consumidos <= cantidad)');
        DB::statement('ALTER TABLE tarjeta_lineas ADD CONSTRAINT chk_tarjeta_lineas_cantidad CHECK (cantidad > 0)');
    }
};
