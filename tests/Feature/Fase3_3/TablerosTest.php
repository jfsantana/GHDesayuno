<?php

namespace Tests\Feature\Fase3_3;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Tableros\Tablero;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 3.3 · Tableros (DECISIONES §2.24). Datos inventados. */
class TablerosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 08:00:00');
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
        foreach (['2026-11-20' => '900', '2026-11-21' => '910', '2026-12-01' => '930'] as $fecha => $tasa) {
            $this->icg->agregarTasa($fecha, $tasa.'.00000000');
        }
        Periodo::actual(Hotel::actual());
        foreach (['Café del Lobby' => 'cajero2', 'Terraza Guaparo' => 'cajero3'] as $restaurante => $usuario) {
            User::create(['name' => "Cajero {$usuario}", 'usuario' => $usuario, 'rol' => User::CAJERO_RESTAURANTE,
                'restaurante_id' => Restaurante::where('nombre', $restaurante)->value('id'), 'password' => 'clave-de-prueba-1', 'activo' => true]);
        }
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function tarjeta(string $numero, string $hasta = '2026-12-05'): Tarjeta
    {
        $this->icg->agregarReserva($numero, '2026-11-20', $hasta, lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-11-20', salida: $hasta, checkinEn: '2026-11-20 07:00:00'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario('recepcion'));
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad, string $cajero = 'cajero'): void
    {
        $l = app(Entrega::class)->entregar($tarjeta->codigo, $cantidad, (string) Str::uuid(), $this->usuario($cajero));
        $this->assertNull($l->motivo, $l->mensaje);
    }

    /** Noviembre: Las Palmas 2, Lobby 3, Terraza 1 (9 USD de costo y 12 de precio cada uno, tasa 900). */
    private function noviembre(): void
    {
        $this->entregar($this->tarjeta('3001'), 2);
        $this->entregar($this->tarjeta('3002'), 3, 'cajero2');
        $this->entregar($this->tarjeta('3003'), 1, 'cajero3');
    }

    public function test_p3_3_01_indicadores_del_hotel_cuadran_con_la_consulta_de_control(): void
    {
        $this->noviembre();
        $this->travelTo('2026-11-21 09:00:00');
        $this->entregar(Tarjeta::where('codigo', '!=', '')->orderBy('id')->first(), 1);

        $t = new Tablero(Periodo::where('codigo', '2026-11')->first());
        $r = $t->resumen();
        $this->assertSame(7, $r->desayunos);
        $this->assertSame(['63.00', '56790.00', '84.00', '75720.00', '21.00', '18930.00'], [$r->costo_usd, $r->costo_bs, $r->precio_usd, $r->precio_bs, $r->dif_usd, $r->dif_bs]);
        $this->assertSame([7, '63.00', '56790.00'], [$t->porAnio()[10]->desayunos, $t->porAnio()[10]->costo_usd, $t->porAnio()[10]->costo_bs]);
        $this->assertSame(['Café del Lobby' => '27.00', 'Restaurante Las Palmas' => '27.00', 'Terraza Guaparo' => '9.00'], $t->aPagar()->pluck('total_usd', 'restaurante')->all());

        $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores'))->assertOk()
            ->assertSeeInOrder(['Desayunos entregados', '7', 'USD 63,00', 'Bs 56.790,00', 'USD 84,00', 'Bs 75.720,00', 'USD 21,00', 'Bs 18.930,00'])
            ->assertSeeInOrder(['A pagar por restaurante', 'Café del Lobby', '27,00', 'Total del periodo', '7', '63,00', '56.790,00'])
            ->assertSeeInOrder(['Año 2026', '2026-11', '7', '63,00', 'Total del año', '7', '63,00']);
        $this->actingAs($this->usuario('admin'))->get(route('admin.indicadores'))->assertOk()->assertSee('A pagar por restaurante');
    }

    public function test_p3_3_02_el_restaurante_solo_cuenta_lo_suyo(): void
    {
        $this->noviembre();
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.tablero'))->assertOk()
            ->assertSeeInOrder(['Desayunos entregados', '2', 'USD 18,00', 'Bs 16.200,00'])
            ->assertSeeInOrder(['20/11/2026', '1', '2', '18,00', '900,0000', '16.200,00'])
            ->assertDontSee('Precio')->assertDontSee('Huésped de Prueba')->assertDontSee('Café del Lobby');
    }

    public function test_p3_3_03_el_selector_solo_cambia_lo_que_se_ve(): void
    {
        $this->noviembre();
        $this->travelTo('2026-12-01 08:00:00');
        $this->entregar(Tarjeta::where('codigo', '!=', '')->orderBy('id')->first(), 1);
        $antes = Consumo::orderBy('id')->pluck('periodo_id')->all();
        $this->actingAs($this->usuario('gerente'));

        $this->get(route('gerente.indicadores'))->assertSee('Periodo 2026-12')->assertSeeInOrder(['Desayunos entregados', '1', 'USD 9,00']);
        $this->get(route('gerente.indicadores', ['periodo' => '2026-11']))->assertSee('Periodo 2026-11')->assertSeeInOrder(['Desayunos entregados', '6', 'USD 54,00']);
        $this->get(route('gerente.indicadores', ['periodo' => '1999-01']))->assertSee('Periodo 2026-12');
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.tablero', ['periodo' => '2026-11']))->assertSeeInOrder(['Desayunos entregados', '2']);
        $this->assertSame($antes, Consumo::orderBy('id')->pluck('periodo_id')->all());
    }

    public function test_p3_3_04_recepcion_y_cajero_no_ven_tableros(): void
    {
        foreach (['recepcion', 'cajero'] as $usuario) {
            foreach (['admin.indicadores', 'gerente.indicadores', 'restaurante.tablero', 'admin.indicadores.pdf', 'restaurante.tablero.pdf', 'admin.auditoria.index'] as $ruta) {
                $this->actingAs($this->usuario($usuario))->get(route($ruta))->assertForbidden();
            }
        }
        $this->actingAs($this->usuario('restaurante'))->get(route('gerente.indicadores'))->assertForbidden();
        $this->actingAs($this->usuario('gerente'))->get(route('admin.auditoria.index'))->assertForbidden();
    }

    public function test_p3_3_06_filtro_por_reserva(): void
    {
        $this->noviembre();
        $this->actingAs($this->usuario('gerente'));

        $this->get(route('gerente.indicadores', ['periodo' => '2026-11', 'reserva' => '3002']))->assertOk()
            ->assertSeeInOrder(['Reserva 3002', '20/11/2026', 'Café del Lobby', '3', '27,00', '24.300,00', 'Total entregado', '3', 'No consumidos', '0']);
        $this->assertSame(['Café del Lobby'], Tablero::reserva('3002')['entregas']->pluck('restaurante')->all());
        $this->get(route('gerente.indicadores', ['reserva' => '9999']))->assertSee('No hay tarjetas emitidas para la reserva 9999.');
    }

    public function test_p3_3_08_rechazos_tasas_y_auditoria_paginados(): void
    {
        $restaurante = Restaurante::value('id');
        for ($i = 0; $i < 12; $i++) {
            EscaneoRechazado::create(['codigo_leido' => 'ZZZ'.$i, 'motivo' => EscaneoRechazado::INEXISTENTE, 'origen' => EscaneoRechazado::ESCANEO, 'restaurante_id' => $restaurante, 'momento' => now()->subMinutes($i)]);
            TasaCambio::create(['fecha' => '2026-10-'.sprintf('%02d', $i + 1), 'tasa' => '800.00000000', 'origen' => TasaCambio::ICG]);
        }
        for ($i = 0; $i < 30; $i++) {
            Auditoria::create(['momento' => now(), 'accion' => 'PRUEBA_PAGINA', 'entidad' => 'prueba']);
        }

        $html = $this->actingAs($this->usuario('admin'))->get(route('admin.indicadores'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'Página 1 de 2'));
        $this->get(route('admin.indicadores', ['rechazos' => 2]))->assertSee('Página 2 de 2');
        $this->get(route('admin.auditoria.index', ['accion' => 'PRUEBA_PAGINA']))->assertOk()->assertSee('Página 1 de 2')->assertSee('PRUEBA_PAGINA');
        $this->get(route('admin.auditoria.index', ['accion' => 'PRUEBA_PAGINA', 'page' => 2]))->assertOk()->assertSee('Página 2 de 2');
    }

    public function test_p3_3_09_cuadre_y_alertas(): void
    {
        $this->noviembre();
        // Contingencia pendiente: 2 desayunos.
        $this->travelTo('2026-11-21 12:00:00');
        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-11-21', 'hora' => '08:00', 'codigo' => Tarjeta::where('codigo', '!=', '')->orderBy('id')->value('codigo'), 'cantidad' => 2],
        ]]);
        // Vencida con 4 no consumidos, anulada por el ICG y activa con aviso.
        $vencida = $this->tarjeta('3004', '2026-11-21');
        $vencida->update(['estado' => Tarjeta::VENCIDA, 'vencida_en' => now(), 'desayunos_no_consumidos' => 4]);
        app(Anulacion::class)->porIcg($this->tarjeta('3005'));
        $this->tarjeta('3006')->reserva->update(['alerta_cancelacion_en' => now()]);

        $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores'))->assertOk()
            ->assertSeeInOrder(['Alertas', 'Anuladas este mes porque la reserva se canceló en el ICG: 1', 'Reserva 3005', 'Tarjetas activas con la reserva en un estado que no da desayuno: 1', 'Reserva 3006'])
            ->assertSeeInOrder(['Cuadre de desayunos', 'Entregados y aprobados', '6', 'Contingencias por aprobar', '2', '1 línea(s)', 'No consumidos, a favor del hotel', '4', 'Al costo: USD 36,00']);
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.tablero'))->assertSeeInOrder(['Contingencias por aprobar', '2']);
    }

    public function test_p3_3_10_imprimir_los_tableros(): void
    {
        $this->noviembre();

        $pdf = $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores.pdf'))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $pdf = $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.tablero.pdf'))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $t = new Tablero(Periodo::where('codigo', '2026-11')->first(), Restaurante::where('nombre', 'Restaurante Las Palmas')->first());
        $html = view('pdf.tablero-restaurante', ['periodo' => $t->periodo, 'restaurante' => $t->restaurante, 'resumen' => $t->resumen(), 'pendientes' => $t->contingenciasPendientes(),
            'hotel' => Hotel::actual(), 'dias' => $t->porDia()->get()])->render();
        $this->assertStringContainsString('16.200,00', $html);
        foreach (['Precio', 'Huésped de Prueba', 'Café del Lobby'] as $texto) {
            $this->assertStringNotContainsString($texto, $html);
        }
    }
}
