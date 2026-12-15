<?php

namespace Tests\Feature\Fase2_1;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\ContactoCambio;
use App\Models\Envio;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\ContactoAnterior;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\Emision;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fase 2.1 · Emitir tarjeta (SPEC §3, DECISIONES §2.17). Datos inventados. */
class EmitirTarjetaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Día de la estadía 10→13 de diciembre, antes del cierre del desayuno.
        $this->travelTo('2026-12-11 08:00:00');

        // La 2.1 prueba que los envíos quedan registrados; el envío en sí se prueba en la 2.2.
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
    }

    private function recepcion(): User
    {
        return User::where('usuario', 'recepcion')->firstOrFail();
    }

    /** Reserva 3001: una habitación Ocupada con DI, 2 adultos y 1 niño, del 10 al 13. */
    private function reservaDi(string $numero = '3001', array $contacto = []): void
    {
        $this->icg->agregarReserva($numero, '2026-12-10', '2026-12-13', ...$contacto, lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'),
        ]);
    }

    private function consultar(string $numero = '3001')
    {
        return $this->actingAs($this->recepcion())->post(route('recepcion.emitir.consultar'), ['numero' => $numero]);
    }

    private function emitir(array $datos = [])
    {
        return $this->actingAs($this->recepcion())->post(route('recepcion.emitir.store'), $datos);
    }

    private function entregar(Tarjeta $tarjeta, string $cuando): void
    {
        $linea = $tarjeta->lineas()->firstOrFail();
        $hotel = Hotel::actual();
        $periodo = Periodo::firstOrCreate(['hotel_id' => $hotel->id, 'anio' => 2026, 'mes' => 12], ['codigo' => '2026-12']);
        $tasa = TasaCambio::firstOrCreate(['fecha' => '2026-12-11'], ['tasa' => 100, 'origen' => TasaCambio::USUARIO]);

        Consumo::create([
            'tarjeta_linea_id' => $linea->id, 'periodo_id' => $periodo->id, 'restaurante_id' => $hotel->restaurantes()->value('id'),
            'producto_id' => $linea->producto_id, 'precio_venta_usd' => 12, 'costo_usd' => 9, 'tasa_id' => $tasa->id, 'costo_bs' => 900,
            'entregado_en' => $cuando, 'escaneado_en' => $cuando, 'operacion' => (string) Str::uuid(),
        ]);
        $linea->increment('consumidos');
    }

    public function test_p2_1_01_reserva_di_ocupada_emite_tarjeta_sin_cantidad_con_envios_y_auditoria(): void
    {
        $this->reservaDi();
        $this->consultar()->assertRedirect(route('recepcion.emitir'));

        $this->get(route('recepcion.emitir'))
            ->assertOk()
            ->assertSee('Huésped de Prueba')
            ->assertSee('101 · 2 adultos y 1 niño')
            ->assertSee('10/12/2026 al 13/12/2026')
            ->assertSee('Emitir y enviar tarjeta');

        $this->emitir()->assertRedirect(route('recepcion.emitir'))->assertSessionHas('exito');

        $tarjeta = Tarjeta::sole();
        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->estado);
        $this->assertSame(Tarjeta::RECEPCION, $tarjeta->origen);
        $this->assertSame('2026-12-10', $tarjeta->valido_desde->toDateString());
        $this->assertSame('2026-12-13', $tarjeta->valido_hasta->toDateString());
        $this->assertSame($this->recepcion()->id, $tarjeta->emitida_por);

        $linea = $tarjeta->lineas()->sole();
        $this->assertNull($linea->cantidad);
        $this->assertNull($linea->disponibles());
        $this->assertSame('DES', $linea->producto->codigo);

        $envios = $tarjeta->envios()->orderBy('canal')->get();
        $this->assertSame([Envio::CORREO, Envio::WHATSAPP], $envios->pluck('canal')->all());
        $this->assertSame([Envio::PENDIENTE], $envios->pluck('estado')->unique()->values()->all());
        $this->assertSame([Envio::ENVIO], $envios->pluck('tipo')->unique()->values()->all());
        $this->assertStringContainsString('*', $envios[0]->destino_enmascarado);
        $this->assertSame('huesped@prueba.test', $envios[0]->destino_cifrado);
        $this->assertStringNotContainsString('huesped@prueba.test', (string) DB::table('envios')->where('id', $envios[0]->id)->value('destino_cifrado'));

        $auditoria = Auditoria::where('accion', 'TARJETA_EMITIDA')->sole();
        $this->assertSame('3001', $auditoria->despues['num_reserva']);
        $this->assertSame(3, $auditoria->despues['personas_por_dia']);
        $this->assertStringNotContainsString('huesped@prueba.test', json_encode($auditoria->despues));

        $this->get(route('recepcion.emitir'))->assertSee('Tarjeta emitida')->assertSee($tarjeta->codigo)->assertSee($tarjeta->urlConsulta(), false);
    }

    public function test_p2_1_02_reserva_inexistente_no_crea_nada(): void
    {
        $this->consultar('9999');

        $this->get(route('recepcion.emitir'))->assertSee('La reserva 9999 no existe en el ICG.');
        $this->emitir()->assertSessionHasErrors(['emitir' => 'La reserva 9999 no existe en el ICG.']);
        $this->assertSame(0, Tarjeta::count());
    }

    public function test_p2_1_03_reservas_sin_derecho_no_emiten_y_dan_el_motivo(): void
    {
        $casos = [
            '4001' => [IcgFalso::linea(estado: 1), 'El huésped todavía no hizo check-in.'],
            '4002' => [IcgFalso::linea(estado: 2), 'El huésped todavía no hizo check-in.'],
            '4003' => [IcgFalso::linea(regimen: 'SA', entrada: '2026-12-10', salida: '2026-12-13'), 'La reserva es solo alojamiento: su régimen no incluye desayuno.'],
            '4004' => [IcgFalso::linea(estado: 6), 'La reserva está anulada en el ICG.'],
            '4005' => [IcgFalso::linea(estado: 5, entrada: '2026-12-08', salida: '2026-12-10'), 'El huésped ya hizo check-out.'],
        ];

        foreach ($casos as $numero => [$linea, $motivo]) {
            $this->icg->agregarReserva((string) $numero, '2026-12-10', '2026-12-13', lineas: [$linea]);
            $this->consultar((string) $numero);
            $this->get(route('recepcion.emitir'))->assertSee($motivo)->assertDontSee('Emitir y enviar tarjeta');
            $this->emitir()->assertSessionHasErrors(['emitir' => $motivo]);
        }

        $this->assertSame(0, Tarjeta::count());
    }

    public function test_p2_1_04_dos_habitaciones_una_ocupada_y_otra_anulada_emite_con_la_ocupada(): void
    {
        $this->icg->agregarReserva('3002', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, entrada: '2026-12-10', salida: '2026-12-13'),
            IcgFalso::linea(estado: 6, pax: 3, linea: 2),
        ]);
        $this->consultar('3002');
        $this->emitir()->assertSessionHasNoErrors();

        $this->assertSame(2, Auditoria::where('accion', 'TARJETA_EMITIDA')->sole()->despues['personas_por_dia']);
    }

    public function test_p2_1_05_icg_sin_conexion_no_crea_nada(): void
    {
        $this->reservaDi();
        $this->consultar();
        $this->icg->simularCaida();

        $this->get(route('recepcion.emitir'))->assertOk()->assertDontSee('Emitir y enviar tarjeta');
        $this->emitir()->assertSessionHasErrors('emitir');
        $this->assertSame(0, Tarjeta::count());
    }

    public function test_p2_1_06_correccion_del_contacto_se_escribe_en_el_icg_y_queda_enmascarada(): void
    {
        $this->reservaDi();
        $this->consultar();
        $this->emitir(['telefono' => '+58 414 555 1234', 'correo' => 'Nuevo.Correo@Prueba.test', 'guardar_en_icg' => '1'])->assertSessionHasNoErrors();

        $contacto = $this->icg->contacto('3001');
        $this->assertSame('+584145551234', $contacto->telefono());
        $this->assertSame('nuevo.correo@prueba.test', $contacto->correo());

        $cambios = ContactoCambio::all();
        $this->assertEqualsCanonicalizing([ContactoCambio::CORREO, ContactoCambio::TELEFONO], $cambios->pluck('campo')->all());
        $this->assertTrue($cambios->every(fn ($c) => $c->escrito_en_icg && str_contains($c->valor_despues_enmascarado, '*')));
        $this->assertStringNotContainsString('5551234', $cambios->toJson());

        $envios = Tarjeta::sole()->envios;
        $this->assertSame('+584145551234', $envios->firstWhere('canal', Envio::WHATSAPP)->destino_cifrado);
        $this->assertSame('nuevo.correo@prueba.test', $envios->firstWhere('canal', Envio::CORREO)->destino_cifrado);
    }

    public function test_p2_1_07_si_falla_la_escritura_del_contacto_no_emite_y_permite_emitir_sin_guardar(): void
    {
        $this->consultar();

        // El ICG responde las lecturas pero falla al escribir el contacto.
        $icg = new class extends IcgFalso
        {
            public function actualizarContacto(string $numero, ?string $telefono, ?string $correo): ContactoAnterior
            {
                throw new IcgNoDisponible('sin conexión');
            }
        };
        $icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [IcgFalso::linea(entrada: '2026-12-10', salida: '2026-12-13')]);
        $this->app->instance(IcgGateway::class, $icg);

        $this->emitir(['telefono' => '+584145551234', 'guardar_en_icg' => '1'])
            ->assertSessionHasErrors('emitir')->assertSessionHas('contacto_no_guardado', true);
        $this->assertSame(0, Tarjeta::count());

        $this->emitir(['telefono' => '+584145551234', 'guardar_en_icg' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(1, Tarjeta::count());
        $this->assertFalse(ContactoCambio::sole()->escrito_en_icg);
        $this->assertSame('+584120000000', $icg->contacto('3001')->telefono());
    }

    public function test_p2_1_08_sin_telefono_o_correo_o_con_datos_invalidos_no_emite(): void
    {
        $this->reservaDi(contacto: ['telefono' => null, 'correo' => null]);
        $this->consultar();

        $this->emitir()->assertSessionHasErrors('emitir');
        $this->emitir(['telefono' => '+584145551234'])->assertSessionHasErrors('emitir');
        $this->emitir(['telefono' => '12', 'correo' => 'a@b.test'])->assertSessionHasErrors('emitir');
        $this->emitir(['telefono' => '+584145551234', 'correo' => 'no-es-correo'])->assertSessionHasErrors('emitir');
        $this->assertSame(0, Tarjeta::count());

        $this->emitir(['telefono' => '+584145551234', 'correo' => 'a@b.test'])->assertSessionHasNoErrors();
        $this->assertSame(1, Tarjeta::count());
    }

    public function test_p2_1_09_reserva_con_tarjeta_activa_reenvia_el_mismo_codigo_y_qr(): void
    {
        $this->reservaDi();
        $this->consultar();
        $this->emitir();
        $tarjeta = Tarjeta::sole();

        $this->consultar();
        $this->get(route('recepcion.emitir'))->assertSee('Esta reserva ya tiene una tarjeta activa')->assertSee('Reenviar por correo y WhatsApp');
        $this->emitir()->assertSessionHasErrors(['emitir' => 'La reserva ya tiene una tarjeta activa. Puedes reenviarla.']);

        // La reserva se extendió en el ICG: la vigencia se actualiza y lo consumido se conserva.
        $this->entregar($tarjeta, '2026-12-11 07:30:00');
        $this->icg->cambiarLineas('3001', IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-15'));

        $this->actingAs($this->recepcion())->post(route('recepcion.reenviar', $tarjeta))->assertSessionHasNoErrors();

        $this->assertSame(1, Tarjeta::count());
        $tarjeta->refresh();
        $this->assertSame('2026-12-15', $tarjeta->valido_hasta->toDateString());
        $this->assertSame(1, $tarjeta->lineas()->sole()->consumidos);
        $this->assertSame(2, $tarjeta->envios()->where('tipo', Envio::REENVIO)->count());
        $this->assertSame(1, Auditoria::where('accion', 'TARJETA_REENVIADA')->count());
    }

    public function test_p2_1_10_tarjeta_anulada_o_vencida_permite_emitir_una_nueva(): void
    {
        $this->reservaDi();
        $this->consultar();

        foreach ([Tarjeta::ANULADA, Tarjeta::VENCIDA] as $estado) {
            $this->emitir()->assertSessionHasNoErrors();
            $anterior = Tarjeta::latest('id')->first();
            $anterior->update(['estado' => $estado]);
        }

        $this->emitir()->assertSessionHasNoErrors();
        $this->assertSame(3, Tarjeta::count());
        $this->assertSame(3, Tarjeta::distinct()->count('codigo'));
        $this->assertSame(1, Tarjeta::where('estado', Tarjeta::ACTIVA)->count());
    }

    public function test_p2_1_11_dos_emisiones_para_la_misma_reserva_dejan_una_sola_activa(): void
    {
        $this->reservaDi();
        $emision = app(Emision::class);
        $emision->emitir('3001', null, null, true, $this->recepcion());

        try {
            $emision->emitir('3001', null, null, true, $this->recepcion());
            $this->fail('Se emitió dos veces');
        } catch (NoSePuedeEmitir $e) {
            $this->assertSame('La reserva ya tiene una tarjeta activa. Puedes reenviarla.', $e->getMessage());
        }

        // Aunque la verificación previa no la viera (carrera), el índice único de la base lo impide.
        $tarjeta = Tarjeta::sole();
        $this->expectException(UniqueConstraintViolationException::class);
        Tarjeta::create($tarjeta->only(['reserva_ref_id', 'valido_desde', 'valido_hasta', 'total_usd', 'estado', 'origen']) + [
            'codigo' => 'ZZZZZZ', 'token_qr' => Tarjeta::nuevoToken(), 'emitida_en' => now(),
        ]);
    }

    public function test_p2_1_12_otros_roles_no_emiten_ni_reenvian(): void
    {
        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $tarjeta = Tarjeta::sole();

        foreach (['admin', 'gerente', 'cajero', 'restaurante'] as $usuario) {
            $quien = User::where('usuario', $usuario)->firstOrFail();
            $this->actingAs($quien)->get(route('recepcion.emitir'))->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.emitir.consultar'), ['numero' => '3001'])->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.emitir.store'))->assertForbidden();
            $this->actingAs($quien)->post(route('recepcion.reenviar', $tarjeta))->assertForbidden();
        }

        $this->assertSame(1, Tarjeta::count());
    }

    public function test_p2_1_13_codigos_y_tokens_unicos_sin_caracteres_confusos(): void
    {
        $codigos = [];
        $tokens = [];

        for ($i = 0; $i < 1000; $i++) {
            $codigos[] = Tarjeta::nuevoCodigo();
            $tokens[] = Tarjeta::nuevoToken();
        }

        $this->assertCount(1000, array_unique($tokens));
        $this->assertGreaterThan(995, count(array_unique($codigos)), 'Los códigos se repiten demasiado');

        foreach ($codigos as $codigo) {
            $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', $codigo);
        }

        foreach ($tokens as $token) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $token);
        }

        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $url = Tarjeta::sole()->urlConsulta();
        $this->assertStringNotContainsString('3001', $url);
        $this->assertStringNotContainsString('Prueba', $url);
    }

    public function test_p2_1_14_la_foto_guarda_habitaciones_y_titular_sin_contacto(): void
    {
        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());

        $ref = ReservaRef::sole();
        $this->assertSame('Huésped de Prueba', $ref->nombre_titular);
        $this->assertSame(101, $ref->habitaciones[0]['habitacion']);
        $this->assertSame('DI', $ref->habitaciones[0]['regimen']);

        $fila = json_encode(DB::table('reservas_ref')->first());
        $this->assertStringNotContainsString('huesped@prueba.test', $fila);
        $this->assertStringNotContainsString('4120000000', $fila);

        // La foto sirve de respaldo: reconstruye la misma regla.
        $this->assertSame(3, $ref->comoReservaIcg()->personasConDerecho(now()->toImmutable()));
    }

    public function test_p2_1_16_pagina_del_huesped_muestra_hoy_y_la_estadia_sin_datos_personales(): void
    {
        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $tarjeta = Tarjeta::sole();
        $this->entregar($tarjeta, '2026-12-10 08:00:00');
        $this->entregar($tarjeta, '2026-12-11 07:30:00');

        $respuesta = $this->get($tarjeta->urlConsulta())->assertOk();

        // Hoy (día 11): le corresponden 3, entregado 1, pendientes 2.
        // Estadía: entregados 2; pendientes 2 de hoy + 3 el 12 + 3 el 13 = 8.
        $respuesta->assertSeeInOrder(['Hoy', 'Le corresponden', '3', 'Entregados', '1', 'Pendientes', '2'])
            ->assertSeeInOrder(['En su estadía', 'Entregados', '2', 'Pendientes', '8'])
            ->assertSee('El desayuno no tomado en el día no se acumula.')
            ->assertSee($tarjeta->codigo)
            ->assertDontSee('Huésped de Prueba')
            ->assertDontSee('3001')
            ->assertDontSee('huesped@prueba.test')
            ->assertDontSee('4120000000');

        // Si el ICG no responde, usa la foto y lo avisa.
        $this->icg->simularCaida();
        $this->get($tarjeta->urlConsulta())->assertOk()->assertSee('el sistema de reservas no respondió')->assertSeeInOrder(['Pendientes', '2']);
    }

    public function test_despues_del_cierre_lo_de_hoy_ya_no_esta_pendiente(): void
    {
        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $url = Tarjeta::sole()->urlConsulta();

        // 10:30 todavía se puede retirar: hoy 3 pendientes; estadía 3 + 3 (día 12) + 3 (día 13) = 9.
        $this->travelTo('2026-12-11 10:30:00');
        $this->get($url)->assertSeeInOrder(['Pendientes', '3'])->assertSeeInOrder(['En su estadía', 'Pendientes', '9'])
            ->assertDontSee('El desayuno de hoy ya cerró');

        // 13:17: lo de hoy se perdió. Hoy 0 pendientes; estadía solo los días 12 y 13 = 6.
        $this->travelTo('2026-12-11 13:17:00');
        $this->get($url)->assertSeeInOrder(['Le corresponden', '3', 'Entregados', '0', 'Pendientes', '0'])
            ->assertSeeInOrder(['En su estadía', 'Entregados', '0', 'Pendientes', '6'])
            ->assertSee('El desayuno de hoy ya cerró (10:30).');
    }

    public function test_p2_1_17_pagina_del_huesped_es_solo_lectura(): void
    {
        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $url = Tarjeta::sole()->urlConsulta();

        $this->get($url)->assertDontSee('<form', false)->assertDontSee('<button', false);

        foreach (['post', 'put', 'patch', 'delete'] as $metodo) {
            $this->{$metodo}($url)->assertStatus(405);
        }
    }

    public function test_p2_1_18_token_inexistente_o_tarjeta_no_activa_y_limite_de_consultas(): void
    {
        $this->get(route('tarjeta.consulta', str_repeat('a', 48)))->assertOk()->assertSee('No encontramos esta tarjeta');
        $this->get(route('tarjeta.consulta', 'no-es-un-token'))->assertOk()->assertSee('No encontramos esta tarjeta');

        $this->reservaDi();
        app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
        $tarjeta = Tarjeta::sole();
        $tarjeta->update(['estado' => Tarjeta::ANULADA]);

        $this->get($tarjeta->urlConsulta())->assertOk()->assertSee('Anulada')->assertDontSee('Le corresponden')->assertDontSee('Huésped de Prueba');

        for ($i = 0; $i < 30; $i++) {
            $this->get($tarjeta->urlConsulta());
        }

        $this->get($tarjeta->urlConsulta())->assertStatus(429);
    }
}
