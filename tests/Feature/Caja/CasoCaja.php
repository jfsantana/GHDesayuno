<?php

namespace Tests\Feature\Caja;

use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class CasoCaja extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected Evento $evento;

    /** Porción de torta, $ 2,00. */
    protected Producto $torta;

    /** Boleto de tómbola, $ 1,00. */
    protected Producto $boleto;

    protected User $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evento = Evento::first();
        $this->torta = Producto::where('nombre', 'Porción de torta')->first();
        $this->boleto = Producto::where('nombre', 'Boleto de tómbola')->first();
        $this->cajero = User::where('usuario', 'caja')->first();
        $this->actingAs($this->cajero);
    }

    protected function tarjeta(string $codigo = 'ABC234', string $estado = 'virgen', array $extra = [], ?Evento $evento = null): Tarjeta
    {
        return Tarjeta::create(['codigo' => $codigo, 'evento_id' => ($evento ?? $this->evento)->id, 'estado' => $estado, ...$extra]);
    }

    /** Pedido de 2 tortas y 1 boleto: $ 5,00. */
    protected function pedido(array $extra = []): array
    {
        return [
            'operacion' => (string) Str::uuid(),
            'codigo' => 'ABC234',
            'items' => [
                ['producto_id' => $this->torta->id, 'cantidad' => 2],
                ['producto_id' => $this->boleto->id, 'cantidad' => 1],
            ],
            'total' => '5.00',
            'tasa' => $this->evento->fresh()->tasa_cambio,
            'nombre_cliente' => 'María Rojas',
            'metodo_pago' => 'efectivo',
            'referencia' => null,
            ...$extra,
        ];
    }

    protected function procesar(array $extra = []): TestResponse
    {
        return $this->postJson('/caja/procesar', $this->pedido($extra));
    }

    protected function empresaAjena(): Evento
    {
        $empresa = Empresa::create(['nombre' => 'Parroquia San José', 'slug' => 'sanjose']);

        return $empresa->eventos()->create(['nombre' => 'Verbena ajena', 'fecha_evento' => '2027-03-19', 'activo' => true]);
    }

    protected function assertNadaRegistrado(): void
    {
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('venta_items', 0);
        $this->assertSame(0, Tarjeta::whereNotNull('activado_en')->count());
    }
}
