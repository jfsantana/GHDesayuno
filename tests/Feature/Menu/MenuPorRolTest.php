<?php

namespace Tests\Feature\Menu;

use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Menú agrupado por tarea: lateral con más de 4 destinos, barra simple con 4 o menos, "Más" en celular,
 * avisos de pendientes y "Salir" dentro del menú de la persona. Solo presentación: los permisos no cambian.
 */
class MenuPorRolTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function como(string $usuario): static
    {
        return $this->actingAs(User::where('usuario', $usuario)->firstOrFail());
    }

    public function test_pm_01_todos_los_destinos_de_cada_rol_existen_y_abren(): void
    {
        foreach (['admin', 'gerente', 'financiero', 'recepcion', 'restaurante'] as $usuario) {
            $persona = User::where('usuario', $usuario)->firstOrFail();

            foreach (Menu::items($persona) as $opcion) {
                $this->assertTrue(Route::has($opcion['ruta']), "{$usuario}: no existe la ruta {$opcion['ruta']}");
                $this->actingAs($persona)->get(route($opcion['ruta']))->assertOk();
            }
        }
    }

    public function test_pm_02_el_administrador_ve_el_menu_lateral_agrupado(): void
    {
        $this->como('admin')->get(route('admin.hotel.edit'))->assertOk()
            ->assertSeeInOrder(['Inicio', 'Operación diaria', 'Configuración', 'Control'])
            ->assertSeeInOrder(['Tickets', 'Anulaciones', 'Contingencia', 'Desayunos por habitación', 'Hotel', 'Restaurantes', 'Tipos de comida', 'Comidas', 'Usuarios', 'Periodos', 'Auditoría'])
            ->assertSee('Configuración <span aria-hidden="true">›</span> Hotel', false)
            ->assertSee('id="hoja-mas"', false)
            ->assertDontSee('aria-label="Administración"', false);
    }

    public function test_pm_03_con_cuatro_destinos_o_menos_la_barra_es_simple(): void
    {
        foreach (['recepcion' => 'Buscar ticket', 'financiero' => 'Cierre de pago', 'restaurante' => 'Contingencia'] as $usuario => $texto) {
            $this->assertFalse(Menu::lateral(User::where('usuario', $usuario)->firstOrFail()));

            $this->como($usuario)->get(route(Menu::items(User::where('usuario', $usuario)->firstOrFail())[0]['ruta']))->assertOk()
                ->assertSee($texto)->assertDontSee('id="hoja-mas"', false)->assertDontSee('Operación diaria');
        }
    }

    public function test_pm_04_el_gerente_usa_el_lateral_con_sus_grupos(): void
    {
        $this->assertTrue(Menu::lateral(User::where('usuario', 'gerente')->firstOrFail()));

        $this->como('gerente')->get(route('gerente.indicadores'))->assertOk()
            ->assertSeeInOrder(['Inicio', 'Tickets manuales', 'Aprobaciones', 'Pagos'])
            ->assertSeeInOrder(['Beneficiarios', 'Cierres de pago'])
            ->assertSee('id="hoja-mas"', false);
    }

    public function test_pm_05_salir_va_en_el_menu_de_la_persona(): void
    {
        $respuesta = $this->como('admin')->get(route('admin.panel'))->assertOk();
        $html = $respuesta->getContent();

        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
        $this->assertStringContainsString('id="menu-usuario"', $html);
        $this->assertGreaterThan(strpos($html, 'id="menu-usuario"'), strpos($html, 'action="'.route('logout').'"'));
        $respuesta->assertSee('Administrador del hotel');
    }

    public function test_pm_06_avisos_de_pendientes_solo_de_lo_que_cada_rol_resuelve(): void
    {
        $habitacion = $this->ticketHabitacion('8101', '2026-12-21', '2026-12-24');
        $habitacion->update(['estado' => Tarjeta::ANULACION_SOLICITADA]);
        $manual = $this->ticketHabitacion('8102', '2026-12-21', '2026-12-24', habitacion: 102);
        $manual->update(['estado' => Tarjeta::ANULACION_SOLICITADA, 'tipo' => Tarjeta::CORTESIA]);

        $this->assertSame(['anulaciones' => 1, 'contingencia' => 0], Menu::avisos(User::where('usuario', 'admin')->firstOrFail()));
        $this->assertSame(['anulaciones' => 1], Menu::avisos(User::where('usuario', 'gerente')->firstOrFail()));
        $this->assertSame([], Menu::avisos(User::where('usuario', 'recepcion')->firstOrFail()));

        $this->como('admin')->get(route('admin.panel'))->assertOk()->assertSee('1<span class="sr-only"> pendientes</span>', false);
        $this->como('recepcion')->get(route('recepcion.tarjetas.index'))->assertOk()->assertDontSee('pendientes');
    }

    public function test_pm_07_el_menu_se_puede_ocultar_y_la_preferencia_se_recuerda(): void
    {
        // Sin preferencia: visible, y el botón para ocultarlo está en el encabezado.
        $this->como('admin')->get(route('admin.panel'))->assertOk()
            ->assertSee('data-lateral="visible"', false)
            ->assertSee('data-lateral-alternar', false)
            ->assertSee('aria-expanded="true"', false);

        // Con la cookie (sin cifrar: la escribe el navegador), la pantalla ya llega con el menú oculto.
        $this->withUnencryptedCookie('menu-lateral', 'oculto')->como('admin')->get(route('admin.panel'))->assertOk()
            ->assertSee('data-lateral="oculto"', false)->assertSee('data-lateral-alternar', false);

        // Quien tiene barra simple no tiene menú lateral que ocultar.
        $this->withUnencryptedCookie('menu-lateral', 'oculto')->como('recepcion')->get(route('recepcion.tarjetas.index'))->assertOk()
            ->assertSee('data-lateral="visible"', false)->assertDontSee('data-lateral-alternar', false);
    }

    public function test_pm_08_los_grupos_arrancan_contraidos_y_el_del_destino_actual_se_ve_abierto(): void
    {
        // Por defecto, todos contraídos salvo el grupo donde está la persona (Hotel está en Configuración).
        $this->como('admin')->get(route('admin.hotel.edit'))->assertOk()
            ->assertSee('<details data-grupo="configuracion" class="group" open>', false)
            ->assertSee('<details data-grupo="inicio" class="group">', false)
            ->assertSee('<details data-grupo="operacion-diaria" class="group">', false)
            ->assertSee('<details data-grupo="control" class="group">', false);

        // Una cookie vieja de grupos abiertos ya no abre nada: solo el grupo de la página actual.
        $this->withUnencryptedCookie('menu-grupos', 'operacion-diaria,control')->como('admin')->get(route('admin.panel'))->assertOk()
            ->assertSee('<details data-grupo="inicio" class="group" open>', false)
            ->assertSee('<details data-grupo="operacion-diaria" class="group">', false)
            ->assertSee('<details data-grupo="control" class="group">', false);
    }

    public function test_pm_09_el_menu_lateral_tiene_un_fondo_tenue_del_color_principal(): void
    {
        $this->como('admin')->get(route('admin.panel'))->assertOk()
            ->assertSee('id="menu-lateral" class="lateral-menu hidden w-64 shrink-0 border-r border-marca/15 bg-marca/10 md:block"', false);
    }
}
