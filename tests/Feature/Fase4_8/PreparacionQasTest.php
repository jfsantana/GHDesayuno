<?php

namespace Tests\Feature\Fase4_8;

use App\Models\Producto;
use App\Models\User;
use App\Support\Envios\DesvioPruebas;
use App\Support\Icg\IcgIncompleto;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Version;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use Tests\TestCase;

/** Fase 4.8 · Parte B · Preparación para QAS: versión al pie y aviso del ICG incompleto. */
class PreparacionQasTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private string $archivo;

    private ?string $respaldo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = base_path('VERSION');
        // Si el desarrollador tiene su VERSION, se aparta mientras corre la prueba y se devuelve al terminar (antes se borraba).
        $this->respaldo = is_file($this->archivo) ? (string) file_get_contents($this->archivo) : null;
        @unlink($this->archivo);
        Version::olvidar();
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);

        if ($this->respaldo !== null) {
            file_put_contents($this->archivo, $this->respaldo);
        }

        Version::olvidar();
        parent::tearDown();
    }

    private function usuario(string $usuario): User
    {
        return User::where('usuario', $usuario)->firstOrFail();
    }

    public function test_p4_8_01_la_version_del_paquete_sale_al_pie(): void
    {
        file_put_contents($this->archivo, "v0.1-fase-4.8\n");

        $this->get(route('login'))->assertOk()->assertSee('Desayunos GH · v0.1-fase-4.8');
        $this->actingAs($this->usuario('admin'))->get(route('admin.panel'))->assertSee('Desayunos GH · v0.1-fase-4.8');
        $this->actingAs($this->usuario('cajero'))->get(route('caja.escaner'))->assertSee('Desayunos GH · v0.1-fase-4.8');
    }

    public function test_p4_8_02_un_archivo_version_raro_no_se_muestra(): void
    {
        file_put_contents($this->archivo, '<script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', Version::actual());
    }

    public function test_p4_8_02b_sin_archivo_version_en_desarrollo_lee_la_carpeta_git(): void
    {
        if (! is_dir(base_path('.git'))) {
            $this->markTestSkipped('Sin carpeta .git.');
        }

        $this->assertMatchesRegularExpression('/^[\w.\-+@\/]+ \(desarrollo\)$/', Version::actual());
    }

    public function test_p4_8_03_procedimiento_faltante_o_sin_permiso_se_distingue_de_icg_caido(): void
    {
        $falta = new PDOException("SQLSTATE[42000]: [Microsoft][ODBC Driver 17 for SQL Server][SQL Server]Could not find stored procedure 'dbo.sp_gh_articulos'.");
        $e = IcgNoDisponible::por($falta);
        $this->assertInstanceOf(IcgIncompleto::class, $e);
        $this->assertSame('sp_gh_articulos', $e->procedimiento);
        $this->assertStringContainsString('falta instalar el procedimiento sp_gh_articulos', $e->getMessage());

        $permiso = new PDOException("The EXECUTE permission was denied on the object 'sp_gh_noches', database 'GH_DESAYUNO_ICG', schema 'dbo'.");
        $this->assertStringContainsString('no tiene permiso sobre el procedimiento sp_gh_noches', IcgNoDisponible::por($permiso)->getMessage());

        $caido = IcgNoDisponible::por(new PDOException('Login timeout expired'));
        $this->assertNotInstanceOf(IcgIncompleto::class, $caido);
        $this->assertSame(IcgNoDisponible::MENSAJE, $caido->getMessage());
    }

    public function test_p4_8_04_buscador_y_comidas_avisan_que_falta_el_procedimiento(): void
    {
        $this->icg->simularFaltaProcedimiento('sp_gh_articulos');
        $admin = $this->actingAs($this->usuario('admin'));

        $admin->getJson(route('admin.comidas.articulos', ['buscar' => 'desayuno']))->assertStatus(503)
            ->assertJsonPath('mensaje', 'El ICG responde, pero falta instalar el procedimiento sp_gh_articulos en la base puente. Avisa a soporte: hay que correr database/icg/01_procedimientos.sql y 02_firma.sql.');

        $des = Producto::where('codigo', 'DES')->firstOrFail();
        $admin->put(route('admin.comidas.update', $des), [
            'nombre' => $des->nombre, 'tipo' => $des->tipo, 'codigo_icg' => '1712',
            'precio_venta_usd' => $des->precio_venta_usd, 'costo_base_usd' => $des->costo_base_usd, 'activo' => '1',
        ])->assertSessionHasErrors(['codigo_icg' => 'El ICG responde, pero falta instalar el procedimiento sp_gh_articulos en la base puente. Avisa a soporte: hay que correr database/icg/01_procedimientos.sql y 02_firma.sql.']);
    }

    public function test_p4_8_05_releer_una_reserva_avisa_que_falta_el_procedimiento(): void
    {
        $this->icg->simularFaltaProcedimiento('sp_gh_noches');

        $this->actingAs($this->usuario('admin'))->post(route('admin.desayunos.releer'), ['numero' => '12345'])
            ->assertSessionHas('aviso', fn ($m) => str_contains($m, 'falta instalar el procedimiento sp_gh_noches'));
    }

    public function test_p4_8_06_qas_corre_los_procesos_automaticos_pero_con_los_envios_desviados(): void
    {
        $this->app['env'] = 'qas';

        $this->assertTrue(DesvioPruebas::activo($this->app));
        config(['desayunos.desvio.whatsapp' => '+580000000000']);
        $this->assertSame('+580000000000', DesvioPruebas::destinoWhatsapp($this->app, '+584141234567'));

        $eventos = collect(app(Schedule::class)->events());
        $this->assertCount(5, $eventos);
        $eventos->each(fn ($e) => $this->assertContains('qas', $e->environments));
    }
}
