<?php

namespace Tests\Feature\Fase4_1;

use App\Mail\AvisoSemanalMail;
use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Entregas\Entrega;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgFalso;
use App\Support\Tableros\Tablero;
use App\Support\Tarjetas\Emision;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/** Fase 4.1 · Base de la v0.1: administrador financiero, solo USD, semanas, aviso semanal y configuración (docs/PROPUESTA-FASE-4.1.md). */
class BaseV01Test extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Viernes 20/11/2026: semana 2026-S47 (16 al 22/11).
        $this->travelTo('2026-11-20 08:00:00');
        $this->app->instance(ProcesadorEnvios::class, new class(app(CanalWhatsapp::class)) extends ProcesadorEnvios
        {
            public function procesarVarios(iterable $ids): void {}
        });
        User::create(['name' => 'Cajero Lobby', 'usuario' => 'cajero2', 'rol' => User::CAJERO_RESTAURANTE,
            'restaurante_id' => Restaurante::where('nombre', 'Café del Lobby')->value('id'), 'password' => 'clave-de-prueba-1', 'activo' => true]);
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    private function tarjeta(string $numero): Tarjeta
    {
        $this->icg->agregarReserva($numero, '2026-11-20', '2026-12-05', lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-11-20', salida: '2026-12-05', checkinEn: '2026-11-20 07:00:00'),
        ]);

        return app(Emision::class)->emitir($numero, null, null, true, $this->usuario('recepcion'));
    }

    private function entregar(Tarjeta $tarjeta, int $cantidad, string $cajero = 'cajero'): void
    {
        $l = app(Entrega::class)->entregar($tarjeta->codigo, $cantidad, (string) Str::uuid(), $this->usuario($cajero));
        $this->assertNull($l->motivo, $l->mensaje);
    }

    /** Semana S47: Las Palmas 2 y Lobby 3, a 9 USD de costo cada uno. */
    private function semana47(): void
    {
        $this->entregar($this->tarjeta('3001'), 2);
        $this->entregar($this->tarjeta('3002'), 3, 'cajero2');
    }

    public function test_p4_1_01_administrador_financiero_entra_a_indicadores_y_nada_mas(): void
    {
        $this->actingAs($this->usuario('admin'))->post(route('admin.usuarios.store'), [
            'name' => 'Finanzas Dos', 'usuario' => 'finanzas2', 'rol' => User::ADMIN_FINANCIERO,
            'password' => 'clave-de-prueba-1', 'password_confirmation' => 'clave-de-prueba-1', 'activo' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Administrador financiero', User::where('usuario', 'finanzas2')->sole()->etiquetaRol());

        $financiero = $this->usuario('financiero');
        $this->actingAs($financiero)->get('/')->assertRedirect(route('financiero.indicadores'));
        $this->actingAs($financiero)->get(route('financiero.indicadores'))->assertOk()
            ->assertSee('Administrador financiero')->assertSee('Semana 2026-S47');
        $this->actingAs($financiero)->get(route('financiero.indicadores.pdf'))->assertOk();

        foreach (['admin.panel', 'admin.hotel.edit', 'admin.usuarios.index', 'gerente.indicadores', 'recepcion.emitir', 'caja.escaner',
            'restaurante.tablero', 'restaurante.contingencia.index', 'admin.contingencia.index'] as $ruta) {
            $this->actingAs($financiero)->get(route($ruta))->assertForbidden();
        }

        foreach (['gerente', 'recepcion', 'cajero', 'restaurante'] as $otro) {
            $this->actingAs($this->usuario($otro))->get(route('financiero.indicadores'))->assertForbidden();
        }
    }

    public function test_p4_1_02_ninguna_pantalla_ni_pdf_muestra_bolivares_ni_tasa(): void
    {
        $this->icg->agregarTasa('2026-11-20', '900.00000000');
        $this->semana47();

        $pantallas = [
            'admin' => ['admin.panel', 'admin.hotel.edit', 'admin.periodos.index', 'admin.indicadores'],
            'gerente' => ['gerente.indicadores'],
            'financiero' => ['financiero.indicadores'],
            'restaurante' => ['restaurante.tablero'],
        ];

        foreach ($pantallas as $usuario => $rutas) {
            foreach ($rutas as $ruta) {
                $texto = strip_tags($this->actingAs($this->usuario($usuario))->get(route($ruta))->assertOk()->getContent());
                $this->assertDoesNotMatchRegularExpression('/\bBs\b|\bTasa\b|900,00/u', $texto, "{$ruta} muestra bolívares o tasa");
            }
        }

        $t = new Tablero(Periodo::where('codigo', '2026-S47')->sole());
        foreach ([
            view('pdf.tablero-hotel', ['hotel' => Hotel::actual(), 'periodo' => $t->periodo, 'resumen' => $t->resumen(), 'anio' => $t->ultimas12(), 'aPagar' => $t->aPagar(),
                'totalAPagar' => $t->totalAPagar(), 'pendientes' => $t->contingenciasPendientes(), 'noConsumidos' => $t->noConsumidos(), 'alertas' => $t->alertas(), 'rechazosPorMotivo' => collect()])->render(),
            (new AvisoSemanalMail(Hotel::actual(), $t->periodo, $t->aPagar(), $t->totalAPagar()))->render(),
        ] as $html) {
            $this->assertDoesNotMatchRegularExpression('/\bBs\b|\bTasa\b/u', strip_tags($html));
            $this->assertStringContainsString('45,00', $html);
        }
    }

    public function test_p4_1_05_la_migracion_pasa_cada_entrega_y_ajuste_a_la_semana_de_su_fecha(): void
    {
        $this->semana47();
        $this->travelTo('2026-11-30 08:00:00');
        $this->entregar(Tarjeta::orderBy('id')->firstOrFail(), 1);
        $hotel = Hotel::actual();

        // Forma de V0: todo en el periodo mensual 2026-11 y un ajuste del mes.
        $mensual = DB::table('periodos')->insertGetId(['hotel_id' => $hotel->id, 'anio' => 2026, 'mes' => 11, 'codigo' => '2026-11', 'estado' => 'CERRADO', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('consumos')->update(['periodo_id' => $mensual]);
        DB::table('ajustes')->insert(['periodo_id' => $mensual, 'periodo_ajustado_id' => $mensual, 'restaurante_id' => Restaurante::value('id'), 'monto_usd' => '-4.50',
            'motivo' => 'Ajuste de prueba', 'creado_por' => $this->usuario('gerente')->id, 'created_at' => '2026-11-21 14:00:00', 'updated_at' => '2026-11-21 14:00:00']);
        $total = (string) Consumo::sum('costo_usd');

        $migracion = require database_path('migrations/2026_12_20_000001_v01_base.php');
        (new ReflectionMethod($migracion, 'pasarASemanas'))->invoke($migracion);

        $this->assertSame(['2026-S47' => 5, '2026-S49' => 1], Consumo::with('periodo')->get()->countBy(fn ($c) => $c->periodo->codigo)->sortKeys()->all());
        $this->assertSame('2026-S47', Periodo::find(DB::table('ajustes')->value('periodo_id'))->codigo);
        $this->assertSame($total, (string) Consumo::sum('costo_usd'));
        $this->assertNull(Periodo::find($mensual)->semana, 'El periodo mensual de V0 queda como historia');
        $this->assertSame(0, Consumo::where('periodo_id', $mensual)->count());
    }

    public function test_p4_1_06_indicadores_por_semana_y_ultimas_12(): void
    {
        $this->semana47();
        $this->travelTo('2026-12-01 08:00:00');
        $this->entregar(Tarjeta::orderBy('id')->firstOrFail(), 1);

        $this->actingAs($this->usuario('financiero'));
        $this->get(route('financiero.indicadores'))->assertOk()
            ->assertSee('Semana 2026-S49 · Del 30/11 al 06/12/2026')
            ->assertSeeInOrder(['Desayunos entregados', '1', 'USD 9,00'])
            ->assertSeeInOrder(['Últimas 12 semanas', '2026-S47', '5', '45,00', '2026-S49', '1', '9,00', 'Total de las 12 semanas', '6', '54,00']);
        $this->get(route('financiero.indicadores', ['periodo' => '2026-S47']))
            ->assertSeeInOrder(['Desayunos entregados', '5', 'USD 45,00'])
            ->assertSeeInOrder(['A pagar por restaurante', 'Café del Lobby', '3', '27,00', 'Restaurante Las Palmas', '2', '18,00', 'Total de la semana', '5', '45,00']);
    }

    public function test_p4_1_07_aviso_semanal_a_gerente_financiero_y_adicionales(): void
    {
        Mail::fake();
        $this->semana47();
        Hotel::actual()->update(['correo_gerente' => 'gerente@prueba.test', 'correo_financiero' => 'finanzas@prueba.test',
            'correos_aviso_semanal' => 'uno@prueba.test, dos@prueba.test, gerente@prueba.test']);

        // Lunes siguiente a las 07:00: va la semana anterior (S47).
        $this->travelTo('2026-11-23 07:00:00');
        $this->artisan('avisos:semanal')->assertSuccessful()->expectsOutputToContain('Aviso de la semana 2026-S47 enviado a 4 correo(s).');

        Mail::assertSent(AvisoSemanalMail::class, function (AvisoSemanalMail $m) {
            foreach (['gerente@prueba.test', 'finanzas@prueba.test', 'uno@prueba.test', 'dos@prueba.test'] as $correo) {
                $this->assertTrue($m->hasTo($correo), "Falta {$correo}");
            }
            $m->assertSeeInText('Desayunos de la semana 2026-S47')->assertSeeInText('Del 16/11 al 22/11/2026')
                ->assertSeeInText('Café del Lobby: 3 desayuno(s) · USD 27,00')->assertSeeInText('Restaurante Las Palmas: 2 desayuno(s) · USD 18,00')
                ->assertSeeInText('Total de la semana: 5 desayuno(s) · USD 45,00')->assertSeeInText('no cierra ni paga nada');

            return $m->semana->codigo === '2026-S47';
        });
        Mail::assertSentCount(1);
        $this->assertSame(1, Auditoria::where('accion', 'AVISO_SEMANAL_ENVIADO')->count());
        $this->assertSame(0, Consumo::where('estado_aprobacion', '!=', Consumo::APROBADO)->count(), 'El aviso no cambia nada');

        // Sin ningún correo: no se envía y queda en la auditoría.
        Hotel::actual()->update(['correo_gerente' => null, 'correo_financiero' => null, 'correos_aviso_semanal' => null]);
        $this->artisan('avisos:semanal')->assertFailed();
        Mail::assertSentCount(1);
        $this->assertSame(1, Auditoria::where('accion', 'AVISO_SEMANAL_SIN_CORREO')->count());

        // Programado los lunes a las 07:00, solo en production.
        $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'avisos:semanal'));
        $this->assertSame('0 7 * * 1', $evento->expression);
        $this->assertSame(['production'], $evento->environments);
    }

    public function test_p4_1_08_correos_adicionales_con_uno_mal_escrito(): void
    {
        $this->actingAs($this->usuario('admin'))->put(route('admin.hotel.update'), [
            'nombre' => 'GH Guaparo Inn', 'correos_aviso_semanal' => 'uno@prueba.test, dos-sin-arroba.test',
        ])->assertSessionHasErrors(['correos_aviso_semanal' => 'El correo «dos-sin-arroba.test» no es válido. Sepáralos con comas.']);

        $this->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'articulos_desayuno' => '2173, DES'])->assertSessionHasErrors('articulos_desayuno');
        $this->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'carta_blanca_campos' => 'CARGOCOMTC'])->assertSessionHasErrors('carta_blanca_campos');
        $this->assertNull(Hotel::actual()->correos_aviso_semanal);
    }

    public function test_p4_1_09_configuracion_nueva_se_guarda_y_queda_en_la_auditoria(): void
    {
        $hotel = Hotel::actual();
        $this->assertSame(['2173'], $hotel->articulosDesayuno());
        $this->assertFalse($hotel->bebes_desayunan);
        $this->assertSame(['CARGOCOMTC' => 'T'], $hotel->camposCartaBlanca());

        $this->actingAs($this->usuario('admin'))->get(route('admin.hotel.edit'))->assertOk()
            ->assertSee('Artículos de desayuno adicional')->assertSee('Los bebés desayunan')->assertSee('Campos de carta blanca')
            ->assertSee('Correo del administrador financiero')->assertSee('Otros correos del aviso semanal');

        $this->put(route('admin.hotel.update'), [
            'nombre' => 'GH Guaparo Inn', 'correo_financiero' => 'finanzas@prueba.test', 'correos_aviso_semanal' => ' Uno@Prueba.test ,dos@prueba.test,',
            'articulos_desayuno' => '2173,2529 , 1712', 'bebes_desayunan' => '1', 'carta_blanca_campos' => 'cargocomtc = T, OTRO=S', 'carta_blanca_limite' => 'limite_carta',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.hotel.edit'));

        $hotel->refresh();
        $this->assertSame('uno@prueba.test, dos@prueba.test', $hotel->correos_aviso_semanal);
        $this->assertSame('2173, 2529, 1712', $hotel->articulos_desayuno);
        $this->assertTrue($hotel->bebes_desayunan);
        $this->assertSame(['CARGOCOMTC' => 'T', 'OTRO' => 'S'], $hotel->camposCartaBlanca());
        $this->assertSame('LIMITE_CARTA', $hotel->carta_blanca_limite);

        $auditoria = Auditoria::where('accion', 'HOTELES_CAMBIO')->latest('id')->firstOrFail();
        $this->assertSame('2173, 2529, 1712', $auditoria->despues['articulos_desayuno'] ?? null);
        $this->assertTrue((bool) ($auditoria->despues['bebes_desayunan'] ?? false));

        // La comida guarda su artículo del ICG (R6).
        $comida = Producto::desayuno();
        $this->put(route('admin.comidas.update', $comida->id), ['nombre' => $comida->nombre, 'tipo' => $comida->tipo, 'codigo_icg' => '2173',
            'precio_venta_usd' => $comida->precio_venta_usd, 'costo_base_usd' => $comida->costo_base_usd, 'activo' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('2173', $comida->fresh()->codigo_icg);
    }

    public function test_p4_1_10_sin_cierre_automatico_ni_reportes_mensuales(): void
    {
        $this->assertArrayNotHasKey('periodos:cerrar', Artisan::all());
        $this->assertNull(collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'periodos:cerrar')));

        $rutas = collect(Route::getRoutes()->getRoutes())->map->getName()->filter();
        $this->assertSame([], $rutas->filter(fn ($n) => str_contains($n, 'reportes.') || str_contains($n, 'ajustes.'))->values()->all());

        $this->actingAs($this->usuario('gerente'))->get(route('gerente.indicadores'))->assertOk()
            ->assertDontSee('Ajustes de cuadre')->assertDontSee('>Reportes<', false);
    }
}
