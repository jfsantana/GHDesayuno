<?php

namespace Tests\Feature\Caja;

use App\Models\Evento;
use App\Models\Pago;
use App\Models\Tarjeta;
use App\Models\User;
use App\Models\VentaItem;
use PHPUnit\Framework\Attributes\DataProvider;

class ProcesarVentaTest extends CasoCaja
{
    private function items(string $codigo = 'ABC234'): array
    {
        return VentaItem::where('tarjeta_codigo', $codigo)->orderBy('producto_id')->get()
            ->map(fn (VentaItem $i) => [$i->producto_id, $i->cantidad_comprada, $i->cantidad_retirada, $i->precio_unitario])
            ->all();
    }

    public function test_activa_una_tarjeta_nueva_y_registra_items_y_pago(): void
    {
        $this->tarjeta();
        $this->evento->update(['tasa_cambio' => 980]);
        $datos = $this->pedido(['nombre_cliente' => '  María   Rojas ', 'metodo_pago' => 'pago_movil', 'referencia' => '4521']);

        $this->postJson('/caja/procesar', $datos)->assertOk()->assertExactJson([
            'ok' => true,
            'mensaje' => '✅ Pago confirmado y pedido cargado en la tarjeta ABC234. Entrégasela al cliente.',
            'codigo' => 'ABC234',
            'nombre_cliente' => 'María Rojas',
            'recarga' => false,
            'repetida' => false,
            'total' => '$ 5,00',
            'total_bs' => 'Bs. 4.900,00',
        ]);

        $tarjeta = Tarjeta::find('ABC234');
        $this->assertSame(['activa', 'María Rojas', $this->cajero->id], [$tarjeta->estado, $tarjeta->nombre_cliente, $tarjeta->activado_por]);
        $this->assertNotNull($tarjeta->activado_en);
        $this->assertSame([[$this->torta->id, 2, 0, '2.00'], [$this->boleto->id, 1, 0, '1.00']], $this->items());

        $pago = Pago::sole();
        $this->assertSame(
            ['ABC234', $this->cajero->id, '5.00', 'pago_movil', '4521', $datos['operacion']],
            [$pago->tarjeta_codigo, $pago->usuario_id, $pago->monto, $pago->metodo_pago, $pago->referencia, $pago->operacion],
        );
    }

    public static function formasDeEscribirElCodigo(): array
    {
        return [
            ['abc234'], [' ABC 234 '], ['abc-234'],
            ['https://purisima.venecode.com/t/ABC234'], ['http://localhost:8000/t/abc234/'], ['https://x.test/t/ABC234?utm=1'],
        ];
    }

    #[DataProvider('formasDeEscribirElCodigo')]
    public function test_acepta_la_url_del_qr_o_el_codigo(string $entrada): void
    {
        $this->tarjeta();

        $this->procesar(['codigo' => $entrada])->assertOk()->assertJsonPath('codigo', 'ABC234');
    }

    public function test_rechaza_lo_que_no_es_un_codigo(): void
    {
        $this->tarjeta();

        foreach (['', 'ABC', 'https://otra.com/pagina', 'https://x.test/t/ABC2345', 'ABCO10'] as $codigo) {
            $this->procesar(['codigo' => $codigo])->assertUnprocessable()->assertJsonValidationErrors('codigo');
        }

        $this->assertNadaRegistrado();
    }

