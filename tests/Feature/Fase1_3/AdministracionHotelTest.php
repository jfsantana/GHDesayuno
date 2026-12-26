<?php

namespace Tests\Feature\Fase1_3;

use App\Models\Auditoria;
use App\Models\Consumo;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\ReservaRef;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use App\Models\TasaCambio;
use App\Models\TipoComida;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdministracionHotelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('usuario', 'admin')->first();
    }

    private function restaurante(array $cambios = []): array
    {
        return $cambios + ['nombre' => 'Bar de la Piscina', 'empresa' => 'Piscina Bar, C.A.', 'rif' => 'J-12345678-9', 'email' => 'piscina@restaurante.test', 'activo' => 1];
    }

    private function comida(array $cambios = []): array
    {
        // Fase 4.7: toda comida lleva un artículo del ICG que exista y que no tenga otra comida.
        return $cambios + ['codigo' => 'DES-CON', 'tipo' => Producto::DESAYUNO, 'nombre' => 'Desayuno continental', 'codigo_icg' => '1712', 'precio_venta_usd' => '10.00', 'costo_base_usd' => '7.50', 'activo' => 1];
    }

    public function test_p1_3_01_crear_editar_y_desactivar_un_restaurante_queda_auditado(): void
    {
        $this->actingAs($this->admin())->post(route('admin.restaurantes.store'), $this->restaurante())
            ->assertRedirect(route('admin.restaurantes.index'));
        $restaurante = Restaurante::where('nombre', 'Bar de la Piscina')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.restaurantes.update', $restaurante), $this->restaurante(['email' => 'nuevo@restaurante.test']))
            ->assertRedirect(route('admin.restaurantes.index'));
        $this->actingAs($this->admin())->put(route('admin.restaurantes.update', $restaurante), $this->restaurante(['email' => 'nuevo@restaurante.test', 'activo' => 0]));

        $restaurante->refresh();
        $this->assertSame('nuevo@restaurante.test', $restaurante->email);
        $this->assertFalse($restaurante->activo);
        $this->assertSame(1, Auditoria::where('accion', 'RESTAURANTES_ALTA')->where('entidad_id', $restaurante->id)->count());
        $this->assertSame(2, Auditoria::where('accion', 'RESTAURANTES_CAMBIO')->where('entidad_id', $restaurante->id)->count());
        $this->assertSame($this->admin()->id, Auditoria::where('accion', 'RESTAURANTES_ALTA')->where('entidad_id', $restaurante->id)->value('usuario_id'));
    }

    public function test_p1_3_10_restaurante_sin_empresa_rif_o_correo_es_rechazado(): void
    {
        foreach (['empresa' => 'Escribe la razón social de la empresa que opera el restaurante.', 'rif' => 'Escribe el RIF de la empresa.', 'email' => 'Escribe el correo del restaurante.'] as $campo => $mensaje) {
            $this->actingAs($this->admin())->post(route('admin.restaurantes.store'), $this->restaurante([$campo => '']))
                ->assertSessionHasErrors([$campo => $mensaje]);
        }

        $this->assertFalse(Restaurante::where('nombre', 'Bar de la Piscina')->exists());
    }

    public function test_p1_3_11_dos_comidas_con_el_mismo_codigo(): void
    {
        $this->actingAs($this->admin())->post(route('admin.comidas.store'), $this->comida(['codigo' => 'des']))
            ->assertSessionHasErrors(['codigo' => 'Ya existe una comida con ese código.']);
    }

    public function test_p1_3_02_crear_una_comida_de_cada_tipo_con_version_1(): void
    {
        // Fase 4.8: cada tipo necesita su horario.
        TipoComida::query()->update(['activo' => true]);
        TipoComida::olvidar();

        foreach (Producto::tipos() as $i => $tipo) {
            $this->icg->agregarArticulo("90{$i}", "COMIDA {$i}");
            $this->actingAs($this->admin())->post(route('admin.comidas.store'), $this->comida(['codigo' => "NUEVA-{$i}", 'tipo' => $tipo, 'codigo_icg' => "90{$i}", 'precio_venta_usd' => '10,50']))
                ->assertRedirect(route('admin.comidas.index'));

            $comida = Producto::where('codigo', "NUEVA-{$i}")->firstOrFail();
            $this->assertSame(1, $comida->version);
            $this->assertSame($tipo, $comida->tipo);
            $this->assertSame('10.50', $comida->precio_venta_usd);
            $this->assertSame('7.50', $comida->costo_base_usd);
        }
    }

    public function test_p1_3_12_comida_con_costo_mayor_que_el_precio_o_sin_costo(): void
    {
        $this->actingAs($this->admin())->post(route('admin.comidas.store'), $this->comida(['costo_base_usd' => '11']))
            ->assertSessionHasErrors(['costo_base_usd' => 'El costo base no puede ser mayor que el precio de venta.']);

        $this->actingAs($this->admin())->post(route('admin.comidas.store'), $this->comida(['costo_base_usd' => '']))
            ->assertSessionHasErrors(['costo_base_usd' => 'Escribe el costo base que se le paga al restaurante.']);

        $this->assertFalse(Producto::where('codigo', 'DES-CON')->exists());
    }

    public function test_p1_3_03_cambiar_el_precio_crea_version_y_la_tarjeta_conserva_el_precio(): void
    {
        $comida = Producto::where('codigo', 'DES')->firstOrFail();
        $linea = $this->lineaDeTarjeta($comida);

        $this->actingAs($this->admin())->put(route('admin.comidas.update', $comida), $this->comida([
            'codigo' => 'X', 'nombre' => $comida->nombre, 'codigo_icg' => '2660', 'precio_venta_usd' => '14', 'costo_base_usd' => '9',
        ]))->assertRedirect(route('admin.comidas.index'));

        $comida->refresh();
        $nueva = Producto::vigentes()->where('codigo', 'DES')->firstOrFail();

        $this->assertNotNull($comida->cerrado_en);
        $this->assertSame(2, $nueva->version);
        $this->assertSame('14.00', $nueva->precio_venta_usd);
        $this->assertSame('12.00', $linea->fresh()->precio_venta_usd);
        $this->assertSame($comida->id, $linea->fresh()->producto_id);
        $this->assertSame('DES', $nueva->codigo);
    }

    public function test_cambiar_solo_el_nombre_no_crea_version(): void
    {
        $comida = Producto::where('codigo', 'DES')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.comidas.update', $comida), $this->comida([
            'nombre' => 'Desayuno americano completo', 'codigo_icg' => '2660', 'precio_venta_usd' => '12', 'costo_base_usd' => '9',
        ]));

        $this->assertSame(1, Producto::where('codigo', 'DES')->count());
        $this->assertSame('Desayuno americano completo', $comida->fresh()->nombre);
    }

    public function test_p1_3_13_costo_propio_de_un_restaurante_o_costo_base(): void
    {
        [$a, $b] = Restaurante::orderBy('id')->take(2)->get();
        $desayuno = Producto::vigentes()->where('codigo', 'DES')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.restaurantes.costos.guardar', $a), ['costos' => ['DES' => '8']])
            ->assertRedirect();

        // La entrega (fase 2.4) guarda el costo que da costoDe().
        $this->assertSame('8.00', $a->costoDe($desayuno));
        $this->assertSame('9.00', $b->costoDe($desayuno));
    }

    public function test_p1_3_14_cambiar_el_costo_no_altera_las_entregas_anteriores(): void
    {
        $a = Restaurante::orderBy('id')->first();
        $desayuno = Producto::vigentes()->where('codigo', 'DES')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.restaurantes.costos.guardar', $a), ['costos' => ['DES' => '8']]);
        $anterior = $this->entrega($a, $desayuno, $a->costoDe($desayuno));

        $this->actingAs($this->admin())->put(route('admin.restaurantes.costos.guardar', $a), ['costos' => ['DES' => '7,50']]);

        $this->assertSame('8.00', $anterior->fresh()->costo_usd);
        $this->assertSame('7.50', $a->costoDe($desayuno));
        $this->assertSame(2, $a->costos()->where('producto_codigo', 'DES')->count());

        // Vacío: vuelve al costo base.
        $this->actingAs($this->admin())->put(route('admin.restaurantes.costos.guardar', $a), ['costos' => ['DES' => '']]);
        $this->assertSame('9.00', $a->costoDe($desayuno));
    }

    public function test_costo_de_restaurante_mayor_que_el_precio_es_rechazado(): void
    {
        $a = Restaurante::orderBy('id')->first();

        $this->actingAs($this->admin())->put(route('admin.restaurantes.costos.guardar', $a), ['costos' => ['DES' => '13']])
            ->assertSessionHasErrors('costos.DES');

        $this->assertSame(0, $a->costos()->count());
    }

    public function test_p1_3_15_el_gerente_no_configura(): void
    {
        $gerente = User::where('usuario', 'gerente')->first();
        $restaurante = Restaurante::first();
        $comida = Producto::first();

        foreach ([
            ['get', route('admin.hotel.edit')], ['put', route('admin.hotel.update')],
            ['get', route('admin.comidas.index')], ['post', route('admin.comidas.store')], ['put', route('admin.comidas.update', $comida)],
            ['get', route('admin.restaurantes.index')], ['post', route('admin.restaurantes.store')],
            ['put', route('admin.restaurantes.costos.guardar', $restaurante)],
            ['get', route('admin.usuarios.index')], ['post', route('admin.usuarios.store')],
            ['get', route('admin.periodos.index')],
        ] as [$metodo, $url]) {
            $this->actingAs($gerente)->{$metodo}($url)->assertForbidden();
        }
    }

    public function test_p1_3_16_comidas_y_restaurantes_se_paginan_y_conservan_filtros(): void
    {
        $hotel = Hotel::actual();

        foreach (range(1, 20) as $i) {
            $hotel->productos()->create(['codigo' => "CEN-{$i}", 'tipo' => Producto::CENA, 'nombre' => "Cena {$i}", 'precio_venta_usd' => 10, 'costo_base_usd' => 5]);
            $hotel->restaurantes()->create(['nombre' => "Local {$i}", 'empresa' => 'X, C.A.', 'rif' => 'J-1234567-0', 'email' => "l{$i}@restaurante.test"]);
        }

        $this->actingAs($this->admin())->get(route('admin.comidas.index', ['tipo' => Producto::CENA]))
            ->assertOk()->assertSee('tipo=CENA&amp;page=2', false);

        $this->actingAs($this->admin())->get(route('admin.restaurantes.index', ['estado' => 'activo']))
            ->assertOk()->assertSee('estado=activo&amp;page=2', false);

        $this->actingAs($this->admin())->get(route('admin.restaurantes.costos', Restaurante::first()))
            ->assertOk()->assertSee('page=2', false);
    }

    public function test_p1_3_04_y_05_usuario_y_restaurante(): void
    {
        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Caja', 'usuario' => 'caja2', 'rol' => User::ADMIN_RESTAURANTE, 'password' => 'una-clave-larga9',
        ])->assertSessionHasErrors(['restaurante_id' => 'Elige el restaurante de esta persona.']);

        $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'name' => 'Gerencia', 'usuario' => 'gerente2', 'rol' => User::GERENTE_HOTEL, 'password' => 'una-clave-larga9',
            'restaurante_id' => Restaurante::first()->id,
        ])->assertSessionHasErrors(['restaurante_id' => 'Solo el cajero y el administrativo de restaurante llevan restaurante.']);
    }

    public function test_p1_3_06_datos_de_envio_se_guardan_y_no_se_muestran_claves(): void
    {
        config([
            'database.connections.icg.host' => 'servidor-icg-secreto',
            'database.connections.icg.password' => 'CLAVE-ICG-SECRETA',
            'database.connections.mysql.password' => 'CLAVE-MYSQL-SECRETA',
            'mail.mailers.smtp.password' => 'CLAVE-CORREO-SECRETA',
            'services.whatsapp.token' => 'TOKEN-WHATSAPP-SECRETO',
        ]);

        $datos = [
            'nombre' => 'GH Guaparo Inn', 'ciudad' => 'Valencia', 'correo_remitente' => 'reservas@hotel.test',
            'nombre_remitente' => 'Reservas GHINN', 'whatsapp_numero' => '+58 412 0000000', 'whatsapp_plantilla' => 'tarjeta_desayuno',
            'mensaje_huesped' => '¡Buen provecho!', 'correo_alertas' => 'alertas@hotel.test', 'correo_gerente' => 'gerente@hotel.test',
        ];

        $this->actingAs($this->admin())->put(route('admin.hotel.update'), $datos)->assertRedirect(route('admin.hotel.edit'));
        $this->assertDatabaseHas('hoteles', $datos);

        $pagina = $this->actingAs($this->admin())->get(route('admin.hotel.edit'))->assertOk()->getContent();

        foreach (['servidor-icg-secreto', 'CLAVE-ICG-SECRETA', 'CLAVE-MYSQL-SECRETA', 'CLAVE-CORREO-SECRETA', 'TOKEN-WHATSAPP-SECRETO', config('app.key')] as $secreto) {
            $this->assertStringNotContainsString($secreto, $pagina);
        }

        $this->assertStringNotContainsString('CLAVE-', Auditoria::all()->toJson());
    }

    public function test_el_logo_del_hotel_se_sube_y_se_reemplaza(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'logo' => UploadedFile::fake()->image('logo.png', 200, 200)]);
        $primero = Hotel::actual()->logo;
        Storage::disk('public')->assertExists($primero);

        $this->actingAs($this->admin())->put(route('admin.hotel.update'), ['nombre' => 'GH Guaparo Inn', 'logo' => UploadedFile::fake()->image('otro.png', 200, 200)]);
        Storage::disk('public')->assertMissing($primero);
    }

    public function test_probar_icg_sin_configurar_avisa_sin_detalles(): void
    {
        $this->actingAs($this->admin())->post(route('admin.hotel.probar-icg'))
            ->assertRedirect(route('admin.hotel.edit'))
            ->assertSessionHas('aviso', 'El ICG no responde. Avisa a soporte.');
    }

    public function test_p1_3_07_ningun_request_acepta_periodo_id(): void
    {
        foreach (File::allFiles(app_path('Http')) as $archivo) {
            $this->assertStringNotContainsString('periodo_id', $archivo->getContents(), "{$archivo->getRelativePathname()} no debe recibir periodo_id");
        }
    }

    /** V0.1 R32: semanas de lunes a domingo, solo consulta, sin estado ni cierre. */
    public function test_periodos_muestra_las_semanas_sin_cierre(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 16));

        $this->actingAs($this->admin())->get(route('admin.periodos.index'))
            ->assertOk()
            ->assertSee('2026-S51')->assertSee('Del 14/12 al 20/12/2026')
            ->assertDontSee('Cerrar periodo')->assertDontSee('automático');
    }

    public function test_pantallas_del_administrador_sin_vocabulario_prohibido(): void
    {
        $restaurante = Restaurante::first();
        $comida = Producto::first();

        foreach ([
            route('admin.panel'), route('admin.hotel.edit'), route('admin.periodos.index'),
            route('admin.restaurantes.index'), route('admin.restaurantes.create'), route('admin.restaurantes.edit', $restaurante),
            route('admin.restaurantes.costos', $restaurante), route('admin.comidas.index'), route('admin.comidas.create'),
            route('admin.comidas.edit', $comida), route('admin.usuarios.index'), route('admin.usuarios.create'),
        ] as $url) {
            $texto = Str::lower(strip_tags($this->actingAs($this->admin())->get($url)->assertOk()->getContent()));

            foreach (['evento', 'puesto', 'iglesia', 'cobrar', 'pago'] as $palabra) {
                $this->assertDoesNotMatchRegularExpression("/\\b{$palabra}/u", $texto, "\"{$palabra}\" aparece en {$url}");
            }
        }
    }

    private function lineaDeTarjeta(Producto $comida): TarjetaLinea
    {
        $reserva = ReservaRef::create(['num_reserva' => 'R-1', 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'estado_icg' => 3, 'nombre_titular' => 'Titular', 'leida_en' => now()]);
        $tarjeta = Tarjeta::create(['codigo' => 'ABC234', 'token_qr' => str_repeat('a', 64), 'reserva_ref_id' => $reserva->id, 'valido_desde' => '2026-12-10', 'valido_hasta' => '2026-12-12', 'total_usd' => 24, 'estado' => Tarjeta::ACTIVA, 'origen' => Tarjeta::RECEPCION, 'emitida_en' => now()]);

        return TarjetaLinea::create(['tarjeta_id' => $tarjeta->id, 'producto_id' => $comida->id, 'cantidad' => 2, 'precio_venta_usd' => $comida->precio_venta_usd]);
    }

    private function entrega(Restaurante $restaurante, Producto $comida, string $costo): Consumo
    {
        $linea = $this->lineaDeTarjeta($comida);
        $tasa = TasaCambio::create(['fecha' => now()->toDateString(), 'tasa' => 40, 'origen' => TasaCambio::USUARIO]);

        return Consumo::create([
            'tarjeta_linea_id' => $linea->id, 'periodo_id' => Periodo::actual(Hotel::actual())->id, 'restaurante_id' => $restaurante->id,
            'producto_id' => $comida->id, 'precio_venta_usd' => $comida->precio_venta_usd, 'costo_usd' => $costo, 'tasa_id' => $tasa->id,
            'costo_bs' => bcmul($costo, '40', 2), 'escaneado_por' => User::where('usuario', 'cajero')->value('id'),
            'entregado_en' => now(), 'escaneado_en' => now(), 'operacion' => (string) Str::uuid(),
            'origen' => Consumo::ESCANEO, 'estado_aprobacion' => Consumo::APROBADO,
        ]);
    }
}
