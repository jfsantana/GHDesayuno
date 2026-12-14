<?php

namespace Tests\Feature\Puesto;

use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Producto;
use App\Models\Puesto;
use App\Models\Tarjeta;
use App\Models\User;
use App\Models\VentaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class CasoPuesto extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected Evento $evento;

    /** Puesto 1 - Comida y Tortas (el del voluntario puesto1). */
    protected Puesto $comida;

    protected Producto $torta;

    protected Producto $hallaca;

    /** Se retira en el Puesto 3. */
    protected Producto $refresco;

    protected User $voluntario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evento = Evento::first();
        $this->voluntario = User::where('usuario', 'puesto1')->first();
        $this->comida = $this->voluntario->puesto;
        [$this->torta, $this->hallaca, $this->refresco] = collect(['Porción de torta', 'Hallaca navideña', 'Refresco'])
            ->map(fn (string $nombre) => Producto::where('nombre', $nombre)->first())->all();
        $this->actingAs($this->voluntario);
    }

    /** @param  array<int, array{Producto, int, 2?: int}>  $items  [producto, comprado, retirado] */
    protected function tarjeta(array $items = [], string $estado = 'activa', string $codigo = 'ABC234', ?Evento $evento = null): Tarjeta
    {
        $tarjeta = Tarjeta::create([
            'codigo' => $codigo, 'evento_id' => ($evento ?? $this->evento)->id,
            'estado' => $estado, 'nombre_cliente' => 'María Rojas',
        ]);

        foreach ($items as $item) {
            $tarjeta->ventaItems()->create([
                'producto_id' => $item[0]->id, 'cantidad_comprada' => $item[1],
                'cantidad_retirada' => $item[2] ?? 0, 'precio_unitario' => $item[0]->precio,
            ]);
        }

        return $tarjeta;
    }

    protected function item(Producto $producto, string $codigo = 'ABC234'): VentaItem
    {
        return VentaItem::where('tarjeta_codigo', $codigo)->where('producto_id', $producto->id)->firstOrFail();
    }

    protected function consultar(string $codigo = 'ABC234', ?int $puesto = null): TestResponse
    {
        return $this->getJson("/puesto/consultar/$codigo".($puesto ? "?puesto=$puesto" : ''));
    }

    protected function entregar(Producto $producto, int $cantidad, array $extra = []): TestResponse
    {
        $codigo = $extra['codigo'] ?? 'ABC234';

        return $this->postJson('/puesto/entregar', [
            'operacion' => (string) Str::uuid(),
            'codigo' => $codigo,
            'item_id' => $this->item($producto, $codigo)->id,
            'cantidad' => $cantidad,
            ...$extra,
        ]);
    }

    protected function eventoAjeno(): Evento
    {
        $empresa = Empresa::create(['nombre' => 'Parroquia San José', 'slug' => 'sanjose']);

        return $empresa->eventos()->create(['nombre' => 'Verbena ajena', 'fecha_evento' => '2027-03-19', 'activo' => true]);
    }

    protected function assertNadaEntregado(): void
    {
        $this->assertDatabaseCount('entregas_log', 0);
    }
}
