<?php

namespace Tests\Feature\Puesto;

use App\Models\EntregaLog;
use App\Models\Evento;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class DespachoTest extends CasoPuesto
{
    private const FALTAN = '✅ Entregado. Devuelve la tarjeta al cliente (aún le faltan retiros en otros puestos).';

    private const COMPLETO = '🎉 Pedido 100% completado. La tarjeta quedó vacía.';

    public function test_la_consulta_separa_lo_accionable_de_lo_informativo(): void
    {
        $this->tarjeta([[$this->torta, 2, 1], [$this->hallaca, 1, 1], [$this->refresco, 3]]);

        $respuesta = $this->consultar()->assertOk()
            ->assertJsonPath('tarjeta.codigo', 'ABC234')
            ->assertJsonPath('tarjeta.nombre_cliente', 'María Rojas')
            ->assertJsonPath('tarjeta.completada', false)
            // Arriba: solo lo pendiente de este puesto.
            ->assertJsonCount(1, 'tarjeta.mios')
            ->assertJsonPath('tarjeta.mios.0.producto', 'Porción de torta')
            ->assertJsonPath('tarjeta.mios.0.pendiente', 1)
            ->assertJsonPath('tarjeta.mios.0.id', $this->item($this->torta)->id)
            // Abajo: otros puestos primero, lo entregado al final, sin identificadores para accionar.
            ->assertJsonPath('tarjeta.otros.*.producto', ['Refresco', 'Hallaca navideña'])
            ->assertJsonPath('tarjeta.otros.1.de_este_puesto', true);

        $this->assertArrayNotHasKey('id', $respuesta->json('tarjeta.otros.0'));
        $this->assertNadaEntregado();
    }

    public function test_entrega_parcial_actualiza_el_item_y_audita(): void
    {
        $this->tarjeta([[$this->torta, 3]]);

        $this->entregar($this->torta, 1)->assertOk()->assertJson([
            'ok' => true, 'mensaje' => self::FALTAN, 'completada' => false, 'repetida' => false,
            'entregado' => '1 × Porción de torta', 'pendiente_aqui' => '2 × Porción de torta',
        ])->assertJsonPath('tarjeta.mios.0.pendiente', 2);

        $this->assertSame(1, $this->item($this->torta)->cantidad_retirada);
        $this->assertSame('activa', Tarjeta::find('ABC234')->estado);
        $log = EntregaLog::sole();
        $this->assertSame([$this->item($this->torta)->id, $this->voluntario->id, 1], [$log->venta_item_id, $log->usuario_id, $log->cantidad_entregada]);
    }

    public function test_si_faltan_otros_puestos_la_tarjeta_sigue_activa(): void
    {
        $this->tarjeta([[$this->torta, 2], [$this->refresco, 1]]);

        $this->entregar($this->torta, 2)->assertOk()
            ->assertJson(['mensaje' => self::FALTAN, 'completada' => false, 'pendiente_aqui' => null])
            ->assertJsonCount(0, 'tarjeta.mios');

        $this->assertSame('activa', Tarjeta::find('ABC234')->estado);
    }

    public function test_al_entregar_lo_ultimo_la_tarjeta_queda_completada(): void
    {
        $this->tarjeta([[$this->torta, 2], [$this->refresco, 1, 1]]);

        $this->entregar($this->torta, 2)->assertOk()->assertJson(['mensaje' => self::COMPLETO, 'completada' => true]);

        $this->assertSame('completada', Tarjeta::find('ABC234')->estado);
        $this->get('/t/ABC234')->assertSee('¡Ya retiraste todo!')->assertSee('Retirado 3 de 3');
        $this->consultar()->assertOk()->assertJsonCount(0, 'tarjeta.mios')->assertJsonPath('tarjeta.completada', true);
    }

    public function test_nunca_entrega_mas_de_lo_pendiente(): void
    {
        $this->tarjeta([[$this->torta, 2]]);

        $this->entregar($this->torta, 3)->assertUnprocessable()
            ->assertJson(['motivo' => 'sin_pendiente', 'mensaje' => 'De «Porción de torta» solo quedan 2 por entregar.'])
            ->assertJsonPath('tarjeta.mios.0.pendiente', 2);
        $this->assertNadaEntregado();

        $this->entregar($this->torta, 2)->assertOk();
        $this->entregar($this->torta, 1)->assertUnprocessable()
            ->assertJsonPath('mensaje', '«Porción de torta» ya fue entregado por completo. No entregues nada más.');

        $this->assertSame(2, $this->item($this->torta)->cantidad_retirada);
        $this->assertDatabaseCount('entregas_log', 1);
    }

    public function test_el_mismo_toque_enviado_dos_veces_descuenta_una_sola(): void
    {
        $this->tarjeta([[$this->torta, 3]]);
        $operacion = (string) Str::uuid();

        $this->entregar($this->torta, 1, ['operacion' => $operacion])->assertOk()->assertJson(['repetida' => false]);
        $this->entregar($this->torta, 1, ['operacion' => $operacion])->assertOk()->assertJson(['repetida' => true, 'entregado' => '1 × Porción de torta']);

        $this->assertSame(1, $this->item($this->torta)->cantidad_retirada);
        $this->assertDatabaseCount('entregas_log', 1);

        $this->entregar($this->torta, 1)->assertOk();
        $this->assertSame(2, $this->item($this->torta)->cantidad_retirada);
    }

    public function test_un_voluntario_no_descuenta_productos_de_otro_puesto(): void
    {
        $this->tarjeta([[$this->torta, 1], [$this->refresco, 2]]);
        $bebidas = $this->refresco->puesto_id;

        // Aunque diga ser de otro puesto, manda el asignado a su usuario.
        foreach ([[], ['puesto_id' => $bebidas]] as $extra) {
            $this->entregar($this->refresco, 1, $extra)->assertUnprocessable()->assertJson([
                'motivo' => 'otro_puesto', 'mensaje' => '«Refresco» se entrega en «Puesto 3 - Bebidas», no en este puesto.',
            ]);
        }

        $this->consultar(puesto: $bebidas)->assertJsonPath('tarjeta.mios.0.producto', 'Porción de torta');
        $this->assertNadaEntregado();
    }

    public function test_no_acepta_un_item_de_otra_tarjeta(): void
    {
        $this->tarjeta([[$this->torta, 1]]);
        $this->tarjeta([[$this->torta, 5]], codigo: 'XYZ567');

        $this->entregar($this->torta, 1, ['item_id' => $this->item($this->torta, 'XYZ567')->id])
            ->assertUnprocessable()->assertJson(['motivo' => 'item']);

        $this->assertNadaEntregado();
    }

    public static function tarjetasNoEntregables(): array
    {
        return [
            'nueva sin uso' => ['virgen', 'sin_activar', 'Esta tarjeta es nueva sin uso: aún no ha sido activada en caja.'],
            'anulada' => ['anulada', 'anulada', 'Esta tarjeta fue anulada. No entregues productos; envía al cliente a la caja.'],
        ];
    }

    #[DataProvider('tarjetasNoEntregables')]
    public function test_rechaza_tarjetas_sin_activar_o_anuladas(string $estado, string $motivo, string $mensaje): void
    {
        $this->tarjeta([[$this->torta, 1]], $estado);

        $this->consultar()->assertUnprocessable()->assertJson(compact('motivo', 'mensaje'))->assertJsonMissingPath('tarjeta');
        $this->entregar($this->torta, 1)->assertUnprocessable()->assertJson(compact('motivo'));

        $this->assertNadaEntregado();
        $this->assertSame($estado, Tarjeta::find('ABC234')->estado);
    }

    public function test_un_evento_vencido_no_se_consulta_ni_se_entrega(): void
    {
        $this->tarjeta([[$this->torta, 1]]);
        $this->evento->update(['fecha_vencimiento' => now()->subMinute()]);

        foreach ([$this->consultar(), $this->entregar($this->torta, 1)] as $respuesta) {
            $respuesta->assertUnprocessable()
                ->assertExactJson(['ok' => false, 'motivo' => 'vencido', 'mensaje' => Evento::MENSAJE_VENCIDO]);
        }

        $this->assertNadaEntregado();
    }

    public function test_una_tarjeta_de_un_evento_vencido_se_rechaza_aunque_el_activo_siga_vigente(): void
    {
        $viejo = $this->evento->empresa->eventos()->create(['nombre' => 'Pasado', 'fecha_evento' => '2025-01-01', 'fecha_vencimiento' => '2025-01-02 00:00']);
        $this->tarjeta(evento: $viejo);

        $this->consultar()->assertUnprocessable()->assertJson(['motivo' => 'vencido', 'mensaje' => Evento::MENSAJE_VENCIDO]);
    }

    public function test_rechaza_tarjetas_ajenas_de_otro_evento_o_inexistentes(): void
    {
        $this->tarjeta(codigo: 'AJENA2', evento: $this->eventoAjeno());
        $otro = $this->evento->empresa->eventos()->create(['nombre' => 'Domingo', 'fecha_evento' => '2027-02-14']);
        $this->tarjeta(codigo: 'XYZ567', evento: $otro);

        $this->consultar('ZZZZZ9')->assertJson(['motivo' => 'no_existe']);
        $this->consultar('AJENA2')->assertExactJson(['ok' => false, 'motivo' => 'no_existe', 'mensaje' => 'No existe una tarjeta con el código AJENA2.']);
        $this->consultar('XYZ567')->assertJson(['motivo' => 'otro_evento']);
        $this->consultar('ABC')->assertUnprocessable()->assertJson(['motivo' => 'no_existe']);
        // Código en minúsculas.
        $this->tarjeta([[$this->torta, 1]]);
        $this->consultar('abc234')->assertOk();
    }

    public function test_sin_puesto_en_el_evento_activo_no_opera(): void
    {
        $this->tarjeta([[$this->torta, 1]]);
        $this->voluntario->update(['puesto_id' => null]);

        $this->actingAs($this->voluntario->fresh());
        $this->consultar()->assertUnprocessable()->assertJson(['motivo' => 'sin_puesto']);
        $this->entregar($this->torta, 1)->assertUnprocessable()->assertJson(['motivo' => 'sin_puesto']);

        $this->comida->update(['activo' => false]);
        $this->voluntario->update(['puesto_id' => $this->comida->id]);
        $this->actingAs($this->voluntario->fresh());
        $this->consultar()->assertJson(['motivo' => 'sin_puesto']);

        $this->assertNadaEntregado();
    }

    public function test_admin_y_superadmin_operan_el_puesto_que_elijan(): void
    {
        $this->tarjeta([[$this->torta, 1], [$this->refresco, 1]]);
        $bebidas = $this->refresco->puesto_id;

        foreach (['admin', 'superadmin'] as $usuario) {
            $this->actingAs(User::where('usuario', $usuario)->first());
            $this->consultar()->assertUnprocessable()->assertJson(['motivo' => 'sin_puesto', 'mensaje' => 'Elige un puesto del evento activo.']);
            $this->consultar(puesto: $bebidas)->assertOk()->assertJsonPath('tarjeta.mios.0.producto', 'Refresco');
        }

        // El superadmin entrega en el puesto elegido, y solo lo de ese puesto.
        $this->entregar($this->torta, 1, ['puesto_id' => $bebidas])->assertJson(['motivo' => 'otro_puesto']);
        $this->entregar($this->refresco, 1, ['puesto_id' => $bebidas])->assertOk();
        $this->assertSame(User::where('usuario', 'superadmin')->value('id'), EntregaLog::sole()->usuario_id);
    }

    public function test_el_admin_no_puede_elegir_puestos_de_otra_iglesia(): void
    {
        $this->tarjeta([[$this->torta, 1]]);
        $ajeno = $this->eventoAjeno()->puestos()->create(['nombre' => 'Puesto ajeno']);

        $this->actingAs(User::where('usuario', 'admin')->first());
        $this->consultar(puesto: $ajeno->id)->assertJson(['motivo' => 'sin_puesto']);
        $this->get('/puesto?puesto='.$ajeno->id)->assertOk()->assertDontSee('Puesto ajeno')->assertSee('¿Qué puesto vas a operar?');
    }

    public static function datosInvalidos(): array
    {
        return [
            'sin operación' => [['operacion' => null], 'operacion'],
            'cantidad cero' => [['cantidad' => 0], 'cantidad'],
            'cantidad negativa' => [['cantidad' => -1], 'cantidad'],
            'cantidad decimal' => [['cantidad' => 1.5], 'cantidad'],
            'código inválido' => [['item_id' => 1, 'codigo' => 'xx'], 'codigo'],
        ];
    }

    #[DataProvider('datosInvalidos')]
    public function test_valida_los_datos(array $cambio, string $campo): void
    {
        $this->tarjeta([[$this->torta, 2]]);
        $datos = ['operacion' => (string) Str::uuid(), 'codigo' => 'ABC234', 'item_id' => $this->item($this->torta)->id, 'cantidad' => 1, ...$cambio];

        $this->postJson('/puesto/entregar', $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);

        $this->assertNadaEntregado();
    }

    public function test_caja_y_visitantes_no_pueden_despachar(): void
    {
        $this->tarjeta([[$this->torta, 1]]);

        $this->actingAs(User::where('usuario', 'caja')->first());
        $this->consultar()->assertForbidden();
        $this->entregar($this->torta, 1)->assertForbidden();

        auth()->logout();
        $this->consultar()->assertUnauthorized();
        $this->assertNadaEntregado();
    }

    public function test_la_pantalla_muestra_el_puesto_del_voluntario(): void
    {
        $this->get('/puesto')
            ->assertOk()
            ->assertSee('Puesto 1 - Comida y Tortas')
            ->assertSee(['Escanea la tarjeta del cliente', 'Escanear siguiente tarjeta', 'Entregar parcial'])
            ->assertSee('id="codigo-manual"', false)
            ->assertSee('data-puesto-datos', false)
            ->assertDontSee('¿Qué puesto vas a operar?');

        // No puede cambiarse de puesto por la dirección.
        $this->get('/puesto?puesto='.$this->refresco->puesto_id)->assertSee('Puesto 1 - Comida y Tortas')->assertDontSee('Puesto 3 - Bebidas');
    }

    public function test_la_pantalla_del_admin_ofrece_el_selector(): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first());

        $this->get('/puesto')->assertSee('¿Qué puesto vas a operar?')
            ->assertSee(['Puesto 1 - Comida y Tortas', 'Puesto 2 - Tómbola', 'Puesto 3 - Bebidas'])
            ->assertDontSee('data-puesto-datos', false);

        $this->get('/puesto?puesto='.$this->refresco->puesto_id)->assertSee('Estás despachando en')->assertSee('data-puesto-datos', false)->assertSee('Cambiar');
    }

    public function test_un_evento_vencido_bloquea_la_pantalla(): void
    {
        $this->evento->update(['fecha_vencimiento' => now()->subMinute()]);

        $this->get('/puesto')->assertOk()->assertSee('El evento ya finalizó')
            ->assertDontSee(['data-puesto-datos', 'Escanea la tarjeta del cliente'], false);
    }
}
