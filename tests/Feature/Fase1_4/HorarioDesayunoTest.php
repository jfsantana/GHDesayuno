<?php

namespace Tests\Feature\Fase1_4;

use App\Models\Auditoria;
use App\Models\Hotel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Horario del desayuno en los datos del hotel (DECISIONES §2.15). */
class HorarioDesayunoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('usuario', 'admin')->first();
    }

    public function test_p1_4_18_el_administrador_guarda_el_horario_y_queda_auditado(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.hotel.edit'))->assertOk()->assertSee('Horario del desayuno')->assertSee('06:30');

        $this->actingAs($this->admin())
            ->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'desayuno_inicio' => '07:00', 'desayuno_cierre' => '10:00'])
            ->assertRedirect(route('admin.hotel.edit'));

        $hotel = Hotel::actual();
        $this->assertSame('07:00', $hotel->desayuno_inicio);
        $this->assertSame('10:00', $hotel->desayuno_cierre);
        $this->assertSame('de 07:00 a 10:00', $hotel->horarioDesayuno());
        $this->assertTrue(Auditoria::where('accion', 'HOTELES_CAMBIO')->where('entidad_id', $hotel->id)->get()->contains(
            fn ($a) => str_contains(json_encode($a->despues), '10:00'),
        ));
    }

    public function test_el_cierre_debe_ser_posterior_al_inicio(): void
    {
        foreach ([['10:00', '10:00'], ['11:00', '09:00']] as [$inicio, $cierre]) {
            $this->actingAs($this->admin())
                ->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'desayuno_inicio' => $inicio, 'desayuno_cierre' => $cierre])
                ->assertSessionHasErrors(['desayuno_cierre' => 'La hora de cierre del desayuno debe ser posterior a la de inicio.']);
        }

        $this->actingAs($this->admin())
            ->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'desayuno_inicio' => '7 am', 'desayuno_cierre' => '25:00'])
            ->assertSessionHasErrors(['desayuno_inicio', 'desayuno_cierre']);

        $this->assertSame('06:30', Hotel::actual()->desayuno_inicio);
    }

    public function test_p1_4_19_el_desayuno_solo_esta_abierto_en_el_horario(): void
    {
        $hotel = Hotel::actual();
        $hotel->update(['desayuno_inicio' => '06:30', 'desayuno_cierre' => '10:30']);
        $hora = fn (string $h) => CarbonImmutable::parse("2026-12-11 {$h}");

        $this->assertFalse($hotel->desayunoAbierto($hora('06:29')));
        $this->assertTrue($hotel->desayunoAbierto($hora('06:30')));
        $this->assertTrue($hotel->desayunoAbierto($hora('10:30')));
        $this->assertFalse($hotel->desayunoAbierto($hora('10:31')));
        $this->assertFalse($hotel->desayunoAbierto($hora('18:00')));
    }
}
