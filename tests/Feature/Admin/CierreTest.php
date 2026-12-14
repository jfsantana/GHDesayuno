<?php

namespace Tests\Feature\Admin;

use App\Models\Pago;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\CierreEvento;
use Illuminate\Support\Carbon;

class CierreTest extends CasoAdmin
{
    /**
     * Caja: $5,00 efectivo + $3,00 pago móvil. Admin: $2,50 divisas.
     * Tortas: 3 vendidas, 1 entregada. Refrescos: 2 vendidos, 2 entregados. Tombola: 1 en tarjeta anulada.
     */
    private function ventas(): void
    {
        $this->evento->update(['tasa_cambio' => 980]);
        [$torta, $refresco, $boleto] = collect(['Porción de torta', 'Refresco', 'Boleto de tómbola'])
            ->map(fn ($n) => Producto::where('nombre', $n)->first())->all();
        $caja = $this->usuario('caja');
        $admin = $this->usuario('admin');

        $uno = Tarjeta::create(['codigo' => 'AAA222', 'evento_id' => $this->evento->id, 'estado' => 'activa', 'nombre_cliente' => 'María Peña']);
        $uno->ventaItems()->create(['producto_id' => $torta->id, 'cantidad_comprada' => 3, 'cantidad_retirada' => 1, 'precio_unitario' => 2]);
        $uno->pagos()->create(['usuario_id' => $caja->id, 'monto' => 5, 'metodo_pago' => 'efectivo']);
        $uno->pagos()->create(['usuario_id' => $admin->id, 'monto' => 2.5, 'metodo_pago' => 'divisas', 'referencia' => '=1+1']);

        $dos = Tarjeta::create(['codigo' => 'BBB333', 'evento_id' => $this->evento->id, 'estado' => 'completada', 'nombre_cliente' => 'José Ñáñez']);
        $dos->ventaItems()->create(['producto_id' => $refresco->id, 'cantidad_comprada' => 2, 'cantidad_retirada' => 2, 'precio_unitario' => 1]);
        $dos->pagos()->create(['usuario_id' => $caja->id, 'monto' => 3, 'metodo_pago' => 'pago_movil', 'referencia' => '4521']);

        Tarjeta::create(['codigo' => 'CCC444', 'evento_id' => $this->evento->id, 'estado' => 'anulada'])
            ->ventaItems()->create(['producto_id' => $boleto->id, 'cantidad_comprada' => 1, 'precio_unitario' => 1]);
        Tarjeta::create(['codigo' => 'DDD555', 'evento_id' => $this->evento->id]);

        // Ruido de otra iglesia que no debe aparecer.
        $ajena = Tarjeta::create(['codigo' => 'EEE666', 'evento_id' => $this->eventoAjeno->id, 'estado' => 'activa', 'nombre_cliente' => 'Cliente ajeno']);
        $ajena->ventaItems()->create(['producto_id' => $this->productoAjeno->id, 'cantidad_comprada' => 50, 'precio_unitario' => 5]);
        $ajena->pagos()->create(['usuario_id' => $this->usuarioAjeno->id, 'monto' => 250, 'metodo_pago' => 'punto']);
    }

    public function test_calcula_las_cifras_del_evento(): void
    {
        $this->ventas();
        $cierre = new CierreEvento($this->evento->fresh());

        $this->assertSame(['recaudado' => 1050, 'pagos' => 3], $cierre->totales());
        $this->assertSame(1029000, $cierre->enBolivares(1050));
        $this->assertSame(['virgen' => 1, 'activa' => 1, 'completada' => 1, 'anulada' => 1], $cierre->tarjetas()->all());
        $this->assertSame(
            [['efectivo', 1, 500], ['divisas', 1, 250], ['pago_movil', 1, 300], ['punto', 0, 0]],
            $cierre->porMetodo()->map(fn ($m) => [$m['metodo'], $m['pagos'], $m['total']])->all(),
        );
        $this->assertSame(
            [['Administrador La Purísima', 1, 250], ['Cajero de Prueba', 2, 800]],
            $cierre->porCajero()->map(fn ($c) => [$c['nombre'], $c['pagos'], $c['total']])->all(),
        );

        $productos = $cierre->porProducto()->keyBy('producto');
        $this->assertCount(6, $productos);
        $this->assertSame([3, 1, 2, 600], array_values(array_slice($productos['Porción de torta'], 2)));
        $this->assertSame([2, 2, 0, 200], array_values(array_slice($productos['Refresco'], 2)));
        // La tarjeta anulada no cuenta.
        $this->assertSame([0, 0, 0, 0], array_values(array_slice($productos['Boleto de tómbola'], 2)));
    }

    public function test_el_panel_muestra_los_kpi_en_dolares_y_bolivares(): void
    {
        $this->ventas();

        $this->comoAdmin()->get('/admin/dashboard')
            ->assertOk()
            ->assertSee(['Total recaudado', '$ 10,50', 'Bs. 10.290,00', 'Bs. 980,00 / $'])
            ->assertSee(['Nuevas sin uso', 'Activas', 'Completadas', 'Anuladas', 'Por entregar', '60 % entregado'])
            ->assertSee(['Recaudación por método de pago', 'Efectivo', 'Divisas', 'Pago móvil', 'Punto de venta', 'Bs. 4.900,00'])
            ->assertSee(['Cuadre por cajero', 'Cajero de Prueba', '$ 8,00', 'Bs. 7.840,00'])
            ->assertSee(['Inventario por puesto y producto', 'Porción de torta', 'Puesto 3 - Bebidas'])
            ->assertSee('Exportar Cierre (CSV)')
            ->assertDontSee(['ajen', '250,00']);
    }

