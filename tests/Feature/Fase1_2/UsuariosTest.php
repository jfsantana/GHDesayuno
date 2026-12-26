<?php

namespace Tests\Feature\Fase1_2;

use App\Models\Auditoria;
use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('usuario', 'admin')->first();
    }

    private function soporte(): User
    {
        return User::where('usuario', 'jsantana')->first();
    }

    public function test_p1_2_09_admin_hotel_no_ve_al_usuario_de_soporte(): void
    {
        $this->actingAs($this->admin())->get(route('admin.usuarios.index'))
            ->assertOk()
            ->assertSee('recepcion')
            ->assertDontSee('jsantana')
            ->assertDontSee('Soporte');
    }

    public function test_p1_2_09_admin_hotel_no_puede_editar_ni_desactivar_al_de_soporte(): void
    {
        $soporte = $this->soporte();

        $this->actingAs($this->admin())->get(route('admin.usuarios.edit', $soporte))->assertNotFound();
        $this->actingAs($this->admin())->put(route('admin.usuarios.update', $soporte), [
            'name' => 'X', 'usuario' => 'jsantana', 'rol' => User::RECEPCIONISTA, 'activo' => 0,
        ])->assertNotFound();

        $this->assertTrue($soporte->fresh()->activo);
        $this->assertSame(User::ADMIN_ALL, $soporte->fresh()->rol);
    }

    public function test_p1_2_09_nadie_puede_asignar_el_rol_de_soporte(): void
    {
        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Intruso', 'usuario' => 'intruso', 'rol' => User::ADMIN_ALL, 'password' => 'una-clave-larga9', 'activo' => 1,
        ])->assertSessionHasErrors('rol');

        $this->assertFalse(User::where('usuario', 'intruso')->exists());
    }

    public function test_p1_2_09_admin_hotel_crea_edita_y_desactiva_usuarios(): void
    {
        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'María Recepción', 'usuario' => 'Maria.Recepcion', 'rol' => User::RECEPCIONISTA,
            'password' => 'una-clave-larga9', 'activo' => 1,
        ])->assertRedirect(route('admin.usuarios.index'));

        $maria = User::where('usuario', 'maria.recepcion')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.usuarios.update', $maria), [
            'name' => 'María Recepción', 'usuario' => 'maria.recepcion', 'rol' => User::RECEPCIONISTA,
        ])->assertRedirect(route('admin.usuarios.index'));

        $this->assertFalse($maria->fresh()->activo);
    }

    public function test_usuario_de_restaurante_exige_restaurante_y_el_del_hotel_no_lo_admite(): void
    {
        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Caja', 'usuario' => 'caja2', 'rol' => User::CAJERO_RESTAURANTE, 'password' => 'una-clave-larga9',
        ])->assertSessionHasErrors(['restaurante_id' => 'Elige el restaurante de esta persona.']);

        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Recepción', 'usuario' => 'recep2', 'rol' => User::RECEPCIONISTA, 'password' => 'una-clave-larga9',
            'restaurante_id' => Restaurante::first()->id,
        ])->assertSessionHasErrors(['restaurante_id' => 'Solo el cajero y el administrativo de restaurante llevan restaurante.']);
    }

    public function test_p1_2_07_alta_y_cambio_de_rol_quedan_en_la_auditoria(): void
    {
        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Pedro', 'usuario' => 'pedro', 'rol' => User::RECEPCIONISTA, 'password' => 'una-clave-larga9', 'activo' => 1,
        ]);
        $pedro = User::where('usuario', 'pedro')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.usuarios.update', $pedro), [
            'name' => 'Pedro', 'usuario' => 'pedro', 'rol' => User::GERENTE_HOTEL, 'activo' => 1, 'password' => 'otra-clave-larga9',
        ]);

        $alta = Auditoria::where('accion', 'USUARIO_ALTA')->where('entidad_id', $pedro->id)->firstOrFail();
        $cambio = Auditoria::where('accion', 'USUARIO_CAMBIO_ROL')->where('entidad_id', $pedro->id)->firstOrFail();

        $this->assertSame($this->admin()->id, $alta->usuario_id);
        $this->assertSame('127.0.0.1', $alta->ip);
        $this->assertSame(User::RECEPCIONISTA, $cambio->antes['rol']);
        $this->assertSame(User::GERENTE_HOTEL, $cambio->despues['rol']);
        $this->assertSame('cambiada', $cambio->despues['clave']);
        $this->assertStringNotContainsString('$2y$', Auditoria::all()->toJson());
        $this->assertStringNotContainsString('clave-larga', Auditoria::all()->toJson());
    }

    public function test_la_lista_de_usuarios_se_pagina_y_conserva_los_filtros(): void
    {
        User::factory()->count(20)->rol(User::RECEPCIONISTA)->create();

        $this->actingAs($this->admin())->get(route('admin.usuarios.index', ['rol' => User::RECEPCIONISTA]))
            ->assertOk()
            ->assertSee('rol='.User::RECEPCIONISTA.'&amp;page=2', false);
    }

    public function test_nadie_cambia_su_propio_rol_ni_se_desactiva(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.usuarios.update', $admin), [
            'name' => $admin->name, 'usuario' => 'admin', 'rol' => User::RECEPCIONISTA,
        ])->assertRedirect(route('admin.usuarios.index'));

        $this->assertSame(User::ADMIN_HOTEL, $admin->fresh()->rol);
        $this->assertTrue($admin->fresh()->activo);
    }
}
