<?php

namespace Tests\Feature\Fase4_4;

use App\Models\Auditoria;
use App\Models\Beneficiario;
use App\Models\Envio;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Entregas\Contingencias;
use App\Support\Entregas\Entrega;
use App\Support\Entregas\Lectura;
use App\Support\Envios\DesvioPruebas;
use App\Support\Icg\IcgFalso;
use App\Support\Tableros\Tablero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 4.4 · Tickets manuales (V0.1 R24 a R29). Datos inventados. */
class TicketsManualesTest extends TestCase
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

    private function externo(string $nombre = 'Ana Prueba', ?string $correo = 'ana@prueba.test', ?string $telefono = '+584120000001'): Beneficiario
    {
        return Beneficiario::create(['nombre' => $nombre, 'tipo' => Beneficiario::EXTERNO, 'correo' => $correo, 'telefono' => $telefono, 'activo' => true]);
    }

    private function trabajador(string $nombre = 'Luis Trabajador'): Beneficiario
    {
        return Beneficiario::create(['nombre' => $nombre, 'tipo' => Beneficiario::TRABAJADOR, 'documento' => 'V-1', 'activo' => true]);
    }

    /** Datos válidos de un ticket; se cambia lo que haga falta. */
    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'tipo' => Tarjeta::CORTESIA, 'modo_cantidad' => Tarjeta::POR_DIA, 'cantidad' => 1,
            'desde' => '2026-12-11', 'hasta' => '2026-12-11', 'observacion' => 'Cliente frecuente del hotel', 'canales' => ['IMPRESO'],
        ];
    }

    private function crear(string $usuario, array $datos)
    {
        $ruta = $usuario === 'gerente' ? 'gerente' : 'recepcion';

        return $this->actingAs($this->usuario($usuario))->post(route($ruta.'.manuales.store'), $datos);
    }

    private function ultimo(): Tarjeta
    {
        return Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)->latest('id')->firstOrFail();
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad): Lectura
    {
        return app(Entrega::class)->entregar($tarjeta->codigo, $cantidad, (string) Str::uuid(), $this->usuario('cajero'));
    }

    private function leer(Tarjeta $tarjeta): Lectura
    {
        return app(Entrega::class)->leer($tarjeta->codigo, $this->usuario('cajero'));
    }

    /** Contingencia de la habitación 101 creada por recepción con el ICG caído. */
    private function contingencia(int $cantidad = 2, string $hasta = '2026-12-13'): Tarjeta
    {
        $b = $this->externo('Huesped Sin Ticket', null, null);
        $this->icg->simularCaida();
        $this->crear('recepcion', $this->datos([
            'tipo' => Tarjeta::CONTINGENCIA, 'beneficiario_id' => $b->id, 'cantidad' => $cantidad, 'hasta' => $hasta,
            'habitacion' => 101, 'observacion' => 'El ICG no responde y el huésped está en el restaurante',
        ]))->assertSessionHasNoErrors();
        $this->icg->simularCaida(false);

        return $this->ultimo();
    }

    public function test_p4_4_01_cada_rol_crea_solo_sus_tipos(): void
    {
        $externo = $this->externo();
        $trabajador = $this->trabajador();

        $this->actingAs($this->usuario())->get(route('recepcion.manuales.create'))->assertOk()->assertSee('Cortesía')->assertSee('Contingencia')->assertDontSee('Personal interno');
        $this->actingAs($this->usuario('gerente'))->get(route('gerente.manuales.create'))->assertOk()->assertSee('Cortesía')->assertSee('Personal interno');

        $this->crear('recepcion', $this->datos(['beneficiario_id' => $externo->id]))->assertSessionHasNoErrors();
        $this->crear('recepcion', $this->datos(['tipo' => Tarjeta::INTERNO, 'beneficiario_id' => $trabajador->id]))->assertSessionHasErrors('tipo');
        $this->crear('gerente', $this->datos(['beneficiario_id' => $externo->id]))->assertSessionHasNoErrors();
        $this->crear('gerente', $this->datos(['tipo' => Tarjeta::INTERNO, 'beneficiario_id' => $trabajador->id, 'observacion' => null]))->assertSessionHasNoErrors();
        $this->crear('gerente', $this->datos(['tipo' => Tarjeta::CONTINGENCIA, 'beneficiario_id' => $externo->id, 'habitacion' => 101]))->assertSessionHasErrors('tipo');

        $this->assertSame(
            [Tarjeta::CORTESIA, Tarjeta::CORTESIA, Tarjeta::INTERNO],
            Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)->orderBy('id')->pluck('tipo')->all(),
        );
        $this->assertTrue(Tarjeta::where('tipo', Tarjeta::INTERNO)->first()->origen === Tarjeta::MANUAL);

        // Personal interno solo para trabajadores; los demás tipos, para externos.
        $this->crear('gerente', $this->datos(['tipo' => Tarjeta::INTERNO, 'beneficiario_id' => $externo->id]))->assertSessionHasErrors('ticket');

        foreach (['cajero', 'restaurante', 'admin', 'financiero'] as $otro) {
            $this->actingAs($this->usuario($otro))->get(route('recepcion.manuales.index'))->assertForbidden();
            $this->actingAs($this->usuario($otro))->get(route('gerente.manuales.index'))->assertForbidden();
        }
    }

    public function test_p4_4_02_datos_obligatorios_y_validaciones(): void
    {
        $b = $this->externo();

        $this->crear('recepcion', $this->datos())->assertSessionHasErrors('beneficiario_id');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'desde' => '2026-12-10']))->assertSessionHasErrors('desde');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'hasta' => '2026-12-10']))->assertSessionHasErrors('hasta');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'cantidad' => 0]))->assertSessionHasErrors('cantidad');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'observacion' => '']))->assertSessionHasErrors('observacion');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'canales' => []]))->assertSessionHasErrors('canales');
        $this->crear('recepcion', $this->datos(['tipo' => Tarjeta::CONTINGENCIA, 'beneficiario_id' => $b->id]))->assertSessionHasErrors('habitacion');

        $b->update(['activo' => false]);
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id]))->assertSessionHasErrors('ticket');

        $this->assertSame(0, Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)->count());
    }

    public function test_p4_4_03_beneficiario_nuevo_y_reusado_con_contacto_cifrado(): void
    {
        $this->crear('recepcion', $this->datos([
            'nuevo' => 1, 'b_nombre' => 'Maria   Externa', 'b_documento' => 'E-9',
            'canales' => ['CORREO'], 'correo' => 'Maria@Prueba.test',
        ]))->assertSessionHasNoErrors();

        $b = Beneficiario::sole();
        $this->assertSame(['Maria Externa', Beneficiario::EXTERNO, 'maria@prueba.test'], [$b->nombre, $b->tipo, $b->correo]);
        $this->assertStringNotContainsString('prueba.test', (string) DB::table('beneficiarios')->value('correo'));

        // Segundo ticket: se elige de la lista y se usa el correo de su ficha.
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'canales' => ['CORREO']]))->assertSessionHasNoErrors();
        $this->assertSame(1, Beneficiario::count());
        $this->assertSame(2, Tarjeta::where('beneficiario_id', $b->id)->count());

        $this->actingAs($this->usuario())->get(route('recepcion.beneficiarios.index'))->assertOk()
            ->assertSee('ma***@prueba.test')->assertDontSee('maria@prueba.test');
        $this->assertStringNotContainsString('maria@prueba.test', Auditoria::where('accion', 'BENEFICIARIO_ALTA')->sole()->getRawOriginal('despues'));
    }

    public function test_p4_4_04_entrega_por_correo_whatsapp_e_impreso(): void
    {
        $b = $this->externo();
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'canales' => ['CORREO', 'WHATSAPP', 'IMPRESO']]))
            ->assertSessionHasNoErrors()->assertSessionHas('imprimir');
        $t = $this->ultimo();

        $this->assertEqualsCanonicalizing([Envio::CORREO, Envio::WHATSAPP], $t->envios()->pluck('canal')->all());
        $correos = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $correos);
        $this->assertSame('desvio@prueba.test', $correos->first()->getOriginalMessage()->getTo()[0]->getAddress());

        $impreso = $this->actingAs($this->usuario())->get(route('recepcion.tarjetas.imprimir', $t))->assertOk();
        $impreso->assertSee($t->codigo)->assertSee('Cortesía')->assertSee('1 desayuno por día')->assertDontSee('Ana Prueba');
        $this->actingAs($this->usuario('gerente'))->get(route('gerente.manuales.imprimir', $t))->assertOk()->assertDontSee('Ana Prueba');

        // Correo inválido: no se crea nada.
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'canales' => ['CORREO'], 'correo' => 'no-es-correo']))->assertSessionHasErrors('ticket');
        $this->assertSame(1, Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)->count());
    }

    public function test_p4_4_05_cupo_por_dia_no_se_acumula_y_respeta_el_inicio(): void
    {
        $b = $this->externo();
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'cantidad' => 2, 'desde' => '2026-12-12', 'hasta' => '2026-12-13']));
        $t = $this->ultimo();

        $hoy = $this->leer($t);
        $this->assertSame(EscaneoRechazado::SIN_DERECHO_HOY, $hoy->motivo);
        $this->assertStringContainsString('vale desde el 12/12/2026', $hoy->mensaje);

        $this->travelTo('2026-12-12 08:00:00');
        $this->assertTrue($this->entregar($t, 1)->aceptada());
        $this->assertSame('Cortesía', $this->leer($t)->aArreglo()['tarjeta']['tipo']);
        $this->assertSame('Ana Prueba', $this->leer($t)->aArreglo()['tarjeta']['titular']);

        $this->travelTo('2026-12-13 08:00:00');
        $this->assertSame(2, $this->leer($t)->estado->pendientesHoy);
        $this->assertSame(EscaneoRechazado::AGOTADO, $this->entregar($t, 3)->motivo);
        $this->assertTrue($this->entregar($t, 2)->aceptada());
    }

    public function test_p4_4_06_cupo_total_se_usa_cualquier_dia(): void
    {
        $b = $this->trabajador();
        $this->crear('gerente', $this->datos(['tipo' => Tarjeta::INTERNO, 'beneficiario_id' => $b->id, 'modo_cantidad' => Tarjeta::TOTAL, 'cantidad' => 3, 'hasta' => '2026-12-13']));
        $t = $this->ultimo();

        $this->assertSame(3, $this->leer($t)->estado->pendientesHoy);
        $this->assertTrue($this->entregar($t, 1)->aceptada());

        $this->travelTo('2026-12-12 08:00:00');
        $this->assertSame(2, $this->leer($t)->estado->pendientesHoy);
        $this->assertTrue($this->entregar($t, 2)->aceptada());

        $this->travelTo('2026-12-13 08:00:00');
        $this->assertFalse($this->leer($t)->puedeEntregar());
        $this->assertFalse($this->entregar($t, 1)->aceptada());
    }

    public function test_p4_4_07_vence_pasado_el_cierre_del_ultimo_dia_con_lo_no_consumido(): void
    {
        $b = $this->externo();
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'cantidad' => 2, 'hasta' => '2026-12-12']));
        $t = $this->ultimo();
        $this->entregar($t, 1);

        $this->travelTo('2026-12-12 10:00:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $this->assertSame(Tarjeta::ACTIVA, $t->fresh()->estado);

        $this->travelTo('2026-12-12 10:31:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $t->refresh();
        $this->assertSame(Tarjeta::VENCIDA, $t->estado);
        $this->assertSame(3, $t->desayunos_no_consumidos);
        $this->assertSame(EscaneoRechazado::VENCIDO, $this->leer($t)->motivo);
    }

    public function test_p4_4_08_contingencia_solo_con_el_icg_caido_y_sin_ticket_de_la_habitacion(): void
    {
        $b = $this->externo();
        $contingencia = $this->datos(['tipo' => Tarjeta::CONTINGENCIA, 'beneficiario_id' => $b->id, 'habitacion' => 101]);

        $this->crear('recepcion', $contingencia)->assertSessionHasErrors(['ticket' => 'El ICG está respondiendo: el ticket de la habitación nace solo al hacer el check-in. La contingencia es solo para cuando el ICG no responde.']);

        $habitacion = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->icg->simularCaida();
        $this->crear('recepcion', $contingencia)->assertSessionHasErrors('ticket');
        $this->assertStringContainsString($habitacion->codigo, session('errors')->first('ticket'));

        $this->crear('recepcion', ['habitacion' => 202] + $contingencia)->assertSessionHasNoErrors();
        $this->assertSame([Tarjeta::CONTINGENCIA, 202], [$this->ultimo()->tipo, $this->ultimo()->habitacion]);
    }

    public function test_p4_4_09_el_icg_vuelve_y_recepcion_concilia(): void
    {
        $c = $this->contingencia();
        $this->assertTrue($this->entregar($c, 1)->aceptada());

        // El ICG vuelve y la habitación 101 tiene su ticket: 2 desayunos hoy, uno ya entregado con la contingencia.
        $habitacion = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $c->refresh();
        $this->assertTrue($c->porConciliar());
        $this->assertSame($habitacion->id, $c->conciliada_con_id);
        $this->assertSame(1, $this->leer($habitacion)->estado->pendientesHoy);

        $this->actingAs($this->usuario())->get(route('recepcion.tarjetas.index'))->assertOk()->assertSee('Contingencias por conciliar');
        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.conciliar', $c))->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame(Tarjeta::CONCILIADA, $c->estado);
        $this->assertSame($this->usuario()->id, $c->conciliada_por);
        $this->assertSame($habitacion->reserva_ref_id, $c->reserva_ref_id);
        $this->assertStringContainsString('use el ticket de la habitación', $this->leer($c)->mensaje);
        $this->assertSame(EscaneoRechazado::AGOTADO, $this->entregar($habitacion, 2)->motivo);
        $this->assertTrue($this->entregar($habitacion, 1)->aceptada());

        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.conciliar', $c))->assertSessionHasErrors('conciliar');
    }

    public function test_p4_4_10_conciliacion_automatica_al_terminar_el_dia(): void
    {
        $c = $this->contingencia();
        $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->assertTrue($c->fresh()->porConciliar());

        // El mismo día no se concilia sola.
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $this->assertSame(Tarjeta::ACTIVA, $c->fresh()->estado);

        $this->travelTo('2026-12-12 06:00:00');
        $this->artisan('tarjetas:vencer')->assertSuccessful();
        $c->refresh();
        $this->assertSame(Tarjeta::CONCILIADA, $c->estado);
        $this->assertNull($c->conciliada_por);
        $this->assertSame(1, Tarjeta::where('habitacion', 101)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->count());
    }

    public function test_p4_4_11_tableros_por_tipo_cuadran_con_el_total(): void
    {
        $habitacion = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->entregar($habitacion, 2);
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $this->externo()->id, 'cantidad' => 3]));
        $this->entregar($this->ultimo(), 3);
        $this->crear('gerente', $this->datos(['tipo' => Tarjeta::INTERNO, 'beneficiario_id' => $this->trabajador()->id]));
        $this->entregar($this->ultimo(), 1);

        $tablero = new Tablero(Periodo::actual(Hotel::actual()));
        $porTipo = $tablero->porTipo()->keyBy('tipo');

        $this->assertSame([2, 3, 0, 1], $porTipo->pluck('desayunos')->values()->all());
        $this->assertSame($tablero->resumen()->desayunos, $porTipo->sum('desayunos'));
        $this->assertEquals((float) $tablero->resumen()->costo_usd, $porTipo->sum(fn ($p) => (float) $p->costo_usd));
        $this->assertEquals(27.0, (float) $porTipo['Cortesía']->costo_usd);

        $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores'))->assertOk()->assertSee('Por tipo de ticket')->assertSee('Personal interno');
    }

    public function test_p4_4_12_buscar_por_beneficiario_y_anular_con_el_gerente(): void
    {
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $this->externo('Rosa Beneficiaria')->id]));
        $t = $this->ultimo();

        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.buscar'), ['por' => 'beneficiario', 'termino' => 'rosa bene'])->assertRedirect();
        $this->actingAs($this->usuario())->get(route('recepcion.tarjetas.index'))->assertOk()->assertSee($t->codigo)->assertSee('Rosa Beneficiaria');

        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.anular', $t), ['motivo' => 'Se creó con la fecha equivocada'])
            ->assertSessionHasNoErrors()->assertSessionHas('exito', fn ($m) => str_contains($m, 'aprobación del gerente'));
        $this->assertSame(Tarjeta::ANULACION_SOLICITADA, $t->fresh()->estado);

        // La decide el gerente, no el administrador.
        $html = $this->actingAs($this->usuario('admin'))->get(route('admin.anulaciones.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('>'.$t->codigo.'<', $html);
        $this->actingAs($this->usuario('admin'))->post(route('admin.anulaciones.aprobar', $t))->assertForbidden();
        $this->actingAs($this->usuario('gerente'))->get(route('gerente.anulaciones.index'))->assertOk()->assertSee($t->codigo);
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.anulaciones.aprobar', $t))->assertSessionHasNoErrors();
        $this->assertSame(Tarjeta::ANULADA, $t->fresh()->estado);

        // El gerente anula directo, con motivo.
        $this->crear('gerente', $this->datos(['beneficiario_id' => $this->externo('Otra Persona')->id]));
        $otro = $this->ultimo();
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.manuales.anular', $otro), ['motivo' => 'corto'])->assertSessionHasErrors('motivo');
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.manuales.anular', $otro), ['motivo' => 'Ya no viene al hotel esta semana'])->assertSessionHasNoErrors();
        $this->assertSame(Tarjeta::ANULADA, $otro->fresh()->estado);
        $this->assertSame(EscaneoRechazado::ANULADO, $this->leer($otro)->motivo);
    }

    public function test_p4_4_13_auditoria_sin_contacto_en_claro(): void
    {
        $b = $this->externo('Pedro Auditado', 'pedro@prueba.test', '+584120000009');
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $b->id, 'canales' => ['CORREO', 'WHATSAPP']]));
        $t = $this->ultimo();
        $this->actingAs($this->usuario())->get(route('recepcion.tarjetas.imprimir', $t))->assertOk();
        $c = $this->contingencia();
        $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.conciliar', $c));
        $this->actingAs($this->usuario('gerente'))->post(route('gerente.manuales.anular', $t), ['motivo' => 'Prueba de la auditoría']);

        $recepcion = $this->usuario()->id;
        foreach (['TICKET_MANUAL_CREADO' => $recepcion, 'TICKET_IMPRESO' => $recepcion, 'CONTINGENCIA_CONCILIADA' => $recepcion, 'TICKET_MANUAL_ANULADO' => $this->usuario('gerente')->id] as $accion => $usuario) {
            $fila = Auditoria::where('accion', $accion)->latest('id')->first();
            $this->assertNotNull($fila, $accion);
            $this->assertSame($usuario, $fila->usuario_id, $accion);
            $this->assertNotNull($fila->momento, $accion);
        }
        $this->assertSame(1, Auditoria::where('accion', 'TICKET_ENVIADO')->where('entidad_id', $t->id)->whereNotNull('usuario_id')->count());
        $this->assertSame(1, Auditoria::where('accion', 'CONTINGENCIA_POR_CONCILIAR')->count());

        $todo = Auditoria::all()->map(fn ($a) => $a->getRawOriginal('antes').$a->getRawOriginal('despues'))->implode(' ');
        $this->assertStringNotContainsString('pedro@prueba.test', $todo);
        $this->assertStringNotContainsString('584120000009', $todo);
    }

    public function test_p4_4_09b_la_habitacion_sin_desayunos_en_el_icg_se_avisa(): void
    {
        $c = $this->contingencia();
        $this->icg->agregarReserva('3002', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(entrada: '2026-12-10', salida: '2026-12-13', habitacion: 101, regimen: 'SA', pax: 2),
        ]);
        $this->icg->agregarNoches('3002', '2026-12-10', '2026-12-13', regimen: 'SA', conDesayuno: false, adultos: 2);
        app(Sincronizador::class)->releer('3002');

        $this->assertSame(0, Tarjeta::where('tipo', Tarjeta::HABITACION)->count());
        $this->assertFalse($c->fresh()->porConciliar());
        $this->actingAs($this->usuario())->post(route('recepcion.tarjetas.buscar'), ['por' => 'codigo', 'termino' => $c->codigo]);
        $this->actingAs($this->usuario())->get(route('recepcion.tarjetas.index'))->assertOk()->assertSee('La habitación no tiene desayunos en el ICG.');
    }

    public function test_p4_4_planilla_del_restaurante_acepta_tickets_manuales(): void
    {
        $this->crear('recepcion', $this->datos(['beneficiario_id' => $this->externo()->id, 'cantidad' => 2]));
        $t = $this->ultimo();
        $this->travelTo('2026-12-11 11:00:00');

        $r = app(Contingencias::class)->cargar([['fecha' => '2026-12-11', 'hora' => '08:30', 'codigo' => $t->codigo, 'cantidad' => 2]], $this->usuario('restaurante'));
        $this->assertTrue($r[0]['aceptada'], $r[0]['mensaje']);

        $r = app(Contingencias::class)->cargar([['fecha' => '2026-12-11', 'hora' => '09:00', 'codigo' => $t->codigo, 'cantidad' => 1]], $this->usuario('restaurante'));
        $this->assertFalse($r[0]['aceptada']);
    }
}
