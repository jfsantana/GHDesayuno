<?php

namespace Tests\Feature\Caja;

use App\Models\Evento;
use App\Models\User;

class PantallaCajaTest extends CasoCaja
{
    /** Datos que la pantalla entrega a caja.js. */
    private function datos(): array
    {
        $html = $this->get('/caja')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<script type="application/json" data-caja-datos>(.*?)</script>#s', $html, $partes));

        return json_decode($partes[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_muestra_el_evento_la_tasa_los_productos_y_el_total(): void
    {
        $this->evento->update(['tasa_cambio' => 980]);

        $this->get('/caja')
            ->assertOk()
            ->assertSee('Bazar Navideño 2026')
            ->assertSee('<span data-tasa>Bs. 980,00</span> / $', false)
            ->assertSee(['TOTAL A PAGAR', 'Cobrar y Asignar Tarjeta', 'Confirmar Pago y Escanear QR', 'Buscar tarjeta'])
            ->assertSee(['Efectivo', 'Divisas', 'Pago móvil', 'Punto de venta'])
            ->assertSee('id="codigo-manual"', false)
            ->assertSee('name="csrf-token"', false);

        $datos = $this->datos();
        $this->assertSame('980.00', $datos['catalogo']['evento']['tasa']);
        $this->assertCount(6, $datos['catalogo']['productos']);
        $this->assertSame(
            ['id' => $this->torta->id, 'nombre' => 'Porción de torta', 'puesto' => 'Puesto 1 - Comida y Tortas', 'categoria' => null, 'precio' => '2.00'],
            collect($datos['catalogo']['productos'])->firstWhere('id', $this->torta->id),
        );
        $this->assertStringContainsString('html5-qrcode/2.3.8', $datos['librerias']['escaner']['src']);
        $this->assertStringStartsWith('sha512-', $datos['librerias']['escaner']['integrity']);
    }

    public function test_solo_ofrece_productos_activos_de_su_evento(): void
    {
        $ajeno = $this->empresaAjena();
        $ajeno->puestos()->create(['nombre' => 'P'])->productos()->create(['evento_id' => $ajeno->id, 'nombre' => 'Ajeno', 'precio' => 5]);
        $this->torta->update(['activo' => false]);
        $this->boleto->puesto->update(['activo' => false]);

        $nombres = array_column($this->datos()['catalogo']['productos'], 'nombre');

        $this->assertEqualsCanonicalizing(['Hallaca navideña', 'Refresco', 'Vaso de ponche crema'], $nombres);
        $this->getJson('/caja/catalogo')->assertOk()->assertJsonCount(3, 'productos')->assertDontSee('Ajeno');
    }

    public function test_un_evento_vencido_bloquea_la_caja(): void
    {
        $this->evento->update(['fecha_vencimiento' => now()->subHour()]);

        $this->get('/caja')
            ->assertOk()
            ->assertSee('El evento ya finalizó')
            ->assertSee('No se pueden vender, activar ni recargar tarjetas.')
            ->assertDontSee(['data-caja-datos', 'Cobrar y Asignar Tarjeta', 'data-productos', 'Buscar tarjeta'], false);

        $this->getJson('/caja/catalogo')->assertJson(['bloqueo' => 'vencido', 'productos' => []]);
        $this->getJson('/caja/buscar?nombre=Maria')->assertUnprocessable()->assertJson(['mensaje' => Evento::MENSAJE_VENCIDO]);
    }

    public function test_sin_evento_activo_lo_explica(): void
    {
        $this->evento->update(['activo' => false]);

        $this->get('/caja')->assertOk()->assertSee('No hay un evento activo')->assertDontSee('data-caja-datos', false);
        $this->getJson('/caja/buscar?nombre=Maria')->assertUnprocessable()->assertJson(['motivo' => 'sin_evento']);
    }

    public function test_el_admin_tambien_puede_usar_la_caja_y_volver_al_panel(): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first())
            ->get('/caja')->assertOk()->assertSee(route('admin.dashboard'));

        $this->actingAs($this->cajero)->get('/caja')->assertDontSee(route('admin.dashboard'));
    }

    public function test_busca_tarjetas_por_nombre_con_lo_pendiente(): void
    {
        $this->tarjeta('AAA222', 'virgen');
        $maria = $this->tarjeta('BBB333', 'virgen');
        $this->procesar(['codigo' => 'BBB333', 'nombre_cliente' => 'María Fernanda Rojas'])->assertOk();
        $maria->ventaItems()->where('producto_id', $this->torta->id)->update(['cantidad_retirada' => 2]);
        $this->tarjeta('CCC444', 'completada', ['nombre_cliente' => 'Fernando Gil']);
        $this->tarjeta('DDD555', 'anulada', ['nombre_cliente' => 'Fernanda Anulada']);
        $this->tarjeta('EEE666', 'activa', ['nombre_cliente' => 'Fernanda Ajena'], $this->empresaAjena());

        $this->getJson('/caja/buscar?nombre=fernan')
            ->assertOk()
            ->assertJsonPath('hay_mas', false)
            // Activas primero; nada de anuladas ni de otras iglesias.
            ->assertJsonPath('tarjetas.*.codigo', ['BBB333', 'CCC444'])
            ->assertJsonPath('tarjetas.0.estado', 'Activa')
            ->assertJsonPath('tarjetas.0.url', url('/t/BBB333'))
            ->assertJsonPath('tarjetas.0.pendientes', [['cantidad' => 1, 'producto' => 'Boleto de tómbola', 'puesto' => 'Puesto 2 - Tómbola']])
            ->assertJsonPath('tarjetas.1.pendientes', []);

        // Palabras en cualquier orden.
        $this->getJson('/caja/buscar?nombre=Rojas+Fernanda')->assertJsonPath('tarjetas.*.codigo', ['BBB333']);
    }

    public function test_los_comodines_se_buscan_como_texto(): void
    {
        $this->tarjeta('AAA222', 'activa', ['nombre_cliente' => 'Ana']);

        foreach (['%%', '__', '!!', "' or 1=1 --"] as $texto) {
            $this->getJson('/caja/buscar?nombre='.urlencode($texto))->assertOk()->assertJsonCount(0, 'tarjetas');
        }
    }

    public function test_la_busqueda_limita_resultados_y_exige_dos_letras(): void
    {
        foreach (range(2, 9) as $a) {
            foreach (['A', 'B', 'C'] as $b) {
                $this->tarjeta("ZZZ{$b}{$a}K", 'activa', ['nombre_cliente' => "Persona $b$a"]);
            }
        }

        $this->getJson('/caja/buscar?nombre=Persona')->assertJsonCount(20, 'tarjetas')->assertJsonPath('hay_mas', true);
        $this->getJson('/caja/buscar?nombre=P')->assertUnprocessable()->assertJsonValidationErrors(['nombre' => 'Escribe al menos 2 letras del nombre.']);
        $this->getJson('/caja/buscar')->assertUnprocessable();
    }

    public function test_el_puesto_no_puede_buscar_clientes(): void
    {
        $this->actingAs(User::where('usuario', 'puesto1')->first())->getJson('/caja/buscar?nombre=Maria')->assertForbidden();
    }
}
