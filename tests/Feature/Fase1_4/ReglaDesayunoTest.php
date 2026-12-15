<?php

namespace Tests\Feature\Fase1_4;

use App\Support\Icg\IcgFalso;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\ReservaIcg;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Regla del desayuno por habitación (DECISIONES §2.15). Datos inventados. */
class ReglaDesayunoTest extends TestCase
{
    private function reserva(int $estado = 5, LineaReservaIcg ...$lineas): ReservaIcg
    {
        $this->icg->agregarReserva('2001', '2026-12-10', '2026-12-13', estado: $estado, lineas: $lineas);

        return app(IcgGateway::class)->buscarReserva('2001');
    }

    private function dia(string $fecha): CarbonImmutable
    {
        return CarbonImmutable::parse($fecha);
    }

    public function test_p1_4_10_ocupada_con_habitacion_y_di_es_valida(): void
    {
        $r = $this->reserva(5, IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'));

        $this->assertTrue($r->recibeComidas($this->dia('2026-12-11')));
        $this->assertSame(3, $r->personasConDerecho($this->dia('2026-12-11')));
        $this->assertSame([101], $r->habitaciones($this->dia('2026-12-11')));
        $this->assertSame(['2026-12-10', '2026-12-13'], array_map(fn ($d) => $d->toDateString(), $r->vigencia($this->dia('2026-12-11'))));
    }

    public function test_p1_4_11_sin_check_in_o_preasignada_no_desayuna(): void
    {
        foreach ([1, 2] as $estado) {
            $r = $this->reserva(3, IcgFalso::linea(estado: $estado));
            $this->assertFalse($r->recibeComidas($this->dia('2026-12-11')), "estado de línea {$estado}");
            $this->assertSame('El huésped todavía no hizo check-in.', $r->motivoSinServicio($this->dia('2026-12-11')));
        }
    }

    public function test_p1_4_12_solo_alojamiento_no_desayuna(): void
    {
        $r = $this->reserva(5, IcgFalso::linea(regimen: 'SA'));

        $this->assertFalse($r->recibeComidas($this->dia('2026-12-11')));
        $this->assertSame('La reserva es solo alojamiento: su régimen no incluye desayuno.', $r->motivoSinServicio($this->dia('2026-12-11')));
    }

    public function test_ocupada_sin_numero_de_habitacion_no_desayuna(): void
    {
        $r = $this->reserva(5, IcgFalso::linea(habitacion: 0));

        $this->assertFalse($r->recibeComidas($this->dia('2026-12-11')));
    }

    public function test_p1_4_13_una_habitacion_ocupada_y_otra_anulada_es_valida(): void
    {
        $r = $this->reserva(5,
            IcgFalso::linea(linea: 1, pax: 2),
            IcgFalso::linea(linea: 2, estado: LineaReservaIcg::ANULADA, pax: 3),
        );

        $this->assertTrue($r->recibeComidas($this->dia('2026-12-11')));
        $this->assertSame(2, $r->personasConDerecho($this->dia('2026-12-11')));
        $this->assertFalse($r->estaAnulada());
    }

    public function test_p1_4_14_reserva_anulada_anula_todo_aunque_haya_habitacion_ocupada(): void
    {
        $r = $this->reserva(6, IcgFalso::linea());

        $this->assertFalse($r->recibeComidas($this->dia('2026-12-11')));
        $this->assertTrue($r->estaAnulada());
        $this->assertSame('La reserva está anulada en el ICG.', $r->motivoSinServicio($this->dia('2026-12-11')));
    }

    public function test_todas_las_habitaciones_anuladas_anulan_la_reserva(): void
    {
        $r = $this->reserva(3, IcgFalso::linea(estado: LineaReservaIcg::ANULADA), IcgFalso::linea(linea: 2, estado: LineaReservaIcg::NO_SHOW));

        $this->assertTrue($r->estaAnulada());
    }

    public function test_p1_4_15_check_out_de_todas_termina_la_estadia(): void
    {
        $r = $this->reserva(10,
            IcgFalso::linea(estado: LineaReservaIcg::CHECK_OUT),
            IcgFalso::linea(linea: 2, estado: LineaReservaIcg::ANULADA),
        );

        $this->assertFalse($r->recibeComidas($this->dia('2026-12-11')));
        $this->assertTrue($r->terminoEstadia($this->dia('2026-12-11')));
        $this->assertFalse($r->estaAnulada());
        $this->assertSame('El huésped ya hizo check-out.', $r->motivoSinServicio($this->dia('2026-12-11')));
    }

    public function test_p1_4_21_el_dia_del_check_out_todavia_desayuna(): void
    {
        // Check-out a las 07:00 del día de salida: ese día desayuna (si está en horario); al día siguiente, no.
        $r = $this->reserva(10, IcgFalso::linea(estado: LineaReservaIcg::CHECK_OUT, pax: 2, ninos: 1, salida: '2026-12-13', checkoutEn: '2026-12-13 07:00'));

        $this->assertTrue($r->recibeComidas($this->dia('2026-12-13')));
        $this->assertSame(3, $r->desayunosDelDia($this->dia('2026-12-13'), '10:30'));
        $this->assertFalse($r->terminoEstadia($this->dia('2026-12-13')), 'la tarjeta no termina antes del desayuno');

        $this->assertFalse($r->recibeComidas($this->dia('2026-12-14')));
        $this->assertTrue($r->terminoEstadia($this->dia('2026-12-14')));
        $this->assertSame('El huésped ya hizo check-out.', $r->motivoSinServicio($this->dia('2026-12-14')));

        // Check-out con régimen SA: no.
        $sa = $this->reserva(10, IcgFalso::linea(estado: LineaReservaIcg::CHECK_OUT, regimen: 'SA', salida: '2026-12-13'));
        $this->assertFalse($sa->recibeComidas($this->dia('2026-12-13')));
    }

    public function test_pasada_la_fecha_de_salida_no_desayuna(): void
    {
        $r = $this->reserva(5, IcgFalso::linea(salida: '2026-12-13'));

        $this->assertTrue($r->recibeComidas($this->dia('2026-12-13')), 'el día de salida sí desayuna');
        $this->assertFalse($r->recibeComidas($this->dia('2026-12-14')));
        $this->assertSame('La estadía ya terminó: pasó la fecha de salida.', $r->motivoSinServicio($this->dia('2026-12-14')));
    }

    public function test_p1_4_16_un_desayuno_por_adulto_o_nino_por_dia_segun_hora_de_check_in(): void
    {
        // Check-in a las 15:00, después del cierre (10:30): ese día no desayuna.
        $tarde = $this->reserva(5, IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13', checkinEn: '2026-12-10 15:00'));

        $this->assertSame(0, $tarde->desayunosDelDia($this->dia('2026-12-10'), '10:30'));
        $this->assertSame(3, $tarde->desayunosDelDia($this->dia('2026-12-11'), '10:30'));
        $this->assertSame(3, $tarde->desayunosDelDia($this->dia('2026-12-13'), '10:30'));
        $this->assertSame(0, $tarde->desayunosDelDia($this->dia('2026-12-14'), '10:30'));

        // Llegó de madrugada: desayuna esa misma mañana.
        $madrugada = $this->reserva(5, IcgFalso::linea(pax: 2, entrada: '2026-12-09', salida: '2026-12-13', checkinEn: '2026-12-10 01:30'));
        $this->assertSame(2, $madrugada->desayunosDelDia($this->dia('2026-12-10'), '10:30'));
        $this->assertSame(0, $madrugada->desayunosDelDia($this->dia('2026-12-09'), '10:30'), 'antes del check-in no');
    }

    public function test_p1_4_17_si_una_habitacion_sale_antes_bajan_los_desayunos(): void
    {
        $r = $this->reserva(5,
            IcgFalso::linea(linea: 1, pax: 2),
            IcgFalso::linea(linea: 2, estado: LineaReservaIcg::CHECK_OUT, pax: 2),
        );

        $this->assertSame(2, $r->desayunosDelDia($this->dia('2026-12-11'), '10:30'));
    }

    public function test_el_regimen_se_compara_sin_mayusculas_ni_espacios(): void
    {
        $r = $this->reserva(5, IcgFalso::linea(regimen: ' di '));

        $this->assertTrue($r->recibeComidas($this->dia('2026-12-11')));
    }
}