    public function test_sigue_disponible_con_el_evento_vencido(): void
    {
        $this->ventas();
        $this->evento->update(['fecha_vencimiento' => now()->subDay()]);

        $this->comoAdmin()->get('/admin/dashboard')->assertSee('Evento vencido')->assertSee('$ 10,50');
        $this->get('/admin/dashboard/exportar')->assertOk()->assertDownload();
    }

    public function test_sin_ventas_ni_evento_no_falla(): void
    {
        $this->comoAdmin()->get('/admin/dashboard')->assertOk()->assertSee(['$ 0,00', '0 % entregado', 'Todavía no se han registrado pagos.']);
        $this->get('/admin/dashboard/exportar')->assertOk();

        $this->evento->update(['activo' => false]);
        // Usuario recién consultado, como en una petición real.
        $this->comoAdmin()->get('/admin/dashboard')->assertOk()->assertSee('No hay un evento activo');
        $this->get('/admin/dashboard/exportar')->assertRedirect('/admin/dashboard')->assertSessionHas('aviso');
    }

    /** @return list<list<string>> */
    private function csv(): array
    {
        $this->travelTo(Carbon::parse('2026-12-13 18:30'));
        $respuesta = $this->get('/admin/dashboard/exportar')
            ->assertOk()
            ->assertDownload('cierre-bazar-navideno-2026-2026-12-13-1830.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $contenido = $respuesta->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenido);
        $this->assertTrue(mb_check_encoding($contenido, 'UTF-8'));
        $this->assertStringContainsString("\r\n", $contenido);

        return array_map(
            fn (string $linea) => str_getcsv($linea, ';', '"', ''),
            explode("\r\n", rtrim(substr($contenido, 3), "\r\n")),
        );
    }

    public function test_exporta_el_csv_para_excel(): void
    {
        $this->comoAdmin();
        $this->ventas();
        $filas = $this->csv();

        $this->assertContains(['Evento', 'Bazar Navideño 2026'], $filas);
        $this->assertContains(['Total recaudado ($)', '10,50'], $filas);
        $this->assertContains(['Total recaudado (Bs.)', '10290,00'], $filas);
        $this->assertContains(['Puesto 1 - Comida y Tortas', 'Porción de torta', '3', '1', '2', '6,00', '5880,00'], $filas);
        $this->assertContains(['TOTAL', '', '5', '3', '2', '8,00', '7840,00'], $filas);
        $this->assertContains(['Pago móvil', '1', '3,00', '2940,00'], $filas);
        $this->assertContains(['Punto de venta', '0', '0,00', '0,00'], $filas);
        $this->assertContains(['Cajero de Prueba', 'caja', '2', '8,00', '7840,00'], $filas);

        $detalle = array_values(array_filter($filas, fn ($f) => count($f) === 8 && in_array($f[1], ['AAA222', 'BBB333'])));
        $this->assertCount(3, $detalle);
        $this->assertSame(['BBB333', 'José Ñáñez', 'Cajero de Prueba', 'Pago móvil', '4521', '3,00', '2940,00'], array_slice($detalle[2], 1));
        // Un texto que parece fórmula no se ejecuta en Excel.
        $this->assertSame("'=1+1", $detalle[1][5]);

        $this->assertStringNotContainsString('ajen', json_encode($filas));
    }

    public function test_el_superadmin_ve_el_cierre_de_la_iglesia_elegida(): void
    {
        $this->ventas();
        $this->comoSuperadmin()->post("/admin/empresas/{$this->ajena->id}/seleccionar");

        $this->get('/admin/dashboard')->assertSee(['$ 250,00', 'Producto ajeno'])->assertDontSee('Porción de torta');
        $this->assertStringContainsString('Cliente ajeno', $this->get('/admin/dashboard/exportar')->streamedContent());
    }

    public function test_el_superadmin_sin_iglesia_elegida_debe_elegir(): void
    {
        $this->comoSuperadmin()->get('/admin/dashboard')->assertOk()->assertSee('Elige una iglesia');
        $this->get('/admin/dashboard/exportar')->assertRedirect('/admin/empresas');
        $this->get('/puesto')->assertRedirect('/admin/empresas');
    }

    public function test_caja_y_puesto_no_ven_el_cierre(): void
    {
        $this->ventas();

        foreach (['caja' => '/caja', 'puesto1' => '/puesto'] as $usuario => $inicio) {
            $this->actingAs(User::where('usuario', $usuario)->first());
            $this->get('/admin/dashboard')->assertRedirect($inicio);
            $this->get('/admin/dashboard/exportar')->assertRedirect($inicio);
        }

        $this->assertSame(4, Pago::count());
    }
}
