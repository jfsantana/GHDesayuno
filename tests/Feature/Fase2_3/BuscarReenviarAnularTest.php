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
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 2.3 · Buscar, reenviar y anular (SPEC §3.3, CLAUDE.md regla 7c). Datos inventados. */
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
        $this->icg->agregarReserva($numero, '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario());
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
        $anterior = $this->tarjeta();
        $anterior->update(['estado' => Tarjeta::ANULADA, 'motivo_anulacion' => 'Prueba de historial anterior']);
        $activa = app(Emision::class)->emitir('3001', null, null, true, $this->usuario());

        $this->buscar('3001')->assertRedirect(route('recepcion.tarjetas.index'));
        $this->get(route('recepcion.tarjetas.index'))->assertOk()
            ->assertSeeInOrder([$activa->codigo, 'Activa', 'Hoy le corresponden', '3', 'Envíos', 'Reenviar', 'Solicitar anulación', $anterior->codigo, 'Anulada', 'Prueba de historial anterior'])
            ->assertSee('Huésped de Prueba');
    }

    public function test_p2_3_02_reenviar_solo_por_whatsapp_con_el_mismo_codigo(): void
    {
        $tarjeta = $this->tarjeta();
        $antes = [$tarjeta->codigo, $tarjeta->token_qr];
        $this->buscar('3001');

        $this->post(route('recepcion.tarjetas.reenviar', $tarjeta), ['canales' => ['WHATSAPP'], 'guardar_en_icg' => '0'])
            ->assertSessionHasNoErrors()->assertSessionHas('exito', "Tarjeta {$tarjeta->codigo} reenviada por WhatsApp (mismo código y QR).");

        $reenvios = $tarjeta->envios()->where('tipo', Envio::REENVIO)->get();
        $this->assertSame([Envio::WHATSAPP], $reenvios->pluck('canal')->all());
        $this->assertSame(1, Tarjeta::count());
        $this->assertSame($antes, [$tarjeta->refresh()->codigo, $tarjeta->token_qr]);
        $this->assertSame([Envio::WHATSAPP], Auditoria::where('accion', 'TARJETA_REENVIADA')->sole()->despues['canales']);
    }

    public function test_p2_3_03_no_se_reenvia_una_tarjeta_que_no_esta_activa(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');

        foreach ([Tarjeta::VENCIDA, Tarjeta::ANULADA, Tarjeta::ANULACION_SOLICITADA] as $estado) {
            $tarjeta->update(['estado' => $estado]);
            $this->post(route('recepcion.tarjetas.reenviar', $tarjeta), ['canales' => ['CORREO']])
                ->assertSessionHasErrors(['reenviar' => 'Solo se reenvían tarjetas activas.']);
        }

        $this->assertSame(0, Envio::where('tipo', Envio::REENVIO)->count());
    }

    public function test_p2_3_04_corregir_el_correo_al_reenviar_lo_escribe_en_el_icg(): void
    {
        $tarjeta = $this->tarjeta();
        $this->buscar('3001');

        $this->post(route('recepcion.tarjetas.reenviar', $tarjeta), ['canales' => ['CORREO'], 'correo' => 'otro@prueba.test', 'guardar_en_icg' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('otro@prueba.test', $this->icg->contacto('3001')->correo());
        $cambio = ContactoCambio::sole();
        $this->assertSame(ContactoCambio::CORREO, $cambio->campo);
        $this->assertTrue($cambio->escrito_en_icg);
        $this->assertSame('otro@prueba.test', $tarjeta->envios()->where('tipo', Envio::REENVIO)->sole()->destino_cifrado);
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
        $tarjeta = $this->tarjeta();

        $this->buscar($tarjeta->codigo, 'admin', 'admin')->assertRedirect(route('admin.tarjetas.index'));
        $this->get(route('admin.tarjetas.index'))->assertOk()->assertSee($tarjeta->codigo)->assertSee('Anulaciones');
        $this->post(route('admin.tarjetas.reenviar', $tarjeta), ['canales' => ['CORREO', 'WHATSAPP']])->assertSessionHasNoErrors();

        $this->assertSame(2, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());
        $this->assertSame($this->usuario('admin')->id, Auditoria::where('accion', 'TARJETA_REENVIADA')->sole()->usuario_id);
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

        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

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

        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $this->assertSame(Tarjeta::ANULADA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_13_extension_de_estadia_reenvia_con_la_vigencia_nueva(): void
    {
        $tarjeta = $this->tarjeta();
        $this->entregar($tarjeta);

        // Sin cambios, no reenvía.
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();
        $this->assertSame(0, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());

        $this->icg->cambiarLineas('3001', IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-15'));
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $tarjeta->refresh();
        $this->assertSame('2026-12-15', $tarjeta->valido_hasta->toDateString());
        $this->assertSame(1, $tarjeta->lineas()->sole()->consumidos);
        $this->assertEqualsCanonicalizing([Envio::CORREO, Envio::WHATSAPP], $tarjeta->envios()->where('tipo', Envio::REENVIO)->pluck('canal')->all());
        $this->assertNull(Auditoria::where('accion', 'TARJETA_REENVIADA')->sole()->usuario_id);

        // Una vez reenviada, la siguiente vuelta no reenvía otra vez.
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();
        $this->assertSame(2, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());
    }

    public function test_p2_3_14_check_out_antes_o_durante_el_desayuno_vence_despues_del_cierre(): void
    {
        foreach (['2026-12-12 05:30:00' => 'antes de abrir', '2026-12-12 08:00:00' => 'durante el horario'] as $salida => $cuando) {
            $this->travelTo('2026-12-11 08:00:00');
            Tarjeta::query()->update(['estado' => Tarjeta::ANULADA]);
            $tarjeta = $this->tarjeta();
            $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: $salida));

            // Con el check-out hecho, ese día todavía puede desayunar hasta el cierre (10:30).
            $this->travelTo('2026-12-12 09:00:00');
            $this->artisan('tarjetas:revisar-icg')->assertSuccessful();
            $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado, "Check-out {$cuando}: todavía desayuna.");
            $this->get($tarjeta->urlConsulta())->assertOk()->assertSee('Le corresponden');

            // Pasado el cierre, la tarjeta vence ese mismo día.
            $this->travelTo('2026-12-12 10:45:00');
            $this->artisan('tarjetas:revisar-icg')->assertSuccessful();
            $this->assertSame(Tarjeta::VENCIDA, $tarjeta->refresh()->estado, "Check-out {$cuando}: vence después del cierre.");
        }

        $this->assertSame(2, Auditoria::where('accion', 'TARJETA_VENCIDA')->count());
    }

    public function test_p2_3_14b_check_out_despues_del_cierre_vence_en_la_siguiente_vuelta(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: '2026-12-12 11:00:00'));

        $this->travelTo('2026-12-12 11:05:00');
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $this->assertSame(Tarjeta::VENCIDA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_14c_check_out_parcial_la_tarjeta_sigue_con_las_otras_habitaciones(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001',
            IcgFalso::linea(estado: 5, pax: 2, entrada: '2026-12-10', salida: '2026-12-12', checkoutEn: '2026-12-12 07:00:00'),
            IcgFalso::linea(pax: 1, entrada: '2026-12-10', salida: '2026-12-13', linea: 2),
        );

        $this->travelTo('2026-12-12 10:45:00');
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
    }

    public function test_p2_3_15_tarjetas_envios_y_solicitudes_se_paginan(): void
    {
        $tarjeta = $this->tarjeta();
        for ($i = 0; $i < 6; $i++) {
            $tarjeta->update(['estado' => Tarjeta::ANULADA]);
            $tarjeta = app(Emision::class)->emitir('3001', null, null, true, $this->usuario());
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

        $this->buscar('ZZZZZZ')->assertSessionHasErrors(['termino' => 'No hay ninguna tarjeta con ese código.']);
        $this->buscar('A-1')->assertSessionHasErrors('termino');
    }

    public function test_p2_3_17_sin_icg_el_proceso_no_cambia_nada(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarEstado('3001', 6);
        $this->icg->simularCaida();

        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
        $this->assertSame(0, Auditoria::where('accion', 'like', 'TARJETA_ANULADA%')->count());
    }

    public function test_p2_3_18_si_la_reserva_vuelve_a_sin_llegar_solo_avisa_una_vez(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 1));

        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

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
            $this->actingAs($quien)->post(route('recepcion.tarjetas.reenviar', $tarjeta), ['canales' => ['CORREO']])->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.tarjetas.anular', $tarjeta), ['motivo' => 'Motivo cualquiera largo'])->assertForbidden();
            $this->actingAs($quien)->post(route('admin.anulaciones.aprobar', $tarjeta))->assertForbidden();
        }

        // Recepción no aprueba ni rechaza.
        $this->actingAs($this->usuario())->get(route('admin.anulaciones.index'))->assertForbidden();
        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
    }
}
