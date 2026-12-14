<?php

namespace Tests\Feature\Admin;

use App\Models\Evento;

class EventoTest extends CasoAdmin
{
    private function crear(array $extra = []): Evento
    {
        $this->post('/admin/eventos', ['nombre' => 'Domingo Familiar', 'fecha_evento' => '2027-02-14', ...$extra])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/eventos');

        return $this->purisima->eventos()->latest('id')->first();
    }

    public function test_crea_un_evento_inactivo_en_su_iglesia_sin_tasa(): void
    {
        $this->comoAdmin();
        // Aunque envíe otra empresa o lo marque activo, manda el servidor.
        $evento = $this->crear(['tasa_cambio' => '', 'empresa_id' => $this->ajena->id, 'activo' => '1']);

        $this->assertSame($this->purisima->id, $evento->empresa_id);
        $this->assertSame('1.00', $evento->tasa_cambio);
        $this->assertFalse($evento->activo);
    }

    public function test_acepta_la_tasa_con_coma(): void
    {
        $this->comoAdmin();

        $this->assertSame('45.75', $this->crear(['tasa_cambio' => '45,75'])->tasa_cambio);
    }

    public function test_valida_los_datos(): void
    {
        $this->comoAdmin();

        $this->post('/admin/eventos', ['nombre' => '', 'fecha_evento' => '14/02/2027', 'tasa_cambio' => '-3'])
            ->assertSessionHasErrors(['nombre', 'fecha_evento', 'tasa_cambio']);
    }

    public function test_activar_deja_un_solo_evento_activo_por_iglesia(): void
    {
        $this->comoAdmin();
        $nuevo = $this->crear();

        $this->post("/admin/eventos/{$nuevo->id}/activar")->assertRedirect('/admin/eventos');

        $this->assertSame([$nuevo->id], $this->purisima->eventos()->where('activo', true)->pluck('id')->all());
        $this->assertTrue($this->eventoAjeno->fresh()->activo);
        $this->get('/admin/dashboard')->assertSee('Domingo Familiar');

        $this->post("/admin/eventos/{$nuevo->id}/desactivar");
        $this->assertSame(0, $this->purisima->eventos()->where('activo', true)->count());
    }

    public function test_edita_sin_cambiar_cual_esta_activo(): void
    {
        $this->comoAdmin();

        $this->put("/admin/eventos/{$this->evento->id}", ['nombre' => 'Bazar renombrado', 'fecha_evento' => '2026-12-20', 'tasa_cambio' => '50'])
            ->assertSessionHasNoErrors();

        $evento = $this->evento->fresh();
        $this->assertSame('Bazar renombrado', $evento->nombre);
        $this->assertTrue($evento->activo);
    }

    public function test_solo_elimina_eventos_vacios_e_inactivos(): void
    {
        $this->comoAdmin();

        $this->delete("/admin/eventos/{$this->evento->id}")->assertSessionHas('aviso');
        $this->post("/admin/eventos/{$this->evento->id}/desactivar");
        $this->delete("/admin/eventos/{$this->evento->id}")->assertSessionHas('aviso');
        $this->assertModelExists($this->evento);

        $vacio = $this->crear();
        $this->delete("/admin/eventos/{$vacio->id}")->assertSessionHas('exito');
        $this->assertModelMissing($vacio);
    }
}
