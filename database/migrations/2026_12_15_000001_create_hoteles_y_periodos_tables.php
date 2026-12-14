<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una fila por instalación (GHINN, GHSUITES o GHBUENA). Sin claves ni tokens: van en .env.
        Schema::create('hoteles', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 120);
            $table->string('ciudad', 80)->nullable();
            $table->string('logo')->nullable();
            $table->string('correo_remitente')->nullable();
            $table->string('nombre_remitente', 120)->nullable();
            $table->string('whatsapp_numero', 30)->nullable();
            $table->string('whatsapp_plantilla', 120)->nullable();
            $table->text('mensaje_huesped')->nullable();
            $table->string('correo_alertas')->nullable();
            $table->string('correo_gerente')->nullable();
            $table->timestamps();
        });

        // Uno por mes (AAAA-MM). Lo cierra el sistema, nunca un usuario.
        Schema::create('periodos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hoteles')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->char('codigo', 7);
            $table->enum('estado', ['ABIERTO', 'CERRADO'])->default('ABIERTO');
            $table->dateTime('cerrado_en')->nullable();
            $table->timestamps();

            $table->unique(['hotel_id', 'anio', 'mes']);
            $table->unique(['hotel_id', 'codigo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodos');
        Schema::dropIfExists('hoteles');
    }
};