    public function test_recarga_suma_cantidades_agrega_productos_y_conserva_los_datos_originales(): void
    {
        $this->tarjeta();
        $this->procesar()->assertOk();
        $activada = Tarjeta::find('ABC234')->activado_en;
        VentaItem::where('producto_id', $this->torta->id)->update(['cantidad_retirada' => 1]);
        $refresco = $this->evento->productos()->where('nombre', 'Refresco')->first();
        $otroCajero = User::factory()->create(['empresa_id' => $this->cajero->empresa_id, 'rol' => 'caja']);

        $this->travel(1)->hours();
        $this->actingAs($otroCajero->fresh())->procesar([
            'items' => [['producto_id' => $this->torta->id, 'cantidad' => 3], ['producto_id' => $refresco->id, 'cantidad' => 2]],
            'total' => '8.00',
            'nombre_cliente' => null,
            'metodo_pago' => 'punto',
        ])->assertOk()->assertJson(['recarga' => true, 'nombre_cliente' => 'María Rojas']);

        $this->assertSame([[$this->torta->id, 5, 1, '2.00'], [$this->boleto->id, 1, 0, '1.00'], [$refresco->id, 2, 0, '1.00']], $this->items());
        $tarjeta = Tarjeta::find('ABC234');
        $this->assertSame($this->cajero->id, $tarjeta->activado_por);
        $this->assertEquals($activada, $tarjeta->activado_en);
        $this->assertSame(['5.00', '8.00'], Pago::orderBy('id')->pluck('monto')->all());
    }

    public function test_una_tarjeta_completada_vuelve_a_estar_activa(): void
    {
        $this->tarjeta(estado: 'completada', extra: ['nombre_cliente' => 'José Pérez']);

        $this->procesar(['nombre_cliente' => ''])->assertOk();

        $this->assertSame('activa', Tarjeta::find('ABC234')->estado);
    }

    public function test_si_el_precio_cambio_la_recarga_guarda_el_promedio(): void
    {
        $this->tarjeta();
        $this->procesar()->assertOk();
        $this->torta->update(['precio' => 3]);

        $this->procesar(['items' => [['producto_id' => $this->torta->id, 'cantidad' => 2]], 'total' => '6.00', 'nombre_cliente' => null])->assertOk();

        // 2 a $2 + 2 a $3 = $10 por 4 unidades.
        $this->assertSame([4, '2.50'], [$this->items()[0][1], $this->items()[0][3]]);
        $this->assertEquals(Pago::sum('monto'), VentaItem::all()->sum(fn ($i) => $i->cantidad_comprada * $i->precio_unitario));
    }

    public function test_una_tarjeta_nueva_exige_el_nombre(): void
    {
        $this->tarjeta();

        foreach ([null, '', '   '] as $nombre) {
            $this->procesar(['nombre_cliente' => $nombre])->assertUnprocessable()->assertJson([
                'motivo' => 'falta_nombre', 'mensaje' => 'Escribe el nombre del cliente: esta tarjeta es nueva sin uso.',
            ]);
        }

        $this->assertNadaRegistrado();
    }

    public function test_pide_confirmacion_antes_de_recargar_la_tarjeta_de_otra_persona(): void
    {
        $this->tarjeta(estado: 'activa', extra: ['nombre_cliente' => 'José Pérez']);

        $this->procesar(['nombre_cliente' => 'Ana Gil'])->assertUnprocessable()->assertJson([
            'motivo' => 'confirmar_recarga', 'nombre_cliente' => 'José Pérez',
        ]);
        $this->assertDatabaseCount('pagos', 0);

        $this->procesar(['nombre_cliente' => 'Ana Gil', 'confirmar_recarga' => true])->assertOk();
        $this->assertSame('José Pérez', Tarjeta::find('ABC234')->nombre_cliente);
    }

    public function test_el_mismo_nombre_sin_acentos_no_pide_confirmacion(): void
    {
        $this->tarjeta(estado: 'activa', extra: ['nombre_cliente' => 'José Pérez']);

        $this->procesar(['nombre_cliente' => 'jose  perez'])->assertOk();
    }

    public function test_el_mismo_cobro_enviado_dos_veces_se_registra_una_sola(): void
    {
        $this->tarjeta();
        $datos = $this->pedido();

        $this->postJson('/caja/procesar', $datos)->assertOk()->assertJson(['repetida' => false]);
        $this->postJson('/caja/procesar', $datos)->assertOk()->assertJson(['repetida' => true, 'codigo' => 'ABC234']);

        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame(2, $this->items()[0][1]);
    }

