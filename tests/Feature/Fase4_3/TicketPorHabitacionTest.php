<?php

namespace Tests\Feature\Fase4_3;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\ContactoCambio;
use App\Models\Envio;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Entregas\Entrega;
use App\Support\Envios\DesvioPruebas;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Tarjetas\Anulacion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Fase 4.3 · Ticket por habitación (V0.1 R7 a R19). Datos inventados. */
class TicketPorHabitacionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
        $this->withoutDefer();
        config(['desayunos.desvio.correo' => 'desvio@prueba.test', 'desayunos.desvio.whatsapp' => null]);
        DesvioPruebas::aplicarAlCorreo($this->app);
    }

    private function usuario(string $usuario = 'recepcion'): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function releer(string $numero = '3001'): void
    {
        app(Sincronizador::class)->releer($numero);
    }

    /** Reserva 3001 de dos habitaciones con DI, del 10 al 13: 101 (2 adultos) y 102 (1 adulto y 1 niño). */
    private function dosHabitaciones(): void
    {
        $this->icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, entrada: '2026-12-10', salida: '2026-12-13'),
            IcgFalso::linea(pax: 1, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13', linea: 2),
        ]);
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-13');
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-13', linea: 2, adultos: 1, ninos: 1);
        $this->releer();
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad, string $cajero = 'cajero')
    {
        return app(Entrega::class)->entregar($tarjeta->codigo, $cantidad, (string) Str::uuid(), $this->usuario($cajero));
    }

    private function buscar(string $por, string $termino)
    {
        return $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.buscar'), ['por' => $por, 'termino' => $termino]);
    }

    /** @return list<Email> */
    private function correos(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->values()->all();
    }

    public function test_p4_3_01_check_in_de_dos_habitaciones_crea_dos_tickets(): void
    {
        $this->dosHabitaciones();

        $tickets = Tarjeta::orderBy('linea')->get();
        $this->assertCount(2, $tickets);
        $this->assertSame([101, 102], $tickets->pluck('habitacion')->all());
        $this->assertNotSame($tickets[0]->codigo, $tickets[1]->codigo);
        $this->assertTrue($tickets->every(fn (Tarjeta $t) => $t->origen === Tarjeta::ICG && $t->emitida_por === null && $t->estado === Tarjeta::ACTIVA
            && $t->valido_desde->toDateString() === '2026-12-10' && $t->valido_hasta->toDateString() === '2026-12-13' && $t->huella_derechos !== null));
        $this->assertSame(2, Auditoria::where('accion', 'TICKET_CREADO')->whereNull('usuario_id')->count());

        // Un segundo ticket activo de la misma habitación lo impide la base de datos.
        $this->expectException(UniqueConstraintViolationException::class);
        $tickets[0]->replicate(['habitacion_activa'])->fill(['codigo' => Tarjeta::nuevoCodigo(), 'token_qr' => Tarjeta::nuevoToken()])->save();
    }

    public function test_p4_3_02_sin_check_in_o_sin_desayunos_no_hay_ticket_hasta_que_lo_tenga(): void
    {
        // Sin llegar, aunque tenga régimen con desayuno.
        $this->icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(estado: 1, entrada: '2026-12-10', salida: '2026-12-13')]);
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-13');
        $this->releer();
        $this->assertSame(0, Tarjeta::count());

        // Solo alojamiento (SA), en casa: sin desayunos no hay ticket; al cargar un adicional, nace.
        $this->icg->agregarReserva('3002', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(entrada: '2026-12-10', salida: '2026-12-13', regimen: 'SA')]);
        $this->icg->agregarNoches('3002', '2026-12-10', '2026-12-13', regimen: 'SA', conDesayuno: false);
        $this->releer('3002');
        $this->assertSame(0, Tarjeta::count());

        $this->icg->agregarAdicional('3002', '2026-12-11', 2);
        $this->releer('3002');
        $ticket = Tarjeta::sole();
        $this->assertSame('3002', $ticket->reserva->num_reserva);
        $this->entregar($ticket, 2)->aceptada() || $this->fail('Debió entregar los 2 adicionales.');
    }

    public function test_p4_3_03_relectura_sin_cambios_no_crea_ni_reenvia(): void
    {
        $this->dosHabitaciones();
        $envios = Envio::count();

        $this->releer();
        $this->releer();

        $this->assertSame(2, Tarjeta::count());
        $this->assertSame($envios, Envio::count());
        $this->assertSame(0, Envio::where('tipo', Envio::REENVIO)->count());
    }

    public function test_p4_3_04_adicional_nuevo_reenvia_el_mismo_codigo_con_el_aviso(): void
    {
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $codigo = $ticket->codigo;
        $this->entregar($ticket, 1);
        $antes = count($this->correos());

        $this->icg->agregarAdicional('3001', '2026-12-11', 1);
        $this->releer();

        $ticket->refresh();
        $this->assertSame($codigo, $ticket->codigo);
        $this->assertSame(1, Tarjeta::count());
        $this->assertSame(1, Consumo::count());
        $reenvio = $ticket->envios()->where('tipo', Envio::REENVIO)->where('canal', Envio::CORREO)->sole();
        $this->assertNull($reenvio->solicitado_por);
        $correo = $this->correos()[$antes];
        $this->assertStringStartsWith('Sus desayunos se actualizaron', $correo->getSubject());
        $this->assertStringContainsString('Desayunos adicionales: 1', $correo->getTextBody());
        $this->assertStringContainsString($codigo, $correo->getTextBody());
    }

    public function test_p4_3_05_anulacion_de_la_habitacion_o_de_la_reserva_en_el_icg(): void
    {
        $this->dosHabitaciones();
        [$primera, $segunda] = Tarjeta::orderBy('linea')->get()->all();

        // Se anula una habitación: solo su ticket.
        $this->icg->cambiarLineas('3001',
            IcgFalso::linea(estado: LineaReservaIcg::ANULADA, pax: 2, entrada: '2026-12-10', salida: '2026-12-13'),
            IcgFalso::linea(pax: 1, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13', linea: 2),
        );
        $this->releer();
        $this->assertSame([Tarjeta::ANULADA, Tarjeta::ACTIVA], [$primera->refresh()->estado, $segunda->refresh()->estado]);
        $this->assertSame(Anulacion::MOTIVO_ICG, $primera->motivo_anulacion);

        // Se anula la reserva: el otro también.
        $this->icg->cambiarEstado('3001', 6);
        $this->releer();
        $this->assertSame(Tarjeta::ANULADA, $segunda->refresh()->estado);
        $this->assertSame(2, Auditoria::where('accion', 'TARJETA_ANULADA_POR_ICG')->whereNull('usuario_id')->count());
    }

    public function test_p4_3_06_check_out_y_cierre_del_dia_de_salida_vence_con_lo_no_consumido(): void
    {
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13', adicionales: ['2026-12-10' => 1]);
        $this->entregar($ticket, 2);

        $this->travelTo('2026-12-13 08:00:00');
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: LineaReservaIcg::CHECK_OUT, entrada: '2026-12-10', salida: '2026-12-13', checkoutEn: '2026-12-13 07:30:00'));
        $this->releer();
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $this->assertSame(Tarjeta::ACTIVA, $ticket->refresh()->estado, 'Antes del cierre todavía desayuna el día de salida.');

        $this->travelTo('2026-12-13 10:45:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $ticket->refresh();
        $this->assertSame(Tarjeta::VENCIDA, $ticket->estado);
        // Régimen 2 x 3 mañanas + 1 adicional = 7; entregó 2.
        $this->assertSame(5, $ticket->desayunos_no_consumidos);
    }

    public function test_p4_3_07_envio_a_cada_ocupante_con_contacto_valido_o_a_la_reserva(): void
    {
        $this->icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(pax: 3, entrada: '2026-12-10', salida: '2026-12-13')]);
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+58 412 000 0001', correo: 'ana@prueba.test');
        $this->icg->agregarOcupante('3001', 1, 2, 'Luis Prueba', telefono: '12', correo: 'no-es-correo');
        $this->icg->agregarOcupante('3001', 1, 3, 'Sin Contacto');
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-13', adultos: 3);
        $this->releer();

        $ticket = Tarjeta::sole();
        $envios = $ticket->envios()->orderBy('id')->get();
        $this->assertSame([[Envio::CORREO, 'an***@prueba.test'], [Envio::WHATSAPP, '+5841*****001']],
            $envios->map(fn (Envio $e) => [$e->canal, $e->destino_enmascarado])->all());

        // Todo desviado fuera de producción: el correo llega al buzón de pruebas, con el nombre del ocupante.
        $correo = collect($this->correos())->sole();
        $this->assertSame('desvio@prueba.test', $correo->getTo()[0]->getAddress());
        $this->assertStringContainsString('Hola, Ana Prueba', $correo->getTextBody());
        $this->assertNull($envios[0]->refresh()->nombre_destino, 'Enviado: no se guarda el nombre.');

        // Sin ningún ocupante con contacto válido: al contacto de la reserva.
        $this->icg->agregarReserva('3002', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(entrada: '2026-12-10', salida: '2026-12-13')]);
        $this->icg->agregarOcupante('3002', 1, 1, 'Sin Contacto');
        $this->icg->agregarNoches('3002', '2026-12-10', '2026-12-13');
        $this->releer('3002');
        $otro = Tarjeta::where('id', '!=', $ticket->id)->sole();
        $this->assertSame(['hu*****@prueba.test', '+5841*****000'], $otro->envios()->orderBy('canal')->pluck('destino_enmascarado')->all());
    }

    public function test_p4_3_08_busqueda_por_reserva_y_por_habitacion(): void
    {
        $this->dosHabitaciones();
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+584120000001', correo: 'ana@prueba.test');
        $this->icg->agregarOcupante('3001', 2, 1, 'Luis Prueba', correo: 'luis@prueba.test');
        [$primera, $segunda] = Tarjeta::orderBy('linea')->get()->all();

        $this->buscar('reserva', '3001')->assertSessionHasNoErrors();
        $this->get(route('recepcion.tarjetas.index'))->assertOk()
            ->assertSee(['Habitación 101', $primera->codigo, 'Ana Prueba', 'an***@prueba.test', 'Habitación 102', $segunda->codigo, 'Luis Prueba', 'lu***@prueba.test'])
            ->assertDontSee('ana@prueba.test')->assertDontSee('luis@prueba.test');

        $this->buscar('habitacion', '102')->assertSessionHasNoErrors();
        $this->get(route('recepcion.tarjetas.index'))->assertOk()
            ->assertSee([$segunda->codigo, 'Luis Prueba'])->assertDontSee($primera->codigo)->assertDontSee('Ana Prueba');

        $this->buscar('habitacion', '999')->assertSessionHasErrors(['termino' => 'Esa habitación no tiene tickets activos.']);
        $this->assertSame(['reserva', 'habitacion', 'habitacion'], Auditoria::where('accion', 'TARJETA_BUSCADA')->orderBy('id')->get()->map(fn ($a) => $a->despues['por'])->all());

        // Una acción sobre un ticket que no está en la búsqueda en curso no se permite.
        $this->buscar('habitacion', '102');
        $this->post(route('recepcion.tarjetas.reenviar', $primera))->assertNotFound();
    }

    public function test_p4_3_09_corregir_el_contacto_de_un_ocupante(): void
    {
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '123');
        $this->buscar('habitacion', '101');

        $this->post(route('recepcion.tarjetas.ocupante', $ticket), ['orden' => 1, 'telefono' => 'abc'])->assertSessionHasErrors('ocupante');
        $this->post(route('recepcion.tarjetas.ocupante', $ticket), ['orden' => 9, 'telefono' => '+58 412 555 0000'])
            ->assertSessionHasErrors(['ocupante' => 'No se pudo guardar en el ICG: no respondió o el ocupante ya no está. No se cambió nada.']);
        $this->post(route('recepcion.tarjetas.ocupante', $ticket), ['orden' => 1, 'telefono' => '+58 412 555 0000'])->assertSessionHasNoErrors();

        $this->assertSame('+584125550000', collect($this->icg->ocupantes('3001'))->sole()->telefono);
        $this->assertSame([['numero' => '3001', 'linea' => 1, 'orden' => 1, 'telefono' => '+584125550000', 'correo' => null]], $this->icg->correcciones);
        $cambio = ContactoCambio::sole();
        $this->assertSame([ContactoCambio::TELEFONO, '***', '+5841*****000'], [$cambio->campo, $cambio->valor_antes_enmascarado, $cambio->valor_despues_enmascarado]);
        $auditoria = Auditoria::where('accion', 'OCUPANTE_CONTACTO_CORREGIDO')->sole();
        $this->assertSame($this->usuario()->id, $auditoria->usuario_id);
        $this->assertStringNotContainsString('5550000', json_encode([$auditoria->antes, $auditoria->despues]));
    }

    public function test_p4_3_10_reenviar_imprimir_y_solicitar_anulacion(): void
    {
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13', adicionales: ['2026-12-12' => 1]);
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+584120000001', correo: 'ana@prueba.test');
        $this->buscar('habitacion', '101');

        $this->post(route('recepcion.tarjetas.reenviar', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(2, $ticket->envios()->where('tipo', Envio::REENVIO)->count());

        $impreso = $this->get(route('recepcion.tarjetas.imprimir', $ticket))->assertOk()
            ->assertSee(['Habitación 101', $ticket->codigo, 'Del 10/12/2026 al 13/12/2026', 'data:image/png;base64,', '80mm', 'window.print()'], false)
            ->getContent();
        foreach (['Ana Prueba', 'Huésped de Prueba', 'ana@prueba.test', '0000001', '3001'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $impreso, "El impreso no debe llevar «{$prohibido}».");
        }
        $this->assertSame(1, Auditoria::where('accion', 'TICKET_IMPRESO')->count());

        $this->post(route('recepcion.tarjetas.anular', $ticket), ['motivo' => 'El huésped pidió cancelar el desayuno'])->assertSessionHasNoErrors();
        $this->assertSame(Tarjeta::ANULACION_SOLICITADA, $ticket->refresh()->estado);
        $this->get(route('recepcion.tarjetas.imprimir', $ticket))->assertOk();

        // La pantalla de emitir ya no existe.
        $this->assertFalse(Route::has('recepcion.emitir'));
    }

    public function test_p4_3_11_cupo_en_caja_con_regimen_y_un_adicional(): void
    {
        $this->travelTo('2026-12-10 16:00:00');
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13', adicionales: ['2026-12-10' => 1]);

        // Día del check-in: solo el adicional.
        $this->travelTo('2026-12-10 09:00:00');
        $this->actingAs($this->usuario('cajero'))->postJson(route('caja.leer'), ['lectura' => $ticket->codigo])->assertJson(['hoy' => ['tocan' => 1, 'quedan' => 1]]);

        // Día siguiente: 2 del régimen + el adicional. Retira 2.
        $this->travelTo('2026-12-11 08:00:00');
        $this->actingAs($this->usuario('cajero'))->postJson(route('caja.leer'), ['lectura' => $ticket->codigo])->assertJson(['hoy' => ['tocan' => 3, 'quedan' => 3]]);
        $this->assertTrue($this->entregar($ticket, 2)->aceptada());

        // Al otro día: el adicional sigue.
        $this->travelTo('2026-12-12 08:00:00');
        $this->actingAs($this->usuario('cajero'))->postJson(route('caja.leer'), ['lectura' => $ticket->codigo])->assertJson(['hoy' => ['tocan' => 3, 'quedan' => 3]]);
        $this->assertTrue($this->entregar($ticket, 3)->aceptada());
        $this->assertSame('AGOTADO', $this->entregar($ticket, 1)->motivo);

        // Usado el adicional, el día de salida solo queda el régimen.
        $this->travelTo('2026-12-13 08:00:00');
        $this->actingAs($this->usuario('cajero'))->postJson(route('caja.leer'), ['lectura' => $ticket->codigo])->assertJson(['hoy' => ['tocan' => 2, 'quedan' => 2]]);
    }

    public function test_p4_3_12_dos_tickets_de_la_misma_reserva_retiran_cada_uno_lo_suyo(): void
    {
        $this->dosHabitaciones();
        [$primera, $segunda] = Tarjeta::orderBy('linea')->get()->all();

        $this->assertTrue($this->entregar($primera, 2)->aceptada());
        $this->assertSame('AGOTADO', $this->entregar($primera, 1)->motivo);
        $this->assertTrue($this->entregar($segunda, 2)->aceptada());
        $this->assertSame('AGOTADO', $this->entregar($segunda, 1)->motivo);
        $this->assertSame(4, Consumo::count());
    }

    public function test_p4_3_13_pagina_del_huesped_por_habitacion_sin_datos_personales(): void
    {
        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13', adicionales: ['2026-12-11' => 1]);
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+584120000001', correo: 'ana@prueba.test');

        $pagina = $this->get($ticket->urlConsulta())->assertOk()
            ->assertSee(['Habitación 101', $ticket->codigo, 'Le corresponden', 'Incluye 1 desayuno adicional', 'Desayunos por día'])
            ->getContent();
        foreach (['Ana Prueba', 'Huésped de Prueba', 'ana@prueba.test', '3001'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $pagina, "La página no debe mostrar «{$prohibido}».");
        }
    }
}
