<?php

namespace Tests\Feature\Fase1_4;

use App\Support\Enmascarar;
use App\Support\Icg\ContactoIcg;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\IcgSqlServer;
use App\Support\Icg\ReservaInexistente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Datos inventados: las pruebas nunca tocan el ICG real (TestCase usa IcgFalso). */
class IcgTest extends TestCase
{
    public function test_las_pruebas_usan_el_icg_falso(): void
    {
        $this->assertSame($this->icg, app(IcgGateway::class));
    }

    public function test_p1_4_06_reserva_existente_inexistente_y_sin_servicio(): void
    {
        $this->icg->agregarReserva('1001', '2026-12-10', '2026-12-12', estado: 5);
        $this->icg->agregarReserva('1003', '2026-12-10', '2026-12-12', estado: 6);
        $this->icg->agregarReserva('1004', '2026-12-10', '2026-12-12', estado: 3);
        $this->icg->agregarReserva('1005', '2026-12-10', '2026-12-12', estado: 10);

        $icg = app(IcgGateway::class);
        $dia = CarbonImmutable::parse('2026-12-11');

        $ocupada = $icg->buscarReserva('1001');
        $this->assertSame('2026-12-10', $ocupada->checkIn->toDateString());
        $this->assertSame('2026-12-12', $ocupada->checkOut->toDateString());
        $this->assertTrue($ocupada->recibeComidas($dia));
        $this->assertNull($ocupada->motivoSinServicio($dia));

        $this->assertNull($icg->buscarReserva('9999'));

        $this->assertSame('La reserva está anulada en el ICG.', $icg->buscarReserva('1003')->motivoSinServicio($dia));
        $this->assertSame('El huésped todavía no hizo check-in.', $icg->buscarReserva('1004')->motivoSinServicio($dia));
        $this->assertSame('El huésped ya hizo check-out.', $icg->buscarReserva('1005')->motivoSinServicio($dia));
    }

    public function test_el_regimen_con_desayuno_sale_de_la_configuracion(): void
    {
        $this->icg->agregarReserva('1001', '2026-12-10', '2026-12-12');
        $dia = CarbonImmutable::parse('2026-12-11');

        $this->assertTrue(app(IcgGateway::class)->buscarReserva('1001')->recibeComidas($dia));

        config(['desayunos.icg.regimen_desayuno' => 'MP']);
        $this->assertFalse(app(IcgGateway::class)->buscarReserva('1001')->recibeComidas($dia));
    }

    public function test_p1_4_07_icg_sin_conexion_lanza_la_excepcion_de_dominio(): void
    {
        $this->icg->simularCaida();

        $this->expectException(IcgNoDisponible::class);
        $this->expectExceptionMessage('No hay conexión con el sistema de reservas (ICG). Intenta de nuevo en unos minutos; si sigue igual, avisa a soporte.');

        app(IcgGateway::class)->buscarReserva('1001');
    }

    public function test_p1_4_07_la_implementacion_real_sin_configurar_tambien_lanza_la_excepcion(): void
    {
        config(['database.connections.icg.host' => null]);

        $this->expectException(IcgNoDisponible::class);
        (new IcgSqlServer)->buscarReserva('1001');
    }

    public function test_un_numero_que_no_es_de_reserva_no_consulta_el_icg(): void
    {
        config(['database.connections.icg.host' => null]);
        $real = new IcgSqlServer;

        $this->assertNull($real->buscarReserva('abc'));
        $this->assertNull($real->buscarReserva('1; DROP TABLE x'));
        $this->assertSame([], $real->estados(['abc', '']));
    }

    public function test_contacto_en_orden_reserva_luego_ocupante_luego_recepcion(): void
    {
        // Todo en la reserva.
        $c = new ContactoIcg('1', 'Titular', '+58 412-123 4567', ' Huesped@Prueba.TEST ', '04140000000', 'otro@prueba.test');
        $this->assertSame('+584121234567', $c->telefono());
        $this->assertSame('huesped@prueba.test', $c->correo());
        $this->assertSame('reserva', $c->origen('telefono'));
        $this->assertSame([], $c->faltantes());

        // La reserva trae datos inválidos: se toma el ocupante principal.
        $c = new ContactoIcg('2', 'Titular', '123', 'sin-arroba', '0414 000 0000', 'ocupante@prueba.test');
        $this->assertSame('04140000000', $c->telefono());
        $this->assertSame('ocupante@prueba.test', $c->correo());
        $this->assertSame('ocupante', $c->origen('correo'));

        // Sin datos en ninguna parte: lo escribe recepción.
        $c = new ContactoIcg('3', 'Titular', null, '', null, null);
        $this->assertNull($c->telefono());
        $this->assertNull($c->origen('telefono'));
        $this->assertSame(['telefono', 'correo'], $c->faltantes());
    }

    public function test_corregir_contacto_devuelve_los_anteriores(): void
    {
        $this->icg->agregarReserva('1001', '2026-12-10', '2026-12-12', telefono: '04120000001', correo: 'viejo@prueba.test');
        $icg = app(IcgGateway::class);

        $antes = $icg->actualizarContacto('1001', null, 'nuevo@prueba.test');

        $this->assertSame('04120000001', $antes->telefono);
        $this->assertSame('viejo@prueba.test', $antes->correo);
        $this->assertSame('04120000001', $icg->contacto('1001')->telefono());
        $this->assertSame('nuevo@prueba.test', $icg->contacto('1001')->correo());

        $this->expectException(ReservaInexistente::class);
        $icg->actualizarContacto('9999', 'x', null);
    }

    public function test_estados_de_varias_reservas(): void
    {
        $this->icg->agregarReserva('1001', '2026-12-10', '2026-12-12', estado: 5);
        $this->icg->agregarReserva('1002', '2026-12-10', '2026-12-12', estado: 6);

        $estados = app(IcgGateway::class)->estados(['1001', '1002', '9999']);

        $this->assertSame(['1001', '1002'], array_map('strval', array_keys($estados)));
        $this->assertTrue($estados['1002']->estaAnulada());
    }

    public function test_el_contacto_se_enmascara(): void
    {
        $this->assertSame('ju********@gmail.com', Enmascarar::correo('juan.perez@gmail.com'));
        $this->assertSame('a***@x.test', Enmascarar::correo('ab@x.test'));
        $this->assertSame('+5841*****567', Enmascarar::telefono('+584121234567'));
        $this->assertNull(Enmascarar::correo(null));
    }

    public function test_laravel_nunca_consulta_tablas_del_icg(): void
    {
        foreach ([app_path(), base_path('routes')] as $carpeta) {
            foreach (File::allFiles($carpeta) as $archivo) {
                // Ninguna consulta a tablas del ICG (los comentarios pueden nombrarlas).
                $this->assertDoesNotMatchRegularExpression('/(FROM|JOIN|UPDATE|INTO|table\(\s*[\'"])\s*[\w.\[\]]*(HRESERVAS|HOCUPANTES|CLIENTES)|GESTION_RECREO/i', $archivo->getContents(), $archivo->getRelativePathname());
            }
        }
    }
}
