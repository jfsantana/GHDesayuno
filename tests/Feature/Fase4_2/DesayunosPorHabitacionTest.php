<?php

namespace Tests\Feature\Fase4_2;

use App\Models\Auditoria;
use App\Models\Derecho;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\ReservaHabitacion;
use App\Models\ReservaRef;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\ReservaIcg;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Fase 4.2 · ICG y desayunos por habitación (docs/PROPUESTA-FASE-4.2.md). Solo datos inventados. */
class DesayunosPorHabitacionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 09:00:00');
    }

    private function sincronizador(): Sincronizador
    {
        return app(Sincronizador::class);
    }

    /** Reserva de una habitación (101) del 10 al 13/12: 3 noches. */
    private function reserva(string $numero = '5001', string $regimen = 'DI', bool $conDesayuno = true, int $adultos = 2, int $ninos = 1, int $bebes = 0, string $salida = '2026-12-13'): void
    {
        $this->icg->agregarReserva($numero, '2026-12-10', $salida, lineas: [
            IcgFalso::linea(entrada: '2026-12-10', salida: $salida, regimen: $regimen, pax: $adultos, ninos: $ninos),
        ]);
        $this->icg->agregarNoches($numero, '2026-12-10', $salida, regimen: $regimen, conDesayuno: $conDesayuno, adultos: $adultos, ninos: $ninos, bebes: $bebes);
    }

    /** @return array<string, array{regimen: int, adicionales: int, total: int}> día Y-m-d => desayunos */
    private function dias(string $numero = '5001', int $linea = 1): array
    {
        $hab = ReservaRef::where('num_reserva', $numero)->firstOrFail()->habitacionesIcg()->where('linea', $linea)->with('derechos')->firstOrFail();
        $dias = [];

        foreach ($hab->dias() as $d) {
            $dias[$d['dia']->toDateString()] = ['regimen' => $d['regimen'], 'adicionales' => $d['adicionales'], 'total' => $d['total']];
        }

        return $dias;
    }

    private function totales(string $numero = '5001'): array
    {
        return array_map(fn ($d) => $d['total'], $this->dias($numero));
    }

    public function test_p4_2_01_el_regimen_da_desayunos_la_manana_siguiente_a_cada_noche(): void
    {
        $this->reserva();

        $this->sincronizador()->releer('5001');

        // Check-in sin desayuno de régimen; el día de salida sí. La fila del día de salida del ICG no es una noche.
        $this->assertSame(['2026-12-10' => 0, '2026-12-11' => 3, '2026-12-12' => 3, '2026-12-13' => 3], $this->totales());
        $this->assertSame(3, Derecho::where('origen', Derecho::REGIMEN)->count());
        $this->assertSame(1, ReservaHabitacion::count());
        $this->assertSame(0, Derecho::vigentesEl(today())->count());
        $this->assertSame(1, Derecho::vigentesEl(today()->addDay())->count());
    }

    public function test_p4_2_02_los_bebes_desayunan_solo_si_el_hotel_lo_activa(): void
    {
        $this->reserva(bebes: 1);

        $this->sincronizador()->releer('5001');
        $this->assertSame(3, $this->dias()['2026-12-11']['regimen']);

        Hotel::actual()->update(['bebes_desayunan' => true]);
        $this->sincronizador()->releer('5001');
        $this->assertSame(4, $this->dias()['2026-12-11']['regimen']);
    }

    public function test_p4_2_03_solo_alojamiento_sin_adicionales_no_da_desayunos(): void
    {
        $this->reserva(regimen: 'SA', conDesayuno: false);

        $this->sincronizador()->releer('5001');

        $this->assertSame(['2026-12-10' => 0, '2026-12-11' => 0, '2026-12-12' => 0, '2026-12-13' => 0], $this->totales());
        $this->assertSame(0, Derecho::where('cantidad', '>', 0)->count());
    }

    public function test_p4_2_04_los_adicionales_valen_desde_el_cargo_hasta_la_salida(): void
    {
        $this->reserva(regimen: 'SA', conDesayuno: false);
        $this->icg->agregarAdicional('5001', '2026-12-10', 2);

        $this->sincronizador()->releer('5001');

        foreach ($this->dias() as $dia => $d) {
            $this->assertSame(2, $d['adicionales'], $dia);
            $this->assertSame(0, $d['regimen'], $dia);
        }

        $adicional = Derecho::where('origen', Derecho::ADICIONAL)->sole();
        $this->assertSame(['2026-12-10', '2026-12-10', '2026-12-13'], [$adicional->cargado_el->toDateString(), $adicional->desde->toDateString(), $adicional->hasta->toDateString()]);
    }

    public function test_p4_2_05_regimen_mas_adicional_el_dia_del_check_in(): void
    {
        $this->reserva();
        $this->icg->agregarAdicional('5001', '2026-12-10', 1);

        $this->sincronizador()->releer('5001');

        $this->assertSame(['regimen' => 0, 'adicionales' => 1, 'total' => 1], $this->dias()['2026-12-10']);
        // El adicional no usado sigue disponible los días siguientes, junto con el régimen.
        $this->assertSame(['regimen' => 3, 'adicionales' => 1, 'total' => 4], $this->dias()['2026-12-11']);
        $this->assertSame(['regimen' => 3, 'adicionales' => 1, 'total' => 4], $this->dias()['2026-12-13']);
    }

    public function test_p4_2_06_solo_cuentan_los_articulos_de_la_lista_y_se_relacionan_con_comidas(): void
    {
        $this->reserva(regimen: 'SA', conDesayuno: false);
        $this->icg->agregarAdicional('5001', '2026-12-11', 1, articulo: '1712', descripcion: 'DESAYUNO AMERICANO');
        $this->icg->agregarAdicional('5001', '2026-12-08', 1);   // antes de la entrada: vale desde la entrada
        $this->icg->agregarAdicional('5001', '2026-12-20', 5);   // después de la salida: no vale

        $this->sincronizador()->releer('5001');
        $this->assertSame(['2026-12-10' => 1, '2026-12-11' => 1, '2026-12-12' => 1, '2026-12-13' => 1], $this->totales());
        $this->assertSame('2026-12-10', Derecho::where('cargado_el', '2026-12-08')->sole()->desde->toDateString());

        // Fase 4.7: el 1712 cuenta cuando una comida lo tiene; cada cargo queda con la comida de su artículo.
        $comida = Hotel::actual()->productos()->create(['tipo' => Producto::DESAYUNO, 'codigo' => 'DES-AME', 'codigo_icg' => '1712', 'nombre' => 'Desayuno americano',
            'precio_venta_usd' => 12, 'costo_base_usd' => 9, 'version' => 1, 'activo' => true]);
        $this->sincronizador()->releer('5001');

        $this->assertSame(['2026-12-10' => 1, '2026-12-11' => 2, '2026-12-12' => 2, '2026-12-13' => 2], $this->totales());
        $this->assertSame($comida->id, Derecho::where('articulo_icg', '1712')->sole()->producto_id);
        $this->assertSame(Producto::where('codigo', 'DES-AD')->value('id'), Derecho::where('articulo_icg', '2173')->sole()->producto_id);
    }

    public function test_p4_2_07_extension_cambio_de_personas_y_anulaciones_se_recalculan_al_releer(): void
    {
        $this->icg->agregarReserva('5001', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(linea: 1, entrada: '2026-12-10', salida: '2026-12-13'),
            IcgFalso::linea(linea: 2, entrada: '2026-12-10', salida: '2026-12-13'),
        ]);
        $this->icg->agregarNoches('5001', '2026-12-10', '2026-12-13', linea: 1, adultos: 2);
        $this->icg->agregarNoches('5001', '2026-12-10', '2026-12-13', linea: 2, adultos: 2);
        $this->sincronizador()->releer('5001');
        $this->assertSame(2, $this->dias('5001', 2)['2026-12-11']['total']);

        // Extensión hasta el 15, pasan a 3 adultos y se anula la habitación 2.
        $this->icg->cambiarLineas('5001',
            IcgFalso::linea(linea: 1, entrada: '2026-12-10', salida: '2026-12-15', pax: 3),
            IcgFalso::linea(linea: 2, estado: LineaReservaIcg::ANULADA, entrada: '2026-12-10', salida: '2026-12-13'),
        );
        $this->icg->borrarNoches('5001');
        $this->icg->agregarNoches('5001', '2026-12-10', '2026-12-15', linea: 1, adultos: 3);
        $this->sincronizador()->releer('5001');

        $this->assertSame(['2026-12-10' => 0, '2026-12-11' => 3, '2026-12-12' => 3, '2026-12-13' => 3, '2026-12-14' => 3, '2026-12-15' => 3], $this->totales());
        $this->assertSame(0, ReservaHabitacion::where('linea', 2)->sole()->derechos()->count());

        // Toda la reserva anulada: sin desayunos.
        $this->icg->cambiarEstado('5001', ReservaIcg::ANULADA);
        $this->sincronizador()->releer('5001');
        $this->assertSame(0, Derecho::count());
        $this->assertSame(2, ReservaHabitacion::count());
    }

    public function test_p4_2_08_la_revision_periodica_relee_solo_lo_modificado_y_reintenta_lo_que_fallo(): void
    {
        $this->reserva('5001');
        $this->reserva('5002');
        $this->reserva('5003');
        $this->icg->agregarReserva('4999', '2026-12-01', '2026-12-05');   // ya salió: no se lee
        $this->icg->modificar('5001', '2026-12-10 08:00:00');
        $this->icg->modificar('5002', '2026-12-10 08:10:00');
        $this->icg->modificar('5003', '2026-12-10 08:20:00');

        // Primera vuelta: todas las vigentes.
        $this->assertSame(['leidas' => 3, 'fallidas' => 0], $this->sincronizador()->vuelta());
        $this->assertSame(['5001', '5002', '5003'], $this->icg->lecturas);
        $this->assertSame('2026-12-10 08:20:00', Hotel::actual()->fresh()->icg_revisado_hasta->format('Y-m-d H:i:s'));

        // Solo se modifica la 5001: no se relee la 5002 (la 5003 es la última leída y vuelve a venir).
        $this->icg->lecturas = [];
        $this->icg->modificar('5001', '2026-12-10 09:05:00');
        $this->sincronizador()->vuelta();
        $this->assertNotContains('5002', $this->icg->lecturas);
        $this->assertContains('5001', $this->icg->lecturas);

        // Si una falla, queda pendiente y la marca no la pasa; en la vuelta siguiente se relee.
        $this->icg->modificar('5002', '2026-12-10 09:10:00');
        $this->icg->hacerFallar('5002');
        $this->assertSame(1, $this->sincronizador()->vuelta()['fallidas']);
        $ref = ReservaRef::where('num_reserva', '5002')->sole();
        $this->assertTrue($ref->pendiente_icg);
        $this->assertSame(1, $ref->intentos_icg);
        $this->assertSame('2026-12-10 09:10:00', Hotel::actual()->fresh()->icg_revisado_hasta->format('Y-m-d H:i:s'));

        $this->icg->hacerFallar('5002', false);
        $this->icg->lecturas = [];
        $this->sincronizador()->vuelta();
        $this->assertContains('5002', $this->icg->lecturas);
        $this->assertFalse($ref->fresh()->pendiente_icg);

        // El comando a mano hace lo mismo y avisa si el ICG no responde.
        $this->artisan('icg:sincronizar')->assertExitCode(0);
        $this->artisan('icg:sincronizar 5001')->expectsOutputToContain('Reserva 5001 releída')->assertExitCode(0);
        $this->icg->simularCaida();
        $this->artisan('icg:sincronizar')->assertExitCode(1);
    }

    public function test_p4_2_09_dos_relecturas_de_la_misma_reserva_no_se_pisan(): void
    {
        $this->reserva();
        $this->icg->agregarAdicional('5001', '2026-12-11', 1);

        $this->sincronizador()->releer('5001');
        $this->sincronizador()->releer('5001');
        $this->assertSame(1, ReservaHabitacion::count());
        $this->assertSame(4, Derecho::count());
        $this->assertSame(['2026-12-10' => 0, '2026-12-11' => 4, '2026-12-12' => 4, '2026-12-13' => 4], $this->totales());

        // Mientras otra relectura de la misma reserva tiene el candado, esta espera y no escribe nada.
        // La espera se mide con el reloj: aquí no puede estar congelado.
        $this->travelBack();
        config(['desayunos.icg.espera_candado' => 1]);
        $candado = Cache::lock('icg-reserva-5001', 30);
        $this->assertTrue($candado->get());

        try {
            $this->sincronizador()->releer('5001');
            $this->fail('Debió esperar el candado.');
        } catch (LockTimeoutException) {
            // Esperado.
        } finally {
            $candado->release();
        }

        // Otra reserva no espera.
        $this->reserva('5002');
        $this->assertNotNull($this->sincronizador()->releer('5002'));
    }

    public function test_p4_2_10_aviso_inmediato_por_la_cola_del_icg(): void
    {
        $this->reserva('5001');
        $this->reserva('5002');
        $this->icg->vaciarCola();

        // El disparador del ICG anota la reserva cuando cambia; la cola se lee cada 10 segundos.
        $this->icg->agregarAdicional('5001', '2026-12-10', 1);
        $this->artisan('icg:cola')->expectsOutputToContain('Reservas releídas: 1')->assertExitCode(0);
        $this->assertSame(['5001'], $this->icg->lecturas);
        $this->assertSame(1, $this->dias('5001')['2026-12-10']['total']);

        // Ya se vació: la siguiente vuelta no relee nada.
        $this->icg->lecturas = [];
        $this->artisan('icg:cola')->assertExitCode(0);
        $this->assertSame([], $this->icg->lecturas);

        // Si el ICG no responde, la reserva conocida queda pendiente para la revisión periódica.
        $this->icg->modificar('5001');
        $this->icg->hacerFallar('5001');
        $this->artisan('icg:cola')->expectsOutputToContain('Sin poder leer: 1')->assertExitCode(0);
        $this->assertTrue(ReservaRef::where('num_reserva', '5001')->sole()->pendiente_icg);

        // Programación: cola cada 10 segundos y revisión cada 2 minutos, solo en producción.
        $eventos = collect(app(Schedule::class)->events());
        $cola = $eventos->first(fn ($e) => str_contains($e->command ?? '', 'icg:cola'));
        $revision = $eventos->first(fn ($e) => str_contains($e->command ?? '', 'icg:sincronizar'));
        $this->assertSame(10, $cola->repeatSeconds);
        $this->assertSame(['production', 'qas'], $cola->environments);
        $this->assertSame('*/2 * * * *', $revision->expression);
        $this->assertSame(['production', 'qas'], $revision->environments);
    }

    public function test_p4_2_11_pantalla_de_consulta_para_el_administrador(): void
    {
        $this->reserva();
        $this->icg->agregarAdicional('5001', '2026-12-10', 1);
        $admin = User::where('usuario', 'admin')->firstOrFail();

        // Todavía no leída: ofrece leerla del ICG.
        $this->actingAs($admin)->get(route('admin.desayunos.index', ['por' => 'reserva', 'numero' => '5001']))
            ->assertOk()->assertSee('todavía no está leída')->assertSee('Leer del ICG');

        $this->actingAs($admin)->post(route('admin.desayunos.releer'), ['numero' => '5001'])
            ->assertRedirect(route('admin.desayunos.index', ['por' => 'reserva', 'numero' => '5001']))
            ->assertSessionHas('exito');
        $this->assertSame(1, Auditoria::where('accion', 'DERECHOS_RELEIDOS')->count());

        $this->actingAs($admin)->get(route('admin.desayunos.index', ['por' => 'reserva', 'numero' => '5001']))
            ->assertOk()->assertSee('Reserva 5001')->assertSee('Habitación 101')->assertSee('Releer del ICG')
            ->assertSee('Adicionales disponibles')->assertDontSee('Huésped de Prueba')->assertDontSee('huesped@prueba.test');

        $this->actingAs($admin)->get(route('admin.desayunos.index', ['por' => 'habitacion', 'numero' => '101']))
            ->assertOk()->assertSee('Reserva 5001');
        $this->actingAs($admin)->get(route('admin.desayunos.index', ['por' => 'habitacion', 'numero' => '999']))
            ->assertOk()->assertSee('No hay reservas activas con la habitación 999');
        $this->actingAs($admin)->get(route('admin.desayunos.index', ['por' => 'reserva', 'numero' => 'abc']))
            ->assertSessionHasErrors('numero');

        $this->actingAs($admin)->post(route('admin.desayunos.releer'), ['numero' => '7777'])->assertSessionHas('aviso', 'La reserva 7777 no existe en el ICG.');
        $this->icg->simularCaida();
        $this->actingAs($admin)->post(route('admin.desayunos.releer'), ['numero' => '5001'])->assertSessionHas('aviso');
        $this->assertTrue(ReservaRef::where('num_reserva', '5001')->sole()->pendiente_icg);

        foreach (['gerente', 'financiero', 'recepcion', 'cajero', 'restaurante'] as $usuario) {
            $otro = User::where('usuario', $usuario)->firstOrFail();
            $this->actingAs($otro)->get(route('admin.desayunos.index'))->assertForbidden();
            $this->actingAs($otro)->post(route('admin.desayunos.releer'), ['numero' => '5001'])->assertForbidden();
        }
    }
}
