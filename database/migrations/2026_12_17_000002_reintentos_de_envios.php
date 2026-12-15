<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 2.2 (DECISIONES §2.18): cuándo toca el próximo intento de cada envío pendiente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envios', function (Blueprint $table) {
            $table->dateTime('proximo_intento_en')->nullable()->after('intentos');
            $table->index(['estado', 'proximo_intento_en']);
        });
    }

    public function down(): void
    {
        Schema::table('envios', function (Blueprint $table) {
            $table->dropIndex(['estado', 'proximo_intento_en']);
            $table->dropColumn('proximo_intento_en');
        });
    }
};
