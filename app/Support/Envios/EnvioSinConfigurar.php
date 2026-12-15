<?php

namespace App\Support\Envios;

use RuntimeException;

/** El canal no está configurado (proveedor, plantilla o destino de prueba): se espera sin gastar intentos. */
class EnvioSinConfigurar extends RuntimeException {}
