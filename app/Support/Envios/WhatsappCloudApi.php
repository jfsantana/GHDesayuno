<?php

namespace App\Support\Envios;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** WhatsApp Cloud API de Meta: mensaje de plantilla aprobada (DECISIONES §2.18). */
class WhatsappCloudApi implements CanalWhatsapp
{
    public function enviarPlantilla(string $numero, string $plantilla, array $variables): void
    {
        $url = config('desayunos.whatsapp.api_url');
        $token = config('desayunos.whatsapp.token');

        if (blank($url) || blank($token)) {
            throw new EnvioSinConfigurar('WhatsApp sin configurar: falta WHATSAPP_API_URL o WHATSAPP_TOKEN.');
        }

        if (blank($plantilla)) {
            throw new EnvioSinConfigurar('WhatsApp sin configurar: falta la plantilla en Admin → Hotel.');
        }

        $respuesta = Http::withToken($token)->acceptJson()->timeout(15)->post($url, [
            'messaging_product' => 'whatsapp',
            'to' => self::numeroInternacional($numero),
            'type' => 'template',
            'template' => [
                'name' => $plantilla,
                'language' => ['code' => config('desayunos.whatsapp.idioma', 'es')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $texto) => ['type' => 'text', 'text' => $texto], $variables),
                ]],
            ],
        ]);

        if ($respuesta->failed()) {
            $error = $respuesta->json('error.message') ?? $respuesta->body();
            throw new RuntimeException('WhatsApp respondió '.$respuesta->status().': '.mb_substr((string) $error, 0, 300));
        }
    }

    /** +58 424 000 0000 → 584240000000; 0424… → {código de país}424…; 00… → sin los ceros. */
    public static function numeroInternacional(string $numero): string
    {
        $digitos = preg_replace('/\D/', '', $numero);

        return match (true) {
            str_starts_with(trim($numero), '+') => $digitos,
            str_starts_with($digitos, '00') => substr($digitos, 2),
            str_starts_with($digitos, '0') => config('desayunos.whatsapp.codigo_pais', '58').substr($digitos, 1),
            default => $digitos,
        };
    }
}
