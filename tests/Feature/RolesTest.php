<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Matriz de docs/SPEC.md §6: usuario, ruta y destino (null = permitido). */
    public static function matriz(): array
    {
        $casos = [
            'superadmin' => ['/admin/dashboard' => null, '/caja' => '/admin/dashboard', '/puesto' => null],
            'admin' => ['/admin/dashboard' => null, '/caja' => null, '/puesto' => null],
            'caja' => ['/admin/dashboard' => '/caja', '/caja' => null, '/puesto' => '/caja'],
            'puesto1' => ['/admin/dashboard' => '/puesto', '/caja' => '/puesto', '/puesto' => null],
        ];

        $matriz = [];

        foreach ($casos as $usuario => $rutas) {
            foreach ($rutas as $ruta => $destino) {
                $matriz["$usuario $ruta"] = [$usuario, $ruta, $destino];
            }
        }

        return $matriz;
    }

    #[DataProvider('matriz')]
    public function test_cada_rol_solo_entra_a_sus_secciones(string $usuario, string $ruta, ?string $destino): void
    {
        $respuesta = $this->actingAs(User::where('usuario', $usuario)->first())->get($ruta);

        if ($destino === null) {
            $respuesta->assertOk()->assertHeader('Cache-Control', 'no-store, private');

            return;
        }

        $respuesta->assertRedirect($destino)->assertSessionHas('aviso');
    }

    public function test_los_visitantes_van_al_acceso(): void
    {
        foreach (['/admin/dashboard', '/caja', '/puesto'] as $ruta) {
            $this->get($ruta)->assertRedirect('/login');
        }
    }

    public function test_las_peticiones_json_sin_permiso_reciben_403(): void
    {
        $this->actingAs(User::where('usuario', 'puesto1')->first())
            ->getJson('/caja')
            ->assertForbidden();
    }

    public function test_desactivar_a_un_usuario_cierra_su_sesion(): void
    {
        $usuario = User::where('usuario', 'caja')->first();
        $this->actingAs($usuario);

        $usuario->update(['activo' => false]);

        $this->get('/caja')->assertRedirect('/login')->assertSessionHas('aviso');
        $this->assertGuest();
    }

    public function test_el_menu_muestra_solo_las_opciones_del_rol(): void
    {
        $this->actingAs(User::where('usuario', 'caja')->first())
            ->get('/caja')
            ->assertSee(route('caja.index'))
            ->assertDontSee(route('admin.dashboard'))
            ->assertDontSee(route('puesto.index'));
    }

    public function test_el_voluntario_ve_su_puesto(): void
    {
        $this->actingAs(User::where('usuario', 'puesto1')->first())
            ->get('/puesto')
            ->assertSee('Puesto 1 - Comida y Tortas')
            ->assertDontSee('No tienes un puesto asignado');
    }

    public function test_avisa_si_el_puesto_no_es_del_evento_activo(): void
    {
        $usuario = User::where('usuario', 'puesto1')->first();
        $evento = $usuario->puesto->evento;
        $evento->update(['activo' => false]);
        $evento->empresa->eventos()->create(['nombre' => 'Otro evento', 'fecha_evento' => '2027-01-10', 'activo' => true]);

        $this->actingAs($usuario)
            ->get('/puesto')
            ->assertSee('No tienes un puesto asignado en el evento activo')
            ->assertDontSee('Puesto 1 - Comida y Tortas');
    }
}
