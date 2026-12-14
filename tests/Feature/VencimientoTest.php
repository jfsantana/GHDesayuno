<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VencimientoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function evento(): Evento
    {
        return Evento::first();
    }

    private function datos(array $extra = []): array
    {
        return ['nombre' => 'Bazar Navideño 2026', 'fecha_evento' => '2026-12-13', 'tasa_cambio' => '40', ...$extra];
    }

    private function tarjeta(string $estado): Tarjeta
    {
        $tarjeta = Tarjeta::create([
            'codigo' => 'ABC234',
            'evento_id' => $this->evento()->id,
            'estado' => $estado,
            'nombre_cliente' => 'María Rojas',
        ]);
        $producto = $this->evento()->productos()->first();
        $tarjeta->ventaItems()->create(['producto_id' => $producto->id, 'cantidad_comprada' => 2, 'precio_unitario' => 2]);

        return $tarjeta;
    }

    public function test_la_aplicacion_trabaja_en_hora_local(): void
    {
        $this->assertSame('America/Caracas', config('app.timezone'));
        $this->assertSame('-04:00', now()->format('P'));
    }

    public function test_vence_justo_despues_de_la_fecha_y_hora_indicadas(): void
    {
        $evento = $this->evento();
        $this->assertFalse($evento->estaVencido(), 'Sin fecha no vence.');

        $evento->update(['fecha_vencimiento' => '2026-12-13T20:00']);

        $this->travelTo(Carbon::parse('2026-12-13 19:59:59'));
        $this->assertFalse($evento->fresh()->estaVencido());

        $this->travelTo(Carbon::parse('2026-12-13 20:00:00'));
        $this->assertFalse($evento->fresh()->estaVencido());

        $this->travelTo(Carbon::parse('2026-12-13 20:00:01'));
        $this->assertTrue($evento->fresh()->estaVencido());

        // 20:00 en Caracas son las 00:00 UTC del día siguiente.
        $this->travelTo(Carbon::parse('2026-12-13 23:59:00', 'UTC'));
        $this->assertFalse($evento->fresh()->estaVencido());
    }

    public function test_el_admin_guarda_edita_y_quita_el_vencimiento(): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first());
        $id = $this->evento()->id;

        $this->get("/admin/eventos/$id/edit")->assertSee('type="datetime-local"', false)->assertSee('dejan de ser válidas');
        $this->get('/admin/eventos/create')->assertSee('name="fecha_vencimiento"', false);

        $this->put("/admin/eventos/$id", $this->datos(['fecha_vencimiento' => '2026-12-14T18:30']))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14 18:30:00', $this->evento()->fecha_vencimiento->format('Y-m-d H:i:s'));
        $this->get("/admin/eventos/$id/edit")->assertSee('value="2026-12-14T18:30"', false);

        $this->put("/admin/eventos/$id", $this->datos(['fecha_vencimiento' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->evento()->fecha_vencimiento);

        $this->post('/admin/eventos', $this->datos(['nombre' => 'Nuevo', 'fecha_vencimiento' => '2026-12-13T23:59:00']))->assertSessionHasNoErrors();
        $this->assertNotNull(Evento::where('nombre', 'Nuevo')->first()->fecha_vencimiento);
    }

    public static function vencimientosInvalidos(): array
    {
        return [
            'antes del día del evento' => ['2026-12-12T23:59', 'El vencimiento no puede ser anterior al día del evento.'],
            'sin hora' => ['2026-12-14', 'Escribe una fecha y hora de vencimiento válidas.'],
            'texto' => ['mañana', 'Escribe una fecha y hora de vencimiento válidas.'],
        ];
    }

    #[DataProvider('vencimientosInvalidos')]
    public function test_rechaza_vencimientos_invalidos(string $valor, string $mensaje): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first())
            ->put('/admin/eventos/'.$this->evento()->id, $this->datos(['fecha_vencimiento' => $valor]))
            ->assertSessionHasErrors(['fecha_vencimiento' => $mensaje]);

        $this->assertNull($this->evento()->fecha_vencimiento);
    }

    public function test_el_listado_marca_los_eventos_vencidos(): void
    {
        $this->evento()->update(['fecha_vencimiento' => '2026-12-13 20:00']);
        $this->actingAs(User::where('usuario', 'admin')->first());

        $this->travelTo(Carbon::parse('2026-12-13 10:00'));
        $this->get('/admin/eventos')->assertSee('Vence: 13/12/2026 20:00')->assertDontSee('Vencido');

        $this->travelTo(Carbon::parse('2026-12-14 10:00'));
        $this->get('/admin/eventos')->assertSee('Venció: 13/12/2026 20:00')->assertSee('Vencido');
    }

    public static function estados(): array
    {
        return [['virgen'], ['activa'], ['completada'], ['anulada']];
    }

    #[DataProvider('estados')]
    public function test_la_consulta_publica_invalida_cualquier_tarjeta_vencida(string $estado): void
    {
        $this->tarjeta($estado);
        $this->evento()->update(['fecha_vencimiento' => now()->subMinute()]);

        $this->get('/t/ABC234')
            ->assertOk()
            ->assertSee(['Código no válido', 'Evento finalizado', 'Esta tarjeta pertenece a un evento vencido y ya no es válida.'])
            ->assertDontSee(['María Rojas', 'Retirado', 'Retira en', 'Porción de torta', 'Acércate a la caja para cargar tu pedido', 'Si pierdes tu tarjeta', 'Actualizar'])
            ->assertDontSee('data-en-vivo', false);
    }

    public function test_antes_de_vencer_la_tarjeta_sigue_funcionando(): void
    {
        $this->tarjeta('activa');
        $this->evento()->update(['fecha_vencimiento' => now()->addMinute()]);

        $this->get('/t/ABC234')->assertSee('Retira en')->assertSee('data-en-vivo', false)->assertDontSee('Evento finalizado');

        // La página abierta deja de ofrecer el retiro en cuanto vence.
        $this->travel(2)->minutes();
        $this->get('/t/ABC234')->assertOk()->assertSee('Evento finalizado')->assertDontSee('Retira en');
    }
}
