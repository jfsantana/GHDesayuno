<?php

namespace Tests\Feature\Fase1_2;

use App\Models\Auditoria;
use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const CLAVE = 'clave-solo-para-pruebas';

    /** Pantalla principal esperada de cada usuario del seeder (SPEC §1). */
    private const INICIO = [
        'jsantana' => 'admin.panel',
        'admin' => 'admin.panel',
        'gerente' => 'gerente.indicadores',
        'recepcion' => 'recepcion.tarjetas.index',
        'cajero' => 'caja.escaner',
        'restaurante' => 'restaurante.tablero',
    ];

    /** Rutas propias de cada rol (sin admin_all, que entra a todas). */
    private const RUTAS_POR_ROL = [
        User::ADMIN_HOTEL => ['admin.panel', 'admin.usuarios.index', 'admin.usuarios.create'],
        User::GERENTE_HOTEL => ['gerente.indicadores'],
        User::RECEPCIONISTA => ['recepcion.tarjetas.index'],
        User::CAJERO_RESTAURANTE => ['caja.escaner'],
        User::ADMIN_RESTAURANTE => ['restaurante.tablero'],
    ];

    private function entrar(string $usuario, string $clave = self::CLAVE)
    {
        return $this->post('/login', ['usuario' => $usuario, 'password' => $clave]);
    }

    public function test_p1_2_01_cada_rol_entra_y_cae_en_su_pantalla(): void
    {
        foreach (self::INICIO as $usuario => $ruta) {
            $this->entrar($usuario)->assertRedirect(route($ruta));
            $this->get(route($ruta))->assertOk();
            $this->post('/logout');
        }
    }

    public function test_p1_2_02_cinco_intentos_fallidos_bloquean_al_usuario(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->entrar('recepcion', 'clave-errada')->assertSessionHasErrors('usuario');
        }

        // El sexto, con la clave correcta, también se rechaza.
        $this->entrar('recepcion')->assertSessionHasErrors(['usuario' => 'Este usuario está bloqueado por demasiados intentos fallidos. Espera 15 minutos o pide ayuda al administrador.']);
        $this->assertGuest();

        // Pasado el bloqueo, vuelve a entrar.
        $this->travel(16)->minutes();
        $this->entrar('recepcion')->assertRedirect(route('recepcion.tarjetas.index'));
    }

    public function test_p1_2_03_usuario_desactivado_no_entra(): void
    {
        User::where('usuario', 'recepcion')->update(['activo' => false]);

        $this->entrar('recepcion')->assertSessionHasErrors(['usuario' => 'Usuario o contraseña incorrectos.']);
        $this->assertGuest();
    }

    public function test_p1_2_03_usuario_de_restaurante_desactivado_no_entra(): void
    {
        Restaurante::whereKey(User::where('usuario', 'cajero')->value('restaurante_id'))->update(['activo' => false]);

        $this->entrar('cajero')->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_p1_2_03_al_desactivarlo_con_la_sesion_abierta_lo_saca(): void
    {
        $recepcion = User::where('usuario', 'recepcion')->first();
        $this->actingAs($recepcion);
        $recepcion->update(['activo' => false]);

        $this->get(route('recepcion.tarjetas.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_p1_2_04_cada_rol_recibe_403_en_las_rutas_de_los_otros(): void
    {
        foreach (self::RUTAS_POR_ROL as $rol => $propias) {
            $usuario = User::where('rol', $rol)->first();

            foreach (self::RUTAS_POR_ROL as $otroRol => $rutas) {
                if ($otroRol === $rol) {
                    continue;
                }

                foreach ($rutas as $ruta) {
                    $this->actingAs($usuario)->get(route($ruta))->assertForbidden();
                }
            }
        }
    }

    public function test_p1_2_05_los_roles_de_restaurante_no_entran_a_pantallas_del_hotel(): void
    {
        foreach ([User::CAJERO_RESTAURANTE, User::ADMIN_RESTAURANTE] as $rol) {
            $usuario = User::where('rol', $rol)->first();

            foreach (['admin.usuarios.index', 'recepcion.tarjetas.index', 'gerente.indicadores'] as $ruta) {
                $this->actingAs($usuario)->get(route($ruta))->assertForbidden();
            }
        }
    }

    public function test_p1_2_06_la_sesion_inactiva_pide_entrar_de_nuevo(): void
    {
        // Como en el servidor: sesiones en la base y cada petición arranca sin nada en memoria.
        config(['session.driver' => 'database']);
        $this->app['session']->forgetDrivers();
        $minutos = (int) config('session.lifetime'); // SESSION_LIFETIME

        $this->entrar('recepcion');
        $cookie = [$this->app['session']->getName() => $this->app['session']->getId()];

        $pedir = function () use ($cookie) {
            $this->app['session']->forgetDrivers();
            $this->app->forgetInstance('session.store');
            $this->app['auth']->forgetGuards();
            $this->app->forgetInstance('auth.driver');

            return $this->withCookies($cookie)->get(route('recepcion.tarjetas.index'));
        };

        // Dentro del tiempo sigue adentro.
        $this->travel($minutos - 1)->minutes();
        $pedir()->assertOk();

        // Pasado el tiempo sin actividad, vuelve al acceso.
        $this->travel($minutos + 1)->minutes();
        $pedir()->assertRedirect(route('login'));
    }

    public function test_p1_2_07_entrada_falla_y_salida_quedan_en_la_auditoria(): void
    {
        $this->entrar('recepcion', 'clave-errada');
        $this->entrar('recepcion');
        $this->post('/logout');

        $id = User::where('usuario', 'recepcion')->value('id');

        foreach (['LOGIN_FALLIDO', 'LOGIN', 'LOGOUT'] as $accion) {
            $fila = Auditoria::where('accion', $accion)->where('entidad_id', $id)->latest('id')->first();
            $this->assertNotNull($fila, "Falta {$accion} en la auditoría");
            $this->assertNotNull($fila->momento);
            $this->assertSame('127.0.0.1', $fila->ip);
        }

        $this->assertSame($id, Auditoria::where('accion', 'LOGIN')->latest('id')->value('usuario_id'));
        $this->assertStringNotContainsString('clave-errada', Auditoria::all()->toJson());
    }

    public function test_p1_2_07_el_bloqueo_queda_en_la_auditoria(): void
    {
        foreach (range(1, 6) as $intento) {
            $this->entrar('recepcion', 'clave-errada');
        }

        $this->assertTrue(Auditoria::where('accion', 'LOGIN_BLOQUEADO')->exists());
    }

    public function test_p1_2_10_admin_all_entra_a_las_pantallas_de_todos_los_roles(): void
    {
        $soporte = User::where('usuario', 'jsantana')->first();

        foreach (self::RUTAS_POR_ROL as $rutas) {
            foreach ($rutas as $ruta) {
                $this->actingAs($soporte)->get(route($ruta))->assertOk();
            }
        }
    }

    public function test_cada_rol_ve_solo_su_menu(): void
    {
        $this->actingAs(User::where('usuario', 'recepcion')->first())
            ->get(route('recepcion.tarjetas.index'))
            ->assertSee('Buscar ticket')->assertDontSee('Emitir tarjeta')
            ->assertDontSee('Usuarios')
            ->assertDontSee('Escáner');
    }
}
