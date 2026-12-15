<?php

namespace Tests\Feature\Fase2_5;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 2.5 · Contingencia sin sistema (SPEC §9b, DECISIONES §2.21). Datos inventados. */
class ContingenciaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
        $this->icg->agregarTasa('2026-12-10', '930.00000000');
        $this->icg->agregarTasa('2026-12-11', '939.32330000');
        $this->icg->agregarTasa('2026-12-12', '945.00000000');
    }

    private function usuario(string $usuario = 'restaurante'): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    /** 2 adultos y 1 niño, del 10 al 13: 3 desayunos por día. */
    private function tarjeta(string $numero = '3001'): Tarjeta
    {
        $this->icg->agregarReserva($numero, '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13', checkinEn: '2026-12-10 07:00:00'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario('recepcion'));
    }

    private function cargar(array $lineas, string $usuario = 'restaurante')
    {
        return $this->actingAs($this->usuario($usuario))->post(route('restaurante.contingencia.store'), ['lineas' => $lineas]);
    }

    private function linea(Tarjeta $tarjeta, string $fecha = '2026-12-10', string $hora = '08:15', int $cantidad = 2): array
    {
        return ['fecha' => $fecha, 'hora' => $hora, 'codigo' => $tarjeta->codigo, 'cantidad' => $cantidad];
    }

    private function resultados(): array
    {
        return session('resultados_contingencia');
    }

    private function rechazo(string $motivo): int
    {
        return EscaneoRechazado::where('origen', EscaneoRechazado::CONTINGENCIA)->where('motivo', $motivo)->count();
    }

    public function test_p2_5_01_cargar_lineas_validas(): void
    {
        $tarjeta = $this->tarjeta();

        $this->cargar([$this->linea($tarjeta)])->assertRedirect(route('restaurante.contingencia.index'))->assertSessionHas('exito', 'Planilla cargada: 1 de 1 línea(s) aceptada(s).');

        $c = Contingencia::sole();
        $this->assertSame(Contingencia::PENDIENTE, $c->estado);
        $this->assertSame(2, $c->consumos()->count());
        $consumo = $c->consumos()->first();
        $this->assertSame(Consumo::CONTINGENCIA, $consumo->origen);
        $this->assertSame(Consumo::PENDIENTE, $consumo->estado_aprobacion);
        $this->assertSame('2026-12-10 08:15', $consumo->entregado_en->format('Y-m-d H:i'));
        $this->assertSame('2026-12-10', $consumo->tasa->fecha->toDateString());
        $this->assertSame('8370.00', $consumo->costo_bs);
        $this->assertSame('2026-12', $consumo->periodo->codigo);
        $this->assertSame($this->usuario()->restaurante_id, $consumo->restaurante_id);
        $this->assertSame($this->usuario()->id, $consumo->cargado_por);
        $this->assertSame(2, $tarjeta->lineas()->sole()->consumidos);

        // Ya descuenta de ese día: solo queda 1.
        $this->cargar([$this->linea($tarjeta, cantidad: 2)]);
        $this->assertSame('AGOTADO', $this->resultados()[0]['motivo']);
    }

    public function test_p2_5_02_el_administrador_aprueba(): void
    {
        $this->cargar([$this->linea($this->tarjeta())]);
        $c = Contingencia::sole();
        $admin = $this->usuario('admin');

        $this->actingAs($admin)->get(route('admin.contingencia.index'))->assertOk()->assertSee('2 desayuno(s)')->assertSee('Huésped de Prueba');
        $this->post(route('admin.contingencia.aprobar', $c))->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame(Contingencia::APROBADO, $c->estado);
        $this->assertSame($admin->id, $c->decidido_por);
        $this->assertSame(2, Consumo::where('estado_aprobacion', Consumo::APROBADO)->where('aprobado_por', $admin->id)->count());
        $this->assertSame(1, Auditoria::where('accion', 'CONTINGENCIA_APROBADA')->count());

        $this->post(route('admin.contingencia.rechazar', $c))->assertSessionHasErrors('contingencia');
    }

    public function test_p2_5_03_codigo_usado_dos_veces_durante_la_caida(): void
    {
        $tarjeta = $this->tarjeta();

        $this->cargar([$this->linea($tarjeta, cantidad: 3), $this->linea($tarjeta, hora: '09:00', cantidad: 1)]);

        $this->assertSame([true, false], array_column($this->resultados(), 'aceptada'));
        $this->assertSame('AGOTADO', $this->resultados()[1]['motivo']);
        $this->assertSame(3, Consumo::count());
        $rechazo = EscaneoRechazado::where('origen', EscaneoRechazado::CONTINGENCIA)->sole();
        $this->assertSame(1, $rechazo->cantidad);
        $this->assertSame('2026-12-10 09:00', $rechazo->entregado_en->format('Y-m-d H:i'));
    }

    public function test_p2_5_04_rechazar_devuelve_los_desayunos_del_dia(): void
    {
        $tarjeta = $this->tarjeta();
        $this->cargar([$this->linea($tarjeta, cantidad: 3)]);

        $this->actingAs($this->usuario('admin'))->post(route('admin.contingencia.rechazar', Contingencia::sole()))->assertSessionHasNoErrors();

        $this->assertSame(Contingencia::RECHAZADO, Contingencia::sole()->estado);
        $this->assertSame(3, Consumo::where('estado_aprobacion', Consumo::RECHAZADO)->count());
        $this->assertSame(0, $tarjeta->lineas()->sole()->consumidos);

        // Ese día vuelve a tener sus 3 desayunos.
        $this->cargar([$this->linea($tarjeta, hora: '09:00', cantidad: 3)]);
        $this->assertTrue($this->resultados()[0]['aceptada']);
    }

    public function test_p2_5_05_dia_del_check_out_cargado_al_dia_siguiente_con_la_tarjeta_vencida(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-11', checkinEn: '2026-12-10 07:00:00', checkoutEn: '2026-12-11 07:30:00'));
        $tarjeta->update(['estado' => Tarjeta::VENCIDA, 'valido_hasta' => '2026-12-11']);
        $this->travelTo('2026-12-12 10:00:00');

        $this->cargar([$this->linea($tarjeta, fecha: '2026-12-11', hora: '08:00', cantidad: 3)]);

        $this->assertTrue($this->resultados()[0]['aceptada']);
    }

    public function test_p2_5_06_fuera_de_plazo_o_futura(): void
    {
        $tarjeta = $this->tarjeta();
        $this->travelTo('2026-12-12 09:00:00');

        $this->cargar([
            $this->linea($tarjeta, fecha: '2026-12-10', hora: '08:30'),
            $this->linea($tarjeta, fecha: '2026-12-12', hora: '09:30'),
        ]);

        $this->assertSame(['FUERA_DE_PLAZO', 'FUERA_DE_PLAZO'], array_column($this->resultados(), 'motivo'));
        $this->assertSame(2, $this->rechazo(EscaneoRechazado::FUERA_DE_PLAZO));
        $this->assertSame(0, Consumo::count());
    }

    public function test_p2_5_07_aprobada_despues_del_cierre_entra_en_el_periodo_en_curso(): void
    {
        $this->travelTo('2026-11-30 08:00:00');
        $this->icg->agregarTasa('2026-11-30', '900.00000000');
        $this->icg->agregarReserva('3001', '2026-11-29', '2026-12-02', lineas: [
            IcgFalso::linea(pax: 2, entrada: '2026-11-29', salida: '2026-12-02', checkinEn: '2026-11-29 07:00:00'),
        ]);
        $tarjeta = app(Emision::class)->emitir('3001', null, null, true, $this->usuario('recepcion'));
        $this->travelTo('2026-12-01 09:00:00');
        $this->cargar([$this->linea($tarjeta, fecha: '2026-11-30', hora: '08:00', cantidad: 2)]);
        $this->assertTrue($this->resultados()[0]['aceptada']);
        $this->assertSame('2026-11', Consumo::first()->periodo->codigo);

        Periodo::where('codigo', '2026-11')->update(['estado' => Periodo::CERRADO, 'cerrado_en' => now()]);
        $this->actingAs($this->usuario('admin'))->post(route('admin.contingencia.aprobar', Contingencia::sole()));

        $consumo = Consumo::first();
        $this->assertSame('2026-12', $consumo->periodo->codigo);
        $this->assertSame('2026-11-30', $consumo->entregado_en->toDateString());
        $this->assertSame('2026-11-30', $consumo->tasa->fecha->toDateString());
    }

    public function test_p2_5_08_planilla_en_pdf_en_blanco(): void
    {
        $this->tarjeta();

        $respuesta = $this->actingAs($this->usuario())->get(route('restaurante.contingencia.planilla'))->assertOk();
        $this->assertSame('application/pdf', $respuesta->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $respuesta->getContent());

        $html = view('pdf.planilla-contingencia', ['hotel' => Hotel::actual(), 'restaurante' => $this->usuario()->restaurante, 'filas' => 25])->render();
        foreach (['Restaurante Las Palmas', 'de 06:30 a 10:30', 'Código de la tarjeta', 'Desayunos', 'Firma del cajero', '48 horas'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        foreach (['Comida', 'Huésped de Prueba', '3001'] as $texto) {
            $this->assertStringNotContainsString($texto, $html);
        }
    }

    public function test_p2_5_09_hora_fuera_del_horario(): void
    {
        $this->cargar([$this->linea($this->tarjeta(), hora: '11:15')]);

        $this->assertSame('FUERA_DE_HORARIO', $this->resultados()[0]['motivo']);
        $this->assertSame(1, $this->rechazo(EscaneoRechazado::FUERA_DE_HORARIO));
    }

    public function test_p2_5_10_anulada_o_en_anulacion_en_esa_fecha_y_hora(): void
    {
        $tarjeta = $this->tarjeta();
        $this->travelTo('2026-12-10 08:00:00');
        app(Anulacion::class)->solicitar($tarjeta, 'Motivo de la prueba de contingencia', $this->usuario('recepcion'));
        $this->travelTo('2026-12-11 08:00:00');

        // Antes de la solicitud: se acepta. Después: en anulación.
        $this->cargar([$this->linea($tarjeta, hora: '07:30', cantidad: 1), $this->linea($tarjeta, hora: '08:30', cantidad: 1)]);
        $this->assertSame([null, 'EN_ANULACION'], array_column($this->resultados(), 'motivo'));

        app(Anulacion::class)->aprobar($tarjeta, $this->usuario('admin'));
        $this->travelTo('2026-12-11 09:00:00');
        $this->cargar([$this->linea($tarjeta, fecha: '2026-12-11', hora: '08:30', cantidad: 1)]);
        $this->assertSame('ANULADO', $this->resultados()[0]['motivo']);
    }

    public function test_p2_5_11_fuera_de_vigencia_inexistente_o_sin_derecho(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->agregarTasa('2026-12-09', '920.00000000');
        $this->cargar([
            $this->linea($tarjeta, fecha: '2026-12-09', hora: '08:00', cantidad: 1),
            ['fecha' => '2026-12-10', 'hora' => '08:00', 'codigo' => 'ZZZZZZ', 'cantidad' => 1],
        ]);
        $this->assertSame(['VENCIDO', 'INEXISTENTE'], array_column($this->resultados(), 'motivo'));

        // La reserva volvió a "sin llegar": ese día no le tocaba.
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 1, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'));
        $this->cargar([$this->linea($tarjeta, fecha: '2026-12-10', hora: '08:00', cantidad: 1)]);
        $this->assertSame('SIN_DERECHO_HOY', $this->resultados()[0]['motivo']);
    }

    public function test_p2_5_12_cada_linea_por_separado_y_filas_vacias_ignoradas(): void
    {
        $tarjeta = $this->tarjeta();

        $this->cargar([
            $this->linea($tarjeta, cantidad: 1),
            ['fecha' => '', 'hora' => '', 'codigo' => '', 'cantidad' => ''],
            $this->linea($tarjeta, hora: '11:30', cantidad: 1),
            $this->linea($tarjeta, fecha: '2026-12-11', hora: '07:30', cantidad: 3),
        ])->assertSessionHas('exito', 'Planilla cargada: 2 de 3 línea(s) aceptada(s).');

        $this->assertSame([true, false, true], array_column($this->resultados(), 'aceptada'));
        $this->assertSame(2, Contingencia::count());
    }

    public function test_p2_5_13_huesped_que_ya_hizo_check_out_con_entrega_de_un_dia_anterior(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-11', checkinEn: '2026-12-10 07:00:00', checkoutEn: '2026-12-11 07:30:00'));

        $this->cargar([$this->linea($tarjeta, fecha: '2026-12-10', hora: '08:00', cantidad: 3)]);

        $this->assertTrue($this->resultados()[0]['aceptada']);
    }

    public function test_p2_5_14_permisos_y_cada_restaurante_ve_lo_suyo(): void
    {
        $tarjeta = $this->tarjeta();
        $this->cargar([$this->linea($tarjeta, cantidad: 1)]);
        $c = Contingencia::sole();

        foreach (['recepcion', 'gerente', 'cajero'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->get(route('restaurante.contingencia.index'))->assertForbidden();
            $this->actingAs($this->usuario($usuario))->post(route('restaurante.contingencia.store'), ['lineas' => [$this->linea($tarjeta)]])->assertForbidden();
            $this->actingAs($this->usuario($usuario))->post(route('admin.contingencia.aprobar', $c))->assertForbidden();
        }
        $this->actingAs($this->usuario())->post(route('admin.contingencia.aprobar', $c))->assertForbidden();

        $otro = Restaurante::where('id', '!=', $this->usuario()->restaurante_id)->firstOrFail();
        User::create(['name' => 'Administración Lobby', 'usuario' => 'restaurante2', 'rol' => User::ADMIN_RESTAURANTE, 'restaurante_id' => $otro->id, 'password' => 'clave-de-prueba-1', 'activo' => true]);
        $this->actingAs($this->usuario('restaurante2'))->get(route('restaurante.contingencia.index'))->assertOk()->assertSee('Todavía no hay líneas cargadas.');

        // El restaurante ve el código, nunca el titular ni la reserva.
        $this->actingAs($this->usuario())->get(route('restaurante.contingencia.index'))->assertOk()
            ->assertSee($tarjeta->codigo)->assertDontSee('Huésped de Prueba')->assertDontSee('3001');
        $this->assertSame(Contingencia::PENDIENTE, $c->refresh()->estado);
    }

    public function test_p2_5_15_listas_paginadas(): void
    {
        for ($n = 0; $n < 16; $n++) {
            $tarjeta = $this->tarjeta((string) (4000 + $n));
            $this->cargar([$this->linea($tarjeta, cantidad: 1), $this->linea($tarjeta, hora: '11:30', cantidad: 1)]);
        }

        $this->actingAs($this->usuario())->get(route('restaurante.contingencia.index'))->assertOk()->assertSee('Página 1 de 2');
        $this->actingAs($this->usuario('admin'))->get(route('admin.contingencia.index'))->assertOk()->assertSee('Página 1 de 2');
    }
}
