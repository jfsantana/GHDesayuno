<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extiende la tabla nativa `users`. Va después de `empresas` y `puestos`
     * porque sus llaves foráneas dependen de ambas tablas.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')
                ->constrained('empresas')->restrictOnDelete();
            $table->string('usuario', 50)->unique()->after('name');
            // El valor por defecto es explícito: sin él, MySQL usaría el primero del ENUM (superadmin).
            $table->enum('rol', ['superadmin', 'admin', 'caja', 'puesto'])->default('puesto')->after('password');
            $table->foreignId('puesto_id')->nullable()->after('rol')
                ->constrained('puestos')->nullOnDelete();
            $table->boolean('activo')->default(true)->after('puesto_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropConstrainedForeignId('puesto_id');
            $table->dropColumn(['usuario', 'rol', 'activo']);
        });
    }
};
