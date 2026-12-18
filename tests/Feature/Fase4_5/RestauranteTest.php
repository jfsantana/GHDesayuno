<?php

namespace Tests\Feature\Fase4_5;

use App\Models\Beneficiario;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Entregas\InfoHabitacion;
use App\Support\Envios\DesvioPruebas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 4.5 · Restaurante (V0.1 R20 a R22). Datos inventados. */
class RestauranteTest extends TestCase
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

    private function cajero(): User
    {
        return User::where('usuario', 'cajero')->firstOrFail();
    }

    private function leerJson(string $lectura)
    {
        return $this->actingAs($this->cajero())->postJson(route('caja.leer'), ['lectura' => $lectura])->assertOk();
    }

    private function conOcupantes(string $numero = '3001', int $habitacion = 101): Tarjeta
    {
        $this->icg->agregarOcupante($numero, 1, 1, 'PEREZ, JUAN', true, '+584120000001', 'juan@prueba.test');
        $this->icg->agregarOcupante($numero, 1, 2, 'PEREZ, ANA', false, null, null);

        return $this->ticketHabitacion($numero, '2026-12-10', '2026-12-13', pax: 2, habitacion: $habitacion);
    }

    public function test_p4_5_01_busca_por_habitacion_y_entrega(): void
    {
        $ticket = $this->conOcupantes();

        $r = $this->leerJson(' 101 ')->json();
        $this->assertSame('ACEPTADO', $r['resultado']);
        $this->assertSame($ticket->codigo, $r['tarjeta']['codigo']);

        $entrega = app(Entrega::class)->entregar('101', 1, (string) Str::uuid(), $this->cajero());
        $this->assertTrue($entrega->aceptada());
        $this->assertSame(1, $ticket->lineas()->first()->consumidos);
    }

    public function test_p4_5_02_habitacion_sin_ticket_se_rechaza_con_mensaje(): void
    {
        $r = $this->leerJson('305')->json();

        $this->assertSame(EscaneoRechazado::INEXISTENTE, $r['resultado']);
        $this->assertSame('La habitación 305 no tiene ticket activo.', $r['mensaje']);
        $this->assertSame('305', EscaneoRechazado::sole()->codigo_leido);
    }

    public function test_p4_5_03_sin_ticket_del_icg_toma_la_contingencia_y_si_hay_los_dos_el_del_icg(): void
    {
        $b = Beneficiario::create(['nombre' => 'Externo Prueba', 'tipo' => Beneficiario::EXTERNO, 'activo' => true]);
        $contingencia = Tarjeta::create([
            'codigo' => 'CNTG22', 'token_qr' => str_repeat('a', 48), 'tipo' => Tarjeta::CONTINGENCIA, 'beneficiario_id' => $b->id,
            'modo_cantidad' => Tarjeta::POR_DIA, 'cantidad' => 1, 'habitacion' => 101, 'valido_desde' => '2026-12-11', 'valido_hasta' => '2026-12-12',
            'total_usd' => 0, 'estado' => Tarjeta::ACTIVA, 'origen' => Tarjeta::MANUAL, 'emitida_en' => now(),
        ]);

        $this->assertSame($contingencia->id, app(Entrega::class)->buscar('101')->id);

        $ticket = $this->ticketHabitacion('3001', '2026-12-10', '2026-12-13');
        $this->assertSame($ticket->id, app(Entrega::class)->buscar('101')->id);
    }

    public function test_p4_5_04_muestra_reserva_y_ocupantes_sin_contacto(): void
    {
        $this->conOcupantes();
        $r = $this->leerJson('101');

        $this->assertSame('3001', $r->json('habitacion.reserva'));
        $this->assertSame(101, $r->json('habitacion.habitacion'));
        $this->assertSame([['nombre' => 'Juan Perez', 'adulto' => true], ['nombre' => 'Ana Perez', 'adulto' => false]], $r->json('habitacion.ocupantes'));
        $this->assertStringNotContainsString('juan@prueba.test', $r->getContent());
        $this->assertStringNotContainsString('4120000001', $r->getContent());
        $this->assertStringNotContainsString('usd', mb_strtolower(json_encode($r->json('hoy'))));
    }

    public function test_p4_5_05_carta_blanca_vip_con_limite(): void
    {
        $this->conOcupantes();
        $this->icg->ponerCamposLibres('3001', ['CARGOCOMTC' => 't', 'LIMITE_CARTA' => '200']);

        $r = $this->leerJson('101');
        $this->assertSame(['limite_usd' => '200.00'], $r->json('habitacion.carta_blanca'));

        $this->icg->ponerCamposLibres('3001', ['CARGOCOMTC' => 'F', 'LIMITE_CARTA' => '200']);
        $this->assertNull($this->leerJson('101')->json('habitacion.carta_blanca'));
    }

    public function test_p4_5_06_carta_blanca_tambien_si_esta_agotado_y_la_entrega_no_consulta_el_icg(): void
    {
        $ticket = $this->conOcupantes();
        $this->icg->ponerCamposLibres('3001', ['CARGOCOMTC' => 'T']);
        app(Entrega::class)->entregar($ticket->codigo, 2, (string) Str::uuid(), $this->cajero());

        $r = $this->leerJson('101');
        $this->assertSame(EscaneoRechazado::AGOTADO, $r->json('resultado'));
        $this->assertNotNull($r->json('habitacion.carta_blanca'));

        $entrega = $this->actingAs($this->cajero())->postJson(route('caja.entregar'), ['codigo' => $ticket->codigo, 'cantidad' => 1, 'operacion' => (string) Str::uuid()]);
        $this->assertArrayNotHasKey('habitacion', $entrega->json());
    }

    public function test_p4_5_07_con_el_icg_caido_entrega_igual_sin_ocupantes(): void
    {
        $ticket = $this->conOcupantes();
        $this->icg->simularCaida();

        $r = $this->leerJson('101');
        $this->assertSame('ACEPTADO', $r->json('resultado'));
        $this->assertTrue($r->json('habitacion.sin_icg'));
        $this->assertSame([], $r->json('habitacion.ocupantes'));
        $this->assertTrue(app(Entrega::class)->entregar($ticket->codigo, 1, (string) Str::uuid(), $this->cajero())->aceptada());
    }

    public function test_p4_5_08_limite_configurable_y_arranca_con_limite_carta(): void
    {
        $hotel = Hotel::actual();
        $this->assertSame('LIMITE_CARTA', $hotel->carta_blanca_limite);

        $hotel->update(['carta_blanca_campos' => 'CARGOCOMTC=T,VIP=S', 'carta_blanca_limite' => 'TOPE']);
        $this->assertSame(['limite_usd' => '150.50'], InfoHabitacion::cartaBlanca(['vip' => 's', 'TOPE' => '150,5'], $hotel->fresh()));
        $this->assertSame(['limite_usd' => null], InfoHabitacion::cartaBlanca(['CARGOCOMTC' => 'T'], $hotel->fresh()));
        $this->assertNull(InfoHabitacion::cartaBlanca(['CARGOCOMTC' => 'F'], $hotel->fresh()));
    }

    public function test_p4_5_09_pantalla_del_cajero_acepta_habitacion(): void
    {
        $this->actingAs($this->cajero())->get(route('caja.escaner'))->assertOk()
            ->assertSee('número de habitación')->assertSee('Carta blanca (VIP)');
    }
}
