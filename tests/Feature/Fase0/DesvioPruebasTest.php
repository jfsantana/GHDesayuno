<?php

namespace Tests\Feature\Fase0;

use App\Support\Envios\DesvioPruebas;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DesvioPruebasTest extends TestCase
{
    private function correosEnviados(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->all();
    }

    public function test_p0_05_correo_fuera_de_production_sale_al_buzon_de_desvio(): void
    {
        config(['mail.default' => 'array', 'desayunos.desvio.correo' => 'pruebas@desvio.test']);
        DesvioPruebas::aplicarAlCorreo($this->app);

        Mail::raw('Su tarjeta', fn (Message $m) => $m->from('hotel@ejemplo.test')->to('huesped@ejemplo.test')->subject('Tarjeta'));

        $enviados = $this->correosEnviados();
        $this->assertCount(1, $enviados);
        $destinos = array_map(fn ($d) => $d->getAddress(), $enviados[0]->getOriginalMessage()->getTo());
        $this->assertSame(['pruebas@desvio.test'], $destinos);
    }

    public function test_p0_05_correo_fuera_de_production_sin_buzon_de_desvio_va_al_log(): void
    {
        config(['mail.default' => 'smtp', 'desayunos.desvio.correo' => null]);

        DesvioPruebas::aplicarAlCorreo($this->app);

        $this->assertSame('log', config('mail.default'));
    }

    public function test_p0_05_whatsapp_fuera_de_production_sale_al_numero_de_desvio(): void
    {
        config(['desayunos.desvio.whatsapp' => '+580000000000']);

        $this->assertSame('+580000000000', DesvioPruebas::destinoWhatsapp($this->app, '+584141234567'));
    }

    public function test_p0_05_whatsapp_fuera_de_production_sin_desvio_no_se_envia(): void
    {
        config(['desayunos.desvio.whatsapp' => null]);

        $this->assertNull(DesvioPruebas::destinoWhatsapp($this->app, '+584141234567'));
    }

    public function test_p0_05_en_production_el_whatsapp_va_a_su_destino(): void
    {
        $this->app['env'] = 'production';
        config(['desayunos.desvio.whatsapp' => '+580000000000']);

        $this->assertSame('+584141234567', DesvioPruebas::destinoWhatsapp($this->app, '+584141234567'));
    }
}
