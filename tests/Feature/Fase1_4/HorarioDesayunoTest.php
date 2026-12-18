<?php

namespace Tests\Feature\Fase1_4;

use App\Models\Auditoria;
use App\Models\Hotel;
use App\Models\TipoComida;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Horario del desayuno (DECISIONES §2.15). Desde la Fase 4.8 está en Administración → Tipos de comida. */
class HorarioDesayunoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('usuario', 'admin')->first();
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['nombre' => 'Desayuno', 'singular' => 'desayuno', 'plural' => 'desayunos', 'letra' => 'D', 'inicio' => '07:00', 'cierre' => '10:00', 'orden' => 1, 'activo' => 1];
    }

    public function test_p1_4_18_el_administrador_guarda_el_horario_y_queda_auditado(): void
    {
        $desayuno = TipoComida::de('DESAYUNO');
        $this->actingAs($this->admin())
            ->get(route('admin.tipos-comida.index'))->assertOk()->assertSee('Tipos de comida')->assertSee('de 06:30 a 10:30');

        $this->actingAs($this->admin())
            ->put(route('admin.tipos-comida.update', $desayuno), $this->datos())
            ->assertRedirect(route('admin.tipos-comida.index'));

        $this->assertSame('07:00', $desayuno->fresh()->inicio);
        $this->assertSame('de 07:00 a 10:00', Hotel::actual()->horarioDesayuno());
        $this->assertTrue(Auditoria::where('accion', 'TIPOS_COMIDA_CAMBIO')->where('entidad_id', $desayuno->id)->get()->contains(
            fn ($a) => str_contains(json_encode($a->despues), '10:00'),
        ));
    }

    public function test_el_cierre_debe_ser_posterior_al_inicio(): void
    {
        $desayuno = TipoComida::de('DESAYUNO');

        foreach ([['10:00', '10:00'], ['11:00', '09:00']] as [$inicio, $cierre]) {
            $this->actingAs($this->admin())
                ->put(route('admin.tipos-comida.update', $desayuno), $this->datos(['inicio' => $inicio, 'cierre' => $cierre]))
                ->assertSessionHasErrors(['cierre' => 'La hora de cierre debe ser posterior a la de inicio.']);
        }

        $this->actingAs($this->admin())
            ->put(route('admin.tipos-comida.update', $desayuno), $this->datos(['inicio' => '7 am', 'cierre' => '25:00']))
            ->assertSessionHasErrors(['inicio', 'cierre']);

        $this->assertSame('06:30', $desayuno->fresh()->inicio);
    }

    public function test_p1_4_19_el_desayuno_solo_esta_abierto_en_el_horario(): void
    {
        $hotel = Hotel::actual();
        $hora = fn (string $h) => CarbonImmutable::parse("2026-12-11 {$h}");

        $this->assertFalse($hotel->desayunoAbierto($hora('06:29')));
        $this->assertTrue($hotel->desayunoAbierto($hora('06:30')));
        $this->assertTrue($hotel->desayunoAbierto($hora('10:30')));
        $this->assertFalse($hotel->desayunoAbierto($hora('10:31')));
        $this->assertFalse($hotel->desayunoAbierto($hora('18:00')));
    }
}
