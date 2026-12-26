<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V0.1 Fase 4.3: un ticket por reserva + habitación (R7), creado por el sistema desde el ICG (R8, R19).
 * Las tarjetas de V0 (por reserva, sin línea) quedan como historia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tarjetas', function (Blueprint $table) {
            $table->unsignedInteger('linea')->nullable()->after('reserva_ref_id');
            $table->unsignedInteger('habitacion')->nullable()->after('linea');
            // Huella de los desayunos de la habitación al último envío: si cambia, se reenvía (R9).
            $table->char('huella_derechos', 40)->nullable()->after('habitacion');
        });

        DB::statement("ALTER TABLE tarjetas MODIFY origen ENUM('RECEPCION', 'API_ICG', 'ICG') NOT NULL DEFAULT 'ICG'");

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->dropUnique(['reserva_activa_id']);
            $table->dropColumn('reserva_activa_id');
        });

        Schema::table('tarjetas', function (Blueprint $table) {
            // Un solo ticket activo (o en anulación) por reserva + habitación. Las de V0 siguen siendo una por reserva.
            $table->string('habitacion_activa', 40)->nullable()
                ->storedAs("IF(estado IN ('ACTIVA', 'ANULACION_SOLICITADA'), CONCAT(reserva_ref_id, '-', IFNULL(linea, 'R')), NULL)");
            $table->unique('habitacion_activa');
            $table->index(['reserva_ref_id', 'linea']);
        });

        Schema::table('envios', function (Blueprint $table) {
            // Nombre del ocupante para el saludo; se borra con el destino al enviarse.
            $table->string('nombre_destino', 150)->nullable()->after('destino_cifrado');
        });
    }

    public function down(): void
    {
        // MySQL usa el índice (reserva_ref_id, linea) para la llave foránea: antes de quitarlo, uno propio.
        // Si hay dos tickets activos de la misma reserva (dos habitaciones), el índice único de V0 no se puede volver a crear.
        if (! Schema::hasIndex('tarjetas', ['reserva_ref_id'])) {
            Schema::table('tarjetas', fn (Blueprint $table) => $table->index('reserva_ref_id'));
        }

        Schema::table('envios', fn (Blueprint $table) => $table->dropColumn('nombre_destino'));

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->dropIndex(['reserva_ref_id', 'linea']);
            $table->dropUnique(['habitacion_activa']);
            $table->dropColumn('habitacion_activa');
        });

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->unsignedBigInteger('reserva_activa_id')->nullable()
                ->storedAs("IF(estado IN ('ACTIVA', 'ANULACION_SOLICITADA'), reserva_ref_id, NULL)");
            $table->unique('reserva_activa_id');
        });

        DB::statement("UPDATE tarjetas SET origen = 'API_ICG' WHERE origen = 'ICG'");
        DB::statement("ALTER TABLE tarjetas MODIFY origen ENUM('RECEPCION', 'API_ICG') NOT NULL DEFAULT 'RECEPCION'");

        Schema::table('tarjetas', fn (Blueprint $table) => $table->dropColumn(['linea', 'habitacion', 'huella_derechos']));
    }
};
