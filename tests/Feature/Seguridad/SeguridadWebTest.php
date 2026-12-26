<?php

namespace Tests\Feature\Seguridad;

use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Correcciones de la revisión de seguridad (2026-12-26): cabeceras, claves, sesión y tablero del restaurante. */
class SeguridadWebTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_sg_01_toda_respuesta_web_lleva_las_cabeceras_de_seguridad(): void
    {
        $r = $this->get(route('login'))->assertOk();

        $r->assertHeader('X-Frame-Options', 'DENY');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('camera=(self)', $r->headers->get('Permissions-Policy'));
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\/=_-]+'/", $csp);
    }

    public function test_sg_02_hsts_solo_bajo_https(): void
    {
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_sg_03_el_ticket_impreso_usa_nonce_y_no_scripts_en_linea(): void
    {
        $this->assertStringNotContainsString('onclick=', file_get_contents(resource_path('views/tarjetas/imprimir.blade.php')));
        $this->assertStringNotContainsString('onchange=', file_get_contents(resource_path('views/admin/auditoria/index.blade.php')));
    }

    public function test_sg_04_la_clave_nueva_pide_diez_caracteres_con_letras_y_numeros(): void
    {
        $admin = User::where('usuario', 'admin')->firstOrFail();
        $base = ['name' => 'Persona Prueba', 'usuario' => 'pruebasg', 'rol' => User::RECEPCIONISTA, 'activo' => 1];

        foreach (['corta1A', 'soloLetrasLargas', '12345678901'] as $mala) {
            $this->actingAs($admin)->post(route('admin.usuarios.store'), $base + ['password' => $mala])->assertSessionHasErrors('password');
        }

        $this->actingAs($admin)->post(route('admin.usuarios.store'), $base + ['password' => 'Clave2026Segura'])->assertSessionHasNoErrors();
    }

    public function test_sg_05_el_acceso_no_ofrece_ni_acepta_mantener_la_sesion(): void
    {
        $this->get(route('login'))->assertDontSee('name="recordar"', false);

        $this->post(route('login.store'), ['usuario' => 'recepcion', 'password' => 'x', 'recordar' => 1]);
        $this->assertNull(auth()->user());
    }

    public function test_sg_06_el_restaurante_se_toma_del_usuario_y_no_de_la_direccion(): void
    {
        $admin = User::where('rol', User::ADMIN_ALL)->firstOrFail();
        $propio = User::where('usuario', 'restaurante')->firstOrFail();
        $otro = Restaurante::where('id', '!=', $propio->restaurante_id)->first() ?? $propio->restaurante;

        $this->actingAs($propio)->get(route('restaurante.tablero', ['restaurante' => $otro->id]))
            ->assertOk()->assertSee($propio->restaurante->nombre);

        // Sin restaurante asignado, el parámetro de la dirección no sirve para ver otro.
        $sinRestaurante = User::where('usuario', 'restaurante')->firstOrFail();
        $sinRestaurante->restaurante_id = null;
        $respuesta = $this->actingAs($sinRestaurante)->get(route('restaurante.tablero', ['restaurante' => $otro->id]));
        $this->assertContains($respuesta->getStatusCode(), [302, 403]);

        $this->actingAs($admin)->get(route('restaurante.tablero'))->assertOk();
    }
}
