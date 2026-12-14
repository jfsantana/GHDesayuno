<?php

namespace Tests\Feature\Admin;

use App\Models\Empresa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class EmpresaTest extends CasoAdmin
{
    /** Imágenes reales de 1x1: la validación detecta el tipo por el contenido, no por el nombre. */
    private const IMAGENES = [
        'jpg' => '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
        'png' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
        'webp' => 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=',
        'gif' => 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==',
    ];

    /** Archivo subido con contenido real; $kb rellena hasta ese tamaño. */
    private static function archivo(string $nombre, string $contenido, int $bytes = 0): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($ruta, str_pad($contenido, $bytes, "\0"));

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    private static function imagen(string $nombre, int $bytes = 0): UploadedFile
    {
        return self::archivo($nombre, base64_decode(self::IMAGENES[pathinfo($nombre, PATHINFO_EXTENSION)]), $bytes);
    }

    private function datos(array $extra = []): array
    {
        return ['nombre' => 'La Purísima Renovada', 'color_primario' => '#0F766E', 'color_secundario' => '#FDE047', 'mensaje_ticket' => '¡Gracias!', ...$extra];
    }

    private function actualizar(array $extra = [])
    {
        return $this->put("/admin/empresas/{$this->purisima->id}", $this->datos($extra));
    }

    public static function formatosValidos(): array
    {
        return [['logo.jpg'], ['logo.png'], ['logo.webp']];
    }

    #[DataProvider('formatosValidos')]
    public function test_el_logo_subido_aparece_de_inmediato_en_el_sistema(string $archivo): void
    {
        Storage::fake('public');

        $this->comoAdmin();
        // Justo en el límite de 2 MB.
        $this->actualizar(['logo' => self::imagen($archivo, 2048 * 1024)])
            ->assertSessionHasNoErrors()
            ->assertRedirect("/admin/empresas/{$this->purisima->id}/edit");

        $ruta = $this->purisima->fresh()->logo_url;
        $this->assertStringStartsWith('logos/', $ruta);
        Storage::disk('public')->assertExists($ruta);

        $img = 'src="'.asset('storage/'.$ruta).'"';
        // Usuario recién consultado, como en una petición real.
        $this->comoAdmin()->get('/admin/dashboard')->assertSee($img, false)->assertSee('La Purísima Renovada')->assertSee('--marca-primario: #0F766E', false);
        $this->actingAs($this->usuario('caja'))->get('/caja')->assertSee($img, false);

        auth()->logout();
        $this->get('/login?empresa=purisima')->assertSee($img, false);
    }

    public function test_reemplazar_o_quitar_el_logo_borra_el_archivo_anterior(): void
    {
        Storage::fake('public');
        $this->comoAdmin();

        $this->actualizar(['logo' => self::imagen('uno.png')]);
        $primero = $this->purisima->fresh()->logo_url;

        $this->actualizar(['logo' => self::imagen('dos.png')]);
        $segundo = $this->purisima->fresh()->logo_url;
        Storage::disk('public')->assertMissing($primero);
        Storage::disk('public')->assertExists($segundo);

        // Guardar sin archivo conserva el logo.
        $this->actualizar();
        $this->assertSame($segundo, $this->purisima->fresh()->logo_url);

        $this->actualizar(['quitar_logo' => '1']);
        $this->assertNull($this->purisima->fresh()->logo_url);
        Storage::disk('public')->assertMissing($segundo);
    }

    public static function archivosInvalidos(): array
    {
        return [
            'muy pesado' => [fn () => self::imagen('logo.png', 2049 * 1024), 'El logo no puede pesar más de 2 MB.'],
            'svg' => [fn () => self::archivo('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'El logo debe ser una imagen JPG, PNG o WEBP.'],
            'gif' => [fn () => self::imagen('logo.gif'), 'El logo debe ser una imagen JPG, PNG o WEBP.'],
            'php disfrazado' => [fn () => self::archivo('logo.png', '<?php echo 1;'), 'El logo debe ser una imagen JPG, PNG o WEBP.'],
        ];
    }

    #[DataProvider('archivosInvalidos')]
    public function test_rechaza_logos_no_permitidos(\Closure $archivo, string $mensaje): void
    {
        Storage::fake('public');

        $this->comoAdmin();
        $this->actualizar(['logo' => $archivo()])->assertSessionHasErrors(['logo' => $mensaje]);

        $this->assertNull($this->purisima->fresh()->logo_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_valida_colores_y_nombre(): void
    {
        $this->comoAdmin();

        $this->put("/admin/empresas/{$this->purisima->id}", ['nombre' => '', 'color_primario' => 'rojo', 'color_secundario' => '#12345'])
            ->assertSessionHasErrors(['nombre' => 'El campo nombre es obligatorio.', 'color_primario', 'color_secundario']);
    }

    public function test_el_admin_no_puede_cambiar_identificador_ni_estado(): void
    {
        $this->comoAdmin();
        $this->actualizar(['slug' => 'otro', 'activo' => '0'])->assertSessionHasNoErrors();

        $this->assertSame('purisima', $this->purisima->fresh()->slug);
        $this->assertTrue($this->purisima->fresh()->activo);
    }

    public function test_el_admin_va_directo_a_su_iglesia(): void
    {
        $this->comoAdmin()->get('/admin/empresas')->assertRedirect("/admin/empresas/{$this->purisima->id}/edit");
    }

    public function test_el_superadmin_crea_y_pasa_a_administrar_la_iglesia(): void
    {
        $this->comoSuperadmin();

        $this->post('/admin/empresas', $this->datos(['nombre' => 'Parroquia San José', 'activo' => '1']))
            ->assertRedirect('/admin/empresas');

        $nueva = Empresa::latest('id')->first();
        $this->assertSame('parroquia-san-jose', $nueva->slug);
        $this->assertTrue($nueva->activo);
        $this->get('/admin/eventos')->assertOk()->assertSee('Todavía no hay eventos');
    }

    public function test_el_superadmin_debe_elegir_iglesia_cuando_hay_varias(): void
    {
        $this->comoSuperadmin();

        foreach (['eventos', 'puestos', 'productos', 'usuarios'] as $modulo) {
            $this->get("/admin/$modulo")->assertRedirect('/admin/empresas')->assertSessionHas('aviso');
        }

        $this->post("/admin/empresas/{$this->ajena->id}/seleccionar")->assertRedirect('/admin/dashboard');

        $this->get('/admin/usuarios')->assertOk()->assertSee('Persona ajena')->assertDontSee('Cajero de Prueba');
        $this->get("/admin/eventos/{$this->evento->id}/edit")->assertNotFound();
    }

    public function test_el_superadmin_solo_elimina_iglesias_vacias(): void
    {
        $this->comoSuperadmin();

        $this->delete("/admin/empresas/{$this->ajena->id}")->assertSessionHas('aviso');
        $this->assertModelExists($this->ajena);

        $vacia = Empresa::create(['nombre' => 'Vacía', 'slug' => 'vacia']);
        $this->delete("/admin/empresas/{$vacia->id}")->assertRedirect('/admin/empresas');
        $this->assertModelMissing($vacia);
    }

    public function test_el_identificador_no_se_puede_repetir(): void
    {
        $this->comoSuperadmin();

        $this->put("/admin/empresas/{$this->purisima->id}", $this->datos(['slug' => 'SanJose']))
            ->assertSessionHasErrors('slug');
    }
}
