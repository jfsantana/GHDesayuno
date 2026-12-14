<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use App\Models\Empresa;
use App\Models\Producto;

class CategoriaTest extends CasoAdmin
{
    private function categoria(string $nombre, int $orden = 1, ?int $empresa = null): Categoria
    {
        return Categoria::create(['empresa_id' => $empresa ?? $this->purisima->id, 'nombre' => $nombre, 'orden' => $orden]);
    }

    private function nombresEnOrden(): array
    {
        return $this->purisima->categorias()->enOrden()->pluck('nombre')->all();
    }

    public function test_crea_renombra_y_elimina_categorias(): void
    {
        $this->comoAdmin();

        $this->post('/admin/categorias', ['nombre' => '  Comidas   típicas ', 'empresa_id' => $this->ajena->id])
            ->assertRedirect('/admin/categorias');
        $this->post('/admin/categorias', ['nombre' => 'Bebidas']);

        $categoria = Categoria::where('nombre', 'Comidas típicas')->sole();
        $this->assertSame($this->purisima->id, $categoria->empresa_id);
        $this->assertSame(['Comidas típicas', 'Bebidas'], $this->nombresEnOrden());

        $this->put("/admin/categorias/{$categoria->id}", ['nombre' => 'Comidas'])->assertSessionHasNoErrors();
        $this->assertSame('Comidas', $categoria->fresh()->nombre);

        $this->delete("/admin/categorias/{$categoria->id}")->assertSessionHas('exito');
        $this->assertModelMissing($categoria);
    }

    public function test_no_repite_nombres_dentro_de_la_misma_iglesia(): void
    {
        $this->categoria('Dulces', empresa: $this->ajena->id);
        $this->comoAdmin();

        // Otra iglesia puede usar el mismo nombre.
        $this->post('/admin/categorias', ['nombre' => 'Dulces'])->assertSessionHasNoErrors();
        $this->post('/admin/categorias', ['nombre' => 'Dulces'])->assertSessionHasErrors(['nombre' => 'Ya existe una categoría con ese nombre.']);
        $this->post('/admin/categorias', ['nombre' => ''])->assertSessionHasErrors('nombre');
        $this->post('/admin/categorias', ['nombre' => str_repeat('a', 61)])->assertSessionHasErrors('nombre');

        // Guardar sin cambiar el propio nombre es válido.
        $id = $this->purisima->categorias()->value('id');
        $this->put("/admin/categorias/$id", ['nombre' => 'Dulces'])->assertSessionHasNoErrors();
    }

    public function test_crea_las_sugeridas_sin_duplicar(): void
    {
        $this->categoria('Bebidas', 7);
        $this->comoAdmin();

        $this->post('/admin/categorias/sugeridas')->assertRedirect('/admin/categorias');
        $this->post('/admin/categorias/sugeridas');

        $this->assertSame(['Bebidas', 'Comidas', 'Dulces', 'Artículos religiosos', 'Artículos navideños'], $this->nombresEnOrden());
    }

    public function test_cambia_el_orden(): void
    {
        [$a, $b, $c] = [$this->categoria('A', 0), $this->categoria('B', 0), $this->categoria('C', 0)];
        $this->comoAdmin();

        $this->post("/admin/categorias/{$c->id}/mover/arriba");
        $this->assertSame(['A', 'C', 'B'], $this->nombresEnOrden());

        $this->post("/admin/categorias/{$a->id}/mover/abajo");
        $this->assertSame(['C', 'A', 'B'], $this->nombresEnOrden());

        // En los extremos no pasa nada.
        $this->post("/admin/categorias/{$c->id}/mover/arriba");
        $this->post("/admin/categorias/{$b->id}/mover/abajo");
        $this->assertSame(['C', 'A', 'B'], $this->nombresEnOrden());
        $this->post("/admin/categorias/{$b->id}/mover/lado")->assertNotFound();
    }

    public function test_no_elimina_una_categoria_con_productos(): void
    {
        $categoria = $this->categoria('Comidas');
        $this->evento->productos()->first()->update(['categoria_id' => $categoria->id]);

        $this->comoAdmin()->delete("/admin/categorias/{$categoria->id}")->assertSessionHas('aviso');

        $this->assertModelExists($categoria);
        $this->get('/admin/categorias')->assertOk()->assertSee('Comidas')->assertDontSee('Eliminar<span class="sr-only"> Comidas', false);
    }

    public function test_aisla_las_categorias_de_cada_iglesia(): void
    {
        $ajena = $this->categoria('Categoría ajena', empresa: $this->ajena->id);
        $this->comoAdmin();

        $this->get('/admin/categorias')->assertDontSee('Categoría ajena');
        $this->get('/admin/productos/create')->assertDontSee('Categoría ajena');
        $this->get("/admin/categorias/{$ajena->id}/edit")->assertNotFound();
        $this->put("/admin/categorias/{$ajena->id}", ['nombre' => 'Intrusa'])->assertNotFound();
        $this->delete("/admin/categorias/{$ajena->id}")->assertNotFound();
        $this->post("/admin/categorias/{$ajena->id}/mover/arriba")->assertNotFound();

        $producto = $this->evento->productos()->first();
        $this->put("/admin/productos/{$producto->id}", [
            'nombre' => $producto->nombre, 'puesto_id' => $producto->puesto_id, 'precio' => '1', 'categoria_id' => $ajena->id,
        ])->assertSessionHasErrors('categoria_id');
        $this->assertNull($producto->fresh()->categoria_id);
    }

    public function test_asigna_y_quita_la_categoria_de_un_producto(): void
    {
        $categoria = $this->categoria('Artículos navideños');
        $puesto = $this->evento->puestos()->first();
        $this->comoAdmin();

        $this->get('/admin/productos/create')->assertSee('Artículos navideños')->assertSee('Sin categoría');
        $this->post('/admin/productos', ['nombre' => 'Pesebre', 'puesto_id' => $puesto->id, 'precio' => '8', 'categoria_id' => $categoria->id, 'activo' => '1'])
            ->assertSessionHasNoErrors();

        $producto = Producto::where('nombre', 'Pesebre')->sole();
        $this->assertSame($categoria->id, $producto->categoria_id);

        $this->put("/admin/productos/{$producto->id}", ['nombre' => 'Pesebre', 'puesto_id' => $puesto->id, 'precio' => '8', 'categoria_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($producto->fresh()->categoria_id);
    }

    public function test_eliminar_una_iglesia_vacia_tambien_borra_sus_categorias(): void
    {
        $vacia = Empresa::create(['nombre' => 'Vacía', 'slug' => 'vacia']);
        $categoria = $this->categoria('X', empresa: $vacia->id);

        $this->comoSuperadmin()->delete("/admin/empresas/{$vacia->id}")->assertSessionHas('exito');

        $this->assertModelMissing($categoria);
    }

    public function test_el_menu_marca_productos_dentro_de_categorias(): void
    {
        $this->comoAdmin()->get('/admin/categorias')
            ->assertOk()
            ->assertSeeInOrder(['href="'.route('admin.productos.index').'"', 'aria-current="page"', 'Productos'], false);
    }
}
