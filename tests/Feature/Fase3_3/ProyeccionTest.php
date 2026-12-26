<?php

namespace Tests\Feature\Fase3_3;

use App\Models\User;
use App\Support\Tableros\Proyeccion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proyección de comidas en el tablero del administrativo del restaurante (2026-12-21).
 * Hoy es 2026-12-21. Reservas inventadas:
 * - 7001: DI, 2 adultos, del 21 al 24 → desayuno de 2 los días 22, 23 y 24.
 * - 7002: DI, 3 adultos, del 22 al 24 → desayuno de 3 los días 23 y 24.
 * - 7003: solo alojamiento, 2 adultos, del 21 al 25, con 3 desayunos adicionales cargados el 23 → vigentes del 23 al 25.
 */
class ProyeccionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-21 08:00:00');
        $this->ticketHabitacion('7001', '2026-12-21', '2026-12-24', pax: 2, habitacion: 101);
        $this->ticketHabitacion('7002', '2026-12-22', '2026-12-24', pax: 3, habitacion: 102);
        $this->ticketHabitacion('7003', '2026-12-21', '2026-12-25', pax: 2, habitacion: 103, regimen: 'SA', adicionales: ['2026-12-23' => 3]);
    }

    private function admin(): static
    {
        return $this->actingAs(User::where('usuario', 'restaurante')->firstOrFail());
    }

    public function test_p3_3_11_por_defecto_proyecta_de_hoy_a_siete_dias_sin_reservas_ni_nombres(): void
    {
        $filas = Proyeccion::desdeConsulta(null, null)[0]->filas();

        $this->assertSame(['2026-12-21', '2026-12-28'], [Proyeccion::desdeConsulta(null, null)[0]->desde->toDateString(), Proyeccion::desdeConsulta(null, null)[0]->hasta->toDateString()]);
        $this->assertSame(
            ['2026-12-22' => [2, 0], '2026-12-23' => [5, 3], '2026-12-24' => [5, 3], '2026-12-25' => [0, 3]],
            $filas->mapWithKeys(fn ($f) => [$f->dia->toDateString() => [$f->regimen, $f->adicionales]])->all(),
        );
        $this->assertSame(12, Proyeccion::desdeConsulta(null, null)[0]->totalRegimen());

        $this->admin()->get(route('restaurante.tablero'))->assertOk()
            ->assertSee('Proyección de comidas')->assertSee('21/12/2026 al 28/12/2026', false)
            ->assertSeeInOrder(['22/12/2026', 'Desayuno', '2', '0'])
            ->assertSeeInOrder(['23/12/2026', 'Desayuno', '5', '3'])
            ->assertDontSee('7001')->assertDontSee('7002')->assertDontSee('7003')->assertDontSee('Huésped');
    }

    public function test_p3_3_12_el_rango_se_puede_cambiar_hasta_quince_dias(): void
    {
        $this->admin()->get(route('restaurante.tablero', ['desde' => '2026-12-23', 'hasta' => '2026-12-23']))->assertOk()
            ->assertSee('23/12/2026 al 23/12/2026', false)->assertSee('23/12/2026')->assertDontSee('22/12/2026')->assertDontSee('24/12/2026');

        // El límite es hoy + 15 días: 2027-01-05.
        $this->admin()->get(route('restaurante.tablero', ['desde' => '2026-12-21', 'hasta' => '2027-01-05']))->assertOk()
            ->assertSee('21/12/2026 al 05/01/2027', false)->assertDontSee('como máximo');

        foreach ([
            ['2026-12-21', '2027-01-06', 'La proyección llega como máximo a 15 días desde hoy (05/01/2027).'],
            ['2026-12-20', '2026-12-25', 'La fecha de inicio no puede ser anterior a hoy.'],
            ['2026-12-25', '2026-12-23', 'La fecha final no puede ser anterior a la de inicio.'],
            ['no-es-fecha', '2026-12-23', 'La fecha de inicio no es válida.'],
        ] as [$desde, $hasta, $mensaje]) {
            // Con un rango que no vale, avisa y muestra el de por defecto.
            $this->admin()->get(route('restaurante.tablero', ['desde' => $desde, 'hasta' => $hasta]))->assertOk()
                ->assertSee($mensaje)->assertSee('21/12/2026 al 28/12/2026', false);
        }
    }

    public function test_p3_3_13_la_proyeccion_va_paginada(): void
    {
        // 7004 desayuna todos los días del 21 de diciembre al 5 de enero: 16 filas, más que una página.
        $this->ticketHabitacion('7004', '2026-12-20', '2027-01-10', pax: 1, habitacion: 104);
        $consulta = ['desde' => '2026-12-21', 'hasta' => '2027-01-05'];

        $this->assertSame(16, Proyeccion::desdeConsulta('2026-12-21', '2027-01-05')[0]->filas()->count());
        $this->admin()->get(route('restaurante.tablero', $consulta))->assertOk()
            ->assertSee('<td>21/12/2026</td>', false)->assertDontSee('<td>05/01/2027</td>', false)->assertSee('proyeccion=2', false);
        $this->admin()->get(route('restaurante.tablero', $consulta + ['proyeccion' => 2]))->assertOk()
            ->assertSee('<td>05/01/2027</td>', false)->assertDontSee('<td>21/12/2026</td>', false);
    }

    public function test_p3_3_14_solo_el_administrativo_del_restaurante_la_ve(): void
    {
        foreach (['recepcion', 'cajero'] as $usuario) {
            $this->actingAs(User::where('usuario', $usuario)->firstOrFail())->get(route('restaurante.tablero'))->assertForbidden();
        }
    }

    public function test_p3_3_16_separa_los_huespedes_en_casa_de_las_reservas_por_llegar(): void
    {
        // 7002 todavía no llegó (habitación sin ocupar en el ICG): sus desayunos son "por llegar"; 7001 y 7003 ya están en casa.
        DB::table('reserva_habitaciones')->where('habitacion', 102)->update(['estado' => 1]);

        $filas = Proyeccion::desdeConsulta(null, null)[0]->filas()->keyBy(fn ($f) => $f->dia->toDateString());

        $this->assertSame([2, 0, 0, 0], [$filas['2026-12-22']->regimen_casa, $filas['2026-12-22']->regimen_llegar, $filas['2026-12-22']->adicionales_casa, $filas['2026-12-22']->adicionales_llegar]);
        $this->assertSame([2, 3, 3, 0], [$filas['2026-12-23']->regimen_casa, $filas['2026-12-23']->regimen_llegar, $filas['2026-12-23']->adicionales_casa, $filas['2026-12-23']->adicionales_llegar]);
        $this->assertSame(5, $filas['2026-12-23']->regimen);

        $this->admin()->get(route('restaurante.tablero'))->assertOk()->assertSee('En casa')->assertSee('Por llegar');
    }

    public function test_p3_3_17_el_gerente_ve_la_proyeccion_y_los_demas_roles_del_hotel_no(): void
    {
        $this->actingAs(User::where('usuario', 'gerente')->firstOrFail())->get(route('gerente.proyeccion'))->assertOk()
            ->assertSee('Proyección de comidas')->assertSee('En casa')->assertSee('Por llegar')
            ->assertSeeInOrder(['22/12/2026', 'Desayuno', '2'])
            ->assertDontSee('7001')->assertDontSee('7002')->assertDontSee('7003');

        $this->actingAs(User::where('usuario', 'gerente')->firstOrFail())->get(route('gerente.proyeccion', ['desde' => '2026-12-23', 'hasta' => '2026-12-23']))->assertOk()
            ->assertSee('23/12/2026 al 23/12/2026', false);

        foreach (['recepcion', 'cajero', 'restaurante'] as $usuario) {
            $this->actingAs(User::where('usuario', $usuario)->firstOrFail())->get(route('gerente.proyeccion'))->assertForbidden();
        }
    }
}
