<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreditoVeneCodeTest extends TestCase
{
    use RefreshDatabase;

    private const ENLACE_PUBLICO = 'href="https://venecode.com?utm_source=evento_parroquial&utm_medium=ticket_qr" target="_blank" rel="noopener noreferrer"';

    private const ENLACE_PIE = 'href="https://venecode.com" target="_blank" rel="noopener noreferrer"';

    protected bool $seed = true;

    private function tarjeta(string $estado): Tarjeta
    {
        $tarjeta = Tarjeta::create(['codigo' => 'ABC234', 'evento_id' => Evento::first()->id, 'estado' => $estado, 'nombre_cliente' => 'María']);
        $tarjeta->ventaItems()->create(['producto_id' => 1, 'cantidad_comprada' => 2, 'precio_unitario' => 2]);

        return $tarjeta;
    }

    public static function estados(): array
    {
        return [['virgen'], ['activa'], ['completada'], ['anulada']];
    }

    #[DataProvider('estados')]
    public function test_la_consulta_publica_cierra_con_el_bloque_de_credito(string $estado): void
    {
        $this->tarjeta($estado);

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSee(['PLATAFORMA DONADA Y DESARROLLADA POR', 'Transformamos ideas en código', 'Ingeniería de software con ADN venezolano', '¿Quieres un sistema así? Conócenos →'])
            ->assertSee('<span class="text-white">Vene</span><span class="text-[#00E5D3]">Code</span>', false)
            ->assertSee(self::ENLACE_PUBLICO, false)
            // Un solo crédito: aquí no se repite el pie del equipo.
            ->assertDontSee('Desarrollado con')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_el_credito_va_despues_del_pedido_y_del_aviso_de_tarjeta_perdida(): void
    {
        $this->tarjeta('activa');

        $this->get('/t/ABC234')->assertSeeInOrder([
            'Te faltan retirar', 'Retira en', 'Si pierdes tu tarjeta, acércate a la caja y di tu nombre', 'Código de tarjeta', 'PLATAFORMA DONADA',
        ]);
    }

    public function test_tambien_aparece_en_una_tarjeta_inexistente(): void
    {
        $this->get('/t/ZZZZZ9')->assertNotFound()->assertSee(self::ENLACE_PUBLICO, false);
    }

    public static function pantallas(): array
    {
        return [
            'acceso' => [null, '/login'],
            'panel' => ['admin', '/admin/dashboard'],
            'productos' => ['admin', '/admin/productos'],
            'caja' => ['caja', '/caja'],
            'despacho' => ['puesto1', '/puesto'],
            'superadmin' => ['superadmin', '/admin/empresas'],
        ];
    }

    #[DataProvider('pantallas')]
    public function test_el_pie_aparece_en_el_acceso_y_las_pantallas_del_equipo(?string $usuario, string $ruta): void
    {
        if ($usuario) {
            $this->actingAs(User::where('usuario', $usuario)->first());
        }

        $respuesta = $this->get($ruta)
            ->assertOk()
            ->assertSee(self::ENLACE_PIE, false)
            ->assertSee(['Desarrollado con', 'Transformamos ideas en código'])
            ->assertDontSee('utm_source');

        $this->assertSame(1, substr_count($respuesta->getContent(), 'Desarrollado con'));
    }

    public function test_las_pantallas_bloqueadas_conservan_el_pie(): void
    {
        Evento::first()->update(['fecha_vencimiento' => now()->subMinute()]);

        $this->actingAs(User::where('usuario', 'caja')->first())->get('/caja')
            ->assertSee('El evento ya finalizó')->assertSee(self::ENLACE_PIE, false)->assertDontSee('pb-52', false);
    }

    public function test_cada_tarjeta_impresa_lleva_la_micro_linea_sin_enlaces(): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first());
        $this->post('/admin/tarjetas/generar', ['cantidad' => 11]);

        $respuesta = $this->get('/admin/tarjetas/imprimir')->assertOk();
        $html = $respuesta->getContent();

        $this->assertSame(11, substr_count($html, '<p class="tarjeta-credito">venecode.com</p>'));
        $respuesta->assertSee('color: #999999; font-size: 7px', false)
            ->assertDontSee('https://venecode.com', false)
            ->assertDontSee('Desarrollado con');
    }
}
