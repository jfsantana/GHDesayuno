<?php

namespace Tests\Feature\Admin;

use App\Models\Tarjeta;
use Illuminate\Support\Collection;

class TarjetaTest extends CasoAdmin
{
    /** @return Collection<int, string> Códigos creados en esta llamada. */
    private function generar(int|string $cantidad): Collection
    {
        $antes = Tarjeta::pluck('codigo');

        $this->post('/admin/tarjetas/generar', ['cantidad' => $cantidad])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/tarjetas');

        return Tarjeta::pluck('codigo')->diff($antes)->values();
    }

    /** Códigos que salen en la hoja de impresión. */
    private function impresos(string $lote): array
    {
        $html = $this->get("/admin/tarjetas/imprimir?lote=$lote")->assertOk()->getContent();
        preg_match_all('#data-qr="[^"]+/t/([A-Z0-9]+)"#', $html, $coincidencias);

        return $coincidencias[1];
    }

    public function test_genera_un_lote_virgen_en_el_evento_activo(): void
    {
        $this->comoAdmin();
        // Aunque envíe otro evento, manda el activo de su iglesia.
        $this->post('/admin/tarjetas/generar', ['cantidad' => 200, 'evento_id' => $this->eventoAjeno->id, 'estado' => 'activa'])
            ->assertSessionHas('exito', 'Se generaron 200 tarjetas.');

        $tarjetas = Tarjeta::all();
        $this->assertCount(200, $tarjetas);
        $this->assertSame([$this->evento->id], $tarjetas->pluck('evento_id')->unique()->all());
        $this->assertSame(['virgen'], $tarjetas->pluck('estado')->unique()->all());
        $this->assertCount(200, $tarjetas->pluck('codigo')->unique());
        $this->assertCount(1, $tarjetas->pluck('created_at')->unique());
    }

    public function test_los_codigos_no_usan_caracteres_confusos(): void
    {
        $this->comoAdmin();

        foreach ($this->generar(500) as $codigo) {
            $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', $codigo);
        }

        foreach (['0', 'O', '1', 'I', 'L'] as $confuso) {
            $this->assertStringNotContainsString($confuso, Tarjeta::ALFABETO);
        }

        $this->assertSame(31, strlen(count_chars(Tarjeta::ALFABETO, 3)));
    }

    public function test_valida_la_cantidad(): void
    {
        $this->comoAdmin();

        foreach (['', 0, -5, 501, 'cincuenta', 2.5] as $cantidad) {
            $this->post('/admin/tarjetas/generar', ['cantidad' => $cantidad])->assertSessionHasErrors('cantidad');
        }

        $this->assertDatabaseCount('tarjetas', 0);
    }

    public function test_sin_evento_activo_no_genera_nada(): void
    {
        $this->evento->update(['activo' => false]);
        $this->comoAdmin();

        $this->get('/admin/tarjetas')->assertOk()->assertSee('No hay un evento activo');
        $this->post('/admin/tarjetas/generar', ['cantidad' => 10])->assertRedirect('/admin/eventos');
        $this->get('/admin/tarjetas/imprimir')->assertRedirect('/admin/eventos');
        $this->assertDatabaseCount('tarjetas', 0);
    }

    public function test_imprime_el_ultimo_lote_o_todas_las_virgenes(): void
    {
        $this->comoAdmin();
        $primero = $this->generar(15);
        // En el mismo segundo: aun así deben quedar como lotes distintos.
        $segundo = $this->generar(14);

        Tarjeta::find($segundo[0])->update(['estado' => 'activa', 'nombre_cliente' => 'Ana']);
        Tarjeta::find($primero[0])->update(['estado' => 'anulada']);

        $this->assertEqualsCanonicalizing($segundo->slice(1)->values()->all(), $this->impresos('ultimo'));
        $this->assertEqualsCanonicalizing($primero->slice(1)->merge($segundo->slice(1))->values()->all(), $this->impresos('todas'));
    }

