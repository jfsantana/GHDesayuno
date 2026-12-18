<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4.7: la comida de cada desayuno sale de su artículo del ICG (régimen o consumo).
 * - Cada comida vigente tiene un artículo del ICG distinto (único por hotel) y su descripción.
 * - El campo "Artículos de desayuno adicional" sale del hotel: sus códigos pasan a comidas.
 * - Datos: el desayuno actual queda con el régimen 2660 (Desayuno Inc) y se crea "Desayuno adicional" con cada
 *   artículo que tenía el hotel (2173), con el mismo precio y costo. Revisarlo en Comidas tras migrar.
 */
return new class extends Migration
{
    private const REGIMEN_DESAYUNO = '2660';

    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('descripcion_icg', 100)->nullable()->after('codigo_icg');
            $table->string('icg_abierto', 20)->nullable()->storedAs('IF(cerrado_en IS NULL, codigo_icg, NULL)');
        });

        Schema::table('derechos', fn (Blueprint $table) => $table->boolean('sin_comida')->default(false)->after('producto_id'));

        foreach (DB::table('hoteles')->get() as $hotel) {
            $this->repartir($hotel);
        }

        Schema::table('productos', fn (Blueprint $table) => $table->unique(['hotel_id', 'icg_abierto']));
        Schema::table('hoteles', fn (Blueprint $table) => $table->dropColumn('articulos_desayuno'));
    }

    public function down(): void
    {
        Schema::table('hoteles', fn (Blueprint $table) => $table->string('articulos_desayuno', 255)->default('2173')->after('correos_aviso_semanal'));

        foreach (DB::table('hoteles')->get() as $hotel) {
            $codigos = DB::table('productos')->where('hotel_id', $hotel->id)->whereNull('cerrado_en')->where('codigo', 'like', 'DES-AD%')
                ->whereNotNull('codigo_icg')->orderBy('codigo')->pluck('codigo_icg')->all();
            DB::table('hoteles')->where('id', $hotel->id)->update(['articulos_desayuno' => $codigos === [] ? '2173' : implode(', ', $codigos)]);
        }

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'icg_abierto']);
            $table->dropColumn(['icg_abierto', 'descripcion_icg']);
        });
        Schema::table('derechos', fn (Blueprint $table) => $table->dropColumn('sin_comida'));
    }

    private function repartir(object $hotel): void
    {
        $vigentes = fn () => DB::table('productos')->where('hotel_id', $hotel->id)->whereNull('cerrado_en');
        $desayuno = $vigentes()->where('tipo', 'DESAYUNO')->orderBy('codigo')->first();

        if (! $desayuno) {
            return;
        }

        if (! $vigentes()->where('codigo_icg', self::REGIMEN_DESAYUNO)->exists() && blank($desayuno->codigo_icg)) {
            DB::table('productos')->where('id', $desayuno->id)->update(['codigo_icg' => self::REGIMEN_DESAYUNO, 'descripcion_icg' => 'Desayuno Inc']);
        }

        $articulos = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $hotel->articulos_desayuno)))));
        $n = 0;

        foreach ($articulos as $articulo) {
            if ($vigentes()->where('codigo_icg', $articulo)->exists()) {
                continue;
            }

            $n++;
            $codigo = $n === 1 ? 'DES-AD' : "DES-AD{$n}";
            $ahora = now();
            DB::table('productos')->insert([
                'hotel_id' => $hotel->id, 'tipo' => 'DESAYUNO', 'codigo' => $codigo, 'codigo_icg' => $articulo,
                'descripcion_icg' => $articulo === '2173' ? 'DESAYUNO' : null,
                'nombre' => $n === 1 ? 'Desayuno adicional' : "Desayuno adicional {$articulo}",
                'precio_venta_usd' => $desayuno->precio_venta_usd, 'costo_base_usd' => $desayuno->costo_base_usd,
                'version' => 1, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);

            // El mismo costo propio de cada restaurante que tenía el desayuno.
            foreach (DB::table('costos_restaurante')->where('producto_codigo', $desayuno->codigo)->whereNull('cerrado_en')->get() as $costo) {
                DB::table('costos_restaurante')->insert([
                    'restaurante_id' => $costo->restaurante_id, 'producto_codigo' => $codigo, 'costo_usd' => $costo->costo_usd,
                    'vigente_desde' => $ahora, 'creado_por' => $costo->creado_por, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }
};
