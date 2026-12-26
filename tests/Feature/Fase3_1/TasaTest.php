<?php

namespace Tests\Feature\Fase3_1;

use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Entregas\TasaDelDia;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Fase 3.1 · Tasa de cambio desde COTIZACIONES del ICG. Desde la v0.1 (R30, R31) ya no se muestra ni se usa
 * en las entregas: queda como referencia para la tasa acordada del cierre de pago (Fase 4.6).
 */
class TasaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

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

        // Solo USD (V0.1 R30): Admin → Hotel ya no muestra la tasa.
        $this->actingAs($this->usuario('admin'))->get(route('admin.hotel.edit'))->assertOk()
            ->assertDontSee('Tasa del dólar')->assertDontSee('939,3233')->assertDontSee('name="tasa"', false);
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

    /** V0.1 R30: la alerta de tasa vieja se quitó; nadie la ve, aunque la tasa tenga días o no exista. */
    public function test_p3_1_06_sin_alerta_de_tasa_vieja(): void
    {
        $this->icg->agregarTasa('2026-12-01', '930.00000000');

        foreach (['admin', 'gerente', 'recepcion', 'restaurante', 'financiero'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->followingRedirects()->get('/')->assertOk()
                ->assertDontSee('ICG esté recibiendo la tasa')->assertDontSee('No hay tasa del dólar');
        }
    }
}
