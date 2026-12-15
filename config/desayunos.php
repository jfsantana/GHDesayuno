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
