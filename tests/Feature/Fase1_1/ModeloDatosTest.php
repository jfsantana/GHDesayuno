<?php

namespace Tests\Feature\Fase1_1;

use App\Models\Auditoria;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class ModeloDatosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hotel(): Hotel
    {
        return Hotel::actual();
    }

    private function reserva(string $numero = 'R-1001'): ReservaRef
    {
        return ReservaRef::create([
            'num_reserva' => $numero, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'estado_icg' => 3,
            'nombre_titular' => 'Titular de Prueba', 'leida_en' => now(),
        ]);
    }

    private function tarjeta(array $datos = []): Tarjeta
    {
        $datos['reserva_ref_id'] ??= $this->reserva()->id;

        return Tarjeta::create($datos + [
            'codigo' => 'ABC234', 'token_qr' => str_repeat('a', 64),
            'valido_desde' => '2026-12-10', 'valido_hasta' => '2026-12-12', 'total_usd' => 24, 'estado' => Tarjeta::ACTIVA,
            'origen' => Tarjeta::RECEPCION, 'emitida_en' => now(),
        ]);
    }

    public function test_p1_1_01_migraciones_y_seeder_dejan_el_hotel_y_un_usuario_por_rol(): void
    {
        $this->assertSame(1, Hotel::count());
        $this->assertSame('GHINN', Hotel::actual()->codigo);

        foreach (User::ROLES as $rol) {
            $this->assertTrue(User::where('rol', $rol)->exists(), "Falta un usuario con rol {$rol}");
        }

        $this->assertSame(User::ADMIN_ALL, User::where('usuario', 'jsantana')->value('rol'));
        $this->assertSame(3, $this->hotel()->restaurantes()->count());

        // Hoy el hotel solo ofrece desayuno: una comida por artículo del ICG, régimen y consumo (Fase 4.7).
        $this->assertSame(['2660', '2173'], $this->hotel()->productos()->where('tipo', Producto::DESAYUNO)->orderBy('id')->pluck('codigo_icg')->all());
        $this->assertSame('DES', Producto::desayuno()?->codigo);
    }

    public function test_p1_1_02_la_base_impide_consumidos_por_encima_de_cantidad(): void
    {
        $linea = TarjetaLinea::create([
            'tarjeta_id' => $this->tarjeta()->id, 'producto_id' => Producto::first()->id, 'cantidad' => 2, 'precio_venta_usd' => 12,
        ]);

        $this->expectException(QueryException::class);

        // Directo a la base, sin pasar por ninguna validación de la aplicación.
        DB::table('tarjeta_lineas')->where('id', $linea->id)->update(['consumidos' => 3]);
    }

    /** V0.1 R32 (P4.1-04): la semana se calcula en Caracas aunque el servidor esté en UTC. */
    public function test_p1_1_03_periodo_actual_crea_la_semana_del_servidor_en_caracas(): void
    {
        Periodo::query()->delete();
        // 2026-12-14 02:00 UTC todavía es domingo 13 en Caracas (UTC-4): semana 50, no 51.
        Carbon::setTestNow(Carbon::parse('2026-12-14 02:00:00', 'UTC'));

        $periodo = Periodo::actual($this->hotel());

        $this->assertSame('2026-S50', $periodo->codigo);
        $this->assertSame('2026-12-07', $periodo->inicio->toDateString());
        $this->assertSame('2026-12-13', $periodo->fin->toDateString());
    }

    public function test_p1_1_04_periodo_actual_dos_veces_no_duplica(): void
    {
        Carbon::setTestNow('2026-12-14 10:00:00');

        $primero = Periodo::actual($this->hotel());
        $segundo = Periodo::actual($this->hotel());

        $this->assertTrue($primero->is($segundo));
        $this->assertSame(1, Periodo::where('codigo', '2026-S51')->count());

        $this->expectException(UniqueConstraintViolationException::class);
        Periodo::create(['hotel_id' => $this->hotel()->id, 'anio' => 2026, 'semana' => 51, 'codigo' => '2026-S51']);
    }

    /** Lunes 00:00 y domingo 23:59 caen en su semana, también en el cambio de año ISO (2026 tiene 53 semanas). */
    public function test_p1_1_05_periodo_actual_en_el_cambio_de_semana(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 23:59:59', 'America/Caracas'));
        $this->assertSame('2026-S51', Periodo::actual($this->hotel())->codigo);

        Carbon::setTestNow(Carbon::parse('2026-12-21 00:00:00', 'America/Caracas'));
        $this->assertSame('2026-S52', Periodo::actual($this->hotel())->codigo);

        Carbon::setTestNow(Carbon::parse('2027-01-01 10:00:00', 'America/Caracas'));
        $this->assertSame('2026-S53', Periodo::actual($this->hotel())->codigo);

        Carbon::setTestNow(Carbon::parse('2027-01-04 00:00:00', 'America/Caracas'));
        $this->assertSame('2027-S01', Periodo::actual($this->hotel())->codigo);
    }

    public function test_p1_1_06_la_base_rechaza_codigo_repetido(): void
    {
        $this->tarjeta();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->tarjeta(['token_qr' => str_repeat('b', 64), 'reserva_ref_id' => $this->reserva('R-1002')->id]);
    }

    public function test_p1_1_06_la_base_rechaza_token_repetido(): void
    {
        $this->tarjeta();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->tarjeta(['codigo' => 'XYZ789', 'reserva_ref_id' => $this->reserva('R-1002')->id]);
    }

    public function test_p1_1_07_el_modelo_impide_modificar_la_auditoria(): void
    {
        $registro = Auditoria::create(['momento' => now(), 'accion' => 'PRUEBA', 'entidad' => 'tarjetas', 'entidad_id' => 1]);

        $this->expectException(LogicException::class);
        $registro->update(['accion' => 'OTRA']);
    }

    public function test_p1_1_07_el_modelo_impide_borrar_la_auditoria(): void
    {
        $registro = Auditoria::create(['momento' => now(), 'accion' => 'PRUEBA', 'entidad' => 'tarjetas', 'entidad_id' => 1]);

        $this->expectException(LogicException::class);
        $registro->delete();
    }

    public function test_p1_1_07_el_modelo_impide_modificar_o_borrar_auditoria_en_masa(): void
    {
        Auditoria::create(['momento' => now(), 'accion' => 'PRUEBA', 'entidad' => 'tarjetas', 'entidad_id' => 1]);

        try {
            Auditoria::where('accion', 'PRUEBA')->update(['accion' => 'OTRA']);
            $this->fail('La actualización masiva debió rechazarse.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        Auditoria::where('accion', 'PRUEBA')->delete();
    }

    public function test_p1_1_08_no_quedan_tablas_del_sistema_base_que_no_aplican(): void
    {
        foreach (['pagos', 'categorias', 'empresas', 'eventos', 'puestos', 'venta_items', 'entregas_log'] as $tabla) {
            $this->assertFalse(Schema::hasTable($tabla), "La tabla {$tabla} no debería existir");
        }

        // /t/ es ahora la página del huésped por token (Fase 2.1): un código legible nunca abre una tarjeta.
        $this->get('/t/ABC234')->assertOk()->assertSee('No encontramos esta tarjeta');
    }

    public function test_una_sola_tarjeta_activa_por_reserva(): void
    {
        $primera = $this->tarjeta();

        try {
            $this->tarjeta(['codigo' => 'XYZ789', 'token_qr' => str_repeat('b', 64), 'reserva_ref_id' => $primera->reserva_ref_id]);
            $this->fail('La base debió rechazar una segunda tarjeta activa para la misma reserva.');
        } catch (UniqueConstraintViolationException) {
        }

        // Anulada la primera, la reserva puede tener una nueva.
        $primera->update(['estado' => Tarjeta::ANULADA]);
        $nueva = $this->tarjeta(['codigo' => 'XYZ789', 'token_qr' => str_repeat('b', 64), 'reserva_ref_id' => $primera->reserva_ref_id]);

        $this->assertTrue($nueva->exists);
    }

    public function test_solo_una_version_abierta_por_codigo_de_comida(): void
    {
        $comida = Producto::where('codigo', 'DES')->first();

        $this->expectException(UniqueConstraintViolationException::class);
        Producto::create($comida->only(['hotel_id', 'tipo', 'codigo', 'nombre', 'precio_venta_usd', 'costo_base_usd']) + ['version' => 2]);
    }

    public function test_la_base_impide_un_costo_mayor_que_el_precio_de_venta(): void
    {
        $this->expectException(QueryException::class);

        Producto::create([
            'hotel_id' => $this->hotel()->id, 'tipo' => Producto::CENA, 'codigo' => 'CEN-X', 'nombre' => 'Cena X',
            'precio_venta_usd' => 10, 'costo_base_usd' => 11,
        ]);
    }

    public function test_costo_de_un_restaurante_usa_el_propio_o_el_base(): void
    {
        [$conPropio, $sinPropio] = $this->hotel()->restaurantes()->orderBy('id')->take(2)->get();
        $desayuno = Producto::where('codigo', 'DES')->first();

        $conPropio->costos()->create(['producto_codigo' => 'DES', 'costo_usd' => 8, 'vigente_desde' => now()]);

        $this->assertSame('8.00', $conPropio->costoDe($desayuno));
        $this->assertSame('9.00', $sinPropio->costoDe($desayuno));
    }
}
