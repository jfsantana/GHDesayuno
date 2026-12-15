<?php

namespace App\Support\Envios;

/** Proveedor de WhatsApp. El primero es WhatsApp Cloud API de Meta; otro proveedor = otro conector. */
interface CanalWhatsapp
{
    /**
     * @param  list<string>  $variables  en el orden de la plantilla: titular, código, vigencia, enlace
     *
     * @throws EnvioSinConfigurar
     * @throws \Throwable si el proveedor rechaza o no responde
     */
    public function enviarPlantilla(string $numero, string $plantilla, array $variables): void;
}