    public function test_un_reintento_con_otra_tarjeta_no_cobra_de_nuevo(): void
    {
        $this->tarjeta();
        $this->tarjeta('XYZ567');
        $datos = $this->pedido();
        $this->postJson('/caja/procesar', $datos)->assertOk();

        $this->postJson('/caja/procesar', [...$datos, 'codigo' => 'XYZ567'])
            ->assertOk()
            ->assertJson(['repetida' => true, 'codigo' => 'ABC234'])
            ->assertJsonPath('mensaje', '✅ Este pedido ya había quedado cargado en la tarjeta ABC234. No se registró otro pago. Entrégasela al cliente.');

        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame('virgen', Tarjeta::find('XYZ567')->estado);
    }

    public function test_dos_cobros_distintos_si_se_registran(): void
    {
        $this->tarjeta();
        $this->procesar()->assertOk();
        $this->procesar()->assertOk();

        $this->assertDatabaseCount('pagos', 2);
        $this->assertSame(4, $this->items()[0][1]);
    }

    public function test_rechaza_tarjetas_inexistentes_ajenas_o_anuladas(): void
    {
        $this->tarjeta('AJENA2', evento: $this->empresaAjena());
        $this->tarjeta('ANUDA2', 'anulada');

        $this->procesar(['codigo' => 'ZZZZZ9'])->assertUnprocessable()->assertJson(['motivo' => 'no_existe']);
        // Una tarjeta de otra iglesia se ve igual que una inexistente.
        $this->procesar(['codigo' => 'AJENA2'])->assertUnprocessable()->assertExactJson([
            'ok' => false, 'motivo' => 'no_existe', 'mensaje' => 'No existe una tarjeta con el código AJENA2.',
        ]);
        $this->procesar(['codigo' => 'ANUDA2'])->assertUnprocessable()->assertJson(['motivo' => 'anulada']);

        $this->assertNadaRegistrado();
    }

    public function test_rechaza_tarjetas_de_otro_evento(): void
    {
        $otro = $this->evento->empresa->eventos()->create(['nombre' => 'Domingo Familiar', 'fecha_evento' => '2027-02-14']);
        $this->tarjeta(evento: $otro);

        $this->procesar()->assertUnprocessable()->assertJson(['motivo' => 'otro_evento']);

        $this->assertNadaRegistrado();
    }

    #[DataProvider('estadosUsables')]
    public function test_ninguna_tarjeta_de_un_evento_vencido_se_activa_ni_recarga(string $estado): void
    {
        $this->tarjeta(estado: $estado, extra: ['nombre_cliente' => 'José']);
        $this->evento->update(['fecha_vencimiento' => now()->subMinute()]);

        $this->procesar(['nombre_cliente' => 'José'])
            ->assertUnprocessable()
            ->assertJson(['motivo' => 'vencido', 'mensaje' => Evento::MENSAJE_VENCIDO])
            ->assertJsonPath('catalogo.bloqueo', 'vencido')
            ->assertJsonPath('catalogo.productos', []);

        $this->assertNadaRegistrado();
        $this->assertSame($estado, Tarjeta::find('ABC234')->estado);
    }

    public static function estadosUsables(): array
    {
        return [['virgen'], ['activa'], ['completada']];
    }

    public function test_una_tarjeta_de_un_evento_anterior_vencido_se_rechaza_aunque_el_activo_siga_vigente(): void
    {
        $viejo = $this->evento->empresa->eventos()->create(['nombre' => 'Pasado', 'fecha_evento' => '2025-01-01', 'fecha_vencimiento' => '2025-01-02 00:00']);
        $this->tarjeta(evento: $viejo);

        $this->procesar()->assertUnprocessable()
            ->assertJson(['motivo' => 'vencido', 'mensaje' => Evento::MENSAJE_VENCIDO])
            ->assertJsonPath('catalogo.bloqueo', null);

        $this->assertNadaRegistrado();
    }

    public function test_sin_evento_activo_no_se_vende(): void
    {
        $this->tarjeta();
        $this->evento->update(['activo' => false]);

        $this->procesar()->assertUnprocessable()->assertJson(['motivo' => 'sin_evento']);

        $this->assertNadaRegistrado();
    }

