<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4.8 (Parte A): comidas por tipo con su horario y corrección de consumos por el restaurante.
 * - Tipos de comida (tabla nueva): cada uno con su horario y la marca del régimen del ICG que lo da (desayuno,
 *   almuerzo o cena; un tipo creado por el hotel no tiene marca y solo llega por consumos). El horario del
 *   desayuno sale del hotel y deja de estar allí.
 * - Comidas: sin el tipo OTRO. Un artículo de régimen puede estar en una comida de cada tipo que incluya:
 *   el único pasa a ser (hotel, artículo, tipo) y el formulario impide que un consumo esté en dos comidas.
 * - Derechos y contingencias: de qué tipo de comida son.
 * - Consumos: estado ANULADO (corrección del restaurante) y el registro de cada corrección.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_comida', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hoteles')->restrictOnDelete();
            $table->string('codigo', 20);
            $table->string('nombre', 40);
            $table->string('singular', 40);
            $table->string('plural', 40);
            $table->boolean('femenino')->default(false);
            $table->char('letra', 1);
            $table->time('inicio');
            $table->time('cierre');
            $table->enum('regimen', ['DESAYUNO', 'ALMUERZO', 'CENA'])->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['hotel_id', 'codigo']);
            $table->unique(['hotel_id', 'letra']);
            $table->unique(['hotel_id', 'regimen']);
        });

        foreach (DB::table('hoteles')->get() as $hotel) {
            $ahora = now();
            DB::table('tipos_comida')->insert([
                ['hotel_id' => $hotel->id, 'codigo' => 'DESAYUNO', 'nombre' => 'Desayuno', 'singular' => 'desayuno', 'plural' => 'desayunos', 'femenino' => false, 'letra' => 'D',
                    'inicio' => $hotel->desayuno_inicio, 'cierre' => $hotel->desayuno_cierre, 'regimen' => 'DESAYUNO', 'orden' => 1, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
                ['hotel_id' => $hotel->id, 'codigo' => 'ALMUERZO', 'nombre' => 'Almuerzo', 'singular' => 'almuerzo', 'plural' => 'almuerzos', 'femenino' => false, 'letra' => 'A',
                    'inicio' => '12:00', 'cierre' => '15:00', 'regimen' => 'ALMUERZO', 'orden' => 2, 'activo' => false, 'created_at' => $ahora, 'updated_at' => $ahora],
                ['hotel_id' => $hotel->id, 'codigo' => 'CENA', 'nombre' => 'Cena', 'singular' => 'cena', 'plural' => 'cenas', 'femenino' => true, 'letra' => 'C',
                    'inicio' => '19:00', 'cierre' => '22:00', 'regimen' => 'CENA', 'orden' => 3, 'activo' => false, 'created_at' => $ahora, 'updated_at' => $ahora],
            ]);
        }

        Schema::table('hoteles', fn (Blueprint $table) => $table->dropColumn(['desayuno_inicio', 'desayuno_cierre']));

        DB::table('productos')->where('tipo', 'OTRO')->update(['tipo' => 'DESAYUNO']);
        // El tipo es el código de un tipo de comida (puede haber tipos creados por el hotel).
        DB::statement('ALTER TABLE productos MODIFY tipo VARCHAR(20) NOT NULL');

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'icg_abierto']);
            $table->dropColumn('icg_abierto');
        });
        Schema::table('productos', function (Blueprint $table) {
            $table->string('icg_abierto', 45)->nullable()->storedAs("IF(cerrado_en IS NULL, CONCAT(codigo_icg, '|', tipo), NULL)");
            $table->unique(['hotel_id', 'icg_abierto']);
        });

        Schema::table('derechos', function (Blueprint $table) {
            $table->string('tipo', 20)->default('DESAYUNO')->after('origen');
        });

        Schema::table('contingencias', function (Blueprint $table) {
            $table->string('tipo', 20)->default('DESAYUNO')->after('cantidad');
        });

        DB::statement("ALTER TABLE consumos MODIFY estado_aprobacion ENUM('APROBADO','PENDIENTE','RECHAZADO','ANULADO') NOT NULL DEFAULT 'APROBADO'");

        Schema::create('correcciones_consumo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consumo_id')->constrained('consumos')->restrictOnDelete();
            $table->foreignId('restaurante_id')->constrained('restaurantes')->restrictOnDelete();
            $table->enum('accion', ['ANULAR', 'CAMBIAR']);
            $table->foreignId('producto_antes_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_despues_id')->nullable()->constrained('productos')->restrictOnDelete();
            $table->decimal('costo_antes_usd', 10, 2);
            $table->decimal('costo_despues_usd', 10, 2);
            $table->string('motivo', 255);
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['restaurante_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correcciones_consumo');
        DB::table('consumos')->where('estado_aprobacion', 'ANULADO')->update(['estado_aprobacion' => 'RECHAZADO']);
        DB::statement("ALTER TABLE consumos MODIFY estado_aprobacion ENUM('APROBADO','PENDIENTE','RECHAZADO') NOT NULL DEFAULT 'APROBADO'");
        Schema::table('contingencias', fn (Blueprint $table) => $table->dropColumn('tipo'));
        Schema::table('derechos', fn (Blueprint $table) => $table->dropColumn('tipo'));

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'icg_abierto']);
            $table->dropColumn('icg_abierto');
        });
        DB::table('productos')->whereNotIn('tipo', ['DESAYUNO', 'ALMUERZO', 'CENA'])->update(['tipo' => 'OTRO']);
        DB::statement("ALTER TABLE productos MODIFY tipo ENUM('DESAYUNO','ALMUERZO','CENA','OTRO') NOT NULL");
        Schema::table('productos', function (Blueprint $table) {
            $table->string('icg_abierto', 20)->nullable()->storedAs('IF(cerrado_en IS NULL, codigo_icg, NULL)');
            $table->unique(['hotel_id', 'icg_abierto']);
        });

        Schema::table('hoteles', function (Blueprint $table) {
            $table->time('desayuno_inicio')->default('06:30')->after('ciudad');
            $table->time('desayuno_cierre')->default('10:30')->after('desayuno_inicio');
        });

        foreach (DB::table('tipos_comida')->where('codigo', 'DESAYUNO')->get() as $tipo) {
            DB::table('hoteles')->where('id', $tipo->hotel_id)->update(['desayuno_inicio' => $tipo->inicio, 'desayuno_cierre' => $tipo->cierre]);
        }

        Schema::dropIfExists('tipos_comida');
    }
};
