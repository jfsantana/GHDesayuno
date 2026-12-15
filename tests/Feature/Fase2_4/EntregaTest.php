<?php

namespace Tests\Feature\Fase2_4;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\EscaneoRechazado;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\IcgGateway;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 2.4 · Lectura del QR y entrega (DECISIONES §2.20). Datos inventados. */
class EntregaTest extends TestCase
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
        $this->icg->agregarTasa('2026-12-11', '939.32330000');
    }

    private function usuario(string $usuario = 'cajero'): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    /** 2 adultos y 1 niño: 3 desayunos por día, del 10 al 13. */
    private function tarjeta(string $numero = '3001', ?IcgFalso $icg = null): Tarjeta
    {
        $this->icg->agregarReserva($numero, '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario('recepcion'));
    }

    private function leer(string $lectura, string $usuario = 'cajero')
    {
        return $this->actingAs($this->usuario($usuario))->postJson(route('caja.leer'), ['lectura' => $lectura]);
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad = 1, ?string $operacion = null, string $usuario = 'cajero')
    {
        return $this->actingAs($this->usuario($usuario))->postJson(route('caja.entregar'), [
            'codigo' => $tarjeta->codigo, 'cantidad' => $cantidad, 'operacion' => $operacion ?? (string) Str::uuid(),
        ]);
    }

    private function rechazos(string $motivo): int
    {
        return EscaneoRechazado::where('motivo', $motivo)->count();
    }

    public function test_p2_4_01_entregar_un_desayuno_crea_el_consumo_completo(): void
    {
        $tarjeta = $this->tarjeta();

        $this->leer($tarjeta->codigo)->assertOk()->assertJson(['resultado' => 'ACEPTADO', 'puede_entregar' => true, 'hoy' => ['tocan' => 3, 'quedan' => 3]]);
        $this->entregar($tarjeta)->assertOk()->assertJson(['resultado' => 'ACEPTADO', 'entregados' => 1, 'periodo' => '2026-12', 'hoy' => ['quedan' => 2]]);

        $consumo = Consumo::sole();
        $this->assertSame('2026-12', $consumo->periodo->codigo);
        $this->assertSame($this->usuario()->restaurante_id, $consumo->restaurante_id);
        $this->assertSame('12.00', $consumo->precio_venta_usd);
        $this->assertSame('9.00', $consumo->costo_usd);
        $this->assertSame('8453.91', $consumo->costo_bs);
        $this->assertSame(TasaCambio::ICG, $consumo->tasa->origen);
        $this->assertSame($this->usuario()->id, $consumo->escaneado_por);
        $this->assertSame(1, $tarjeta->lineas()->sole()->consumidos);
    }

    public function test_p2_4_02_entregar_tres_de_una_vez(): void
    {
        $tarjeta = $this->tarjeta();

        $this->entregar($tarjeta, 3)->assertOk()
            ->assertJson(['resultado' => 'ACEPTADO', 'entregados' => 3, 'puede_entregar' => false, 'mensaje' => 'Entregado: 3 × Desayuno · quedan 0 hoy · periodo 2026-12']);

        $this->assertSame(3, Consumo::count());
        $this->assertSame(3, Consumo::distinct()->count('operacion'));
    }

    public function test_p2_4_03_pedir_de_mas_o_con_todo_retirado_es_agotado(): void
    {
        $tarjeta = $this->tarjeta();

        $this->entregar($tarjeta, 4)->assertOk()->assertJson(['resultado' => 'AGOTADO']);
        $this->assertSame(0, Consumo::count());

        $this->entregar($tarjeta, 3)->assertJson(['resultado' => 'ACEPTADO']);
        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'AGOTADO', 'mensaje' => 'Ya retiró todos los desayunos de hoy.', 'puede_entregar' => false]);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'AGOTADO']);

        $this->assertSame(3, Consumo::count());
        $this->assertSame(3, $this->rechazos(EscaneoRechazado::AGOTADO));
    }

    public function test_p2_4_04_tarjeta_vencida_o_fuera_de_vigencia(): void
    {
        $tarjeta = $this->tarjeta();
        $tarjeta->update(['estado' => Tarjeta::VENCIDA]);
        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'VENCIDO']);

        $tarjeta->update(['estado' => Tarjeta::ACTIVA]);
        $this->travelTo('2026-12-14 08:00:00');
        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'VENCIDO']);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'VENCIDO']);

        $this->assertSame(0, Consumo::count());
        $this->assertSame(3, $this->rechazos(EscaneoRechazado::VENCIDO));
    }

    public function test_p2_4_05_tarjeta_anulada_en_el_sistema_o_en_el_icg(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarEstado('3001', 6);
        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'ANULADO']);

        $this->icg->cambiarEstado('3001', 3);
        $tarjeta->update(['estado' => Tarjeta::ANULADA]);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'ANULADO']);

        $this->assertSame(0, Consumo::count());
        $this->assertSame(2, $this->rechazos(EscaneoRechazado::ANULADO));
    }

    public function test_p2_4_06_codigo_inexistente(): void
    {
        $this->leer('ZZZZZZ')->assertOk()->assertJson(['resultado' => 'INEXISTENTE', 'tarjeta' => null]);
        $this->leer('https://otro.test/t/'.str_repeat('a', 48))->assertJson(['resultado' => 'INEXISTENTE']);

        $rechazo = EscaneoRechazado::first();
        $this->assertSame('ZZZZZZ', $rechazo->codigo_leido);
        $this->assertSame($this->usuario()->restaurante_id, $rechazo->restaurante_id);
        $this->assertSame(2, $this->rechazos(EscaneoRechazado::INEXISTENTE));
    }

    public function test_p2_4_07_la_misma_operacion_dos_veces_se_entrega_una_vez(): void
    {
        $tarjeta = $this->tarjeta();
        $operacion = (string) Str::uuid();

        $this->entregar($tarjeta, 2, $operacion)->assertJson(['resultado' => 'ACEPTADO', 'entregados' => 2]);
        $this->entregar($tarjeta, 2, $operacion)->assertJson(['resultado' => 'ACEPTADO', 'entregados' => 2])->assertJsonFragment(['quedan' => 1]);

        $this->assertSame(2, Consumo::count());
        $this->assertSame(2, $tarjeta->lineas()->sole()->consumidos);
    }

    public function test_p2_4_08_nunca_se_entrega_mas_de_lo_del_dia(): void
    {
        $tarjeta = $this->tarjeta();
        $this->entregar($tarjeta, 2);

        // El bloqueo de la fila hace que la segunda entrega vea lo que dejó la primera.
        $entrega = app(Entrega::class);
        $primera = $entrega->entregar($tarjeta->codigo, 1, (string) Str::uuid(), $this->usuario());
        $segunda = $entrega->entregar($tarjeta->codigo, 1, (string) Str::uuid(), $this->usuario());

        $this->assertTrue($primera->aceptada());
        $this->assertSame(EscaneoRechazado::AGOTADO, $segunda->motivo);
        $this->assertSame(3, Consumo::count());
    }

    public function test_p2_4_09_dos_restaurantes_comparten_el_total_del_dia(): void
    {
        $tarjeta = $this->tarjeta();
        $otro = Restaurante::where('id', '!=', $this->usuario()->restaurante_id)->firstOrFail();
        User::create(['name' => 'Caja Lobby', 'usuario' => 'cajero2', 'rol' => User::CAJERO_RESTAURANTE, 'restaurante_id' => $otro->id, 'password' => 'clave-de-prueba-1', 'activo' => true]);

        $this->entregar($tarjeta, 2)->assertJson(['resultado' => 'ACEPTADO']);
        $this->entregar($tarjeta, 1, usuario: 'cajero2')->assertJson(['resultado' => 'ACEPTADO']);
        $this->entregar($tarjeta, 1, usuario: 'cajero2')->assertJson(['resultado' => 'AGOTADO']);

        $this->assertSame([$this->usuario()->restaurante_id => 2, $otro->id => 1], Consumo::selectRaw('restaurante_id, count(*) n')->groupBy('restaurante_id')->pluck('n', 'restaurante_id')->map(fn ($n) => (int) $n)->all());
    }

    public function test_p2_4_10_el_cajero_no_ve_reserva_contacto_ni_montos(): void
    {
        $tarjeta = $this->tarjeta();

        foreach ([$this->leer($tarjeta->codigo), $this->entregar($tarjeta)] as $respuesta) {
            $texto = $respuesta->getContent();
            $respuesta->assertJsonPath('tarjeta.titular', 'Huésped de Prueba');
            foreach (['3001', 'num_reserva', '@', 'telefono', 'correo', 'costo', 'precio', 'tasa', '939', '8453', '12.00'] as $prohibido) {
                $this->assertStringNotContainsString($prohibido, $texto, "La respuesta no debe incluir «{$prohibido}».");
            }
        }

        $this->actingAs($this->usuario())->get(route('caja.escaner'))->assertOk()
            ->assertSee('Estás entregando en Restaurante Las Palmas')->assertDontSee('3001');
    }

    public function test_p2_4_11_fuera_del_horario_del_desayuno(): void
    {
        $tarjeta = $this->tarjeta();
        $this->travelTo('2026-12-11 11:00:00');

        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'FUERA_DE_HORARIO', 'mensaje' => 'Fuera del horario del desayuno (de 06:30 a 10:30).']);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'FUERA_DE_HORARIO']);

        $this->assertSame(0, Consumo::count());
        $this->assertSame(2, $this->rechazos(EscaneoRechazado::FUERA_DE_HORARIO));
    }

    public function test_p2_4_12_hoy_no_le_corresponde(): void
    {
        $tarjeta = $this->tarjeta();

        // Volvió a "sin llegar" (todavía sin check-in): hoy no le toca.
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 1, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'));
        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'SIN_DERECHO_HOY', 'puede_entregar' => false]);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'SIN_DERECHO_HOY']);

        $this->assertSame(0, Consumo::count());
        $this->assertSame(2, $this->rechazos(EscaneoRechazado::SIN_DERECHO_HOY));
    }

    public function test_p2_4_13_con_anulacion_solicitada_ve_lo_disponible_pero_no_entrega(): void
    {
        $tarjeta = $this->tarjeta();
        app(Anulacion::class)->solicitar($tarjeta, 'Motivo de la prueba del cajero', $this->usuario('recepcion'));

        $this->leer($tarjeta->codigo)->assertJson([
            'resultado' => 'EN_ANULACION', 'puede_entregar' => false,
            'mensaje' => 'Tarjeta en anulación: llame a recepción. No se puede entregar.', 'hoy' => ['quedan' => 3],
        ]);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'EN_ANULACION']);

        $this->assertSame(0, Consumo::count());
        $this->assertSame(2, $this->rechazos(EscaneoRechazado::EN_ANULACION));
    }

    public function test_p2_4_14_check_out_recien_hecho_antes_del_cierre_todavia_entrega(): void
    {
        $tarjeta = $this->tarjeta();
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-11', checkoutEn: '2026-12-11 07:55:00'));

        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'ACEPTADO', 'hoy' => ['quedan' => 3, 'ultima_lectura' => false]]);
        $this->entregar($tarjeta, 3)->assertJson(['resultado' => 'ACEPTADO']);
    }

    public function test_p2_4_15_sin_icg_usa_la_ultima_lectura(): void
    {
        $tarjeta = $this->tarjeta();
        TasaCambio::create(['fecha' => '2026-12-11', 'tasa' => '939.32330000', 'origen' => TasaCambio::ICG]);
        $this->icg->simularCaida();

        $this->leer($tarjeta->codigo)->assertJson(['resultado' => 'ACEPTADO', 'hoy' => ['quedan' => 3, 'ultima_lectura' => true]]);
        $this->entregar($tarjeta)->assertJson(['resultado' => 'ACEPTADO']);
        $this->assertSame(1, Consumo::count());
    }

    public function test_p2_4_16_tasa_del_dia_la_ultima_o_ninguna(): void
    {
        $tarjeta = $this->tarjeta();

        // Del día, leída del ICG.
        $this->entregar($tarjeta)->assertJson(['resultado' => 'ACEPTADO']);
        $this->assertSame('2026-12-11', Consumo::latest('id')->first()->tasa->fecha->toDateString());

        // Al día siguiente el ICG todavía no tiene la del día: usa la última.
        $this->travelTo('2026-12-12 08:00:00');
        $this->entregar($tarjeta)->assertJson(['resultado' => 'ACEPTADO']);
        $this->assertSame('2026-12-11', Consumo::latest('id')->first()->tasa->fecha->toDateString());

        // Sin ninguna tasa: no entrega y queda en auditoría.
        Consumo::query()->delete();
        TasaCambio::query()->delete();
        $this->app->instance(IcgGateway::class, $sinTasas = new IcgFalso);
        $sinTasas->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13')]);
        $this->travelTo('2026-12-12 09:00:00');

        $this->entregar($tarjeta)->assertStatus(422)->assertJson(['ok' => false, 'mensaje' => 'No hay tasa de cambio registrada: avisa al administrador. No se entregó nada.']);
        $this->assertSame(0, Consumo::count());
        $this->assertSame(1, Auditoria::where('accion', 'SIN_TASA')->count());
    }

    public function test_p2_4_17_costo_en_bolivares_redondeado(): void
    {
        $this->assertSame('8453.91', Entrega::bolivares('9.00', '939.32330000'));
        $this->assertSame('0.01', Entrega::bolivares('0.01', '0.50000000'));
        $this->assertSame('0.00', Entrega::bolivares('0.01', '0.49000000'));
        $this->assertSame('1234560.33', Entrega::bolivares('1234.56', '1000.00027000'));
    }

    public function test_p2_4_18_lee_por_la_direccion_del_qr_y_por_el_codigo(): void
    {
        $tarjeta = $this->tarjeta();
        $codigo = strtolower(substr($tarjeta->codigo, 0, 3).' '.substr($tarjeta->codigo, 3));

        $this->leer($tarjeta->urlConsulta())->assertJsonPath('tarjeta.codigo', $tarjeta->codigo);
        $this->leer($codigo)->assertJsonPath('tarjeta.codigo', $tarjeta->codigo);
        $this->leer($tarjeta->codigo)->assertJsonPath('resultado', 'ACEPTADO');
    }

    public function test_p2_4_19_solo_el_cajero_con_restaurante_entrega(): void
    {
        $tarjeta = $this->tarjeta();

        foreach (['recepcion', 'gerente', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->get(route('caja.escaner'))->assertForbidden();
            $this->leer($tarjeta->codigo, $usuario)->assertForbidden();
            $this->entregar($tarjeta, usuario: $usuario)->assertForbidden();
        }

        // Soporte (admin_all) entra a la pantalla, pero no tiene restaurante: no entrega.
        $soporte = User::create(['name' => 'Soporte', 'usuario' => 'soporte2', 'rol' => User::ADMIN_ALL, 'password' => 'clave-de-prueba-1', 'activo' => true]);
        $this->actingAs($soporte)->get(route('caja.escaner'))->assertOk()->assertSee('Tu usuario no tiene restaurante asignado');
        $this->actingAs($soporte)->postJson(route('caja.entregar'), ['codigo' => $tarjeta->codigo, 'cantidad' => 1, 'operacion' => (string) Str::uuid()])
            ->assertForbidden()->assertJson(['mensaje' => 'Tu usuario no tiene restaurante asignado: no puede entregar.']);
        $this->assertSame(0, Consumo::count());
    }
}
