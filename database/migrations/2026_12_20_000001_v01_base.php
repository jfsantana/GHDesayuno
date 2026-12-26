<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4.1 (docs/PROPUESTA-FASE-4.1.md): administrador financiero, solo USD, periodos semanales y
 * configuración nueva del hotel. Los periodos mensuales de V0 quedan como historia (semana vacía);
 * cada entrega y cada ajuste pasa a la semana de su fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY rol ENUM('admin_all', 'admin_hotel', 'admin_financiero', 'gerente_hotel', 'recepcionista', 'cajero_restaurante', 'admin_restaurante') NOT NULL");

        Schema::table('periodos', function (Blueprint $table) {
            $table->unsignedTinyInteger('mes')->nullable()->change();
            $table->string('codigo', 8)->change();
            $table->unsignedTinyInteger('semana')->nullable()->after('mes');
            $table->date('inicio')->nullable()->after('semana');
            $table->date('fin')->nullable()->after('inicio');
            $table->unique(['hotel_id', 'anio', 'semana']);
        });

        // Solo USD: la tasa por entrega deja de registrarse. Lo ya guardado queda como historia.
        Schema::table('consumos', function (Blueprint $table) {
            $table->foreignId('tasa_id')->nullable()->change();
            $table->decimal('costo_bs', 14, 2)->nullable()->change();
        });

        Schema::table('ajustes', function (Blueprint $table) {
            $table->foreignId('tasa_id')->nullable()->change();
            $table->decimal('monto_bs', 16, 2)->nullable()->change();
        });

        Schema::table('hoteles', function (Blueprint $table) {
            $table->string('correo_financiero')->nullable()->after('correo_gerente');
            $table->string('correos_aviso_semanal', 1000)->nullable()->after('correo_financiero');
            $table->string('articulos_desayuno', 255)->default('2173')->after('correos_aviso_semanal');
            $table->boolean('bebes_desayunan')->default(false)->after('articulos_desayuno');
            $table->string('carta_blanca_campos', 255)->default('CARGOCOMTC=T')->after('bebes_desayunan');
            $table->string('carta_blanca_limite', 60)->nullable()->after('carta_blanca_campos');
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->string('codigo_icg', 20)->nullable()->after('codigo');
        });

        $this->pasarASemanas();
    }

    /** Cada consumo va a la semana de su entrega y cada ajuste a la de su registro. */
    private function pasarASemanas(): void
    {
        $zona = config('app.timezone');
        $semanas = [];

        $periodo = function (int $hotelId, string $fecha) use (&$semanas, $zona): int {
            $dia = CarbonImmutable::parse($fecha, $zona);
            $clave = $hotelId.':'.$dia->isoWeekYear().':'.$dia->isoWeek();

            if (! isset($semanas[$clave])) {
                $datos = ['hotel_id' => $hotelId, 'anio' => $dia->isoWeekYear(), 'semana' => $dia->isoWeek()];
                $id = DB::table('periodos')->where($datos)->value('id');
                $semanas[$clave] = $id ?? DB::table('periodos')->insertGetId($datos + [
                    'codigo' => sprintf('%d-S%02d', $dia->isoWeekYear(), $dia->isoWeek()), 'estado' => 'ABIERTO',
                    'inicio' => $dia->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                    'fin' => $dia->endOfWeek(CarbonImmutable::SUNDAY)->toDateString(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $semanas[$clave];
        };

        $consumos = DB::table('consumos as c')->join('periodos as p', 'p.id', '=', 'c.periodo_id')
            ->selectRaw('p.hotel_id, DATE(c.entregado_en) AS dia')->distinct()->get();

        foreach ($consumos as $c) {
            DB::table('consumos')->whereRaw('DATE(entregado_en) = ?', [$c->dia])
                ->whereIn('periodo_id', DB::table('periodos')->where('hotel_id', $c->hotel_id)->select('id'))
                ->update(['periodo_id' => $periodo($c->hotel_id, $c->dia)]);
        }

        foreach (DB::table('ajustes as a')->join('periodos as p', 'p.id', '=', 'a.periodo_id')->select('a.id', 'p.hotel_id', 'a.created_at')->get() as $a) {
            DB::table('ajustes')->where('id', $a->id)->update(['periodo_id' => $periodo($a->hotel_id, CarbonImmutable::parse($a->created_at)->timezone($zona)->toDateString())]);
        }
    }

    /** Solo la estructura: las entregas quedan en sus semanas. */
    public function down(): void
    {
        Schema::table('productos', fn (Blueprint $table) => $table->dropColumn('codigo_icg'));
        Schema::table('hoteles', fn (Blueprint $table) => $table->dropColumn([
            'correo_financiero', 'correos_aviso_semanal', 'articulos_desayuno', 'bebes_desayunan', 'carta_blanca_campos', 'carta_blanca_limite',
        ]));
        Schema::table('periodos', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'anio', 'semana']);
            $table->dropColumn(['semana', 'inicio', 'fin']);
        });
        DB::statement("ALTER TABLE users MODIFY rol ENUM('admin_all', 'admin_hotel', 'gerente_hotel', 'recepcionista', 'cajero_restaurante', 'admin_restaurante') NOT NULL");
    }
};
