<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultaTarjetaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** @param  list<array{int, int}>  $cantidades  [comprado, retirado] por producto */
    private function tarjeta(string $estado, array $cantidades = [], string $codigo = 'ABC234'): Tarjeta
    {
        $tarjeta = Tarjeta::create([
            'codigo' => $codigo,
            'evento_id' => Evento::first()->id,
            'estado' => $estado,
            'nombre_cliente' => $estado === 'virgen' ? null : 'María Rojas',
        ]);

        $productos = Evento::first()->productos()->orderBy('id')->get();

        foreach ($cantidades as $i => [$comprado, $retirado]) {
            // Uno de cada puesto: los productos 0, 2 y 4 del seeder.
            $tarjeta->ventaItems()->create([
                'producto_id' => $productos[$i * 2]->id,
                'cantidad_comprada' => $comprado,
                'cantidad_retirada' => $retirado,
                'precio_unitario' => $productos[$i * 2]->precio,
            ]);
        }

        return $tarjeta;
    }

    public function test_se_consulta_sin_iniciar_sesion_y_sin_dejar_rastro_en_cache(): void
    {
        $this->tarjeta('virgen');

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSee('Esta tarjeta aún no ha sido activada. Acércate a la caja para cargar tu pedido.')
            ->assertSee('Parroquia La Purísima')
            ->assertSee('Bazar Navideño 2026')
            ->assertDontSee('COMPRA DE')
            ->assertDontSee('data-en-vivo', false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertGuest();
    }

    public function test_acepta_el_codigo_en_minusculas_o_con_guiones(): void
    {
        $this->tarjeta('virgen');

        $this->get('/t/abc234')->assertOk();
        $this->get('/t/abc-234')->assertOk();
    }

    public function test_muestra_el_pedido_pendiente_con_su_progreso_y_puestos(): void
    {
        $this->tarjeta('activa', [[2, 1], [3, 0], [1, 1]]);

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSeeInOrder(['COMPRA DE:', 'María Rojas'])
            ->assertSee('Retirado 2 de 6')
            ->assertSee('aria-valuenow="2"', false)
            ->assertSee('Te faltan retirar 4 cosas.')
            ->assertSee('Muestra esta pantalla en el puesto indicado.')
            ->assertSee(['Porción de torta', 'Boleto de tómbola', 'Refresco'])
            ->assertSee(['Puesto 1 - Comida y Tortas', 'Puesto 2 - Tómbola', 'Puesto 3 - Bebidas'])
            ->assertSee(['Pendiente', 'Parcial', 'Retirado'])
            ->assertSee('Si pierdes tu tarjeta, acércate a la caja y di tu nombre')
            ->assertSee('data-en-vivo', false)
            // Lo ya retirado va al final.
            ->assertSeeInOrder(['Porción de torta', 'Boleto de tómbola', 'Refresco'])
            ->assertDontSee('¡Ya retiraste todo!')
            ->assertDontSee('$');
    }

    public function test_usa_el_singular_cuando_falta_una_sola_cosa(): void
    {
        $this->tarjeta('activa', [[2, 1]]);

        $this->get('/t/ABC234')->assertSee('Te falta retirar 1 cosa.');
    }

    public function test_celebra_cuando_ya_se_retiro_todo(): void
    {
        $this->tarjeta('completada', [[1, 1], [2, 2]]);

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSee('Retirado 3 de 3')
            ->assertSee('¡Ya retiraste todo!')
            ->assertSee('Si pierdes tu tarjeta, acércate a la caja y di tu nombre')
            ->assertDontSee('Te falta')
            ->assertDontSee('data-en-vivo', false);
    }

    public function test_una_tarjeta_anulada_no_revela_datos(): void
    {
        $this->tarjeta('anulada', [[2, 0]]);

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSee('Esta tarjeta fue anulada')
            ->assertDontSee('María Rojas')
            ->assertDontSee('Porción de torta');
    }

    public function test_un_codigo_inexistente_o_mal_escrito_tiene_un_mensaje_amigable(): void
    {
        foreach (['ZZZZZ9', 'ABC', 'ABC2340000', '<b>', 'O0O0O0'] as $codigo) {
            $this->get('/t/'.rawurlencode($codigo))
                ->assertNotFound()
                ->assertSee('No encontramos esta tarjeta')
                ->assertDontSee('<b>', false);
        }
    }

    public function test_el_nombre_del_comprador_se_escapa(): void
    {
        $this->tarjeta('activa', [[1, 0]])->update(['nombre_cliente' => '<script>alert(1)</script>']);

        $this->get('/t/ABC234')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_la_marca_es_la_de_la_tarjeta_y_no_la_de_quien_mira(): void
    {
        $this->tarjeta('virgen');
        $ajena = Empresa::create(['nombre' => 'Parroquia San José', 'slug' => 'sanjose', 'color_primario' => '#AA0000']);
        $ajena->eventos()->create(['nombre' => 'Verbena', 'fecha_evento' => '2027-01-01', 'activo' => true]);
        $usuario = User::factory()->create(['empresa_id' => $ajena->id, 'rol' => 'admin']);

        $this->actingAs($usuario)->get('http://sanjose.venecode.com/t/ABC234')
            ->assertSee('Parroquia La Purísima')
            ->assertSee('--marca-primario: #1D4ED8', false)
            ->assertDontSee('San José')
            ->assertDontSee('Verbena');
    }

    public function test_sigue_disponible_cuando_el_evento_ya_no_esta_activo(): void
    {
        $this->tarjeta('completada', [[1, 1]]);
        Evento::query()->update(['activo' => false]);

        $this->get('/t/ABC234')->assertOk()->assertSee('Bazar Navideño 2026');
    }

    public function test_frena_a_quien_prueba_codigos_al_azar_sin_limitar_tarjetas_reales(): void
    {
        $this->tarjeta('virgen');

        foreach (range(1, 40) as $vez) {
            $this->get('/t/ABC234')->assertOk();
        }

        foreach (range(1, 30) as $vez) {
            $this->get('/t/ZZZZZ9')->assertNotFound();
        }

        $this->get('/t/ZZZZZ9')->assertTooManyRequests();
        $this->get('/t/ABC234')->assertTooManyRequests();

        $this->travel(61)->seconds();
        $this->get('/t/ABC234')->assertOk();
    }

    public function test_las_tarjetas_de_ejemplo_se_crean_y_se_borran(): void
    {
        $this->artisan('tarjetas:demo')->assertSuccessful();
        $this->artisan('tarjetas:demo')->assertSuccessful();
        $this->assertDatabaseCount('tarjetas', 4);

        $this->get('/t/NUEVA2')->assertSee('aún no ha sido activada');
        $this->get('/t/ACTVA2')->assertSee('Te faltan retirar 4 cosas.');
        $this->get('/t/CMPTA2')->assertSee('¡Ya retiraste todo!');
        $this->get('/t/ANUDA2')->assertSee('fue anulada');

        $this->artisan('tarjetas:demo --borrar')->assertSuccessful();
        $this->assertDatabaseCount('tarjetas', 0);
        $this->assertDatabaseCount('venta_items', 0);
    }

    public function test_las_tarjetas_de_ejemplo_no_se_crean_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('tarjetas:demo')->assertFailed();

        $this->assertDatabaseCount('tarjetas', 0);
    }
}
