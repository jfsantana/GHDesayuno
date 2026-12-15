<?php

return [

    /*
    | Desvío obligatorio de envíos fuera de production (CLAUDE.md §6 regla 16).
    | En desarrollo se trabaja con la réplica GESTION_RECREO, que tiene huéspedes reales:
    | ningún correo ni WhatsApp puede llegar a un huésped desde un entorno que no sea production.
    */
    'desvio' => [
        'correo' => env('MAIL_DESVIO_PRUEBAS'),
        'whatsapp' => env('WHATSAPP_DESVIO_PRUEBAS'),
    ],

    /*
    | Estados de reserva del ICG que reciben comidas (docs/ICG.md):
    | 1 sin confirmar (no), 3 confirmada (sí), 5 ocupada (sí), 6 anulada (no). 2 y 4 no se usan.
    */
    'icg' => [
        // Régimen de la habitación (HRESERVAS.REGIMEN) que incluye desayuno. SA es solo alojamiento.
        'regimen_desayuno' => env('ICG_REGIMEN_DESAYUNO', 'DI'),
        // Hotel y serie de las reservas dentro del ICG (HRESERVASCAB.IDHOTEL y SERIE).
        'id_hotel' => (int) env('ICG_ID_HOTEL', 1),
        'serie' => env('ICG_SERIE', 'AFAA'),
        // CODMONEDA del dólar en COTIZACIONES (MONEDAS): la tasa de los consumos (DECISIONES §2.20).
        'moneda_dolar' => (int) env('ICG_MONEDA_DOLAR', 2),
    ],

    /*
    | Tasa de cambio: sale solo de COTIZACIONES del ICG, nunca a mano. Con más de estos días sin
    | tasa nueva, el administrador ve una alerta (DECISIONES §2.22).
    */
    'tasa' => [
        'dias_alerta' => 3,
    ],

    /*
    | Envíos (DECISIONES §2.18): minutos de espera tras cada intento fallido. Al agotar la lista,
    | el siguiente fallo deja el envío FALLIDO (1 + 5 esperas = 6 intentos).
    */
    'envios' => [
        'esperas_minutos' => [1, 5, 15, 60, 240],
        // Sin proveedor o sin destino de prueba, se vuelve a mirar en este tiempo sin gastar intentos.
        'espera_sin_configurar_minutos' => 60,
    ],

    /*
    | WhatsApp Cloud API de Meta. La URL incluye el id del número (…/v21.0/{phone_number_id}/messages)
    | y el token va solo en el .env. La plantilla y el número del hotel están en Admin → Hotel.
    */
    'whatsapp' => [
        'api_url' => env('WHATSAPP_API_URL'),
        'token' => env('WHATSAPP_TOKEN'),
        'idioma' => env('WHATSAPP_IDIOMA', 'es'),
        // Para números locales que empiezan por 0 (0424… → 58424…).
        'codigo_pais' => env('WHATSAPP_CODIGO_PAIS', '58'),
    ],

    /*
    | Acceso: tras `intentos` claves erradas seguidas, el usuario queda bloqueado `bloqueo_minutos`.
    | El cierre por inactividad lo da SESSION_LIFETIME (minutos).
    */
    'acceso' => [
        'intentos' => 5,
        'bloqueo_minutos' => (int) env('ACCESO_BLOQUEO_MINUTOS', 15),
    ],

];
