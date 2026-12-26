<?php

namespace Tests\Feature\Menu;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IconoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_pm_10_sin_logo_el_icono_lleva_las_iniciales_en_los_colores_de_la_marca(): void
    {
        $r = $this->get('/icono');

        $r->assertOk();
        $this->assertStringContainsString('image/svg+xml', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('<text', $r->getContent());
        $this->assertStringContainsString('#8a7048', strtolower($r->getContent()));
    }

    public function test_pm_11_la_pestana_apunta_al_icono_y_favicon_ico_responde(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('icono'), false);
        $this->get('/favicon.ico')->assertOk();
    }

    public function test_pm_12_la_hoja_mas_agrupa_con_details_y_sin_marcar_todo_abierto(): void
    {
        $admin = User::where('usuario', 'admin')->firstOrFail();

        $html = $this->actingAs($admin)->get(route('admin.hotel.edit'))->assertOk()->getContent();
        $hoja = substr($html, strpos($html, 'id="hoja-mas"'));

        $this->assertStringContainsString('<details class="group border-b', $hoja);
    }
}