    public function test_no_registra_si_cambiaron_los_precios_o_la_tasa(): void
    {
        $this->tarjeta();
        $visto = $this->pedido();

        $this->torta->update(['precio' => 2.5]);
        $this->postJson('/caja/procesar', $visto)->assertUnprocessable()->assertJson(['motivo' => 'catalogo']);

        $this->torta->update(['precio' => 2]);
        $this->evento->update(['tasa_cambio' => 999]);
        $this->postJson('/caja/procesar', $visto)->assertUnprocessable()
            ->assertJson(['motivo' => 'catalogo'])
            ->assertJsonPath('catalogo.evento.tasa', '999.00');

        // Tampoco se confía en un total manipulado.
        $this->procesar(['total' => '0.01'])->assertUnprocessable()->assertJson(['motivo' => 'catalogo']);

        $this->assertNadaRegistrado();
    }

    public function test_solo_vende_productos_activos_del_evento_activo(): void
    {
        $this->tarjeta();
        $ajeno = $this->empresaAjena();
        $puestoAjeno = $ajeno->puestos()->create(['nombre' => 'P']);
        $productoAjeno = $puestoAjeno->productos()->create(['evento_id' => $ajeno->id, 'nombre' => 'Ajeno', 'precio' => 5]);
        $pedir = fn (int $id) => $this->procesar(['items' => [['producto_id' => $id, 'cantidad' => 1]], 'total' => '5.00']);

        $pedir($productoAjeno->id)->assertJson(['motivo' => 'catalogo']);

        $this->torta->update(['activo' => false]);
        $pedir($this->torta->id)->assertJson(['motivo' => 'catalogo']);

        $this->boleto->puesto->update(['activo' => false]);
        $pedir($this->boleto->id)->assertJson(['motivo' => 'catalogo']);

        $this->assertNadaRegistrado();
    }

    public static function datosInvalidos(): array
    {
        return [
            'sin operación' => [['operacion' => null], 'operacion'],
            'operación no uuid' => [['operacion' => '123'], 'operacion'],
            'pedido vacío' => [['items' => []], 'items'],
            'cantidad cero' => [['items' => [['producto_id' => 1, 'cantidad' => 0]]], 'items.0.cantidad'],
            'cantidad negativa' => [['items' => [['producto_id' => 1, 'cantidad' => -2]]], 'items.0.cantidad'],
            'producto repetido' => [['items' => [['producto_id' => 1, 'cantidad' => 1], ['producto_id' => 1, 'cantidad' => 1]]], 'items.0.producto_id'],
            'sin método' => [['metodo_pago' => null], 'metodo_pago'],
            'método inventado' => [['metodo_pago' => 'cripto'], 'metodo_pago'],
            'referencia larga' => [['referencia' => str_repeat('9', 101)], 'referencia'],
        ];
    }

    #[DataProvider('datosInvalidos')]
    public function test_valida_los_datos(array $cambio, string $campo): void
    {
        $this->tarjeta();

        $this->procesar($cambio)->assertUnprocessable()->assertJsonValidationErrors($campo);

        $this->assertNadaRegistrado();
    }

    public function test_el_cliente_ve_su_pedido_apenas_se_cobra(): void
    {
        $this->tarjeta();
        $this->procesar()->assertOk();

        $this->get('/t/ABC234')->assertSee(['María Rojas', 'Retirado 0 de 3', 'Te faltan retirar 3 cosas.']);
    }

    public function test_solo_caja_y_admin_pueden_cobrar(): void
    {
        $this->tarjeta();

        foreach (['puesto1', 'superadmin'] as $usuario) {
            $this->actingAs(User::where('usuario', $usuario)->first())->postJson('/caja/procesar', $this->pedido())->assertForbidden();
        }

        auth()->logout();
        $this->postJson('/caja/procesar', $this->pedido())->assertUnauthorized();
        $this->assertNadaRegistrado();

        $this->actingAs(User::where('usuario', 'admin')->first())->postJson('/caja/procesar', $this->pedido())->assertOk();
    }
}
