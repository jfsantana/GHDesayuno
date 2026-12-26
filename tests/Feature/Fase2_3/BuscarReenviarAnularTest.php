<?php

namespace Tests\Feature\Fase2_3;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\ContactoCambio;
use App\Models\Envio;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Tarjetas\Anulacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 2.3 · Buscar, reenviar y anular (SPEC §3.3), adaptadas al ticket por habitación (V0.1 Fase 4.3). Datos inventados. */
class BuscarReenviarAnularTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
        // Aquí se prueba qué envíos se registran; el envío en sí se probó en la 2.2.
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
    }

    private function usuario(string $usuario = 'recepcion'): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function tarjeta(string $numero = '3001'): Tarjeta
    {
        return $this->ticketHabitacion($numero, '2026-12-10', '2026-12-13', pax: 2, ninos: 1);
    }

    private function buscar(string $termino, string $usuario = 'recepcion', string $ruta = 'recepcion')
    {
        return $this->actingAs($this->usuario($usuario))->post(route("{$ruta}.tarjetas.buscar"), ['termino' => $termino]);
    }

    private function entregar(Tarjeta $tarjeta, string $cuando = '2026-12-11 07:30:00'): void
    {
        $linea = $tarjeta->lineas()->firstOrFail();
        $hotel = Hotel::actual();
        $periodo = Periodo::firstOrCreate(['hotel_id' => $hotel->id, 'anio' => 2026, 'mes' => 12], ['codigo' => '2026-12']);
        $tasa = TasaCambio::firstOrCreate(['fecha' => '2026-12-11'], ['tasa' => 100, 'origen' => TasaCambio::USUARIO]);

        Consumo::create([
            'tarjeta_linea_id' => $linea->id, 'periodo_id' => $periodo->id, 'restaurante_id' => $hotel->restaurantes()->value('id'),
            'producto_id' => $linea->producto_id, 'precio_venta_usd' => 12, 'costo_usd' => 9, 'tasa_id' => $tasa->id, 'costo_bs' => 900,
            'entregado_en' => $cuando, 'escaneado_en' => $cuando, 'operacion' => (string) Str::uuid(),
        ]);
        $linea->increment('consumidos');
    }

    public function test_p2_3_01_buscar_reserva_muestra_la_activa_y_el_historial(): void
    {
        // El ICG anuló la reserva y la volvió a activar: el ticket anterior queda en el historial y nace otro.
        $anterior = $this->tarjeta();
        $this->icg->cambiarEstado('3001', 6);
        app(Sincronizador::class)->releer('3001');
        $this->icg->cambiarEstado('3001', 5);
        app(Sincronizador::class)->releer('3001');
        $activa = Tarjeta::where('estado', Tarjeta::ACTIVA)->sole();
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+584120000001', correo: 'ana@prueba.test');

        $this->buscar('3001')->assertRedirect(route('recepcion.tarjetas.index'));
        $this->get(route('recepcion.tarjetas.index'))->assertOk()
            ->assertSeeInOrder(['Habitación 101', $activa->codigo, 'Activa', 'Hoy le corresponden', '3', 'Ocupantes', 'Ana Prueba', 'an***@prueba.test',
                'Envíos', 'Reenviar a todos los ocupantes', 'Imprimir (80 mm)', 'Solicitar anulación', $anterior->codigo, 'Anulada', Anulacion::MOTIVO_ICG])
            ->assertDontSee('ana@prueba.test')->assertDontSee('+584120000001');
    }

    public function test_p2_3_02_reenviar_a_todos_o_a_un_ocupante_con_el_mismo_codigo(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '+584120000001', correo: 'ana@prueba.test');
        $this->icg->agregarOcupante('3001', 1, 2, 'Luis Prueba', correo: 'luis@prueba.test');
        $this->icg->agregarOcupante('3001', 2, 1, 'Otra Habitación', correo: 'otra@prueba.test');
        $antes = [$tarjeta->codigo, $tarjeta->token_qr];
        $this->buscar('3001');

        $this->post(route('recepcion.tarjetas.reenviar', $tarjeta))->assertSessionHasNoErrors()
            ->assertSessionHas('exito', "Ticket {$tarjeta->codigo} reenviado (3 envío(s), mismo código y QR).");
        $this->assertEqualsCanonicalizing(['ana@prueba.test', '+584120000001', 'luis@prueba.test'],
            $tarjeta->envios()->where('tipo', Envio::REENVIO)->pluck('destino_cifrado')->all());

        $this->post(route('recepcion.tarjetas.reenviar', $tarjeta), ['orden' => 2])->assertSessionHasNoErrors();
        $ultimo = $tarjeta->envios()->latest('id')->first();
        $this->assertSame(['luis@prueba.test', 'Luis Prueba'], [$ultimo->destino_cifrado, $ultimo->nombre_destino]);
        $this->assertSame(4, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());

        $this->assertSame(1, Tarjeta::count());
        $this->assertSame($antes, [$tarjeta->refresh()->codigo, $tarjeta->token_qr]);
        $this->assertSame($this->usuario()->id, Auditoria::where('accion', 'TICKET_REENVIADO')->latest('id')->first()->usuario_id);
    }

    public function test_p2_3_03_no_se_reenvia_una_tarjeta_que_no_esta_activa(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');

        foreach ([Tarjeta::VENCIDA, Tarjeta::ANULADA, Tarjeta::ANULACION_SOLICITADA] as $estado) {
            $tarjeta->update(['estado' => $estado]);
            $this->post(route('recepcion.tarjetas.reenviar', $tarjeta))
                ->assertSessionHasErrors(['reenviar' => 'Solo se reenvían tickets activos.']);
        }

        $this->assertSame(0, Envio::where('tipo', Envio::REENVIO)->count());
    }

    public function test_p2_3_04_corregir_el_correo_del_ocupante_lo_escribe_en_el_icg(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->agregarOcupante('3001', 1, 1, 'Ana Prueba', telefono: '123', correo: 'mal-correo');
        $this->buscar('3001');

        $this->post(route('recepcion.tarjetas.ocupante', $tarjeta), ['orden' => 1, 'correo' => 'no es correo'])->assertSessionHasErrors(['ocupante' => 'El correo no es válido.']);
        $this->post(route('recepcion.tarjetas.ocupante', $tarjeta), ['orden' => 1])->assertSessionHasErrors('ocupante');
        $this->post(route('recepcion.tarjetas.ocupante', $tarjeta), ['orden' => 1, 'correo' => 'Otro@Prueba.test', 'reenviar' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('exito', 'Contacto del ocupante corregido en el ICG. Se le reenvió el ticket.');

        $ocupante = collect($this->icg->ocupantes('3001'))->sole();
        $this->assertSame(['otro@prueba.test', '123'], [$ocupante->correo, $ocupante->telefono]);
        $cambio = ContactoCambio::sole();
        $this->assertSame(ContactoCambio::CORREO, $cambio->campo);
        $this->assertTrue($cambio->escrito_en_icg);
        $this->assertSame('ot***@prueba.test', $cambio->valor_despues_enmascarado);
        $this->assertSame('otro@prueba.test', $tarjeta->envios()->where('tipo', Envio::REENVIO)->sole()->destino_cifrado);
        $this->assertStringNotContainsString('otro@prueba.test', json_encode(Auditoria::where('accion', 'OCUPANTE_CONTACTO_CORREGIDO')->sole()->despues));

        // Si el ICG no responde, no se cambia nada.
        $this->icg->simularCaida();
        $this->post(route('recepcion.tarjetas.ocupante', $tarjeta), ['orden' => 1, 'telefono' => '+58 412 555 0000'])->assertSessionHasErrors('ocupante');
        $this->assertSame(1, ContactoCambio::count());
    }

    public function test_p2_3_05_solicitar_anulacion_sin_motivo_o_muy_corto_se_rechaza(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');

        $this->post(route('recepcion.tarjetas.anular', $tarjeta), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('recepcion.tarjetas.anular', $tarjeta), ['motivo' => 'corto'])->assertSessionHasErrors('motivo');
        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_06_solicitud_y_aprobacion_del_administrador(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');
        $this->post(route('recepcion.tarjetas.anular', $tarjeta), ['motivo' => 'El huésped cambió de habitación por error'])->assertSessionHasNoErrors();

        $tarjeta->refresh();
        $this->assertSame(Tarjeta::ANULACION_SOLICITADA, $tarjeta->estado);
        $this->assertSame($this->usuario()->id, $tarjeta->anulacion_solicitada_por);

        $admin = $this->usuario('admin');
        $this->actingAs($admin)->get(route('admin.anulaciones.index'))->assertOk()
            ->assertSee($tarjeta->codigo)->assertSee('El huésped cambió de habitación por error');
        $this->post(route('admin.anulaciones.aprobar', $tarjeta))->assertSessionHasNoErrors();

        $tarjeta->refresh();
        $this->assertSame(Tarjeta::ANULADA, $tarjeta->estado);
        $this->assertSame($admin->id, $tarjeta->anulada_por);
        $this->assertNotNull($tarjeta->anulada_en);
        $this->assertSame(1, Auditoria::where('accion', 'ANULACION_SOLICITADA')->count());
        $this->assertSame($admin->id, Auditoria::where('accion', 'ANULACION_APROBADA')->sole()->usuario_id);

        // Una solicitud ya decidida no se decide otra vez.
        $this->post(route('admin.anulaciones.rechazar', $tarjeta))->assertSessionHasErrors('anulacion');
    }

    public function test_p2_3_07_el_administrador_rechaza_y_vuelve_a_activa(): void
    {
        $tarjeta = $this->tarjeta();
        app(Anulacion::class)->solicitar($tarjeta, 'Motivo de la prueba de rechazo', $this->usuario());

        $this->actingAs($this->usuario('admin'))->post(route('admin.anulaciones.rechazar', $tarjeta))->assertSessionHasNoErrors();

        $tarjeta->refresh();
        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->estado);
        $this->assertNull($tarjeta->motivo_anulacion);
        $this->assertSame('Motivo de la prueba de rechazo', Auditoria::where('accion', 'ANULACION_RECHAZADA')->sole()->antes['motivo']);
    }

    public function test_p2_3_08_el_administrador_busca_y_reenvia(): void
    {
        // Sin ocupantes con contacto, va al contacto de la reserva.
        $tarjeta = $this->tarjeta();

        $this->buscar($tarjeta->codigo, 'admin', 'admin')->assertRedirect(route('admin.tarjetas.index'));
        $this->get(route('admin.tarjetas.index'))->assertOk()->assertSee($tarjeta->codigo)->assertSee('Anulaciones');
        $this->post(route('admin.tarjetas.reenviar', $tarjeta))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([Envio::CORREO, Envio::WHATSAPP], $tarjeta->envios()->where('tipo', Envio::REENVIO)->pluck('canal')->all());
        $this->assertSame($this->usuario('admin')->id, Auditoria::where('accion', 'TICKET_REENVIADO')->sole()->usuario_id);
    }

    public function test_p2_3_09_cada_busqueda_queda_auditada(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');
        $this->buscar($tarjeta->codigo);
        $this->buscar('999999');

        $busquedas = Auditoria::where('accion', 'TARJETA_BUSCADA')->orderBy('id')->get();
        $this->assertCount(3, $busquedas);
        $this->assertSame(['reserva', 'codigo', 'reserva'], $busquedas->map(fn ($a) => $a->despues['por'])->all());
        $this->assertSame([true, true, false], $busquedas->map(fn ($a) => $a->despues['encontrada'])->all());
        $this->assertTrue($busquedas->every(fn ($a) => $a->usuario_id === $this->usuario()->id && $a->momento !== null));
    }

    public function test_p2_3_10_anular_con_desayunos_entregados_mantiene_los_consumos(): void
    {
        $tarjeta = $this->tarjeta();
        $this->entregar($tarjeta);
        $this->entregar($tarjeta);
        $anulacion = app(Anulacion::class);
        $anulacion->solicitar($tarjeta, 'Motivo de la prueba con consumos', $this->usuario());
        $anulacion->aprobar($tarjeta, $this->usuario('admin'));

        $this->assertSame(Tarjeta::ANULADA, $tarjeta->refresh()->estado);
        $this->assertSame(2, Consumo::count());
        $this->assertSame(2, $tarjeta->lineas()->sole()->consumidos);
        $this->get($tarjeta->urlConsulta())->assertOk()->assertSee('Anulada')->assertDontSee('Le corresponden');
    }

    public function test_p2_3_11_la_reserva_se_anula_en_el_icg_y_la_tarjeta_se_anula_sola(): void
    {
        $tarjeta = $this->tarjeta();
        $this->entregar($tarjeta);
        $this->icg->cambiarEstado('3001', 6);

        $this->artisan('icg:sincronizar', ['reserva' => '3001'])->assertSuccessful();

        $tarjeta->refresh();
        $this->assertSame(Tarjeta::ANULADA, $tarjeta->estado);
        $this->assertSame(Anulacion::MOTIVO_ICG, $tarjeta->motivo_anulacion);
        $this->assertNull($tarjeta->anulada_por);
        $this->assertSame(1, Consumo::count());
        $this->assertNotNull($tarjeta->reserva->alerta_cancelacion_en);
        $this->assertNull(Auditoria::where('accion', 'TARJETA_ANULADA_POR_ICG')->sole()->usuario_id);
        $this->actingAs($this->usuario('admin'))->get(route('admin.anulaciones.index'))->assertSee($tarjeta->codigo);
    }

    public function test_p2_3_12_con_anulacion_solicitada_tambien_se_anula_sola(): void
    {
        $tarjeta = $this->tarjeta();
        app(Anulacion::class)->solicitar($tarjeta, 'Motivo de la prueba solicitada', $this->usuario());
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 6));

        app(Sincronizador::class)->releer('3001');

        $this->assertSame(Tarjeta::ANULADA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_13_extension_de_estadia_reenvia_con_la_vigencia_nueva(): void
    {
        $tarjeta = $this->tarjeta();
        $this->entregar($tarjeta);

        // Sin cambios en sus desayunos, no reenvía.
        app(Sincronizador::class)->releer('3001');
        $this->assertSame(0, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());

        $this->icg->cambiarLineas('3001', IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-15'));
        $this->icg->borrarNoches('3001');
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-15', adultos: 2, ninos: 1);
        app(Sincronizador::class)->releer('3001');

        $tarjeta->refresh();
        $this->assertSame('2026-12-15', $tarjeta->valido_hasta->toDateString());
        $this->assertSame(1, $tarjeta->lineas()->sole()->consumidos);
        $this->assertEqualsCanonicalizing([Envio::CORREO, Envio::WHATSAPP], $tarjeta->envios()->where('tipo', Envio::REENVIO)->pluck('canal')->all());
        $this->assertNull(Auditoria::where('accion', 'TICKET_REENVIADO')->sole()->usuario_id);

        // Una vez reenviada, la siguiente relectura no reenvía otra vez.
        app(Sincronizador::class)->releer('3001');
        $this->assertSame(2, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());
    }

    public function test_p2_3_14_check_out_antes_o_durante_el_desayuno_vence_despues_del_cierre(): void
    {
        foreach (['3001' => '2026-12-12 05:30:00', '3002' => '2026-12-12 08:00:00'] as $numero => $salida) {
            $this->travelTo('2026-12-11 08:00:00');
            $tarjeta = $this->tarjeta($numero);
            $this->icg->cambiarLineas($numero, IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: $salida));
            app(Sincronizador::class)->releer($numero);

            // Con el check-out hecho, ese día todavía puede desayunar hasta el cierre (10:30).
            $this->travelTo('2026-12-12 09:00:00');
            $this->artisan('tarjetas:vencer')->assertSuccessful();
            $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado, "Check-out {$salida}: todavía desayuna.");
            $this->get($tarjeta->urlConsulta())->assertOk()->assertSee('Le corresponden');

            // Pasado el cierre, la tarjeta vence ese mismo día, con lo no consumido a favor del hotel.
            $this->travelTo('2026-12-12 10:45:00');
            $this->artisan('tarjetas:vencer')->assertSuccessful();
            $this->assertSame(Tarjeta::VENCIDA, $tarjeta->refresh()->estado, "Check-out {$salida}: vence después del cierre.");
            $this->assertSame(6, $tarjeta->desayunos_no_consumidos);
        }

        $this->assertSame(2, Auditoria::where('accion', 'TARJETA_VENCIDA')->count());
    }

    public function test_p2_3_14b_check_out_despues_del_cierre_vence_en_la_siguiente_vuelta(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: '2026-12-12 11:00:00'));
        app(Sincronizador::class)->releer('3001');

        $this->travelTo('2026-12-12 11:05:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();

        $this->assertSame(Tarjeta::VENCIDA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_14c_check_out_parcial_vence_solo_el_ticket_de_esa_habitacion(): void
    {
        $this->icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, entrada: '2026-12-10', salida: '2026-12-12'),
            IcgFalso::linea(pax: 1, entrada: '2026-12-10', salida: '2026-12-13', linea: 2),
        ]);
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-12');
        $this->icg->agregarNoches('3001', '2026-12-10', '2026-12-13', linea: 2, adultos: 1);
        app(Sincronizador::class)->releer('3001');
        [$primera, $segunda] = Tarjeta::orderBy('linea')->get()->all();
        $this->assertSame([101, 102], [$primera->habitacion, $segunda->habitacion]);

        $this->icg->cambiarLineas('3001',
            IcgFalso::linea(estado: 5, pax: 2, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: '2026-12-12 07:00:00'),
            IcgFalso::linea(pax: 1, entrada: '2026-12-10', salida: '2026-12-13', linea: 2),
        );
        app(Sincronizador::class)->releer('3001');
        $this->travelTo('2026-12-12 10:45:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();

        $this->assertSame([Tarjeta::VENCIDA, Tarjeta::ACTIVA], [$primera->refresh()->estado, $segunda->refresh()->estado]);
    }

    public function test_p2_3_15_tarjetas_envios_y_solicitudes_se_paginan(): void
    {
        $tarjeta = $this->tarjeta();
        for ($i = 0; $i < 6; $i++) {
            $tarjeta->replicate(['habitacion_activa'])->fill(['codigo' => Tarjeta::nuevoCodigo(), 'token_qr' => Tarjeta::nuevoToken(), 'estado' => Tarjeta::ANULADA, 'motivo_anulacion' => Anulacion::MOTIVO_ICG])->save();
        }
        for ($i = 0; $i < 22; $i++) {
            $tarjeta->envios()->create(['canal' => Envio::CORREO, 'destino_enmascarado' => 'h***@prueba.test', 'tipo' => Envio::REENVIO, 'estado' => Envio::ENVIADO, 'intentos' => 1]);
        }

        $this->buscar('3001');
        $this->get(route('recepcion.tarjetas.index'))->assertOk()->assertSee('Página 1 de 2');
        $this->get(route('recepcion.tarjetas.index', ['page' => 2]))->assertOk()->assertSee('Página 2 de 2');
        $this->get(route('recepcion.tarjetas.envios', $tarjeta))->assertOk()->assertSee('Página 1 de 2');

        for ($n = 4000; $n < 4016; $n++) {
            app(Anulacion::class)->solicitar($this->tarjeta((string) $n), 'Motivo de la prueba de paginación', $this->usuario());
        }
        $this->actingAs($this->usuario('admin'))->get(route('admin.anulaciones.index'))->assertOk()->assertSee('Página 1 de 2');
    }

    public function test_p2_3_16_buscar_por_codigo_en_minusculas_o_con_espacios(): void
    {
        $tarjeta = $this->tarjeta();
        $codigo = strtolower(substr($tarjeta->codigo, 0, 3).' '.substr($tarjeta->codigo, 3));

        $this->buscar($codigo)->assertSessionHasNoErrors();
        $this->get(route('recepcion.tarjetas.index'))->assertSee($tarjeta->codigo)->assertSee('Reserva 3001');

        $this->buscar('ZZZZZZ')->assertSessionHasErrors(['termino' => 'No hay ningún ticket con ese código.']);
        $this->buscar('A-1')->assertSessionHasErrors('termino');
    }

    public function test_p2_3_17_sin_icg_el_proceso_no_cambia_nada(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarEstado('3001', 6);
        $this->icg->simularCaida();

        $this->artisan('icg:sincronizar', ['reserva' => '3001']);

        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
        $this->assertSame(0, Auditoria::where('accion', 'like', 'TARJETA_ANULADA%')->count());
        $this->assertTrue($tarjeta->reserva->refresh()->pendiente_icg);
    }

    public function test_p2_3_18_si_la_reserva_vuelve_a_sin_llegar_solo_avisa_una_vez(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 1));

        app(Sincronizador::class)->releer('3001');
        app(Sincronizador::class)->releer('3001');

        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
        $this->assertSame(1, Auditoria::where('accion', 'AVISO_RESERVA_ICG')->count());
        $this->assertNotNull(ReservaRef::sole()->alerta_cancelacion_en);

        $this->buscar('3001');
        $this->get(route('recepcion.tarjetas.index'))->assertSee('Aviso del ICG');
    }

    public function test_p2_3_19_otros_roles_no_buscan_reenvian_anulan_ni_aprueban(): void
    {
        $tarjeta = $this->tarjeta();

        foreach (['gerente', 'cajero', 'restaurante'] as $usuario) {
            $quien = $this->usuario($usuario);
            $this->actingAs($quien)->get(route('recepcion.tarjetas.index'))->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.tarjetas.buscar'), ['termino' => '3001'])->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.tarjetas.reenviar', $tarjeta))->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.tarjetas.ocupante', $tarjeta), ['orden' => 1, 'correo' => 'x@prueba.test'])->assertForbidden();
            $this->actingAs($quien)->get(route('recepcion.tarjetas.imprimir', $tarjeta))->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.tarjetas.anular', $tarjeta), ['motivo' => 'Motivo cualquiera largo'])->assertForbidden();
            $this->actingAs($quien)->post(route('admin.anulaciones.aprobar', $tarjeta))->assertForbidden();
        }

        // Recepción no aprueba ni rechaza.
        $this->actingAs($this->usuario())->get(route('admin.anulaciones.index'))->assertForbidden();
        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
    }
}
