<?php

namespace Tests\Feature\Fase1_1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comprobación mínima de que la aplicación sigue en pie tras retirar el dominio de purisima. */
class AplicacionArrancaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_el_inicio_de_sesion_muestra_el_hotel(): void
    {
        $this->get('/login')->assertOk()->assertSee('GH Guaparo Inn')->assertDontSee('Parroquial');
    }

    public function test_el_administrador_principal_entra_al_panel(): void
    {
        $this->post('/login', ['usuario' => 'jsantana', 'password' => 'clave-solo-para-pruebas'])
            ->assertRedirect(route('inicio.panel'));

        $this->get(route('inicio.panel'))->assertOk()->assertSee('Soporte');
    }
}
