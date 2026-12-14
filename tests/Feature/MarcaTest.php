<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Support\Marca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarcaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function otraEmpresa(): Empresa
    {
        $empresa = Empresa::create(['nombre' => 'Parroquia San José', 'slug' => 'sanjose']);
        $empresa->eventos()->create(['nombre' => 'Verbena San José', 'fecha_evento' => '2027-03-19', 'activo' => true]);

        return $empresa;
    }

    public function test_el_acceso_muestra_la_iglesia_su_evento_y_las_iniciales_sin_logo(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Parroquia La Purísima')
            ->assertSee('Bazar Navideño 2026')
            ->assertSee('PP')
            ->assertSee('--marca-primario: #1D4ED8', false)
            ->assertDontSee('<img', false);
    }

    public function test_muestra_el_logo_en_el_acceso_y_en_el_encabezado(): void
    {
        Empresa::query()->update(['logo_url' => 'logos/purisima.png']);
        $img = 'src="'.asset('storage/logos/purisima.png').'"';

        $this->get('/login')->assertSee($img, false);
        $this->actingAs(User::where('usuario', 'caja')->first())->get('/caja')->assertSee($img, false);
    }

    public function test_con_varias_iglesias_y_sin_pista_usa_la_marca_generica(): void
    {
        $this->otraEmpresa();

        $this->get('/login')
            ->assertSee('Eventos Parroquiales')
            ->assertDontSee('Parroquia La Purísima')
            ->assertDontSee('Parroquia San José');
    }

    public function test_elige_la_iglesia_por_parametro_o_subdominio(): void
    {
        $this->otraEmpresa();

        $this->get('/login?empresa=sanjose')->assertSee('Verbena San José')->assertDontSee('Bazar Navideño 2026');
        $this->get('http://purisima.venecode.com/login')->assertSee('Bazar Navideño 2026')->assertDontSee('Verbena San José');
    }

    public function test_el_usuario_siempre_ve_su_iglesia(): void
    {
        $this->otraEmpresa();

        $this->actingAs(User::where('usuario', 'caja')->first())
            ->get('/caja?empresa=sanjose')
            ->assertSee('Bazar Navideño 2026')
            ->assertDontSee('San José');
    }

    public function test_elige_un_texto_legible_sobre_cada_color(): void
    {
        $marca = Marca::de(new Empresa(['nombre' => 'X', 'color_primario' => '#FDE047', 'color_secundario' => '#14532D']));

        $this->assertSame('#1C1917', $marca->primarioContraste);
        $this->assertSame('#FFFFFF', $marca->secundarioContraste);
    }

    public function test_descarta_colores_que_no_sean_hexadecimales(): void
    {
        Empresa::query()->update(['color_primario' => 'red;}<x', 'color_secundario' => null]);

        $this->get('/login')
            ->assertSee('--marca-primario: #1D4ED8', false)
            ->assertSee('--marca-secundario: #F59E0B', false)
            ->assertDontSee('red;}', false);
    }
}
