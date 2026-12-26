<?php

namespace Tests\Feature\Fase4_4;

use App\Models\Beneficiario;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Recepción no ve ni edita beneficiarios trabajadores (solo el gerente). Datos inventados. */
class BeneficiariosTrabajadorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function crearBeneficiarios(): array
    {
        $recepcion = $this->usuario('recepcion');

        return [
            Beneficiario::create(['nombre' => 'Trabajadora Prueba', 'tipo' => Beneficiario::TRABAJADOR, 'activo' => true, 'creado_por' => $recepcion->id]),
            Beneficiario::create(['nombre' => 'Externo Prueba', 'tipo' => Beneficiario::EXTERNO, 'activo' => true, 'creado_por' => $recepcion->id]),
        ];
    }

    public function test_p4_4_30_recepcion_no_ve_trabajadores_en_la_lista_de_beneficiarios(): void
    {
        $this->crearBeneficiarios();

        $this->actingAs($this->usuario('recepcion'))->get(route('recepcion.beneficiarios.index'))->assertOk()
            ->assertSee('Externo Prueba')->assertDontSee('Trabajadora Prueba');

        $this->actingAs($this->usuario('recepcion'))->get(route('recepcion.beneficiarios.index', ['tipo' => 'TRABAJADOR']))
            ->assertSessionHasErrors('tipo');

        $this->actingAs($this->usuario('gerente'))->get(route('gerente.beneficiarios.index'))->assertOk()
            ->assertSee('Externo Prueba')->assertSee('Trabajadora Prueba');
    }

    public function test_p4_4_31_recepcion_no_edita_ni_crea_trabajadores(): void
    {
        [$trabajador, $externo] = $this->crearBeneficiarios();
        $recepcion = $this->usuario('recepcion');

        $this->actingAs($recepcion)->get(route('recepcion.beneficiarios.edit', $trabajador))->assertNotFound();
        $this->actingAs($recepcion)->put(route('recepcion.beneficiarios.update', $trabajador), ['nombre' => 'Cambiado Nombre', 'tipo' => 'TRABAJADOR'])->assertNotFound();
        $this->assertSame('Trabajadora Prueba', $trabajador->fresh()->nombre);

        // Un externo no se puede convertir en trabajador, ni crear uno nuevo de ese tipo.
        $this->actingAs($recepcion)->put(route('recepcion.beneficiarios.update', $externo), ['nombre' => 'Externo Prueba', 'tipo' => 'TRABAJADOR'])->assertSessionHasErrors('tipo');
        $this->actingAs($recepcion)->post(route('recepcion.beneficiarios.store'), ['nombre' => 'Nuevo Trabajador', 'tipo' => 'TRABAJADOR'])->assertSessionHasErrors('tipo');
        $this->actingAs($recepcion)->post(route('recepcion.beneficiarios.store'), ['nombre' => 'Nuevo Externo', 'tipo' => 'EXTERNO'])->assertSessionHasNoErrors();

        // El gerente sí edita trabajadores.
        $this->actingAs($this->usuario('gerente'))->put(route('gerente.beneficiarios.update', $trabajador), ['nombre' => 'Trabajadora Editada', 'tipo' => 'TRABAJADOR', 'activo' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Trabajadora Editada', $trabajador->fresh()->nombre);
    }

    public function test_p4_4_32_recepcion_no_usa_trabajadores_en_tickets_ni_en_busquedas(): void
    {
        [$trabajador] = $this->crearBeneficiarios();
        $recepcion = $this->usuario('recepcion');

        $this->actingAs($recepcion)->get(route('recepcion.manuales.create'))->assertOk()->assertDontSee('Trabajadora Prueba');
        $this->actingAs($recepcion)->get(route('recepcion.manuales.index'))->assertOk()->assertDontSee('Trabajadora Prueba');

        $this->actingAs($recepcion)->post(route('recepcion.manuales.store'), [
            'tipo' => Tarjeta::CORTESIA, 'beneficiario_id' => $trabajador->id, 'modo_cantidad' => Tarjeta::POR_DIA, 'cantidad' => 1,
            'desde' => now()->toDateString(), 'hasta' => now()->toDateString(), 'observacion' => 'Intento con trabajador', 'canales' => ['IMPRESO'],
        ])->assertNotFound();
    }
}
