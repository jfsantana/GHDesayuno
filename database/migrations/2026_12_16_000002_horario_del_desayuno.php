<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Horario del desayuno del hotel, el mismo todos los días (DECISIONES §2.15). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hoteles', function (Blueprint $table) {
            $table->time('desayuno_inicio')->default('06:30')->after('ciudad');
            $table->time('desayuno_cierre')->default('10:30')->after('desayuno_inicio');
        });
    }

    public function down(): void
    {
        Schema::table('hoteles', function (Blueprint $table) {
            $table->dropColumn(['desayuno_inicio', 'desayuno_cierre']);
        });
    }
};
