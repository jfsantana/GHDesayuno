<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Support\Str;

class RutasAdminTest extends CasoAdmin
{
    /** Todas las rutas del panel, con identificadores reales de la Purísima. */
    private function rutasAdmin(): array
    {
        $ids = [
            'empresa' => $this->purisima->id,
            'evento' => $this->evento->id,
            'puesto' => $this->evento->puestos()->first()->id,
            'producto' => $this->evento->productos()->first()->id,
            'usuario' => $this->usuario('caja')->id,
            'categoria' => Categoria::firstOrCreate(['empresa_id' => $this->purisima->id, 'nombre' => 'Comidas'])->id,
            'direccion' => 'arriba',
        ];

        return collect(Rutas::getRoutes()->getRoutes())
            ->filter(fn (Route $ruta) => Str::startsWith($ruta->uri(), 'admin/'))
            ->map(fn (Route $ruta) => [
                'metodo' => $ruta->methods()[0],
                'url' => '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => $ids[$m[1]], $ruta->uri()),
            ])
            ->values()
            ->all();
    }

    private function paginas(): array
    {
        return array_column(array_filter($this->rutasAdmin(), fn ($r) => $r['metodo'] === 'GET'), 'url');
    }

    public function test_todas_las_paginas_cargan_para_el_admin(): void
    {
        $this->comoAdmin();
        $this->assertGreaterThanOrEqual(11, count($this->paginas()));

        foreach ($this->paginas() as $url) {
            // El admin no tiene lista de iglesias ni puede crearlas.
            if (in_array($url, ['/admin/empresas', '/admin/empresas/create'])) {
                $this->get($url)->assertRedirect();

                continue;
            }

            $this->get($url)->assertOk();
        }
    }

    public function test_todas_las_paginas_cargan_para_el_superadmin_con_iglesia_elegida(): void
    {
        $this->comoSuperadmin()->post("/admin/empresas/{$this->purisima->id}/seleccionar");

        foreach ($this->paginas() as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_caja_y_puesto_no_pueden_usar_ninguna_ruta_del_panel(): void
    {
        foreach (['caja' => '/caja', 'puesto1' => '/puesto'] as $usuario => $inicio) {
            $this->actingAs($this->usuario($usuario));

            foreach ($this->rutasAdmin() as $ruta) {
                $this->call($ruta['metodo'], $ruta['url'])->assertRedirect($inicio);
            }
        }

        $this->assertDatabaseCount('empresas', 2);
        $this->assertDatabaseCount('productos', 7);
        $this->assertDatabaseCount('users', 5);
    }

    public function test_los_visitantes_no_pueden_usar_ninguna_ruta_del_panel(): void
    {
        foreach ($this->rutasAdmin() as $ruta) {
            $this->call($ruta['metodo'], $ruta['url'])->assertRedirect('/login');
        }
    }

    public function test_los_listados_no_muestran_datos_de_otra_iglesia(): void
    {
        $this->comoAdmin();

        foreach (['/admin/dashboard', '/admin/eventos', '/admin/puestos', '/admin/productos', '/admin/usuarios', '/admin/usuarios/create', '/admin/productos/create'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('ajen')->assertDontSee('San José');
        }
    }

    public function test_los_registros_de_otra_iglesia_no_existen_para_el_admin(): void
    {
        $this->comoAdmin();

        $recursos = [
            'empresas' => $this->ajena->id,
            'eventos' => $this->eventoAjeno->id,
            'puestos' => $this->puestoAjeno->id,
            'productos' => $this->productoAjeno->id,
            'usuarios' => $this->usuarioAjeno->id,
        ];
        $datos = ['nombre' => 'Intruso', 'name' => 'Intruso', 'usuario' => 'intruso', 'rol' => 'caja', 'precio' => 1, 'fecha_evento' => '2027-01-01', 'color_primario' => '#000000', 'color_secundario' => '#000000', 'password' => 'secreta123'];

        foreach ($recursos as $recurso => $id) {
            $this->get("/admin/$recurso/$id/edit")->assertNotFound();
            $this->put("/admin/$recurso/$id", $datos)->assertStatus($recurso === 'productos' ? 302 : 404);

            // Las iglesias solo las elimina el superadmin: al admin se le redirige.
            $this->delete("/admin/$recurso/$id")->assertStatus($recurso === 'empresas' ? 302 : 404);
        }

        $this->post("/admin/eventos/{$this->eventoAjeno->id}/activar")->assertNotFound();
        $this->post("/admin/eventos/{$this->eventoAjeno->id}/desactivar")->assertNotFound();

        // Con un puesto propio válido, el producto ajeno sigue sin existir.
        $this->put("/admin/productos/{$this->productoAjeno->id}", ['nombre' => 'Intruso', 'precio' => 1, 'puesto_id' => $this->evento->puestos()->first()->id])
            ->assertNotFound();

        $this->assertDatabaseMissing('empresas', ['nombre' => 'Intruso']);
        $this->assertDatabaseMissing('eventos', ['nombre' => 'Intruso']);
        $this->assertDatabaseMissing('puestos', ['nombre' => 'Intruso']);
        $this->assertDatabaseMissing('productos', ['nombre' => 'Intruso']);
        $this->assertDatabaseMissing('users', ['name' => 'Intruso']);
        $this->assertTrue($this->eventoAjeno->fresh()->activo);
        $this->assertModelExists($this->usuarioAjeno);
    }
}
