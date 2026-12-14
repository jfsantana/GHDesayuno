<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El destino completo solo viaja en el job hasta enviarse; aquí queda enmascarado.
        Schema::create('envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarjeta_id')->constrained('tarjetas')->restrictOnDelete();
            $table->enum('canal', ['CORREO', 'WHATSAPP']);
            $table->string('destino_enmascarado', 120);
            $table->enum('tipo', ['ENVIO', 'REENVIO'])->default('ENVIO');
            $table->enum('estado', ['PENDIENTE', 'ENVIADO', 'FALLIDO'])->default('PENDIENTE');
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->text('ultimo_error')->nullable();
            $table->dateTime('enviado_en')->nullable();
            $table->foreignId('solicitado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tarjeta_id', 'canal']);
        });

        Schema::create('contacto_cambios', function (Blueprint $table) {
            $table->id();
            $table->string('id_pagador_icg', 50);
            $table->enum('campo', ['TELEFONO', 'CORREO']);
            $table->string('valor_antes_enmascarado', 120)->nullable();
            $table->string('valor_despues_enmascarado', 120);
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->boolean('escrito_en_icg')->default(false);
            $table->timestamps();
        });

        // Solo inserciones. La cuenta de la app en producción no tendrá UPDATE ni DELETE sobre esta tabla.
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->dateTime('momento');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('accion', 60);
            $table->string('entidad', 60);
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->json('antes')->nullable();
            $table->json('despues')->nullable();
            $table->string('ip', 45)->nullable();

            $table->index(['entidad', 'entidad_id']);
            $table->index('momento');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        Schema::dropIfExists('contacto_cambios');
        Schema::dropIfExists('envios');
    }
};
