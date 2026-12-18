<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V0.1 Fase 4.4: tickets manuales de cortesía, contingencia y personal interno (R24 a R29),
 * con beneficiarios reutilizables y la conciliación de la contingencia con la habitación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->enum('tipo', ['TRABAJADOR', 'EXTERNO']);
            $table->string('documento', 30)->nullable();
            // Contacto cifrado (cast encrypted); en pantalla, enmascarado.
            $table->text('correo')->nullable();
            $table->text('telefono')->nullable();
            $table->boolean('activo')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tipo', 'activo', 'nombre']);
        });

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->enum('tipo', ['HABITACION', 'CORTESIA', 'CONTINGENCIA', 'INTERNO'])->default('HABITACION')->after('token_qr');
            $table->foreignId('beneficiario_id')->nullable()->after('tipo')->constrained('beneficiarios')->restrictOnDelete();
            // Tickets manuales: N por día de la vigencia, o N en total.
            $table->enum('modo_cantidad', ['POR_DIA', 'TOTAL'])->nullable()->after('beneficiario_id');
            $table->unsignedInteger('cantidad')->nullable()->after('modo_cantidad');
            $table->string('observacion', 500)->nullable()->after('cantidad');
            $table->string('num_reserva_declarada', 20)->nullable()->after('observacion');
            // Contingencia: ticket de la habitación con el que se concilia (R29).
            $table->foreignId('conciliada_con_id')->nullable()->after('num_reserva_declarada')->constrained('tarjetas')->nullOnDelete();
            $table->dateTime('por_conciliar_en')->nullable()->after('conciliada_con_id');
            $table->dateTime('conciliada_en')->nullable()->after('por_conciliar_en');
            $table->foreignId('conciliada_por')->nullable()->after('conciliada_en')->constrained('users')->nullOnDelete();
            $table->index(['tipo', 'estado']);
        });

        // Los tickets manuales no tienen reserva del ICG (la de contingencia la recibe al conciliar).
        DB::statement('ALTER TABLE tarjetas MODIFY reserva_ref_id BIGINT UNSIGNED NULL');
        DB::statement("ALTER TABLE tarjetas MODIFY estado ENUM('ACTIVA', 'CONSUMIDA', 'VENCIDA', 'ANULACION_SOLICITADA', 'ANULADA', 'CONCILIADA') NOT NULL DEFAULT 'ACTIVA'");
        DB::statement("ALTER TABLE tarjetas MODIFY origen ENUM('RECEPCION', 'API_ICG', 'ICG', 'MANUAL') NOT NULL DEFAULT 'ICG'");
    }

    public function down(): void
    {
        DB::statement("UPDATE tarjetas SET origen = 'RECEPCION' WHERE origen = 'MANUAL'");
        DB::statement("UPDATE tarjetas SET estado = 'VENCIDA' WHERE estado = 'CONCILIADA'");
        DB::statement("ALTER TABLE tarjetas MODIFY origen ENUM('RECEPCION', 'API_ICG', 'ICG') NOT NULL DEFAULT 'ICG'");
        DB::statement("ALTER TABLE tarjetas MODIFY estado ENUM('ACTIVA', 'CONSUMIDA', 'VENCIDA', 'ANULACION_SOLICITADA', 'ANULADA') NOT NULL DEFAULT 'ACTIVA'");

        // Sin reserva no pueden quedar: los tickets manuales se borran con sus entregas y envíos (solo desarrollo).
        $manuales = DB::table('tarjetas')->whereNull('reserva_ref_id')->pluck('id');
        $lineas = DB::table('tarjeta_lineas')->whereIn('tarjeta_id', $manuales)->pluck('id');
        DB::table('consumos')->whereIn('tarjeta_linea_id', $lineas)->delete();
        DB::table('tarjeta_lineas')->whereIn('id', $lineas)->delete();
        DB::table('envios')->whereIn('tarjeta_id', $manuales)->delete();
        DB::table('contingencias')->whereIn('tarjeta_id', $manuales)->delete();
        DB::table('escaneos_rechazados')->whereIn('tarjeta_id', $manuales)->update(['tarjeta_id' => null]);
        DB::table('tarjetas')->whereIn('id', $manuales)->update(['conciliada_con_id' => null]);
        DB::table('tarjetas')->whereIn('conciliada_con_id', $manuales)->update(['conciliada_con_id' => null]);
        DB::table('tarjetas')->whereIn('id', $manuales)->delete();
        // MySQL no deja volver a NOT NULL una columna con llave foránea: se quita y se vuelve a poner.
        Schema::table('tarjetas', fn (Blueprint $table) => $table->dropForeign(['reserva_ref_id']));
        DB::statement('ALTER TABLE tarjetas MODIFY reserva_ref_id BIGINT UNSIGNED NOT NULL');
        Schema::table('tarjetas', fn (Blueprint $table) => $table->foreign('reserva_ref_id')->references('id')->on('reservas_ref')->restrictOnDelete());

        Schema::table('tarjetas', function (Blueprint $table) {
            $table->dropIndex(['tipo', 'estado']);
            $table->dropConstrainedForeignId('conciliada_por');
            $table->dropConstrainedForeignId('conciliada_con_id');
            $table->dropConstrainedForeignId('beneficiario_id');
            $table->dropColumn(['tipo', 'modo_cantidad', 'cantidad', 'observacion', 'num_reserva_declarada', 'por_conciliar_en', 'conciliada_en']);
        });

        Schema::dropIfExists('beneficiarios');
    }
};