    public function test_arma_hojas_de_diez_con_todos_los_datos(): void
    {
        $this->purisima->update(['logo_url' => 'logos/purisima.png']);
        $this->comoAdmin();
        $codigos = $this->generar(21);

        $respuesta = $this->get('/admin/tarjetas/imprimir');
        $html = $respuesta->getContent();

        $this->assertSame(3, substr_count($html, 'class="hoja"'));
        $this->assertSame(21, substr_count($html, 'class="tarjeta"'));

        $respuesta->assertSee('data-qr="'.url('/t/'.$codigos[0]).'"', false)
            ->assertSee('<p class="tarjeta-codigo">'.$codigos[0].'</p>', false)
            ->assertSee('Bazar Navideño 2026')
            ->assertSee('¡Gracias por apoyar a tu parroquia! Dios te bendiga.')
            ->assertSee('https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', false)
            ->assertSee('integrity="sha512-', false)
            ->assertSee('@page { size: letter; margin: 0.6cm; }', false)
            ->assertSee('<p class="tarjeta-empresa">Parroquia La Purísima</p>', false)
            ->assertSee(['TU CÓDIGO', 'Escanea este código para ver qué te falta retirar.'])
            // Sin menús del sistema.
            ->assertDontSee('aria-label="Principal"', false);
    }

    public function test_avisa_si_los_qr_no_serviran_a_los_clientes(): void
    {
        $this->comoAdmin();
        $this->generar(1);

        $this->get('http://localhost/admin/tarjetas/imprimir')->assertSee('dirección de este equipo');
        $this->get('http://192.168.1.20/admin/tarjetas/imprimir')->assertSee('red local');
        $this->get('http://purisima.venecode.com/admin/tarjetas/imprimir')->assertSee('no usa HTTPS');
        $this->get('https://purisima.venecode.com/admin/tarjetas/imprimir')
            ->assertDontSee('¡Atención!')
            ->assertSee('data-qr="https://purisima.venecode.com/t/', false);
    }

    public function test_el_resumen_y_la_impresion_no_mezclan_iglesias(): void
    {
        Tarjeta::create(['codigo' => 'AJENA2', 'evento_id' => $this->eventoAjeno->id]);
        $this->comoAdmin();
        $this->generar(3);

        $html = $this->get('/admin/tarjetas')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-estado="virgen">\s*<p[^>]*>3</', $html);

        $this->assertNotContains('AJENA2', $this->impresos('todas'));
        $this->assertCount(3, $this->impresos('todas'));

        // El superadmin ve las de la iglesia que elija.
        $this->comoSuperadmin()->post("/admin/empresas/{$this->ajena->id}/seleccionar");
        $this->assertSame(['AJENA2'], $this->impresos('todas'));
    }

    public function test_las_tarjetas_salen_sin_logo_y_en_blanco_y_negro(): void
    {
        $this->purisima->update(['logo_url' => 'logos/purisima.png', 'color_primario' => '#4D7CD3']);
        $this->comoAdmin();
        [$codigo] = $this->generar(1);
        $logo = 'src="'.asset('storage/logos/purisima.png').'"';

        $html = $this->comoAdmin()->get('/admin/tarjetas/imprimir')->assertDontSee($logo, false)->assertDontSee('<img', false)->getContent();

        // Todo color de la tarjeta es un gris neutro (mismo valor de rojo, verde y azul).
        preg_match('#\.hoja \{.*?\.solo-impresion#s', $html, $estilos);
        preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $estilos[0], $colores);
        $this->assertNotEmpty($colores[1]);

        foreach ($colores[1] as $color) {
            $this->assertMatchesRegularExpression('/^(?:([0-9a-f])\1\1|([0-9a-f]{2})\2\2)$/i', $color, "#$color no es gris neutro");
        }

        $this->assertStringNotContainsString('var(--', $estilos[0]);

        // El logo se mantiene en el resto del sistema.
        $this->get('/admin/tarjetas')->assertSee($logo, false);
        $this->get("/t/$codigo")->assertSee($logo, false);
    }
}
