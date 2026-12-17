<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V0.1 Fase 4.2: desayunos por habitación y día, calculados desde el ICG (docs/PROPUESTA-FASE-4.2.md).
 * Cada relectura de una reserva reemplaza sus habitaciones y derechos; las entregas son otra tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservas_ref', function (Blueprint $table) {
            // Última relectura completa de los desayunos; si falló, queda pendiente y se reintenta.
            $table->dateTime('derechos_leidos_en')->nullable()->after('revisada_en');
            $table->boolean('pendiente_icg')->default(false)->after('derechos_leidos_en');
            $table->unsignedSmallInteger('intentos_icg')->default(0)->after('pendiente_icg');
            $table->string('error_icg', 255)->nullable()->after('intentos_icg');
            $table->index('pendiente_icg');
        });

        Schema::create('reserva_habitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserva_ref_id')->constrained('reservas_ref')->cascadeOnDelete();
            $table->unsignedInteger('linea');
            $table->unsignedInteger('habitacion');
            $table->smallInteger('estado');
            $table->date('entrada');
            $table->date('salida');
            $table->timestamps();
            $table->unique(['reserva_ref_id', 'linea']);
            $table->index(['habitacion', 'salida']);
        });

        Schema::create('derechos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserva_habitacion_id')->constrained('reserva_habitaciones')->cascadeOnDelete();
            $table->enum('origen', ['regimen', 'adicional']);
            // Régimen: la noche y sus personas; vale solo el día siguiente (desde = hasta).
            $table->date('noche')->nullable();
            $table->string('regimen', 20)->nullable();
            $table->unsignedTinyInteger('adultos')->nullable();
            $table->unsignedTinyInteger('ninos')->nullable();
            $table->unsignedTinyInteger('bebes')->nullable();
            // Adicional: el cargo del ICG; vale desde el día del cargo hasta la salida.
            $table->date('cargado_el')->nullable();
            $table->string('articulo_icg', 20)->nullable();
            $table->string('descripcion', 100)->nullable();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->unsignedSmallInteger('cantidad');
            $table->date('desde')->nullable();
            $table->date('hasta')->nullable();
            $table->timestamps();
            $table->index(['desde', 'hasta']);
        });

        Schema::table('hoteles', function (Blueprint $table) {
            // Hasta qué MODIFICADO del ICG llegó la revisión periódica.
            $table->dateTime('icg_revisado_hasta', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hoteles', fn (Blueprint $table) => $table->dropColumn('icg_revisado_hasta'));
        Schema::dropIfExists('derechos');
        Schema::dropIfExists('reserva_habitaciones');
        Schema::table('reservas_ref', function (Blueprint $table) {
            $table->dropIndex(['pendiente_icg']);
            $table->dropColumn(['derechos_leidos_en', 'pendiente_icg', 'intentos_icg', 'error_icg']);
        });
    }
};
