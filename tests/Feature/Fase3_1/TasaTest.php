<?php

namespace Tests\Feature\Fase3_1;

use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Entregas\TasaDelDia;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Fase 3.1 · Tasa de cambio: solo desde COTIZACIONES del ICG, nunca a mano (DECISIONES §2.20 y §2.22). */
class TasaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const ALERTA = 'Revisa que el ICG esté recibiendo la tasa del BCV.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    public function test_p3_1_01_lectura_de_cotizaciones_con_origen_icg(): void
    {
        $this->icg->agregarTasa('2026-12-11', '939.32330000');

        $tasa = app(TasaDelDia::class)->para(CarbonImmutable::today());

        $this->assertSame('2026-12-11', $tasa->fecha->toDateString());
        $this->assertSame('939.32330000', $tasa->tasa);
        $this->assertSame(TasaCambio::ICG, $tasa->origen);
        $this->assertNull($tasa->usuario_id);
    }

    public function test_p3_1_02_no_hay_registro_manual(): void
    {
        $this->icg->agregarTasa('2026-12-11', '939.32330000');
        $rutas = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'tasa') && ! in_array('GET', $r->methods(), true));
        $this->assertCount(0, $rutas);

        $this->actingAs($this->usuario('admin'))->get(route('admin.hotel.edit'))->assertOk()
            ->assertSee('Tasa del dólar')->assertSee('Bs 939,3233')->assertSee('No se registra a mano.')
            ->assertDontSee('name="tasa"', false);
    }

    public function test_p3_1_03_dos_lecturas_del_mismo_dia_no_duplican(): void
    {
        $this->icg->agregarTasa('2026-12-11', '939.32330000');
        $tasas = app(TasaDelDia::class);

        $tasas->traerDelIcg(CarbonImmutable::today());
        $tasas->traerDelIcg(CarbonImmutable::today());
        $tasas->para(CarbonImmutable::today());

        $this->assertSame(1, TasaCambio::count());
    }

    public function test_p3_1_04_dia_sin_tasa_usa_la_ultima(): void
    {
        $this->icg->agregarTasa('2026-12-09', '930.00000000');

        $tasa = app(TasaDelDia::class)->para(CarbonImmutable::today());

        $this->assertSame('2026-12-09', $tasa->fecha->toDateString());
    }

    public function test_p3_1_05_costo_en_bolivares_a_2_decimales(): void
    {
        $this->assertSame('8453.91', Entrega::bolivares('9.00', '939.32330000'));
        $this->assertSame('2817.97', Entrega::bolivares('3.00', '939.32330000'));
    }

    public function test_p3_1_06_alerta_con_mas_de_3_dias(): void
    {
        $admin = $this->usuario('admin');

        // 3 días: sin alerta.
        $this->icg->agregarTasa('2026-12-08', '930.00000000');
        $this->actingAs($admin)->get(route('admin.hotel.edit'))->assertOk()->assertDontSee(self::ALERTA)->assertSee('hace 3 días');

        // 4 días: alerta en todas las pantallas del administrador, nunca para el resto.
        $this->travelTo('2026-12-12 08:00:00');
        $this->actingAs($admin)->get(route('admin.hotel.edit'))->assertSee(self::ALERTA)->assertSee('es del 08/12/2026 (hace 4 días)');
        $this->actingAs($admin)->get(route('admin.restaurantes.index'))->assertSee(self::ALERTA);
        foreach (['gerente', 'recepcion', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->followingRedirects()->get('/')->assertOk()->assertDontSee(self::ALERTA);
        }

        // Llega la tasa nueva al ICG: la alerta se va (lectura cada 10 minutos).
        $this->icg->agregarTasa('2026-12-12', '945.00000000');
        $this->travel(11)->minutes();
        $this->actingAs($admin)->get(route('admin.hotel.edit'))->assertDontSee(self::ALERTA)->assertSee('(hoy)');
    }

    public function test_p3_1_07_sin_ninguna_tasa_la_alerta_lo_dice(): void
    {
        $this->actingAs($this->usuario('admin'))->get(route('admin.hotel.edit'))
            ->assertSee('No hay tasa del dólar en COTIZACIONES del ICG')->assertSee('Todavía no hay tasa.');
    }
}
