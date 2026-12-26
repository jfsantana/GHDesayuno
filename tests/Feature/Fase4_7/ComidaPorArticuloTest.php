<?php

namespace Tests\Feature\Fase4_7;

use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\Derecho;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\TipoComida;
use App\Models\User;
use App\Support\Derechos\Sincronizador;
use App\Support\Entregas\Entrega;
use App\Support\Icg\IcgFalso;
use App\Support\Tableros\Tablero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 4.7 · La comida sale del artículo del ICG (régimen 2660 → DES, consumo 2173 → DES-AD). Datos inventados. */
class ComidaPorArticuloTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
        // Otro costo para el adicional, para ver a qué comida fue cada desayuno.
        Producto::where('codigo', 'DES-AD')->update(['costo_base_usd' => 8.00]);
        // Fase 4.8: la comida de cena necesita el horario de la cena.
        TipoComida::de('CENA')->update(['activo' => true]);
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    /** 2 adultos del 9 al 13 con régimen DI (2 por día desde el 10) y 1 adicional cargado el 10. */
    private function ticket(): Tarjeta
    {
        return $this->ticketHabitacion('3001', '2026-12-09', '2026-12-13', pax: 2, adicionales: ['2026-12-10' => 1], checkinEn: '2026-12-09 07:00:00');
    }

    private function entregar(Tarjeta $ticket, int $cantidad)
    {
        return app(Entrega::class)->entregar($ticket->codigo, $cantidad, (string) Str::uuid(), $this->usuario('cajero'));
    }

    private function comidaDe(string $codigo): int
    {
        return Producto::vigentes()->where('codigo', $codigo)->value('id');
    }

    public function test_p4_7_01_cada_desayuno_queda_con_la_comida_de_su_articulo_y_el_ticket_tiene_una_linea_por_comida(): void
    {
        $ticket = $this->ticket();

        $this->assertSame($this->comidaDe('DES'), Derecho::where('origen', Derecho::REGIMEN)->where('cantidad', '>', 0)->value('producto_id'));
        $this->assertSame('2660', Derecho::where('origen', Derecho::REGIMEN)->value('articulo_icg'));
        $this->assertSame($this->comidaDe('DES-AD'), Derecho::where('origen', Derecho::ADICIONAL)->sole()->producto_id);
        $this->assertSame(['DES', 'DES-AD'], $ticket->lineas()->with('producto')->orderBy('id')->get()->pluck('producto.codigo')->all());
    }

    public function test_p4_7_02_la_caja_gasta_primero_el_regimen_y_despues_el_adicional(): void
    {
        $ticket = $this->ticket();

        $r = $this->entregar($ticket, 3);
        $this->assertTrue($r->aceptada());
        $this->assertStringContainsString('2 × Desayuno, 1 × Desayuno adicional', $r->mensaje);

        $this->assertSame(2, Consumo::where('producto_id', $this->comidaDe('DES'))->where('costo_usd', '9.00')->count());
        $this->assertSame(1, Consumo::where('producto_id', $this->comidaDe('DES-AD'))->where('costo_usd', '8.00')->count());
        $this->assertSame([2, 1], $ticket->lineas()->orderBy('id')->pluck('consumidos')->all());
    }

    public function test_p4_7_03_el_adicional_no_usado_se_gasta_otro_dia_despues_del_regimen(): void
    {
        $ticket = $this->ticket();
        $this->entregar($ticket, 2);   // el 11: solo régimen

        $this->travelTo('2026-12-12 08:00:00');
        $this->entregar($ticket, 1);   // el 12: régimen
        $this->entregar($ticket, 2);   // el 12: 1 régimen + 1 adicional

        $this->assertSame(4, Consumo::where('producto_id', $this->comidaDe('DES'))->count());
        $this->assertSame(1, Consumo::where('producto_id', $this->comidaDe('DES-AD'))->count());
        $this->assertFalse($this->entregar($ticket, 1)->aceptada());
    }

    public function test_p4_7_04_sin_comida_para_el_articulo_no_hay_desayunos_ni_ticket_y_el_tablero_avisa(): void
    {
        Producto::where('codigo', 'DES')->update(['activo' => false]);
        $this->icg->agregarReserva('3002', '2026-12-09', '2026-12-13', lineas: [
            IcgFalso::linea(entrada: '2026-12-09', salida: '2026-12-13', habitacion: 102, checkinEn: '2026-12-09 07:00:00'),
        ]);
        $this->icg->agregarNoches('3002', '2026-12-09', '2026-12-13');
        $this->icg->agregarAdicional('3002', '2026-12-10', 2, articulo: '1712', descripcion: 'DESAYUNO AMERICANO');
        app(Sincronizador::class)->releer('3002');

        $this->assertSame(0, (int) Derecho::sum('cantidad'));
        $this->assertTrue(Derecho::where('origen', Derecho::REGIMEN)->where('sin_comida', true)->exists());
        $this->assertSame(0, Derecho::where('origen', Derecho::ADICIONAL)->count());
        $this->assertSame(0, Tarjeta::count());

        $alerta = (new Tablero(Periodo::actual(Hotel::actual())))->alertas()['sinComida']->sole();
        $this->assertSame('2660', $alerta->articulo_icg);
        $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores'))->assertOk()
            ->assertSee('Regímenes sin su comida')->assertSee('artículo del ICG 2660');
    }

    public function test_p4_7_05_la_contingencia_tambien_va_a_la_comida_de_su_articulo_y_al_rechazar_libera_cada_linea(): void
    {
        $ticket = $this->ticket();
        $this->actingAs($this->usuario('restaurante'))->post(route('restaurante.contingencia.store'), ['lineas' => [
            ['fecha' => '2026-12-10', 'hora' => '08:00', 'codigo' => $ticket->codigo, 'cantidad' => 3],
        ]])->assertSessionHasNoErrors();

        $contingencia = Contingencia::sole();
        $this->assertSame(2, $contingencia->consumos()->where('producto_id', $this->comidaDe('DES'))->count());
        $this->assertSame(1, $contingencia->consumos()->where('producto_id', $this->comidaDe('DES-AD'))->count());

        $this->actingAs($this->usuario('admin'))->post(route('admin.contingencia.rechazar', $contingencia))->assertSessionHasNoErrors();
        $this->assertSame([0, 0], $ticket->lineas()->orderBy('id')->pluck('consumidos')->all());
    }

    public function test_p4_7_06_buscador_de_articulos_del_icg(): void
    {
        $admin = $this->actingAs($this->usuario('admin'));
        $admin->getJson(route('admin.comidas.articulos', ['buscar' => 'd']))->assertOk()->assertExactJson(['articulos' => []]);

        $r = $admin->getJson(route('admin.comidas.articulos', ['buscar' => 'desayuno']))->assertOk()->json('articulos');
        $this->assertSame(['2660', '2173'], array_column($r, 'codigo'));
        $this->assertSame('2660 · Desayuno Inc (régimen con desayuno)', $r[0]['etiqueta']);

        $this->icg->simularCaida();
        $admin->getJson(route('admin.comidas.articulos', ['buscar' => 'desayuno']))->assertStatus(503)->assertJsonPath('mensaje', 'El ICG no responde: no se pueden buscar artículos ahora.');

        foreach (['cajero', 'recepcion', 'gerente', 'financiero', 'restaurante'] as $usuario) {
            $this->actingAs($this->usuario($usuario))->getJson(route('admin.comidas.articulos', ['buscar' => 'desayuno']))->assertForbidden();
        }
    }

    public function test_p4_7_07_la_comida_exige_un_articulo_del_icg_existente_y_sin_otra_comida(): void
    {
        $datos = ['codigo' => 'CENA', 'tipo' => Producto::CENA, 'nombre' => 'Cena', 'precio_venta_usd' => '15', 'costo_base_usd' => '10', 'activo' => 1];
        $admin = $this->actingAs($this->usuario('admin'));

        $admin->post(route('admin.comidas.store'), $datos)->assertSessionHasErrors(['codigo_icg' => 'Elige el artículo del ICG de esta comida.']);
        $admin->post(route('admin.comidas.store'), $datos + ['codigo_icg' => '4444'])->assertSessionHasErrors('codigo_icg');
        $admin->post(route('admin.comidas.store'), $datos + ['codigo_icg' => '2173'])
            // Fase 4.8: 2173 es de consumo y ya está en una comida (de otro tipo): no puede ir en una cena.
            ->assertSessionHasErrors(['codigo_icg' => 'El artículo 2173 ya es de la comida "Desayuno adicional": un artículo de consumo va en una sola comida.']);

        $this->icg->agregarArticulo('3001', 'CENA BUFFET');
        $admin->post(route('admin.comidas.store'), $datos + ['codigo_icg' => '3001'])->assertSessionHasNoErrors();
        $this->assertSame('CENA BUFFET', Producto::where('codigo', 'CENA')->value('descripcion_icg'));
        $admin->get(route('admin.comidas.index'))->assertSee('3001 · CENA BUFFET');
    }

    public function test_p4_7_08_con_el_icg_caido_no_se_crea_ni_se_cambia_el_articulo_pero_si_lo_demas(): void
    {
        $this->icg->simularCaida();
        $admin = $this->actingAs($this->usuario('admin'));
        $this->icg->agregarArticulo('3001', 'CENA BUFFET');

        $admin->post(route('admin.comidas.store'), ['codigo' => 'CENA', 'tipo' => Producto::CENA, 'nombre' => 'Cena', 'codigo_icg' => '3001', 'precio_venta_usd' => '15', 'costo_base_usd' => '10', 'activo' => 1])
            ->assertSessionHasErrors(['codigo_icg' => 'El ICG no responde: no se puede crear la comida ni cambiar su artículo hasta que vuelva. Lo demás de una comida sí se puede editar.']);

        $des = Producto::vigentes()->where('codigo', 'DES')->firstOrFail();
        $base = ['tipo' => $des->tipo, 'precio_venta_usd' => '12', 'costo_base_usd' => '9', 'activo' => 1];
        $admin->put(route('admin.comidas.update', $des), $base + ['nombre' => 'Desayuno incluido', 'codigo_icg' => '3001'])->assertSessionHasErrors('codigo_icg');
        $admin->put(route('admin.comidas.update', $des), $base + ['nombre' => 'Desayuno incluido', 'codigo_icg' => '2660'])->assertSessionHasNoErrors();
        $this->assertSame('Desayuno incluido', $des->fresh()->nombre);
    }

    public function test_p4_7_09_el_hotel_ya_no_tiene_articulos_de_desayuno(): void
    {
        $this->assertArrayNotHasKey('articulos_desayuno', Hotel::actual()->getAttributes());
        $this->actingAs($this->usuario('admin'))->get(route('admin.hotel.edit'))->assertOk()
            ->assertDontSee('Artículos de desayuno adicional')->assertSee('se elige en Administración → Comidas');
    }
}
