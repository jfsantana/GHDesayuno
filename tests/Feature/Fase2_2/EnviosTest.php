<?php

namespace Tests\Feature\Fase2_2;

use App\Models\Envio;
use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Envios\DesvioPruebas;
use App\Support\Envios\MensajeTarjeta;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Envios\WhatsappCloudApi;
use App\Support\Icg\IcgFalso;
use App\Support\Tarjetas\Emision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Fase 2.2 · Envío por correo y WhatsApp (DECISIONES §2.18). Datos inventados. */
class EnviosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const API = 'https://graph.prueba.test/v21.0/123/messages';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 08:00:00');
        // Fuera de la petición web, el primer intento corre en el momento.
        $this->withoutDefer();
        $this->icg->agregarReserva('3001', '2026-12-10', '2026-12-13', lineas: [
            IcgFalso::linea(pax: 2, ninos: 1, entrada: '2026-12-10', salida: '2026-12-13'),
        ]);
        Hotel::actual()->update(['whatsapp_plantilla' => 'tarjeta_desayuno', 'mensaje_huesped' => 'Le esperamos en el restaurante.']);
    }

    private function recepcion(): User
    {
        return User::where('usuario', 'recepcion')->firstOrFail();
    }

    private function conWhatsapp(int $estado = 200, string $desvio = '04141234567'): void
    {
        config([
            'desayunos.whatsapp.api_url' => self::API,
            'desayunos.whatsapp.token' => 'token-de-prueba',
            'desayunos.desvio.whatsapp' => $desvio,
        ]);
        Http::fake([self::API => Http::response(['messages' => [['id' => 'x']]] + ($estado >= 400 ? ['error' => ['message' => 'Plantilla no aprobada']] : []), $estado)]);
    }

    private function emitir(): Tarjeta
    {
        return app(Emision::class)->emitir('3001', null, null, true, $this->recepcion());
    }

    private function envio(Tarjeta $tarjeta, string $canal): Envio
    {
        return $tarjeta->envios()->where('canal', $canal)->latest('id')->firstOrFail();
    }

    /** @return list<Email> */
    private function correos(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->values()->all();
    }

    public function test_p2_2_01_la_emision_crea_dos_envios_y_los_intenta_despues_de_responder(): void
    {
        $this->withDefer();
        $this->actingAs($this->recepcion())->post(route('recepcion.emitir.consultar'), ['numero' => '3001']);
        $this->post(route('recepcion.emitir.store'))->assertRedirect(route('recepcion.emitir'))->assertSessionHasNoErrors();

        $tarjeta = Tarjeta::sole();
        $this->assertSame(2, $tarjeta->envios()->count());
        $this->assertSame(Envio::ENVIADO, $this->envio($tarjeta, Envio::CORREO)->estado);
        $this->assertCount(1, $this->correos());

        // WhatsApp sin proveedor: espera sin gastar intentos.
        $whatsapp = $this->envio($tarjeta, Envio::WHATSAPP);
        $this->assertSame(Envio::PENDIENTE, $whatsapp->estado);
        $this->assertSame(0, $whatsapp->intentos);
    }

    public function test_p2_2_02_correo_exitoso_con_qr_codigo_vigencia_y_enlace(): void
    {
        $tarjeta = $this->emitir();
        $envio = $this->envio($tarjeta, Envio::CORREO);

        $this->assertSame(Envio::ENVIADO, $envio->estado);
        $this->assertNotNull($envio->enviado_en);
        $this->assertSame(1, $envio->intentos);
        $this->assertNull($envio->destino_cifrado);

        $correo = $this->correos()[0];
        $html = $correo->getHtmlBody();
        $this->assertSame('huesped@prueba.test', $correo->getTo()[0]->getAddress());
        $this->assertSame('Su tarjeta de desayuno · '.Hotel::actual()->nombre, $correo->getSubject());

        foreach ([Hotel::actual()->nombre, 'Hola, Huésped De Prueba', $tarjeta->codigo, 'del 10/12/2026 al 13/12/2026', 'Desayunos por día:</strong> 3',
            'de 06:30 a 10:30', 'Le esperamos en el restaurante.', 'Muéstrala en el restaurante del hotel que prefieras', e($tarjeta->urlConsulta())] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }

        $this->assertStringContainsString($tarjeta->codigo, $correo->getTextBody());
        $imagenes = array_filter($correo->getAttachments(), fn ($a) => $a->getMediaType() === 'image');
        $this->assertCount(1, $imagenes);
        $this->assertStringStartsWith("\x89PNG", reset($imagenes)->getBody());
        $this->assertStringContainsString('cid:', $html);
    }

    public function test_p2_2_03_whatsapp_falla_y_el_correo_sale_igual(): void
    {
        $this->conWhatsapp(500);
        $tarjeta = $this->emitir();

        $this->assertSame(Envio::ENVIADO, $this->envio($tarjeta, Envio::CORREO)->estado);

        $whatsapp = $this->envio($tarjeta, Envio::WHATSAPP);
        $this->assertSame(Envio::PENDIENTE, $whatsapp->estado);
        $this->assertSame(1, $whatsapp->intentos);
        $this->assertStringContainsString('WhatsApp respondió 500: Plantilla no aprobada', $whatsapp->ultimo_error);
        $this->assertSame('2026-12-11 08:01:00', $whatsapp->proximo_intento_en->format('Y-m-d H:i:s'));
        $this->assertNotNull($whatsapp->destino_cifrado);
    }

    public function test_p2_2_04_esperas_crecientes_y_fallido_al_sexto_intento(): void
    {
        $this->conWhatsapp(500);
        $whatsapp = $this->envio($this->emitir(), Envio::WHATSAPP);
        $procesador = app(ProcesadorEnvios::class);

        foreach ([1, 5, 15, 60, 240] as $i => $espera) {
            $whatsapp->refresh();
            $this->assertSame($i + 1, $whatsapp->intentos);
            $this->assertEqualsWithDelta($espera, now()->diffInMinutes($whatsapp->proximo_intento_en), 0.01, "espera {$i}");

            // Antes de tiempo no se reintenta.
            $this->travel($espera - 1)->minutes();
            $procesador->pendientes();
            $this->assertSame($i + 1, $whatsapp->refresh()->intentos);

            $this->travel(1)->minutes();
            $procesador->pendientes();
        }

        $whatsapp->refresh();
        $this->assertSame(Envio::FALLIDO, $whatsapp->estado);
        $this->assertSame(6, $whatsapp->intentos);
        $this->assertNull($whatsapp->destino_cifrado);
        $this->assertNull($whatsapp->proximo_intento_en);
        Http::assertSentCount(6);
    }

    public function test_p2_2_05_si_el_proveedor_no_responde_la_tarjeta_igual_existe(): void
    {
        $this->conWhatsapp();
        Http::fake(fn () => throw new ConnectionException('sin conexión'));

        $tarjeta = $this->emitir();

        $this->assertSame(Tarjeta::ACTIVA, $tarjeta->refresh()->estado);
        $this->assertSame(1, Tarjeta::count());
        $this->assertSame(Envio::PENDIENTE, $this->envio($tarjeta, Envio::WHATSAPP)->estado);
    }

    public function test_p2_2_06_fuera_de_produccion_todo_va_al_desvio(): void
    {
        config(['desayunos.desvio.correo' => 'buzon@desvio.test']);
        DesvioPruebas::aplicarAlCorreo(app());
        $this->conWhatsapp(200, '+58 414 1234567');

        $this->emitir();

        $this->assertSame(['buzon@desvio.test'], array_map(fn ($a) => $a->getAddress(), $this->correos()[0]->getTo()));
        Http::assertSent(fn (Request $r) => $r['to'] === '584141234567');

        // Sin número de prueba, WhatsApp no sale.
        config(['desayunos.desvio.whatsapp' => null]);
        $this->icg->agregarReserva('3002', '2026-12-10', '2026-12-13');
        $otra = app(Emision::class)->emitir('3002', null, null, true, $this->recepcion());
        $whatsapp = $this->envio($otra, Envio::WHATSAPP);
        $this->assertSame(Envio::PENDIENTE, $whatsapp->estado);
        $this->assertSame(0, $whatsapp->intentos);
        $this->assertStringContainsString('WHATSAPP_DESVIO_PRUEBAS', $whatsapp->ultimo_error);
        Http::assertSentCount(1);
    }

    public function test_p2_2_09_whatsapp_sin_configurar_espera_y_sale_al_configurarse(): void
    {
        config(['desayunos.desvio.whatsapp' => '04141234567']);
        $whatsapp = $this->envio($this->emitir(), Envio::WHATSAPP);

        $this->assertSame(Envio::PENDIENTE, $whatsapp->estado);
        $this->assertSame(0, $whatsapp->intentos);
        $this->assertSame('WhatsApp sin configurar: falta WHATSAPP_API_URL o WHATSAPP_TOKEN.', $whatsapp->ultimo_error);

        $this->conWhatsapp();
        $this->travel(59)->minutes();
        app(ProcesadorEnvios::class)->pendientes();
        $this->assertSame(Envio::PENDIENTE, $whatsapp->refresh()->estado);

        $this->travel(1)->minutes();
        $this->artisan('envios:procesar')->assertSuccessful();
        $whatsapp->refresh();
        $this->assertSame(Envio::ENVIADO, $whatsapp->estado);
        $this->assertSame(1, $whatsapp->intentos);
        $this->assertNull($whatsapp->ultimo_error);
        $this->assertNull($whatsapp->destino_cifrado);
    }

    public function test_p2_2_10_ni_correo_ni_whatsapp_llevan_reserva_telefono_ni_correo(): void
    {
        $this->conWhatsapp();
        $this->emitir();

        $correo = $this->correos()[0];
        foreach ([$correo->getHtmlBody(), $correo->getTextBody()] as $cuerpo) {
            $this->assertStringNotContainsString('3001', $cuerpo);
            $this->assertStringNotContainsString('4120000000', $cuerpo);
            $this->assertStringNotContainsString('huesped@prueba.test', $cuerpo);
        }

        Http::assertSent(function (Request $r) {
            $variables = json_encode($r['template']);

            return ! str_contains($variables, '3001') && ! str_contains($variables, '4120000000') && ! str_contains($variables, 'huesped@prueba.test');
        });
    }

    public function test_p2_2_11_tarjeta_anulada_antes_de_enviarse_no_se_envia(): void
    {
        $this->conWhatsapp(500);
        $tarjeta = $this->emitir();
        $tarjeta->update(['estado' => Tarjeta::ANULADA]);

        $this->travel(2)->minutes();
        app(ProcesadorEnvios::class)->pendientes();

        $whatsapp = $this->envio($tarjeta, Envio::WHATSAPP);
        $this->assertSame(Envio::FALLIDO, $whatsapp->estado);
        $this->assertSame('La tarjeta ya no está activa: no se envía.', $whatsapp->ultimo_error);
        $this->assertNull($whatsapp->destino_cifrado);
        Http::assertSentCount(1);
    }

    public function test_p2_2_12_conector_de_meta_arma_la_plantilla(): void
    {
        $this->conWhatsapp();
        $tarjeta = $this->emitir();

        Http::assertSent(function (Request $r) use ($tarjeta) {
            $parametros = array_column($r['template']['components'][0]['parameters'], 'text');

            return $r->url() === self::API
                && $r->hasHeader('Authorization', 'Bearer token-de-prueba')
                && $r['messaging_product'] === 'whatsapp'
                && $r['to'] === '584141234567'
                && $r['type'] === 'template'
                && $r['template']['name'] === 'tarjeta_desayuno'
                && $r['template']['language']['code'] === 'es'
                && $parametros === ['Huésped De Prueba', $tarjeta->codigo, 'del 10/12/2026 al 13/12/2026', $tarjeta->urlConsulta()];
        });

        $this->assertSame('584241234567', WhatsappCloudApi::numeroInternacional('0424-123 4567'));
        $this->assertSame('584241234567', WhatsappCloudApi::numeroInternacional('+58 424 1234567'));
        $this->assertSame('14155550000', WhatsappCloudApi::numeroInternacional('0014155550000'));
        $this->assertSame('Juan Perez', MensajeTarjeta::nombre('PEREZ, JUAN'));
    }

    public function test_el_error_guardado_no_repite_correos_ni_telefonos(): void
    {
        $texto = ProcesadorEnvios::sinDatos('Rechazado para juan.perez@gmail.com y +584121234567');

        $this->assertStringNotContainsString('juan.perez@gmail.com', $texto);
        $this->assertStringNotContainsString('584121234567', $texto);
        $this->assertStringContainsString('@gmail.com', $texto);
    }
}
