<?php

namespace Tests\Feature;

use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Regla de CLAUDE.md §7: el estado `virgen` se muestra siempre como "Nueva sin uso".
 */
class LenguajeTest extends TestCase
{
    use RefreshDatabase;

    private const PROHIBIDO = '/v[ií]rg[ei]n/iu';

    protected bool $seed = true;

    public function test_las_vistas_y_el_javascript_no_escriben_la_palabra(): void
    {
        $archivos = [...File::allFiles(resource_path('views')), ...File::allFiles(resource_path('js')), ...File::allFiles(lang_path())];

        foreach ($archivos as $archivo) {
            // Se permite el uso interno: el valor 'virgen' y variables como $virgenesUltimoLote.
            $texto = preg_replace('/\'virgen\'|\$virgen\w*/u', '', $archivo->getContents());

            $this->assertDoesNotMatchRegularExpression(self::PROHIBIDO, $texto, $archivo->getRelativePathname());
        }
    }

    public function test_las_pantallas_de_tarjetas_no_la_muestran(): void
    {
        $this->actingAs(User::where('usuario', 'admin')->first());

        // Sin tarjetas y con tarjetas, incluida la hoja de impresión.
        $paginas = ['/admin/dashboard', '/admin/tarjetas', '/admin/tarjetas/imprimir', '/admin/tarjetas/imprimir?lote=todas'];

        foreach ($paginas as $url) {
            $this->assertSinLaPalabra($url);
        }

        $this->post('/admin/tarjetas/generar', ['cantidad' => 13]);

        foreach ($paginas as $url) {
            $this->assertSinLaPalabra($url);
        }

        $this->get('/admin/tarjetas')->assertSee(['Nuevas sin uso', 'Todas las nuevas sin uso', 'Imprimir Tarjetas Nuevas sin uso']);
        $this->get('/admin/tarjetas/imprimir')->assertSee('Imprimir Tarjetas Nuevas sin uso');
    }

    public function test_ni_la_consulta_publica_ni_las_tarjetas_de_ejemplo_la_muestran(): void
    {
        $this->artisan('tarjetas:demo')
            ->expectsOutputToContain('Nueva sin uso')
            ->doesntExpectOutputToContain('virgen')
            ->assertSuccessful();

        foreach (Tarjeta::pluck('codigo') as $codigo) {
            $this->assertDoesNotMatchRegularExpression('/VI?RGE?N/', $codigo);
            $this->assertSinLaPalabra("/t/{$codigo}");
        }
    }

    public function test_el_estado_interno_se_conserva_y_tiene_etiqueta(): void
    {
        $tarjeta = new Tarjeta;

        $this->assertSame('virgen', $tarjeta->estado);
        $this->assertSame('Nueva sin uso', $tarjeta->etiquetaEstado());
    }

    /** Revisa el texto que se lee en pantalla y los atributos que también se muestran. */
    private function assertSinLaPalabra(string $url): void
    {
        $html = $this->get($url)->assertOk()->getContent();
        $html = preg_replace('#<(script|style)\b.*?</\1>#su', ' ', $html);

        preg_match_all('/\b(?:alt|title|placeholder|aria-label|data-label|data-confirmar|content)="([^"]*)"/u', $html, $atributos);

        $visible = html_entity_decode(strip_tags($html).' '.implode(' ', $atributos[1]), ENT_QUOTES | ENT_HTML5);

        $this->assertDoesNotMatchRegularExpression(self::PROHIBIDO, $visible, $url);
    }
}
