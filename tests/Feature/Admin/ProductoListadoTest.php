<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use App\Models\Producto;

class ProductoListadoTest extends CasoAdmin
{
    private Categoria $comidas;

    private Categoria $bebidas;

    protected function setUp(): void
    {
        parent::setUp();

        // Solo los productos de estas pruebas.
        $this->evento->productos()->delete();
        $this->bebidas = Categoria::create(['empresa_id' => $this->purisima->id, 'nombre' => 'Bebidas', 'orden' => 2]);
        $this->comidas = Categoria::create(['empresa_id' => $this->purisima->id, 'nombre' => 'Comidas', 'orden' => 1]);
    }

    private function producto(string $nombre, ?Categoria $categoria = null): Producto
    {
        return $this->evento->productos()->create([
            'puesto_id' => $this->evento->puestos()->value('id'), 'categoria_id' => $categoria?->id, 'nombre' => $nombre, 'precio' => 1,
        ]);
    }

    /** Nombres de la página, en el orden en que se muestran. */
    private function listados(string $consulta = ''): array
    {
        $respuesta = $this->get('/admin/productos'.$consulta)->assertOk();

        return $respuesta->viewData('productos')->pluck('nombre')->all();
    }

    public function test_pagina_de_doce_en_doce_con_botones_en_espanol(): void
    {
        foreach (range(1, 27) as $n) {
            $this->producto(sprintf('Producto %02d', $n), $this->comidas);
        }
        $this->comoAdmin();

        $this->assertCount(12, $this->listados());
        $this->get('/admin/productos')->assertSee(['Mostrando 1–12 de 27 productos', 'Anterior', 'Siguiente', 'Página 1 de 3'])->assertDontSee('Producto 13');

        $this->assertSame(['Producto 25', 'Producto 26', 'Producto 27'], $this->listados('?page=3'));
        $this->get('/admin/productos?page=99')->assertRedirect('/admin/productos?page=3');
    }

    public function test_sin_paginas_de_mas_no_muestra_controles(): void
    {
        $this->producto('Único');

        $this->comoAdmin()->get('/admin/productos')->assertSee('Mostrando 1–1 de 1 producto')->assertDontSee('aria-label="Páginas"', false);
    }

    public function test_ordena_por_categoria_y_deja_al_final_los_que_no_tienen(): void
    {
        $this->producto('Arepa');
        $this->producto('Agua', $this->bebidas);
        $this->producto('Sopa', $this->comidas);
        $this->producto('Cachapa', $this->comidas);
        $this->comoAdmin();

        $this->assertSame(['Cachapa', 'Sopa', 'Agua', 'Arepa'], $this->listados());
        $this->get('/admin/productos')->assertSee('Hay 1 producto sin categoría.');
    }

    public function test_filtra_por_categoria_y_nombre_y_los_mantiene_al_paginar(): void
    {
        foreach (range(1, 15) as $n) {
            $this->producto(sprintf('Jugo %02d', $n), $this->bebidas);
        }
        $this->producto('Jugo de comida', $this->comidas);
        $this->producto('Sin tipo');
        $this->comoAdmin();

        $filtro = "?categoria={$this->bebidas->id}&buscar=jugo";
        $this->assertCount(12, $this->listados($filtro));
        // El enlace a la página 2 conserva los filtros.
        $this->get('/admin/productos'.$filtro)->assertSee('categoria='.$this->bebidas->id.'&amp;buscar=jugo&amp;page=2', false);
        $this->assertCount(3, $this->listados($filtro.'&page=2'));

        $this->assertSame(['Sin tipo'], $this->listados('?categoria=sin'));
        $this->assertSame(['Jugo de comida'], $this->listados('?buscar=de+com'));
        $this->get('/admin/productos?buscar=zzz')->assertSee('Ningún producto coincide con el filtro.');
        $this->assertSame([], $this->listados('?buscar=%25'));
    }

    public function test_ignora_categorias_ajenas_en_el_filtro(): void
    {
        $this->producto('Propio');
        $ajena = Categoria::create(['empresa_id' => $this->ajena->id, 'nombre' => 'Ajena']);
        $this->comoAdmin();

        $this->assertSame(['Propio'], $this->listados("?categoria={$ajena->id}"));
        $this->assertNotContains('Producto ajeno', $this->listados());
    }

    public function test_al_guardar_o_eliminar_vuelve_a_la_misma_pagina(): void
    {
        foreach (range(1, 14) as $n) {
            $this->producto(sprintf('Producto %02d', $n), $this->comidas);
        }
        $producto = Producto::where('nombre', 'Producto 14')->sole();
        $listado = "/admin/productos?categoria={$this->comidas->id}&page=2";
        $this->comoAdmin()->get($listado)->assertOk();

        $this->get("/admin/productos/{$producto->id}/edit")->assertSee('href="'.e(url("/admin/productos?categoria={$this->comidas->id}&page=2")).'"', false);
        $this->put("/admin/productos/{$producto->id}", ['nombre' => 'Producto 14', 'puesto_id' => $producto->puesto_id, 'precio' => '2'])
            ->assertRedirect($listado);
        $this->delete("/admin/productos/{$producto->id}")->assertRedirect($listado);
    }
}
