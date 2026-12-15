<?php

namespace Tests\Feature\Fase3_2;

use App\Mail\ReportesDeCierre;
use App\Models\Ajuste;
use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\CorteReporte;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\PeriodoCerrado;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Reportes\Reporte;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 3.2 · Cierre del periodo y reportes (DECISIONES §2.23). Datos inventados. */
class CierreYReportesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo('2026-11-20 08:00:00');
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
        foreach (['2026-11-20' => '900', '2026-11-21' => '910', '2026-11-30' => '920', '2026-12-01' => '930', '2026-12-31' => '950'] as $fecha => $tasa) {
            $this->icg->agregarTasa($fecha, $tasa.'.00000000');
        }
        Hotel::actual()->update(['correo_gerente' => 'gerente@hotel.test']);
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

    /** 2 adultos y 1 niño del 20 al 25 de noviembre: 3 desayunos por día. */
    private function tarjeta(string $numero = '3001', string $hasta = '2026-11-25'): Tarjeta
    {
        $this->icg->agregarReserva($numero, '2026-11-20', $hasta, lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-11-20', salida: $hasta, checkinEn: '2026-11-20 07:00:00'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario('recepcion'));
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad, string $cajero = 'cajero'): void
    {
        $lectura = app(Entrega::class)->entregar($tarjeta->codigo, $cantidad, (string) Str::uuid(), $this->usuario($cajero));
        $this->assertNull($lectura->motivo, $lectura->mensaje);
    }

    /** Copia un consumo aprobado en otra fecha y hora (para volumen o casos de borde). */
    private function copiar(Consumo $base, string $momento): Consumo
    {
        $c = $base->replicate();
        $c->fill(['operacion' => (string) Str::uuid(), 'entregado_en' => $momento, 'escaneado_en' => $momento,
            'periodo_id' => Periodo::actual(Hotel::actual(), Carbon::parse($momento))->id])->save();

        return $c;
    }

    private function cerrar(string $momento = '2026-12-01 00:05:00'): void
    {
        $this->travelTo($momento);
        $this->artisan('periodos:cerrar')->assertSuccessful();
    }

    private function noviembre(): Periodo
    {
        return Periodo::where('codigo', '2026-11')->firstOrFail();
    }

    private function corte(string $tipo, ?string $restaurante = null, ?Periodo $periodo = null): CorteReporte
    {
        return CorteReporte::where('periodo_id', ($periodo ?? $this->noviembre())->id)->where('tipo', $tipo)
            ->where('restaurante_id', $restaurante ? Restaurante::where('nombre', $restaurante)->value('id') : null)->firstOrFail();
    }

    /** 2 en Las Palmas, 3 en el Lobby y 1 en la Terraza (cada uno 9 USD, tasa 900). */
    private function entregasEnTresRestaurantes(): void
    {
        $this->entregar($this->tarjeta('3001'), 2);
        $this->entregar($this->tarjeta('3002'), 3, 'cajero2');
        $this->entregar($this->tarjeta('3003'), 1, 'cajero3');
    }

    public function test_p3_2_01_cierre_del_dia_1_con_tres_restaurantes(): void
    {
        $this->entregasEnTresRestaurantes();
        $this->cerrar();

        $nov = $this->noviembre();
        $this->assertSame(Periodo::CERRADO, $nov->estado);
        $this->assertSame(Periodo::ABIERTO, Periodo::where('codigo', '2026-12')->value('estado'));
        $this->assertSame(9, $nov->cortes()->count());
        $this->assertSame(6, $nov->cortes()->whereIn('tipo', CorteReporte::TIPOS_RESTAURANTE)->count());
        foreach ($nov->cortes as $corte) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $corte->huella);
            $this->assertTrue($corte->integro());
        }
        $this->assertSame(1, Auditoria::where('accion', 'PERIODO_CERRADO')->count());

        // Una segunda vuelta no repite nada.
        $this->artisan('periodos:cerrar')->expectsOutput('No hay periodos por cerrar.');
        $this->assertSame(9, $nov->cortes()->count());
    }

    public function test_p3_2_02_los_totales_cuadran_con_los_consumos_mas_ajustes(): void
    {
        $this->entregasEnTresRestaurantes();
        Periodo::create(['hotel_id' => Hotel::actual()->id, 'anio' => 2026, 'mes' => 10, 'codigo' => '2026-10', 'estado' => Periodo::CERRADO, 'cerrado_en' => now()]);
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.ajustes.store'), [
            'periodo_ajustado_id' => Periodo::where('codigo', '2026-10')->value('id'), 'restaurante_id' => Restaurante::where('nombre', 'Café del Lobby')->value('id'),
            'monto_usd' => '18', 'motivo' => 'Desayunos de octubre sin registrar',
        ])->assertSessionHasNoErrors();
        $this->cerrar();

        $consumos = Consumo::where('periodo_id', $this->noviembre()->id)->where('estado_aprobacion', Consumo::APROBADO);
        $usd = (float) $consumos->sum('costo_usd') + 18;
        $bs = (float) $consumos->sum('costo_bs') + (float) Ajuste::sum('monto_bs');
        $dinero = $this->corte(CorteReporte::HOTEL_DINERO);
        $this->assertSame(number_format($usd, 2, '.', ''), $dinero->total_usd);
        $this->assertSame(number_format($bs, 2, '.', ''), $dinero->total_bs);
        $this->assertSame('72.00', $dinero->total_usd);
        $this->assertSame('45.00', $this->corte(CorteReporte::RESTAURANTE_CONSOLIDADO, 'Café del Lobby')->total_usd);
        $this->assertSame('18.00', $this->corte(CorteReporte::RESTAURANTE_DETALLE, 'Restaurante Las Palmas')->total_usd);
        $this->assertSame(6, $this->corte(CorteReporte::HOTEL_CANTIDADES)->desayunos);
    }

    public function test_p3_2_03_detalle_y_conciliacion_completa(): void
    {
        $this->entregar($this->tarjeta('3001'), 3);
        $this->cerrar();
        $nov = $this->noviembre();
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->first();

        // Detalle del restaurante: una línea por entrega, sin nombre, con quién escaneó.
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.reportes.ver', [$nov->id, CorteReporte::RESTAURANTE_DETALLE, $palmas->id]))->assertOk()
            ->assertSee('20/11/2026 08:00')->assertSee('3001')->assertSee('Escaneó '.$this->usuario('cajero')->name)
            ->assertSee('27,00')->assertSee('900,0000')->assertSee('24.300,00')->assertDontSee('Huésped de Prueba')->assertDontSee('Precio');

        // Conciliación completa: precio y costo en USD y Bs, y diferencia, con la tasa de ese día.
        $this->actingAs($this->usuario('admin'))->get(route('admin.reportes.ver', [$nov->id, CorteReporte::HOTEL_CONCILIACION]))->assertOk()
            ->assertSeeInOrder(['20/11/2026', 'Restaurante Las Palmas', '3', '36,00', '32.400,00', '27,00', '24.300,00', '9,00', '8.100,00', '900,0000']);

        // Cantidades: sin dinero.
        $this->get(route('admin.reportes.ver', [$nov->id, CorteReporte::HOTEL_CANTIDADES]))->assertOk()->assertDontSee('USD')->assertSee('Escaneados');
    }

    public function test_p3_2_04_no_se_altera_un_consumo_de_un_periodo_cerrado(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->cerrar();
        $consumo = Consumo::firstOrFail();

        try {
            $consumo->update(['costo_usd' => '1.00']);
            $this->fail('Debía rechazarse.');
        } catch (PeriodoCerrado $e) {
            $this->assertStringContainsString('2026-11 está cerrado', $e->getMessage());
        }
        $this->expectException(PeriodoCerrado::class);
        $consumo->delete();
    }

    public function test_p3_2_05_la_huella_detecta_un_reporte_alterado(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->cerrar();
        $corte = $this->corte(CorteReporte::HOTEL_DINERO);
        Storage::disk('local')->put($corte->archivo, Storage::disk('local')->get($corte->archivo).'%alterado');

        $this->assertFalse($corte->integro());
        $this->actingAs($this->usuario('admin'))->from(route('admin.reportes.show', $corte->periodo_id))
            ->get(route('admin.reportes.pdf', [$corte->periodo_id, CorteReporte::HOTEL_DINERO]))
            ->assertRedirect()->assertSessionHasErrors(['reporte' => 'El archivo de este reporte fue alterado después del cierre: no se entrega. Avisa al administrador del sistema.']);
        $this->assertSame(1, Auditoria::where('accion', 'REPORTE_ALTERADO')->count());
    }

    public function test_p3_2_06_el_restaurante_solo_ve_los_suyos(): void
    {
        $this->entregasEnTresRestaurantes();
        $this->cerrar();
        $nov = $this->noviembre();
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->value('id');
        $lobby = Restaurante::where('nombre', 'Café del Lobby')->value('id');
        $this->actingAs($this->usuario('restaurante'));

        $this->get(route('restaurante.reportes.pdf', [$nov->id, CorteReporte::RESTAURANTE_CONSOLIDADO, $lobby]))->assertForbidden();
        $this->get(route('restaurante.reportes.ver', [$nov->id, CorteReporte::RESTAURANTE_DETALLE, $lobby]))->assertForbidden();
        $this->get(route('restaurante.reportes.pdf', [$nov->id, CorteReporte::HOTEL_DINERO]))->assertForbidden();
        $this->get(route('restaurante.reportes.show', $nov))->assertOk()->assertSee('Consolidado del restaurante')->assertDontSee('Conciliación')->assertDontSee('Café del Lobby');

        $pdf = $this->get(route('restaurante.reportes.pdf', [$nov->id, CorteReporte::RESTAURANTE_CONSOLIDADO, $palmas]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        foreach (['recepcion', 'cajero'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->get(route('admin.reportes.show', $nov))->assertForbidden();
        }
    }

    public function test_p3_2_07_nadie_cierra_a_mano(): void
    {
        $rutas = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'cerrar') || (str_contains($r->uri(), 'periodo') && ! in_array('GET', $r->methods(), true)));
        $this->assertCount(0, $rutas);
        $this->actingAs($this->usuario('admin'))->get(route('admin.periodos.index'))->assertOk()->assertDontSee('Cerrar periodo');
    }

    public function test_p3_2_08_a_mitad_de_mes_no_cierra(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->artisan('periodos:cerrar')->expectsOutput('No hay periodos por cerrar.');

        $this->assertSame(Periodo::ABIERTO, $this->noviembre()->estado);
        $this->assertSame(0, CorteReporte::count());
    }

    public function test_p3_2_10_consumo_a_las_23_59_59_del_ultimo_dia(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->copiar(Consumo::firstOrFail(), '2026-11-30 23:59:59');
        $this->cerrar('2026-12-01 00:00:00');

        $this->assertSame(['2026-11'], Consumo::with('periodo')->get()->pluck('periodo.codigo')->unique()->values()->all());
        $this->assertSame(2, $this->corte(CorteReporte::HOTEL_CANTIDADES)->desayunos);
    }

    public function test_p3_2_11_servidor_apagado_el_dia_1(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->cerrar('2027-01-03 10:00:00');

        $this->assertSame(Periodo::CERRADO, $this->noviembre()->estado);
        $this->assertSame(Periodo::CERRADO, Periodo::where('codigo', '2026-12')->value('estado'));
        $this->assertSame(Periodo::ABIERTO, Periodo::where('codigo', '2027-01')->value('estado'));
        $this->assertSame(9, $this->noviembre()->cortes()->count());
        Mail::assertSent(ReportesDeCierre::class, 2);
    }

    public function test_p3_2_12_correo_al_gerente_y_a_nadie_mas(): void
    {
        $this->entregasEnTresRestaurantes();
        $this->cerrar();

        Mail::assertSent(ReportesDeCierre::class, function (ReportesDeCierre $m) {
            return $m->hasTo('gerente@hotel.test') && count($m->attachments()) === 6
                && $m->adjuntos->where('tipo', CorteReporte::RESTAURANTE_DETALLE)->isEmpty();
        });
        Mail::assertSentCount(1);
    }

    public function test_p3_2_13_ajuste_de_18_usd(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $this->cerrar();
        $this->travelTo('2026-12-01 09:00:00');
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->value('id');

        $this->actingAs($this->usuario('gerente'))->post(route('gerente.ajustes.store'), [
            'periodo_ajustado_id' => $this->noviembre()->id, 'restaurante_id' => $palmas, 'monto_usd' => '18', 'motivo' => 'Cuadre de noviembre con la factura',
        ])->assertSessionHas('exito', 'Ajuste registrado: USD 18.00 = Bs 16.740,00 en el periodo 2026-12.');

        $ajuste = Ajuste::sole();
        $this->assertSame('2026-12', $ajuste->periodo->codigo);
        $this->assertSame('2026-12-01', $ajuste->tasa->fecha->toDateString());
        $this->assertSame('16740.00', $ajuste->monto_bs);
        $this->assertSame(1, $this->noviembre()->cortes()->where('tipo', CorteReporte::HOTEL_DINERO)->count());
        $this->assertSame('9.00', $this->corte(CorteReporte::HOTEL_DINERO)->total_usd);

        $this->cerrar('2027-01-01 00:05:00');
        $diciembre = Periodo::where('codigo', '2026-12')->first();
        $this->assertSame('18.00', $this->corte(CorteReporte::RESTAURANTE_CONSOLIDADO, 'Restaurante Las Palmas', $diciembre)->total_usd);
        $this->actingAs($this->usuario('admin'))->get(route('admin.reportes.ver', [$diciembre->id, CorteReporte::RESTAURANTE_CONSOLIDADO, $palmas]))
            ->assertSee('Ajuste 2026-11')->assertSee('Cuadre de noviembre con la factura');
    }

    public function test_p3_2_14_ajuste_negativo(): void
    {
        $this->entregar($this->tarjeta('3001'), 2);
        Periodo::create(['hotel_id' => Hotel::actual()->id, 'anio' => 2026, 'mes' => 10, 'codigo' => '2026-10', 'estado' => Periodo::CERRADO, 'cerrado_en' => now()]);
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.ajustes.store'), [
            'periodo_ajustado_id' => Periodo::where('codigo', '2026-10')->value('id'), 'restaurante_id' => Restaurante::where('nombre', 'Restaurante Las Palmas')->value('id'),
            'monto_usd' => '-5.50', 'motivo' => 'Desayuno cobrado dos veces en octubre',
        ])->assertSessionHasNoErrors();
        $this->assertSame('-4950.00', Ajuste::sole()->monto_bs);
        $this->cerrar();

        $this->assertSame('12.50', $this->corte(CorteReporte::RESTAURANTE_CONSOLIDADO, 'Restaurante Las Palmas')->total_usd);
        $this->assertSame('11250.00', $this->corte(CorteReporte::RESTAURANTE_CONSOLIDADO, 'Restaurante Las Palmas')->total_bs);
    }

    public function test_p3_2_15_desayunos_no_consumidos_a_favor_del_hotel(): void
    {
        $tarjeta = $this->tarjeta('3001', '2026-11-22');
        $this->entregar($tarjeta, 2);
        $this->travelTo('2026-11-22 11:00:00');
        $this->icg->cambiarLineas('3001', IcgFalso::linea(estado: 5, pax: 2, ninos: 1, entrada: '2026-11-20', salida: '2026-11-22', checkinEn: '2026-11-20 07:00:00', checkoutEn: '2026-11-22 09:00:00'));
        $this->artisan('tarjetas:revisar-icg')->assertSuccessful();

        $tarjeta->refresh();
        $this->assertSame(Tarjeta::VENCIDA, $tarjeta->estado);
        $this->assertSame(7, $tarjeta->desayunos_no_consumidos); // 3 + 3 + 3 que tocaban, 2 entregados.
        $this->cerrar();

        $this->assertSame('18.00', $this->corte(CorteReporte::HOTEL_DINERO)->total_usd);
        $this->assertSame('18.00', $this->corte(CorteReporte::RESTAURANTE_CONSOLIDADO, 'Restaurante Las Palmas')->total_usd);
        $nov = $this->noviembre();
        $this->actingAs($this->usuario('admin'))->get(route('admin.reportes.ver', [$nov->id, CorteReporte::HOTEL_CANTIDADES]))
            ->assertSee('Desayunos no consumidos (a favor del hotel)')->assertSeeInOrder(['3001', '22/11/2026', '7']);
        $this->get(route('admin.reportes.ver', [$nov->id, CorteReporte::HOTEL_DINERO]))
            ->assertSeeInOrder(['Desayunos no consumidos', '7', '63,00', '57.330,00'])->assertSee('no se pagan al restaurante');
    }

    public function test_p3_2_16_solo_el_gerente_registra_ajustes(): void
    {
        Periodo::create(['hotel_id' => Hotel::actual()->id, 'anio' => 2026, 'mes' => 10, 'codigo' => '2026-10', 'estado' => Periodo::CERRADO, 'cerrado_en' => now()]);
        $datos = ['periodo_ajustado_id' => Periodo::where('codigo', '2026-10')->value('id'), 'restaurante_id' => Restaurante::value('id'), 'monto_usd' => '10', 'motivo' => 'Prueba de permisos del ajuste'];

        foreach (['admin', 'recepcion', 'cajero', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->post(route('gerente.ajustes.store'), $datos)->assertForbidden();
            $this->actingAs($this->usuario($usuario))->get(route('gerente.ajustes.index'))->assertForbidden();
        }
        $this->assertSame(0, Ajuste::count());

        // Solo periodos cerrados, y nunca en cero.
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.ajustes.store'), ['periodo_ajustado_id' => $this->noviembreAbierto()] + $datos)->assertSessionHasErrors('periodo_ajustado_id');
        $this->post(route('gerente.ajustes.store'), ['monto_usd' => '0'] + $datos)->assertSessionHasErrors('monto_usd');
        $this->assertSame(0, Ajuste::count());
    }

    private function noviembreAbierto(): int
    {
        return Periodo::actual(Hotel::actual())->id;
    }

    public function test_p3_2_17_contingencia_pendiente_al_cierre_queda_fuera(): void
    {
        $tarjeta = $this->tarjeta('3001', '2026-11-30');
        $this->entregar($tarjeta, 1);
        $this->travelTo('2026-11-30 12:00:00');
        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-11-30', 'hora' => '08:00', 'codigo' => $tarjeta->codigo, 'cantidad' => 2],
        ]])->assertSessionHas('exito', 'Planilla cargada: 1 de 1 línea(s) aceptada(s).');
        $this->cerrar();

        $this->assertSame(1, $this->corte(CorteReporte::HOTEL_CANTIDADES)->desayunos);
        $this->assertSame('9.00', $this->corte(CorteReporte::HOTEL_DINERO)->total_usd);

        // Aprobada en diciembre: entra en diciembre como "Contingencia 2026-11".
        $this->travelTo('2026-12-01 09:00:00');
        $this->actingAs($this->usuario('admin'))->post(route('admin.contingencia.aprobar', Contingencia::sole()))->assertSessionHasNoErrors();
        $this->cerrar('2027-01-01 00:05:00');
        $diciembre = Periodo::where('codigo', '2026-12')->first();
        $this->assertSame('18.00', $this->corte(CorteReporte::HOTEL_DINERO, null, $diciembre)->total_usd);
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->value('id');
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.reportes.ver', [$diciembre->id, CorteReporte::RESTAURANTE_CONSOLIDADO, $palmas]))
            ->assertSeeInOrder(['Contingencias de meses anteriores', 'Contingencia 2026-11', 'Restaurante Las Palmas', '2', '18,00']);
        $this->get(route('restaurante.reportes.ver', [$diciembre->id, CorteReporte::RESTAURANTE_DETALLE, $palmas]))
            ->assertSee('Contingencia 2026-11: cargó')->assertSee('aprobó '.$this->usuario('admin')->name);
    }

    public function test_p3_2_18_mes_sin_consumos(): void
    {
        $this->cerrar();

        $nov = $this->noviembre();
        $this->assertSame(Periodo::CERRADO, $nov->estado);
        $this->assertSame(9, $nov->cortes()->count());
        $this->assertSame('0.00', $this->corte(CorteReporte::HOTEL_DINERO)->total_usd);
        $this->actingAs($this->usuario('admin'))->get(route('admin.reportes.ver', [$nov->id, CorteReporte::HOTEL_CONCILIACION]))->assertOk()->assertSee('Sin movimientos en el periodo.');
    }

    public function test_p3_2_19_reporte_en_pantalla_con_3_paginas(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $base = Consumo::firstOrFail();
        for ($i = 1; $i <= 35; $i++) {
            $this->copiar($base, '2026-11-2'.($i % 5 + 1).' '.sprintf('%02d:%02d:00', 7 + intdiv($i, 12), $i % 60));
        }
        $this->cerrar();
        $nov = $this->noviembre();
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->value('id');
        $this->actingAs($this->usuario('admin'));

        foreach ([1, 2, 3] as $pagina) {
            $html = $this->get(route('admin.reportes.ver', [$nov->id, CorteReporte::RESTAURANTE_DETALLE, $palmas, 'page' => $pagina]))->assertOk()
                ->assertSee('Página '.$pagina.' de 3')->getContent();
            $this->assertStringContainsString('Total de la página', $html);
            $this->assertMatchesRegularExpression('/Total general del periodo.*?36<.*?324,00<.*?291\.600,00</s', $html);
        }
        $this->assertSame('324.00', $this->corte(CorteReporte::RESTAURANTE_DETALLE, 'Restaurante Las Palmas')->total_usd);
    }

    public function test_p3_2_20_el_pdf_sale_completo_con_el_mismo_total(): void
    {
        $this->entregar($this->tarjeta('3001'), 1);
        $base = Consumo::firstOrFail();
        for ($i = 1; $i <= 20; $i++) {
            $this->copiar($base, '2026-11-21 '.sprintf('07:%02d:00', $i));
        }
        $this->cerrar();
        $nov = $this->noviembre();
        $palmas = Restaurante::where('nombre', 'Restaurante Las Palmas')->first();

        $reporte = new Reporte($nov, CorteReporte::RESTAURANTE_DETALLE, $palmas);
        $html = view('pdf.reporte', ['reporte' => $reporte, 'hotel' => Hotel::actual(), 'filas' => $reporte->consulta()->get(),
            'total' => $reporte->totalGeneral(), 'secciones' => $reporte->secciones()])->render();
        $this->assertSame(21, substr_count($html, 'Escaneó '));
        $this->assertStringNotContainsString('Total de la página', $html);
        $this->assertMatchesRegularExpression('/Total general del periodo.*?21<.*?189,00<.*?170\.100,00</s', $html);

        $pdf = $this->actingAs($this->usuario('admin'))->get(route('admin.reportes.pdf', [$nov->id, CorteReporte::RESTAURANTE_DETALLE, $palmas->id]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
    }
}
