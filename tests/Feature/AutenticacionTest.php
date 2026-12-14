<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function cuentas(): array
    {
        return [
            'superadmin' => ['superadmin', 'super1234', '/admin/dashboard'],
            'admin' => ['admin', 'admin1234', '/admin/dashboard'],
            'caja' => ['caja', '1234', '/caja'],
            'puesto' => ['puesto1', '1111', '/puesto'],
        ];
    }

    #[DataProvider('cuentas')]
    public function test_cada_rol_entra_a_su_pantalla_principal(string $usuario, string $clave, string $destino): void
    {
        $this->post('/login', ['usuario' => $usuario, 'password' => $clave])->assertRedirect($destino);

        $this->assertAuthenticatedAs(User::where('usuario', $usuario)->first());
        $this->get($destino)->assertOk();
    }

    public function test_ignora_la_url_pedida_antes_de_entrar(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $this->post('/login', ['usuario' => 'caja', 'password' => '1234'])->assertRedirect('/caja');
    }

    public function test_rechaza_una_clave_incorrecta(): void
    {
        $this->from('/login')->post('/login', ['usuario' => 'caja', 'password' => '9999'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['usuario' => 'Usuario o contraseña/PIN incorrectos.']);

        $this->assertGuest();
    }

    public function test_los_campos_son_obligatorios_con_mensajes_en_espanol(): void
    {
        $this->post('/login', [])->assertSessionHasErrors([
            'usuario' => 'Escribe tu usuario.',
            'password' => 'Escribe tu contraseña o PIN.',
        ]);
    }

    public function test_un_usuario_inactivo_no_puede_entrar(): void
    {
        User::where('usuario', 'caja')->update(['activo' => false]);

        $this->post('/login', ['usuario' => 'caja', 'password' => '1234'])->assertSessionHasErrors('usuario');

        $this->assertGuest();
    }

    public function test_el_staff_de_una_empresa_inactiva_no_puede_entrar_pero_el_superadmin_si(): void
    {
        Empresa::query()->update(['activo' => false]);

        $this->post('/login', ['usuario' => 'admin', 'password' => 'admin1234'])->assertSessionHasErrors('usuario');
        $this->assertGuest();

        $this->post('/login', ['usuario' => 'superadmin', 'password' => 'super1234'])->assertRedirect('/admin/dashboard');
    }

    public function test_bloquea_despues_de_cinco_intentos_fallidos(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->post('/login', ['usuario' => 'caja', 'password' => '0000']);
        }

        // Ni siquiera la clave correcta entra mientras dura el bloqueo.
        $this->post('/login', ['usuario' => 'CAJA', 'password' => '1234'])->assertSessionHasErrors('usuario');

        $this->assertGuest();
        $this->assertStringStartsWith('Demasiados intentos.', session('errors')->first('usuario'));

        $this->travel(61)->seconds();

        $this->post('/login', ['usuario' => 'caja', 'password' => '1234'])->assertRedirect('/caja');
    }

    public function test_mantener_sesion_crea_la_cookie_de_recuerdo(): void
    {
        $this->post('/login', ['usuario' => 'caja', 'password' => '1234', 'recordar' => '1'])
            ->assertCookie(auth()->guard()->getRecallerName());
    }

    public function test_quien_ya_inicio_sesion_no_ve_el_acceso(): void
    {
        $this->actingAs(User::where('usuario', 'puesto1')->first());

        $this->get('/login')->assertRedirect('/puesto');
        $this->get('/')->assertRedirect('/puesto');
    }

    public function test_la_raiz_lleva_al_acceso_a_los_visitantes(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_cerrar_sesion_vuelve_al_acceso_de_su_iglesia(): void
    {
        $this->actingAs(User::where('usuario', 'caja')->first());

        $this->post('/logout')->assertRedirect('/login?empresa=purisima');

        $this->assertGuest();
        $this->get('/caja')->assertRedirect('/login');
    }

    public function test_no_se_puede_cerrar_sesion_por_get(): void
    {
        $this->get('/logout')->assertStatus(405);
    }
}
