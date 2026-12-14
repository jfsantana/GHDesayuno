<?php

namespace Tests\Feature\Admin;

use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Producto;
use App\Models\Puesto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Base: datos del seeder más una segunda iglesia para comprobar el aislamiento. */
abstract class CasoAdmin extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected Empresa $purisima;

    protected Evento $evento;

    protected Empresa $ajena;

    protected Evento $eventoAjeno;

    protected Puesto $puestoAjeno;

    protected Producto $productoAjeno;

    protected User $usuarioAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purisima = Empresa::where('slug', 'purisima')->first();
        $this->evento = $this->purisima->eventoActivo;

        $this->ajena = Empresa::create(['nombre' => 'Parroquia San José', 'slug' => 'sanjose']);
        $this->eventoAjeno = $this->ajena->eventos()->create(['nombre' => 'Verbena San José', 'fecha_evento' => '2027-03-19', 'activo' => true]);
        $this->puestoAjeno = $this->eventoAjeno->puestos()->create(['nombre' => 'Puesto ajeno']);
        $this->productoAjeno = $this->puestoAjeno->productos()->create(['evento_id' => $this->eventoAjeno->id, 'nombre' => 'Producto ajeno', 'precio' => 5]);
        $this->usuarioAjeno = User::factory()->create(['empresa_id' => $this->ajena->id, 'usuario' => 'ajeno', 'name' => 'Persona ajena', 'rol' => 'caja']);
    }

    protected function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    protected function comoAdmin(): static
    {
        return $this->actingAs($this->usuario('admin'));
    }

    protected function comoSuperadmin(): static
    {
        return $this->actingAs($this->usuario('superadmin'));
    }
}
