<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tipos de producto de cada empresa (Comidas, Bebidas…). Sirven para todos sus eventos. */
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            // Son configuración de la empresa: se van con ella.
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nombre', 60);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
        });

        Schema::table('productos', function (Blueprint $table) {
            // Opcional: los productos existentes quedan sin categoría hasta que se les asigne.
            $table->foreignId('categoria_id')->nullable()->after('puesto_id')
                ->constrained('categorias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categoria_id');
        });

        Schema::dropIfExists('categorias');
    }
};
