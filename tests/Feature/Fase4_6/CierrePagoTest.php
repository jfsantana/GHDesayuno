<?php

namespace Tests\Feature\Fase4_6;

use App\Mail\AjusteCuadreMail;
use App\Mail\CierrePagoMail;
use App\Models\Ajuste;
use App\Models\CierrePago;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Dinero;
use App\Support\Entregas\Entrega;
use App\Support\Pagos\CierresPago;
use App\Support\Tableros\Tablero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 4.6 · Cierre financiero (V0.1 R31, R34 a R39). Datos inventados. */
class CierrePagoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Tarjeta $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Hotel::actual()->update(['correo_gerente' => 'gerente@prueba.test', 'correo_financiero' => 'financiero@prueba.test']);
        $this->icg->agregarTasa('2026-12-10', '930.00000000');
        $this->icg->agregarTasa('2026-12-11', '939.32330000');

        // 2 adultos y 1 niño del 9 al 13 (3 por día): el 10 y el 11 se entregan 2 desayunos por día en Las Palmas.
        $this->travelTo('2026-12-10 08:00:00');
        $this->ticket = $this->ticketHabitacion('3001', '2026-12-09', '2026-12-13', pax: 2, ninos: 1, checkinEn: '2026-12-09 07:00:00');
        $this->entregar(2);
        $this->travelTo('2026-12-11 08:00:00');
        $this->entregar(2);
        $this->travelTo('2026-12-12 09:30:00');
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function palmas(): Restaurante
    {
        return Restaurante::where('nombre', 'Restaurante Las Palmas')->firstOrFail();
    }

    private function entregar(int $cantidad): void
    {
        $this->assertTrue(app(Entrega::class)->entregar($this->ticket->codigo, $cantidad, (string) Str::uuid(), $this->usuario('cajero'))->aceptada());
    }

    private function cerrar(array $datos = [])
    {
        return $this->actingAs($this->usuario('financiero'))->post(route('financiero.cierres.store'), $datos + [
            'restaurante' => $this->palmas()->id, 'desde' => '2026-12-10', 'hasta' => '2026-12-11', 'tasa' => '52,35',
        ]);
    }

    public function test_p4_6_01_el_financiero_ve_los_dias_y_cierra_con_la_tasa_acordada(): void
    {
        $this->actingAs($this->usuario('financiero'))
            ->get(route('financiero.cierres.create', ['restaurante' => $this->palmas()->id, 'desde' => '2026-12-10', 'hasta' => '2026-12-11']))
            ->assertOk()->assertSee('10/12/2026')->assertSee('11/12/2026')->assertSee('USD 36,00')
            ->assertSee('Referencia del ICG del 11/12/2026: 939,3233');

        $this->cerrar()->assertRedirect(route('financiero.cierres.index'))->assertSessionHasNoErrors();

        $cierre = CierrePago::sole();
        $this->assertSame(CierrePago::VIGENTE, $cierre->estado);
        $this->assertSame(4, $cierre->desayunos);
        $this->assertSame('36.00', $cierre->total_usd);
        $this->assertSame('52.35000000', $cierre->tasa_acordada);
        $this->assertSame('939.32330000', $cierre->tasa_referencia);
        $this->assertSame('1884.60', $cierre->total_bs);
        $this->assertSame(4, Consumo::where('cierre_pago_id', $cierre->id)->count());
        $this->assertTrue($cierre->integro());
        $this->assertDatabaseHas('auditoria', ['accion' => 'CIERRE_PAGO', 'entidad_id' => $cierre->id]);
    }

    public function test_p4_6_02_correo_al_gerente_y_financiero_con_el_pdf_y_al_restaurante_si_se_marca(): void
    {
        $this->cerrar();
        Mail::assertSent(CierrePagoMail::class, function (CierrePagoMail $m) {
            $texto = $m->render();

            return $m->hasTo('gerente@prueba.test') && $m->hasTo('financiero@prueba.test') && ! $m->hasTo('palmas@restaurante.test')
                && ! $m->reverso && str_contains($texto, 'Se inició el proceso de pago de este periodo')
                && count($m->attachments()) === 1 && str_starts_with($m->pdf, '%PDF');
        });

        Mail::fake();
        $this->travelTo('2026-12-13 09:30:00');
        $this->cerrar(['desde' => '2026-12-12', 'hasta' => '2026-12-12', 'avisar_restaurante' => '1'])->assertSessionHasErrors('cierre');
        $this->travelTo('2026-12-12 08:00:00');
        $this->entregar(1);
        $this->travelTo('2026-12-13 09:30:00');
        $this->cerrar(['desde' => '2026-12-12', 'hasta' => '2026-12-12', 'avisar_restaurante' => '1'])->assertSessionHasNoErrors();
        Mail::assertSent(CierrePagoMail::class, fn (CierrePagoMail $m) => $m->hasTo('palmas@restaurante.test'));
    }

    public function test_p4_6_03_no_cierra_hoy_ni_dias_pagados_ni_con_contingencias_pendientes(): void
    {
        $this->cerrar(['hasta' => '2026-12-12'])->assertSessionHasErrors('cierre');
        $this->cerrar(['tasa' => '0'])->assertSessionHasErrors('cierre');
        $this->cerrar(['tasa' => 'abc'])->assertSessionHasErrors('tasa');

        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-12-11', 'hora' => '09:00', 'codigo' => $this->ticket->codigo, 'cantidad' => 1],
        ]])->assertSessionHasNoErrors();
        $this->cerrar()->assertSessionHasErrors(['cierre' => 'Hay 1 contingencia(s) por aprobar en esos días: apruébalas o recházalas antes de cerrar.']);
        $this->assertSame(0, CierrePago::count());

        $this->cerrar(['hasta' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->cerrar(['desde' => '2026-12-09', 'hasta' => '2026-12-10'])->assertSessionHasErrors('cierre');
        $this->assertSame(1, CierrePago::count());
    }

    public function test_p4_6_04_un_dia_pagado_no_admite_contingencias_ni_ajustes_ni_aprobaciones(): void
    {
        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-12-11', 'hora' => '09:00', 'codigo' => $this->ticket->codigo, 'cantidad' => 1],
        ]]);
        $pendiente = Contingencia::sole();
        // La contingencia pendiente impide cerrar el 11; se cierra solo el 10.
        $this->cerrar(['hasta' => '2026-12-10'])->assertSessionHasNoErrors();

        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-12-10', 'hora' => '20:00', 'codigo' => $this->ticket->codigo, 'cantidad' => 1],
        ]]);
        $this->assertSame(1, EscaneoRechazado::where('motivo', EscaneoRechazado::DIA_PAGADO)->count());
        $this->assertSame(1, Contingencia::count());

        $this->actingAs($this->usuario('financiero'))->post(route('financiero.ajustes.store'), [
            'restaurante' => $this->palmas()->id, 'dia' => '2026-12-10', 'monto' => '5', 'motivo' => 'Ajuste de prueba al día pagado',
        ])->assertSessionHasErrors('ajuste');
        $this->assertSame(0, Ajuste::count());

        // Si después alguien paga el 11, la contingencia pendiente de ese día no se puede aprobar.
        CierrePago::create([
            'restaurante_id' => $this->palmas()->id, 'desde' => '2026-12-11', 'hasta' => '2026-12-11', 'desayunos' => 0, 'consumos_usd' => 0,
            'ajustes_usd' => 0, 'total_usd' => 0, 'tasa_acordada' => 1, 'total_bs' => 0, 'cerrado_por' => $this->usuario('financiero')->id, 'cerrado_en' => now(),
        ]);
        $this->actingAs($this->usuario('admin'))->post(route('admin.contingencia.aprobar', $pendiente))->assertSessionHasErrors('contingencia');
        $this->assertSame(Contingencia::PENDIENTE, $pendiente->fresh()->estado);
    }

    public function test_p4_6_05_solo_el_gerente_revierte_y_los_dias_se_reabren(): void
    {
        $this->cerrar();
        $cierre = CierrePago::sole();
        Mail::fake();

        foreach (['financiero', 'admin', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->post(route('gerente.cierres.revertir', $cierre), ['motivo' => 'Motivo de prueba suficiente'])->assertForbidden();
        }

        $this->actingAs($this->usuario('gerente'))->post(route('gerente.cierres.revertir', $cierre), ['motivo' => 'corto'])->assertSessionHasErrors('motivo');
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.cierres.revertir', $cierre), ['motivo' => 'La tasa acordada estaba mal escrita'])
            ->assertSessionHasNoErrors();

        $cierre->refresh();
        $this->assertSame(CierrePago::REVERTIDO, $cierre->estado);
        $this->assertSame('La tasa acordada estaba mal escrita', $cierre->motivo_reverso);
        $this->assertSame(0, Consumo::whereNotNull('cierre_pago_id')->count());
        $this->assertFalse(CierrePago::diaPagado($this->palmas()->id, '2026-12-10'));
        Mail::assertSent(CierrePagoMail::class, fn (CierrePagoMail $m) => $m->reverso && $m->hasTo('gerente@prueba.test') && str_contains($m->render(), 'Se revirtió el cierre de pago'));

        $this->actingAs($this->usuario('gerente'))->post(route('gerente.cierres.revertir', $cierre), ['motivo' => 'Otra vez el mismo cierre'])->assertSessionHasErrors('motivo');

        // Los días se pueden cerrar de nuevo: otro cierre y otro PDF.
        $this->cerrar(['tasa' => '52.40'])->assertSessionHasNoErrors();
        $this->assertSame(2, CierrePago::count());
        $this->assertSame(4, Consumo::where('cierre_pago_id', CierrePago::vigentes()->sole()->id)->count());
    }

    public function test_p4_6_06_ajuste_del_financiero_avisa_al_gerente_y_entra_en_el_cierre(): void
    {
        $financiero = $this->actingAs($this->usuario('financiero'));
        $base = ['restaurante' => $this->palmas()->id, 'dia' => '2026-12-11', 'motivo' => 'Faltó cargar un desayuno de prueba'];
        $financiero->post(route('financiero.ajustes.store'), $base + ['monto' => '0'])->assertSessionHasErrors('monto');
        $financiero->post(route('financiero.ajustes.store'), $base + ['monto' => '1,005'])->assertSessionHasErrors('monto');
        $financiero->post(route('financiero.ajustes.store'), ['monto' => '1', 'dia' => '2026-12-13'] + $base)->assertSessionHasErrors('ajuste');
        $financiero->post(route('financiero.ajustes.store'), $base + ['monto' => '-4,50'])->assertSessionHasNoErrors();

        $ajuste = Ajuste::sole();
        $this->assertSame('-4.50', $ajuste->monto_usd);
        $this->assertSame('2026-12-11', $ajuste->dia->toDateString());
        $this->assertSame(Periodo::codigoDe($ajuste->dia), $ajuste->periodo->codigo);
        Mail::assertSent(AjusteCuadreMail::class, fn (AjusteCuadreMail $m) => $m->hasTo('gerente@prueba.test') && str_contains($m->render(), '-4,50'));

        $this->actingAs($this->usuario('financiero'))->get(route('financiero.ajustes.index'))->assertOk()->assertSee('Faltó cargar un desayuno de prueba');

        $this->cerrar()->assertSessionHasNoErrors();
        $cierre = CierrePago::sole();
        $this->assertSame('-4.50', $cierre->ajustes_usd);
        $this->assertSame('31.50', $cierre->total_usd);
        $this->assertSame($cierre->id, $ajuste->fresh()->cierre_pago_id);
    }

    public function test_p4_6_07_el_restaurante_ve_y_descarga_solo_sus_cierres_vigentes(): void
    {
        $this->cerrar();
        $cierre = CierrePago::sole();
        $lobby = Restaurante::where('nombre', 'Café del Lobby')->firstOrFail();
        $otro = User::create(['name' => 'Admin Lobby', 'usuario' => 'adminlobby', 'email' => 'adminlobby@prueba.test', 'password' => 'x', 'rol' => User::ADMIN_RESTAURANTE, 'restaurante_id' => $lobby->id, 'activo' => true]);

        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.cierres.index'))->assertOk()->assertSee('Cierres pagados')->assertSee('del 10/12/2026 al 11/12/2026');
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.cierres.descargar', $cierre))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($otro)->get(route('restaurante.cierres.descargar', $cierre))->assertNotFound();
        $this->actingAs($otro)->get(route('restaurante.cierres.index'))->assertOk()->assertDontSee('del 10/12/2026 al 11/12/2026');

        app(CierresPago::class)->revertir($cierre, 'Reverso de prueba del gerente', $this->usuario('gerente'));
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.cierres.descargar', $cierre))->assertNotFound();
        $this->actingAs($this->usuario('restaurante'))->get(route('restaurante.cierres.index'))->assertDontSee('del 10/12/2026 al 11/12/2026');
    }

    public function test_p4_6_08_permisos_de_las_pantallas_de_pago(): void
    {
        foreach (['cajero', 'recepcion', 'admin', 'gerente', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->get(route('financiero.cierres.create'))->assertForbidden();
            $this->actingAs($this->usuario($usuario))->get(route('financiero.ajustes.index'))->assertForbidden();
        }

        $this->actingAs($this->usuario('financiero'))->get(route('financiero.cierres.index'))->assertOk()->assertSee('Nuevo cierre');
        $this->actingAs($this->usuario('gerente'))->get(route('gerente.cierres.index'))->assertOk()->assertDontSee('Nuevo cierre');
        $this->actingAs($this->usuario('cajero'))->get(route('restaurante.cierres.index'))->assertForbidden();
    }

    public function test_p4_6_09_el_tablero_separa_lo_pagado_de_lo_pendiente(): void
    {
        $this->cerrar(['hasta' => '2026-12-10']);
        $fila = (new Tablero(Periodo::actual(Hotel::actual())))->aPagar()->firstWhere('restaurante', 'Restaurante Las Palmas');

        $this->assertSame('36.00', Dinero::sumar($fila->total_usd));
        $this->assertSame('18.00', Dinero::sumar($fila->pagado_usd));
        $this->assertSame('18.00', Dinero::sumar($fila->pendiente_usd));
        $this->actingAs($this->usuario('financiero'))->get(route('financiero.indicadores'))->assertOk()->assertSee('Pagado USD')->assertSee('Pendiente USD');
    }

    public function test_p4_6_10_la_huella_detecta_un_pdf_cambiado(): void
    {
        $this->cerrar();
        $cierre = CierrePago::sole();
        $this->assertSame(64, strlen($cierre->huella));

        Storage::disk('local')->put($cierre->archivo, 'otro contenido');
        $this->assertFalse($cierre->integro());
        $this->actingAs($this->usuario('financiero'))->get(route('financiero.cierres.index'))->assertSee('El PDF guardado no coincide con su huella.');
    }
}
