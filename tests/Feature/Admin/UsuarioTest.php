<?php

namespace Tests\Feature\Admin;

use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsuarioTest extends CasoAdmin
{
    private function datos(array $extra = []): array
    {
        return ['name' => 'María Rojas', 'usuario' => 'maria', 'rol' => 'caja', 'password' => '246810', 'activo' => '1', ...$extra];
    }

    /** Datos actuales de un usuario, tal como los enviaría el formulario de edición. */
    private function formulario(User $usuario, array $extra = []): array
    {
        return [
            'name' => $usuario->name, 'usuario' => $usuario->usuario, 'email' => $usuario->email,
            'rol' => $usuario->rol, 'puesto_id' => $usuario->puesto_id, 'password' => '', 'activo' => '1', ...$extra,
        ];
    }

    public function test_crea_un_usuario_sin_correo_que_puede_entrar(): void
    {
        $this->comoAdmin()->post('/admin/usuarios', $this->datos(['usuario' => ' Maria ', 'email' => '', 'empresa_id' => $this->ajena->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/usuarios');

        $maria = $this->usuario('maria');
        $this->assertSame($this->purisima->id, $maria->empresa_id);
        $this->assertNull($maria->email);
        $this->assertNull($maria->puesto_id);

        auth()->logout();
        $this->post('/login', ['usuario' => 'maria', 'password' => '246810'])->assertRedirect('/caja');
    }

    public function test_dos_usuarios_pueden_no_tener_correo(): void
    {
        $this->comoAdmin();

        $this->post('/admin/usuarios', $this->datos())->assertSessionHasNoErrors();
        $this->post('/admin/usuarios', $this->datos(['usuario' => 'pedro']))->assertSessionHasNoErrors();
    }

    public function test_el_rol_puesto_exige_un_puesto_del_evento_activo(): void
    {
        $this->comoAdmin();
        $viejo = $this->purisima->eventos()->create(['nombre' => 'Pasado', 'fecha_evento' => '2025-01-01'])
            ->puestos()->create(['nombre' => 'Puesto viejo']);

        $this->post('/admin/usuarios', $this->datos(['rol' => 'puesto']))
            ->assertSessionHasErrors(['puesto_id' => 'Elige el puesto donde va a despachar esta persona.']);

        foreach ([$this->puestoAjeno->id, $viejo->id] as $puestoId) {
            $this->post('/admin/usuarios', $this->datos(['rol' => 'puesto', 'puesto_id' => $puestoId]))
                ->assertSessionHasErrors(['puesto_id' => 'Elige un puesto del evento activo.']);
        }

        $this->assertDatabaseMissing('users', ['usuario' => 'maria']);

        $puesto = $this->evento->puestos()->first();
        $this->post('/admin/usuarios', $this->datos(['rol' => 'puesto', 'puesto_id' => $puesto->id]))->assertSessionHasNoErrors();
        $this->assertSame($puesto->id, $this->usuario('maria')->puesto_id);
    }

    public function test_cambiar_de_rol_quita_el_puesto(): void
    {
        $voluntario = $this->usuario('puesto1');

        $this->comoAdmin()->put("/admin/usuarios/{$voluntario->id}", $this->formulario($voluntario, ['rol' => 'caja']))
            ->assertSessionHasNoErrors();

        $this->assertNull($voluntario->fresh()->puesto_id);
    }

    public function test_cambia_el_pin_y_revoca_las_sesiones_abiertas(): void
    {
        $caja = $this->usuario('caja');
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'sesion-caja', 'user_id' => $caja->id, 'payload' => '', 'last_activity' => time()]);
        $token = $caja->remember_token;

        $this->comoAdmin()->put("/admin/usuarios/{$caja->id}", $this->formulario($caja, ['password' => '998877']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('998877', $caja->fresh()->password));
        $this->assertNotSame($token, $caja->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-caja']);
    }

    public function test_dejar_la_clave_vacia_la_conserva(): void
    {
        $caja = $this->usuario('caja');

        $this->comoAdmin()->put("/admin/usuarios/{$caja->id}", $this->formulario($caja, ['name' => 'Otro nombre']))
            ->assertSessionHasNoErrors();

        $this->assertSame($caja->password, $caja->fresh()->password);
        $this->assertSame('Otro nombre', $caja->fresh()->name);
    }

    public function test_exige_claves_mas_largas_a_los_administradores(): void
    {
        $this->comoAdmin();
        $caja = $this->usuario('caja');

        $this->post('/admin/usuarios', $this->datos(['password' => '123']))->assertSessionHasErrors('password');
        $this->post('/admin/usuarios', $this->datos(['rol' => 'admin', 'password' => '1234567']))->assertSessionHasErrors('password');

        // Ascender a administrador obliga a poner una clave nueva.
        $this->put("/admin/usuarios/{$caja->id}", $this->formulario($caja, ['rol' => 'admin']))->assertSessionHasErrors('password');
        $this->put("/admin/usuarios/{$caja->id}", $this->formulario($caja, ['rol' => 'admin', 'password' => 'clave-larga-9']))->assertSessionHasNoErrors();
    }

    public function test_no_permite_crear_superadmin_ni_repetir_usuario(): void
    {
        $this->comoAdmin();

        $this->post('/admin/usuarios', $this->datos(['rol' => 'superadmin', 'password' => 'clave-larga-9']))->assertSessionHasErrors('rol');
        $this->post('/admin/usuarios', $this->datos(['usuario' => 'CAJA']))->assertSessionHasErrors(['usuario' => 'Ese valor de usuario ya está en uso.']);
        $this->post('/admin/usuarios', $this->datos(['usuario' => 'con espacio']))->assertSessionHasErrors('usuario');
    }

    public function test_el_superadmin_no_aparece_ni_se_puede_editar(): void
    {
        $superadmin = $this->usuario('superadmin');
        $this->comoAdmin();

        $this->get('/admin/usuarios')->assertDontSee('Super Administrador');
        $this->get("/admin/usuarios/{$superadmin->id}/edit")->assertNotFound();
        $this->put("/admin/usuarios/{$superadmin->id}", $this->datos())->assertNotFound();
        $this->delete("/admin/usuarios/{$superadmin->id}")->assertNotFound();
    }

    public function test_nadie_se_quita_el_rol_ni_se_desactiva_ni_se_elimina(): void
    {
        $admin = $this->usuario('admin');
        $this->comoAdmin();

        // El formulario propio no envía rol ni activo; un envío manipulado se ignora.
        $this->put("/admin/usuarios/{$admin->id}", ['name' => 'Yo', 'usuario' => 'admin', 'rol' => 'caja', 'activo' => '0'])
            ->assertSessionHasNoErrors();
        $this->put("/admin/usuarios/{$admin->id}", ['name' => 'Yo', 'usuario' => 'admin'])->assertSessionHasNoErrors();

        $this->assertSame('admin', $admin->fresh()->rol);
        $this->assertTrue($admin->fresh()->activo);

        $this->delete("/admin/usuarios/{$admin->id}")->assertSessionHas('aviso');
        $this->assertModelExists($admin);
    }

    public function test_solo_elimina_usuarios_sin_movimientos(): void
    {
        $caja = $this->usuario('caja');
        Tarjeta::create(['codigo' => 'ABC234', 'evento_id' => $this->evento->id, 'estado' => 'activa', 'activado_por' => $caja->id]);
        $this->comoAdmin();

        $this->delete("/admin/usuarios/{$caja->id}")->assertSessionHas('aviso');
        $this->assertModelExists($caja);

        $voluntario = $this->usuario('puesto1');
        $this->delete("/admin/usuarios/{$voluntario->id}")->assertSessionHas('exito');
        $this->assertModelMissing($voluntario);
    }

    public function test_permite_editar_a_quien_tiene_un_puesto_de_un_evento_anterior(): void
    {
        $voluntario = $this->usuario('puesto1');
        $this->evento->update(['activo' => false]);
        $this->comoAdmin();

        $this->get('/admin/usuarios')->assertSee('Sin puesto en el evento activo');
        $this->get("/admin/usuarios/{$voluntario->id}/edit")->assertOk()->assertSee('(de otro evento)');
        $this->put("/admin/usuarios/{$voluntario->id}", $this->formulario($voluntario, ['password' => '556677']))->assertSessionHasNoErrors();
    }
}
