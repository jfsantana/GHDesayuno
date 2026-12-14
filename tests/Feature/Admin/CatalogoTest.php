<?php

namespace Tests\Feature\Admin;

use App\Models\Producto;
use App\Models\Puesto;
use App\Models\Tarjeta;

class CatalogoTest extends CasoAdmin
{
    public function test_crea_y_edita_un_puesto_en_el_evento_activo(): void
    {
        $this->comoAdmin();

        $this->post('/admin/puestos', ['nombre' => 'Puesto 4', 'ubicacion' => '', 'activo' => '1', 'evento_id' => $this->eventoAjeno->id])
            ->assertRedirect('/admin/puestos');

        $puesto = Puesto::latest('id')->first();
        $this->assertSame($this->evento->id, $puesto->evento_id);
        $this->assertNull($puesto->ubicacion);

        // La casilla sin marcar desactiva.
        $this->put("/admin/puestos/{$puesto->id}", ['nombre' => 'Puesto 4B'])->assertSessionHasNoErrors();
        $this->assertFalse($puesto->fresh()->activo);

        $this->delete("/admin/puestos/{$puesto->id}")->assertSessionHas('exito');
        $this->assertModelMissing($puesto);
    }

    public function test_no_elimina_puestos_con_productos_o_personas(): void
    {
        $this->comoAdmin();
        $puesto = $this->usuario('puesto1')->puesto;

        $this->delete("/admin/puestos/{$puesto->id}")->assertSessionHas('aviso');

        $puesto->productos()->delete();
        $this->delete("/admin/puestos/{$puesto->id}")->assertSessionHas('aviso');

        $this->assertModelExists($puesto);
        $this->assertSame($puesto->id, $this->usuario('puesto1')->puesto_id);
    }

    public function test_crea_edita_y_elimina_un_producto(): void
    {
        $this->comoAdmin();
        [$uno, $dos] = $this->evento->puestos()->take(2)->get();

        $this->post('/admin/productos', ['nombre' => 'Empanada', 'puesto_id' => $uno->id, 'precio' => '1,25', 'activo' => '1'])
            ->assertRedirect('/admin/productos');

        $producto = Producto::latest('id')->first();
        $this->assertSame([$this->evento->id, $uno->id, '1.25', true], [$producto->evento_id, $producto->puesto_id, $producto->precio, $producto->activo]);

        $this->put("/admin/productos/{$producto->id}", ['nombre' => 'Empanada', 'puesto_id' => $dos->id, 'precio' => '3'])
            ->assertSessionHasNoErrors();
        $this->assertSame($dos->id, $producto->fresh()->puesto_id);

        $this->delete("/admin/productos/{$producto->id}")->assertSessionHas('exito');
        $this->assertModelMissing($producto);
    }

    public function test_el_puesto_debe_ser_del_evento_activo_de_la_iglesia(): void
    {
        $this->comoAdmin();
        $viejo = $this->purisima->eventos()->create(['nombre' => 'Pasado', 'fecha_evento' => '2025-01-01'])
            ->puestos()->create(['nombre' => 'Puesto viejo']);

        foreach ([$this->puestoAjeno->id, $viejo->id, null] as $puestoId) {
            $this->post('/admin/productos', ['nombre' => 'X', 'puesto_id' => $puestoId, 'precio' => '1'])
                ->assertSessionHasErrors('puesto_id');
        }

        $this->assertDatabaseMissing('productos', ['nombre' => 'X']);
    }

    public function test_valida_el_precio(): void
    {
        $this->comoAdmin();
        $puesto = $this->evento->puestos()->first();

        foreach (['', 'gratis', '-1', '1.234', '1.234,56'] as $precio) {
            $this->post('/admin/productos', ['nombre' => 'X', 'puesto_id' => $puesto->id, 'precio' => $precio])
                ->assertSessionHasErrors('precio');
        }
    }

    public function test_no_elimina_un_producto_con_ventas(): void
    {
        $producto = $this->evento->productos()->first();
        Tarjeta::create(['codigo' => 'ABC234', 'evento_id' => $this->evento->id])
            ->ventaItems()->create(['producto_id' => $producto->id, 'cantidad_comprada' => 1, 'precio_unitario' => 2]);

        $this->comoAdmin()->delete("/admin/productos/{$producto->id}")->assertSessionHas('aviso');

        $this->assertModelExists($producto);
    }

    public function test_los_puestos_de_eventos_inactivos_no_se_pueden_tocar(): void
    {
        $puesto = $this->evento->puestos()->first();
        $producto = $this->evento->productos()->first();
        $otro = $this->purisima->eventos()->create(['nombre' => 'Nuevo', 'fecha_evento' => '2027-05-05']);

        $this->comoAdmin()->post("/admin/eventos/{$otro->id}/activar");

        $this->get('/admin/puestos')->assertDontSee($puesto->nombre);
        $this->get("/admin/puestos/{$puesto->id}/edit")->assertNotFound();
        $this->get("/admin/productos/{$producto->id}/edit")->assertNotFound();
        $this->get('/admin/productos/create')->assertRedirect('/admin/puestos/create');
    }

    public function test_sin_evento_activo_se_explica_que_hacer(): void
    {
        $this->evento->update(['activo' => false]);
        $this->comoAdmin();

        $this->get('/admin/puestos')->assertOk()->assertSee('No hay un evento activo');
        $this->get('/admin/productos')->assertOk()->assertSee('No hay un evento activo');
        $this->get('/admin/puestos/create')->assertRedirect('/admin/eventos');
        $this->get('/admin/productos/create')->assertRedirect('/admin/eventos');
        $this->post('/admin/puestos', ['nombre' => 'Sin evento'])->assertRedirect('/admin/eventos');
        $this->assertDatabaseMissing('puestos', ['nombre' => 'Sin evento']);
    }
}
