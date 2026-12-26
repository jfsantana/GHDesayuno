<?php

namespace Tests\Feature\Fase4_8;

use App\Models\Auditoria;
use App\Models\Beneficiario;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\CorreccionConsumo;
use App\Models\Derecho;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\TipoComida;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Entregas\Contingencias;
use App\Support\Entregas\Entrega;
use App\Support\Envios\MensajeTarjeta;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Tarjetas\CupoHabitacion;
use App\Support\Tarjetas\TicketsHabitacion;
use App\Support\Tarjetas\TicketsManuales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Fase 4.8 · Parte A: almuerzo y cena con su horario, la caja por tipo y la corrección del restaurante.
 * Reserva inventada de pensión completa (artículo 2700): 2 adultos del 10 al 12 de diciembre.
 * Noche 10 → cena del 10, desayuno y almuerzo del 11. Noche 11 → cena del 11 y desayuno del 12 (el 12 es la salida: sin almuerzo).
 */
class ComidasPorTipoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 13:30:00');
        // Almuerzo (12:00 a 15:00) y cena (19:00 a 22:00) activos en Administración → Tipos de comida.
        TipoComida::whereIn('codigo', ['ALMUERZO', 'CENA'])->update(['activo' => true]);
        TipoComida::olvidar();
        $hotel = Hotel::actual();

        foreach ([['DES-PC', Producto::DESAYUNO, 'Desayuno PC', 10], ['ALM-PC', Producto::ALMUERZO, 'Almuerzo PC', 14], ['CEN-PC', Producto::CENA, 'Cena PC', 16]] as [$codigo, $tipo, $nombre, $costo]) {
            $hotel->productos()->create([
                'codigo' => $codigo, 'version' => 1, 'tipo' => $tipo, 'nombre' => $nombre, 'precio_venta_usd' => $costo + 5, 'costo_base_usd' => $costo,
                'activo' => true, 'codigo_icg' => '2700', 'descripcion_icg' => 'Pension Completa',
            ]);
        }
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function ticketPc(): Tarjeta
    {
        $this->icg->agregarReserva('4801', '2026-12-10', '2026-12-12', lineas: [
            IcgFalso::linea(entrada: '2026-12-10', salida: '2026-12-12', habitacion: 205, regimen: 'PC', pax: 2, checkinEn: '2026-12-10 13:00:00'),
        ]);
        $this->icg->agregarNoches('4801', '2026-12-10', '2026-12-12', regimen: 'PC', conDesayuno: true, adultos: 2);
        app(Sincronizador::class)->releer('4801');

        return Tarjeta::whereHas('reserva', fn ($q) => $q->where('num_reserva', '4801'))->where('linea', 1)->latest('id')->firstOrFail();
    }

    private function entregar(Tarjeta $ticket, int|array $cantidad, string $cajero = 'cajero')
    {
        return app(Entrega::class)->entregar($ticket->codigo, $cantidad, (string) Str::uuid(), $this->usuario($cajero));
    }

    private function cuantos(string $tipo, string $dia): int
    {
        return (int) Derecho::where('tipo', $tipo)->whereDate('desde', $dia)->sum('cantidad');
    }

    public function test_p4_8_09_derechos_por_tipo_cena_de_la_noche_y_sin_almuerzo_el_dia_de_salida(): void
    {
        $this->ticketPc();

        $this->assertSame(2, $this->cuantos(Producto::CENA, '2026-12-10'));
        $this->assertSame(2, $this->cuantos(Producto::DESAYUNO, '2026-12-11'));
        $this->assertSame(2, $this->cuantos(Producto::ALMUERZO, '2026-12-11'));
        $this->assertSame(2, $this->cuantos(Producto::CENA, '2026-12-11'));
        $this->assertSame(2, $this->cuantos(Producto::DESAYUNO, '2026-12-12'));
        $this->assertSame(0, $this->cuantos(Producto::ALMUERZO, '2026-12-12'));
        $this->assertSame(0, $this->cuantos(Producto::DESAYUNO, '2026-12-10'));
        $this->assertSame(0, Derecho::where('sin_comida', true)->count());
        $this->assertSame([Producto::DESAYUNO, Producto::ALMUERZO, Producto::CENA], CupoHabitacion::tiposDe($this->ticketPc()));
    }

    public function test_p4_8_10_la_caja_solo_entrega_lo_que_esta_en_horario_y_cada_tipo_con_su_comida(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 13:00:00');

        $lectura = app(Entrega::class)->leer($ticket->codigo, $this->usuario('cajero'))->aArreglo();
        $this->assertTrue($lectura['puede_entregar']);
        $this->assertSame('Le quedan 2 almuerzos hoy.', $lectura['mensaje']);
        $this->assertSame(['DESAYUNO' => false, 'ALMUERZO' => true, 'CENA' => false], collect($lectura['comidas'])->pluck('abierto', 'tipo')->all());
        $this->assertSame('de 19:00 a 22:00', collect($lectura['comidas'])->firstWhere('tipo', 'CENA')['horario']);

        $r = $this->entregar($ticket, ['CENA' => 1]);
        $this->assertFalse($r->aceptada());
        $this->assertStringContainsString('Cena: fuera de su horario (de 19:00 a 22:00)', $r->mensaje);

        $r = $this->entregar($ticket, ['ALMUERZO' => 3]);
        $this->assertFalse($r->aceptada());
        $this->assertStringContainsString('2 almuerzos', $r->mensaje);

        $r = $this->entregar($ticket, ['ALMUERZO' => 2]);
        $this->assertTrue($r->aceptada());
        $this->assertStringContainsString('2 × Almuerzo PC', $r->mensaje);
        $this->assertSame(2, Consumo::where('producto_id', Producto::where('codigo', 'ALM-PC')->value('id'))->where('costo_usd', '14.00')->count());

        $r = $this->entregar($ticket, 1);
        $this->assertFalse($r->aceptada());
        $this->assertSame('Ya retiró todas las comidas de hoy en este horario.', $r->mensaje);

        $this->travelTo('2026-12-11 20:00:00');
        $r = $this->entregar($ticket, 1);
        $this->assertTrue($r->aceptada());
        $this->assertStringContainsString('1 × Cena PC', $r->mensaje);
    }

    public function test_p4_8_11_fuera_de_todo_horario_y_horarios_que_se_cruzan(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 16:30:00');

        $r = app(Entrega::class)->leer($ticket->codigo, $this->usuario('cajero'));
        $this->assertFalse($r->aceptada());
        $this->assertStringContainsString('Fuera del horario de sus comidas (desayuno de 06:30 a 10:30; almuerzo de 12:00 a 15:00; cena de 19:00 a 22:00)', $r->mensaje);

        // Horarios que se cruzan: se muestran las dos y el cajero elige.
        TipoComida::de('CENA')->update(['inicio' => '14:00']);
        $this->travelTo('2026-12-11 14:30:00');
        $lectura = app(Entrega::class)->leer($ticket->codigo, $this->usuario('cajero'))->aArreglo();
        $this->assertSame('Le quedan hoy: 2 almuerzos, 2 cenas.', $lectura['mensaje']);
        $this->assertSame(4, $lectura['hoy']['quedan']);

        $r = $this->entregar($ticket, ['ALMUERZO' => 1, 'CENA' => 2]);
        $this->assertTrue($r->aceptada());
        $this->assertStringContainsString('1 × Almuerzo PC, 2 × Cena PC', $r->mensaje);
        $this->assertStringContainsString('quedan 1 hoy', $r->mensaje);
    }

    public function test_p4_8_12_la_pantalla_de_la_caja_manda_las_cantidades_por_tipo(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 13:00:00');
        $cajero = $this->actingAs($this->usuario('cajero'));

        $cajero->get(route('caja.escaner'))->assertOk()->assertSee('Entregar comidas')->assertSee('data-plantilla-comida', false);
        $cajero->postJson(route('caja.leer'), ['lectura' => $ticket->codigo])->assertOk()->assertJsonPath('comidas.1.tipo', 'ALMUERZO')->assertJsonPath('comidas.1.quedan', 2);
        $cajero->postJson(route('caja.entregar'), ['codigo' => $ticket->codigo, 'cantidades' => ['ALMUERZO' => 1], 'operacion' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('resultado', 'ACEPTADO')->assertJsonPath('comidas.1.quedan', 1);
        $cajero->postJson(route('caja.entregar'), ['codigo' => $ticket->codigo, 'cantidades' => ['OTRO' => 1], 'operacion' => (string) Str::uuid()])
            ->assertStatus(422);
    }

    public function test_p4_8_13_el_restaurante_anula_o_cambia_una_entrega_equivocada_y_el_hotel_lo_ve(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 13:00:00');
        $this->entregar($ticket, ['ALMUERZO' => 2]);
        [$primero, $segundo] = Consumo::orderBy('id')->get()->all();
        $admin = $this->actingAs($this->usuario('restaurante'));

        $admin->get(route('restaurante.correcciones.index'))->assertOk()->assertSee('Corregir entregas')->assertSee($ticket->codigo)
            ->assertSee('Cambiar a Cena (Cena PC)')->assertDontSee('Huésped');

        $admin->post(route('restaurante.correcciones.store', $primero), ['destino' => 'ANULAR', 'motivo' => 'corto'])->assertSessionHasErrors('motivo');
        $admin->post(route('restaurante.correcciones.store', $primero), ['destino' => 'ANULAR', 'motivo' => 'El cajero marcó uno de más'])
            ->assertRedirect(route('restaurante.correcciones.index'))->assertSessionHas('exito');
        $this->assertSame(Consumo::ANULADO, $primero->fresh()->estado_aprobacion);
        $this->assertSame(1, CupoHabitacion::de($ticket, Producto::ALMUERZO)->quedan(CarbonImmutable::today()));

        $admin->post(route('restaurante.correcciones.store', $primero), ['destino' => 'ANULAR', 'motivo' => 'El cajero marcó uno de más'])
            ->assertSessionHasErrors(['correccion' => 'Esa entrega ya está anulada.']);

        // El otro era una cena: se cambia a la cena del día, con su costo.
        $admin->post(route('restaurante.correcciones.store', $segundo), ['destino' => 'CENA', 'motivo' => 'Era la cena, no el almuerzo'])->assertSessionHas('exito');
        $segundo->refresh();
        $this->assertSame(Producto::where('codigo', 'CEN-PC')->value('id'), $segundo->producto_id);
        $this->assertSame('16.00', $segundo->costo_usd);
        $this->assertSame(2, CupoHabitacion::de($ticket, Producto::ALMUERZO)->quedan(CarbonImmutable::today()));
        $this->assertSame(1, CupoHabitacion::de($ticket, Producto::CENA)->quedan(CarbonImmutable::today()));
        $this->assertSame(2, CorreccionConsumo::count());
        $this->assertSame(2, Auditoria::where('accion', 'CONSUMO_CORREGIDO')->count());

        // A su mismo tipo, o a un tipo que el ticket no tiene, no.
        $admin->post(route('restaurante.correcciones.store', $segundo), ['destino' => 'CENA', 'motivo' => 'Prueba de cambio al mismo tipo'])
            ->assertSessionHasErrors(['correccion' => 'Ese día el ticket no tenía disponible esa comida: solo se puede cambiar a una comida que le quedaba.']);

        $this->actingAs($this->usuario('admin'))->get(route('admin.indicadores'))->assertOk()
            ->assertSee('Correcciones de la semana')->assertSee('Era la cena, no el almuerzo')->assertSee('Almuerzo PC → Cena PC');
    }

    public function test_p4_8_14_la_correccion_solo_es_de_su_restaurante_y_dentro_de_las_48_horas(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 13:00:00');
        $this->entregar($ticket, ['ALMUERZO' => 1]);
        $consumo = Consumo::sole();

        $otro = User::create(['name' => 'Admin Lobby', 'usuario' => 'lobby', 'email' => 'lobby@prueba.test', 'password' => 'x', 'rol' => User::ADMIN_RESTAURANTE,
            'restaurante_id' => Restaurante::where('nombre', 'Café del Lobby')->value('id'), 'activo' => true]);
        $this->actingAs($otro)->post(route('restaurante.correcciones.store', $consumo), ['destino' => 'ANULAR', 'motivo' => 'No es de este restaurante'])
            ->assertSessionHasErrors(['correccion' => 'Esa entrega no es de tu restaurante.']);
        $this->actingAs($otro)->get(route('restaurante.correcciones.index'))->assertDontSee($ticket->codigo);

        $this->travelTo('2026-12-13 13:30:00');
        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.correcciones.store', $consumo), ['destino' => 'ANULAR', 'motivo' => 'Ya pasó el plazo de la corrección'])
            ->assertSessionHasErrors(['correccion' => 'Pasaron más de 48 horas desde la entrega: ya no se puede corregir.']);
        $this->actingAs($this->usuario('cajero'))->get(route('restaurante.correcciones.index'))->assertForbidden();
    }

    public function test_p4_8_15_tipos_de_comida_con_su_horario_y_comidas_por_tipo(): void
    {
        $admin = $this->actingAs($this->usuario('admin'));
        $admin->get(route('admin.hotel.edit'))->assertOk()->assertDontSee('Hora de inicio')->assertSee('Administración → Tipos de comida');
        $admin->get(route('admin.tipos-comida.index'))->assertOk()
            ->assertSee(['Desayuno', 'de 06:30 a 10:30', 'Almuerzo', 'de 12:00 a 15:00', 'Cena', 'de 19:00 a 22:00']);

        $datos = ['codigo' => 'merienda', 'nombre' => 'Merienda', 'singular' => 'Merienda', 'plural' => 'meriendas', 'femenino' => 1, 'letra' => 'm', 'inicio' => '16:00', 'cierre' => '15:00', 'orden' => 4, 'activo' => 1];
        $admin->post(route('admin.tipos-comida.store'), $datos)->assertSessionHasErrors(['cierre' => 'La hora de cierre debe ser posterior a la de inicio.']);
        $admin->post(route('admin.tipos-comida.store'), ['letra' => 'C', 'cierre' => '18:00'] + $datos)->assertSessionHasErrors(['letra' => 'Otro tipo de comida ya usa esa letra en la planilla.']);
        $admin->post(route('admin.tipos-comida.store'), ['regimen' => 'CENA', 'cierre' => '18:00'] + $datos)->assertSessionHasErrors(['regimen' => 'Esa marca del régimen ya la tiene otro tipo de comida.']);
        $admin->post(route('admin.tipos-comida.store'), ['cierre' => '18:00'] + $datos)->assertRedirect(route('admin.tipos-comida.index'));

        $merienda = TipoComida::where('codigo', 'MERIENDA')->sole();
        $this->assertSame(['M', 'merienda', null], [$merienda->letra, $merienda->singular, $merienda->regimen]);
        $this->assertSame(['DESAYUNO', 'ALMUERZO', 'CENA', 'MERIENDA'], Producto::tipos());
        $this->assertSame('de la merienda', Producto::delTipo('MERIENDA'));
        $this->assertTrue(Auditoria::where('accion', 'TIPOS_COMIDA_ALTA')->where('entidad_id', $merienda->id)->exists());

        // Un tipo sin marca del régimen solo va con artículos de consumo.
        $comida = ['codigo' => 'MER', 'tipo' => 'MERIENDA', 'nombre' => 'Merienda', 'precio_venta_usd' => '8', 'costo_base_usd' => '5', 'activo' => 1];
        $admin->post(route('admin.comidas.store'), $comida + ['codigo_icg' => '2700'])
            ->assertSessionHasErrors(['codigo_icg' => 'El artículo 2700 es un régimen y el tipo Merienda no viene del régimen del ICG: elige un artículo de consumo.']);
        $this->icg->agregarArticulo('1990', 'MERIENDA');
        $admin->post(route('admin.comidas.store'), $comida + ['codigo_icg' => '1990'])->assertSessionHasNoErrors();

        // Con comidas a la venta no se desactiva; el código no se cambia.
        $edicion = ['nombre' => 'Merienda', 'singular' => 'merienda', 'plural' => 'meriendas', 'femenino' => 1, 'letra' => 'M', 'inicio' => '16:00', 'cierre' => '18:00', 'orden' => 4];
        $admin->put(route('admin.tipos-comida.update', $merienda), $edicion)
            ->assertSessionHasErrors(['activo' => 'Hay comidas de este tipo a la venta: quítalas de la venta en Administración → Comidas antes de desactivarlo.']);
        $admin->put(route('admin.tipos-comida.update', $merienda), $edicion + ['codigo' => 'OTRA', 'activo' => 1])->assertSessionHasErrors('codigo');

        // Comidas de almuerzo: el régimen debe incluirlo; un régimen va en una comida de cada tipo.
        $datos = ['codigo' => 'ALM-DI', 'tipo' => Producto::ALMUERZO, 'nombre' => 'Almuerzo DI', 'codigo_icg' => '2660', 'precio_venta_usd' => '15', 'costo_base_usd' => '10', 'activo' => 1];
        $admin->post(route('admin.comidas.store'), $datos)
            ->assertSessionHasErrors(['codigo_icg' => 'El régimen 2660 (Desayuno Inc) no incluye almuerzo en el ICG.']);
        $admin->post(route('admin.comidas.store'), ['codigo' => 'ALM-X', 'codigo_icg' => '2700'] + $datos)
            ->assertSessionHasErrors(['codigo_icg' => 'El artículo 2700 ya es de la comida "Almuerzo PC": cada artículo del ICG va en una sola comida de cada tipo.']);
        $admin->post(route('admin.comidas.store'), ['codigo' => 'ALM-AD', 'codigo_icg' => '1980'] + $datos)->assertSessionHasNoErrors();
        $admin->get(route('admin.comidas.create'))->assertOk()->assertDontSee('value="OTRO"', false)->assertSee('value="MERIENDA"', false);

        // Un tipo inactivo no admite comidas a la venta.
        Producto::where('tipo', Producto::ALMUERZO)->update(['activo' => false]);
        $admin->put(route('admin.tipos-comida.update', TipoComida::de('ALMUERZO')), ['nombre' => 'Almuerzo', 'singular' => 'almuerzo', 'plural' => 'almuerzos', 'letra' => 'A', 'inicio' => '12:00', 'cierre' => '15:00', 'orden' => 2])
            ->assertSessionHasNoErrors();
        $admin->post(route('admin.comidas.store'), ['codigo' => 'ALM-Y', 'codigo_icg' => '1980'] + $datos)
            ->assertSessionHasErrors(['tipo' => 'El tipo de comida Almuerzo está inactivo: actívalo en Administración → Tipos de comida.']);
    }

    public function test_p4_8_20_solo_se_elimina_un_tipo_de_comida_sin_ningun_registro(): void
    {
        $admin = $this->actingAs($this->usuario('admin'));
        $datos = ['codigo' => 'merienda', 'nombre' => 'Merienda', 'singular' => 'Merienda', 'plural' => 'meriendas', 'femenino' => 1, 'letra' => 'm', 'inicio' => '16:00', 'cierre' => '18:00', 'orden' => 4, 'activo' => 1];
        $admin->post(route('admin.tipos-comida.store'), $datos)->assertSessionHasNoErrors();
        $merienda = TipoComida::where('codigo', 'MERIENDA')->sole();

        // Sin registros: la pantalla ofrece Eliminar y el tipo se borra, con su rastro en la auditoría.
        $admin->get(route('admin.tipos-comida.index'))->assertOk()->assertSee('¿Eliminar «Merienda»?', false);
        $admin->delete(route('admin.tipos-comida.destroy', $merienda))->assertRedirect(route('admin.tipos-comida.index'))->assertSessionHas('exito');
        $this->assertDatabaseMissing('tipos_comida', ['id' => $merienda->id]);
        $this->assertNotContains('MERIENDA', Producto::tipos());
        $this->assertTrue(Auditoria::where('accion', 'TIPOS_COMIDA_BAJA')->where('entidad_id', $merienda->id)->exists());

        // Con una comida (aunque esté inactiva o sea de una versión cerrada) no se borra.
        $admin->post(route('admin.tipos-comida.store'), $datos)->assertSessionHasNoErrors();
        $merienda = TipoComida::where('codigo', 'MERIENDA')->sole();
        $this->icg->agregarArticulo('1990', 'MERIENDA');
        Hotel::actual()->productos()->create([
            'codigo' => 'MER', 'version' => 1, 'tipo' => 'MERIENDA', 'nombre' => 'Merienda', 'precio_venta_usd' => 8, 'costo_base_usd' => 5,
            'activo' => false, 'codigo_icg' => '1990', 'descripcion_icg' => 'Merienda', 'cerrado_en' => now(),
        ]);
        $admin->get(route('admin.tipos-comida.index'))->assertDontSee('¿Eliminar «Merienda»?', false);
        $admin->delete(route('admin.tipos-comida.destroy', $merienda))->assertSessionHas('aviso');
        $this->assertDatabaseHas('tipos_comida', ['id' => $merienda->id]);

        // El desayuno no se elimina nunca.
        $admin->delete(route('admin.tipos-comida.destroy', TipoComida::de('DESAYUNO')))->assertSessionHas('aviso');
        $this->assertDatabaseHas('tipos_comida', ['codigo' => 'DESAYUNO']);

        // Sin comidas pero con derechos de desayuno por habitación de ese tipo (la reserva de pensión completa da cena): no se borra.
        $this->ticketPc();
        DB::table('tarjeta_lineas')->delete();
        Producto::whereIn('tipo', ['ALMUERZO', 'CENA'])->delete();
        $this->assertTrue(Derecho::where('tipo', 'CENA')->exists());
        $admin->delete(route('admin.tipos-comida.destroy', TipoComida::de('CENA')))->assertSessionHas('aviso');
        $this->assertDatabaseHas('tipos_comida', ['codigo' => 'CENA']);

        // Sin ningún registro, sí.
        Derecho::where('tipo', 'CENA')->delete();
        $admin->delete(route('admin.tipos-comida.destroy', TipoComida::de('CENA')))->assertSessionHas('exito');
        $this->assertDatabaseMissing('tipos_comida', ['codigo' => 'CENA']);
    }

    public function test_p4_8_16_contingencia_y_ticket_manual_de_otra_comida(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 23:00:00');

        $r = app(Contingencias::class)->cargar([
            ['fecha' => '2026-12-11', 'hora' => '20:15', 'codigo' => $ticket->codigo, 'cantidad' => 2, 'tipo' => 'CENA'],
            ['fecha' => '2026-12-11', 'hora' => '20:15', 'codigo' => $ticket->codigo, 'cantidad' => 1, 'tipo' => 'ALMUERZO'],
            ['fecha' => '2026-12-10', 'hora' => '08:00', 'codigo' => $ticket->codigo, 'cantidad' => 1],
        ], $this->usuario('restaurante'));
        $this->assertSame([true, false, false], array_column($r, 'aceptada'));
        $this->assertSame('Aceptada: 2 cenas, pendiente(s) de aprobación.', $r[0]['mensaje']);
        $this->assertSame('La hora está fuera del horario del almuerzo (de 12:00 a 15:00).', $r[1]['mensaje']);
        $this->assertSame('Ese día no le tocaba desayuno.', $r[2]['mensaje']);
        $this->assertSame(Producto::CENA, Contingencia::sole()->tipo);

        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.contingencia.index'))->assertOk()->assertSee('<option value="CENA"', false);

        // Ticket manual de cena: se entrega solo en el horario de la cena.
        $this->travelTo('2026-12-11 08:00:00');
        $b = Beneficiario::create(['nombre' => 'Ana Prueba', 'tipo' => Beneficiario::EXTERNO, 'correo' => 'ana@prueba.test', 'activo' => true]);
        $cena = Producto::where('codigo', 'CEN-PC')->value('id');
        $recepcion = $this->actingAs($this->usuario('recepcion'));
        $recepcion->get(route('recepcion.manuales.create'))->assertOk()->assertSee('Cena PC (Cena)');
        $recepcion->post(route('recepcion.manuales.store'), [
            'tipo' => Tarjeta::CORTESIA, 'beneficiario_id' => $b->id, 'producto_id' => $cena, 'modo_cantidad' => Tarjeta::POR_DIA, 'cantidad' => 1,
            'desde' => '2026-12-11', 'hasta' => '2026-12-11', 'observacion' => 'Cena de cortesía', 'canales' => ['IMPRESO'],
        ])->assertSessionHasNoErrors();
        $manual = Tarjeta::where('tipo', Tarjeta::CORTESIA)->sole();
        $this->assertSame(Producto::CENA, CupoHabitacion::tipoManual($manual));

        $this->assertStringContainsString('Fuera del horario de la cena (de 19:00 a 22:00)', $this->entregar($manual, 1)->mensaje);
        $this->travelTo('2026-12-11 19:30:00');
        $this->assertTrue($this->entregar($manual, 1)->aceptada());

        // Vence pasado el cierre de la cena, no el del desayuno.
        $this->travelTo('2026-12-11 21:00:00');
        app(TicketsManuales::class)->vencer();
        $this->assertSame(Tarjeta::ACTIVA, $manual->fresh()->estado);
        $this->travelTo('2026-12-11 22:30:00');
        app(TicketsManuales::class)->vencer();
        $this->assertNotSame(Tarjeta::ACTIVA, $manual->fresh()->estado);
    }

    public function test_p4_8_17_el_huesped_ve_sus_comidas_por_tipo_y_el_ticket_vence_al_ultimo_cierre(): void
    {
        $ticket = $this->ticketPc();
        $this->travelTo('2026-12-11 13:00:00');

        $this->get($ticket->urlConsulta())->assertOk()->assertSee('Mi ticket de comidas')
            ->assertSee(['Almuerzo de 12:00 a 15:00', 'Cena de 19:00 a 22:00', 'Comidas por día', '2 desayunos · 2 almuerzos · 2 cenas']);

        $datos = MensajeTarjeta::datos($ticket);
        $this->assertSame(['DESAYUNO', 'ALMUERZO', 'CENA'], array_column($datos['comidas'], 'tipo'));
        $this->assertSame('Lo incluido no tomado en su día no se acumula.', MensajeTarjeta::noSeAcumula($datos));
        $correo = view('correos.tarjeta', ['datos' => $datos, 'qr' => 'x', 'message' => new class
        {
            public function embedData(): string
            {
                return 'cid:qr';
            }
        }])->render();
        $this->assertStringContainsString('Cenas por día:</strong> 2', $correo);
        $this->assertStringContainsString('Horario del almuerzo:</strong> de 12:00 a 15:00', $correo);

        // El día de salida (12) solo hay desayuno, pero el ticket vence pasado el último cierre del día.
        $ticket->habitacionIcg()->update(['estado' => LineaReservaIcg::CHECK_OUT]);
        $this->travelTo('2026-12-12 11:00:00');
        app(TicketsHabitacion::class)->vencer();
        $this->assertSame(Tarjeta::ACTIVA, $ticket->fresh()->estado);
        $this->travelTo('2026-12-12 22:30:00');
        app(TicketsHabitacion::class)->vencer();
        $this->assertSame(Tarjeta::VENCIDA, $ticket->fresh()->estado);
    }
}
