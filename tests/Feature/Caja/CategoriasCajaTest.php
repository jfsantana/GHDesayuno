<?php

namespace Tests\Feature\Caja;

use App\Models\Categoria;
use App\Models\Producto;

class CategoriasCajaTest extends CasoCaja
{
    private function categoria(string $nombre, int $orden, string ...$productos): Categoria
    {
        $categoria = Categoria::create(['empresa_id' => $this->evento->empresa_id, 'nombre' => $nombre, 'orden' => $orden]);
        Producto::whereIn('nombre', $productos)->update(['categoria_id' => $categoria->id]);

        return $categoria;
    }

    public function test_el_catalogo_entrega_solo_las_categorias_con_algo_que_vender_en_orden(): void
    {
        $comidas = $this->categoria('Comidas', 2, 'Porción de torta', 'Hallaca navideña');
        $bebidas = $this->categoria('Bebidas', 1, 'Refresco');
        $this->categoria('Vacía', 3);
        $agotada = $this->categoria('Agotada', 4, 'Boleto de tómbola');
        $agotada->productos()->update(['activo' => false]);

        $respuesta = $this->getJson('/caja/catalogo')->assertOk()
            ->assertJsonPath('categorias', [['id' => $bebidas->id, 'nombre' => 'Bebidas'], ['id' => $comidas->id, 'nombre' => 'Comidas']]);

        // Productos en el orden de las categorías; los que no tienen, al final.
        $this->assertSame(
            ['Refresco', 'Hallaca navideña', 'Porción de torta', 'Combo 3 boletos de tómbola', 'Vaso de ponche crema'],
            array_column($respuesta->json('productos'), 'nombre'),
        );
        $this->assertSame([$bebidas->id, $comidas->id, $comidas->id, null, null], array_column($respuesta->json('productos'), 'categoria'));
    }

    public function test_sin_categorias_la_caja_sigue_funcionando(): void
    {
        $this->getJson('/caja/catalogo')->assertJsonPath('categorias', [])->assertJsonCount(6, 'productos');

        $this->get('/caja')->assertOk()->assertSee('Buscar producto…')->assertSee('data-categorias', false);
    }

    public function test_la_categoria_no_cambia_el_cobro(): void
    {
        $this->categoria('Comidas', 1, 'Porción de torta');
        $this->tarjeta();

        $this->procesar()->assertOk();

        $this->assertDatabaseCount('pagos', 1);
    }
}
