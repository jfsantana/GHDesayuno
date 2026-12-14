<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empresa, RIF y correo son obligatorios (CLAUDE.md §3 regla 3).
        Schema::create('restaurantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hoteles')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->string('empresa', 150);
            $table->string('rif', 20);
            $table->string('email');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['hotel_id', 'nombre']);
        });

        // Comidas. Un cambio de precio o costo cierra la fila y crea una versión nueva con el mismo código.
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hoteles')->restrictOnDelete();
            $table->enum('tipo', ['DESAYUNO', 'ALMUERZO', 'CENA', 'OTRO']);
            $table->string('codigo', 20);
            $table->string('nombre', 120);
            $table->decimal('precio_venta_usd', 10, 2);
            $table->decimal('costo_base_usd', 10, 2);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('activo')->default(true);
            $table->dateTime('cerrado_en')->nullable();
            // Solo una versión abierta por código: NULL en las cerradas, y MySQL permite varios NULL en un único.
            $table->string('codigo_abierto', 20)->nullable()->storedAs('IF(cerrado_en IS NULL, codigo, NULL)');
            $table->timestamps();

            $table->unique(['hotel_id', 'codigo', 'version']);
            $table->unique(['hotel_id', 'codigo_abierto']);
        });

        DB::statement('ALTER TABLE productos ADD CONSTRAINT chk_productos_montos CHECK (precio_venta_usd >= 0 AND costo_base_usd >= 0 AND costo_base_usd <= precio_venta_usd)');

        // Costo propio de un restaurante para una comida (por código). Sin fila vigente se usa el costo base.
        Schema::create('costos_restaurante', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->string('producto_codigo', 20);
            $table->decimal('costo_usd', 10, 2);
            $table->dateTime('vigente_desde');
            $table->dateTime('cerrado_en')->nullable();
            $table->unsignedTinyInteger('abierto')->nullable()->storedAs('IF(cerrado_en IS NULL, 1, NULL)');
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['restaurante_id', 'producto_codigo', 'abierto']);
        });

        DB::statement('ALTER TABLE costos_restaurante ADD CONSTRAINT chk_costos_restaurante_costo CHECK (costo_usd >= 0)');

        // Solo los roles de restaurante tienen restaurante.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('restaurante_id')->nullable()->after('rol')->constrained('restaurantes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('restaurante_id');
        });
        Schema::dropIfExists('costos_restaurante');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('restaurantes');
    }
};
