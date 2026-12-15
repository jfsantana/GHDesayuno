# Resultados · Fase 2.2 (Envío por correo y WhatsApp)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Alcance:** `docs/PROPUESTA-FASE-2.2.md` y DECISIONES §2.18, con QR incrustado (`chillerlan/php-qrcode` 5), conector de WhatsApp Cloud API de Meta y correo por Gmail.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-2.2`. Pruebas automáticas en verde. Jesús confirmó el correo real (P2.2-08). Los reintentos automáticos solo corren en producción, así que P2.2-07 se prueba al instalar.

## Resumen automático
- `php artisan test`: **118 de 118 pruebas en verde**, 2.814 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 11 son nuevas, en `tests/Feature/Fase2_2/EnviosTest.php`.
  - Las pruebas no envían correos reales (buzón `array`) y simulan a Meta con `Http::fake`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Cómo se comprobó | Estado |
|---|---|---|---|
| P2.2-01 | A | Emitir desde la pantalla: 2 envíos. El correo sale después de responder y WhatsApp, sin proveedor, espera sin gastar intentos | **OK** |
| P2.2-02 | A | Correo `ENVIADO` con `enviado_en` y el destino borrado.<br>Lleva hotel, saludo, código, vigencia, 3 desayunos por día, horario, mensaje del hotel, la frase del SPEC y el enlace `/t/{token}`.<br>El QR va incrustado (PNG, `cid:`) y hay versión en texto | **OK** |
| P2.2-03 | A | Meta responde 500: el correo sale; WhatsApp queda `PENDIENTE` con 1 intento, el error y el próximo intento en 1 minuto | **OK** |
| P2.2-04 | A | Esperas de 1, 5, 15, 60 y 240 min, sin reintentar antes de tiempo. Al sexto intento queda `FALLIDO`, con el destino borrado, y Meta recibió 6 llamadas | **OK** |
| P2.2-05 | A | Meta sin conexión: la tarjeta existe y está `ACTIVA` | **OK** |
| P2.2-06 | A | El correo va al buzón de desvío y WhatsApp al número de prueba (`+58 414…` → `58414…`). Sin número de prueba, WhatsApp no sale | **OK** |
| P2.2-07 | M | `envios:procesar` corrido a mano procesó los pendientes. La tarea de Windows no se crea en el servidor local por decisión de Jesús (datos copiados de producción); se prueba al instalar en producción | **Al instalar en producción** |
| P2.2-08 | M | 2 correos reales enviados por Gmail al buzón de desvío. Jesús confirmó que llegaron al buzón correcto y que el QR y el contenido se ven bien | **OK** |
| P2.2-09 | A | Sin proveedor: `PENDIENTE`, 0 intentos, "WhatsApp sin configurar". Al configurarlo, `envios:procesar` lo envía a los 60 min | **OK** |
| P2.2-10 | A | Ni el correo (HTML y texto) ni la plantilla de WhatsApp llevan la reserva, el teléfono ni el correo | **OK** |
| P2.2-11 | A | Tarjeta anulada antes del reintento: `FALLIDO` con el motivo, sin enviar | **OK** |
| P2.2-12 | A | La plantilla de Meta lleva URL, token, `to` internacional, nombre de la plantilla, idioma `es` y 4 variables en orden. Se comprobó la conversión de números y nombres | **OK** |

**Prueba adicional:** el error que se guarda enmascara los correos y teléfonos que repita el proveedor.

## Prueba real (2026-12-15)
- **`.env` de desarrollo:** `MAIL_MAILER=smtp`, `smtp.gmail.com:587`, y el remitente igual a la cuenta de Gmail. El usuario y la clave de aplicación no se tocaron. El desvío va al buzón de prueba de Jesús.
- **Envío:** `php artisan envios:procesar` procesó los 4 pendientes de la base de desarrollo (2 tarjetas de las pruebas de la 2.1).
  - Los 2 correos quedaron `ENVIADO`.
  - Los 2 WhatsApp siguen `PENDIENTE`, porque no hay número de prueba ni proveedor configurado.
- **Corrección del buzón de desvío (2026-12-15):**
  - el buzón de prueba estaba mal escrito en el `.env`; ya se corrigió al buzón correcto de Jesús;
  - los 2 primeros correos (`ENVIO`) salieron a la dirección mal escrita y llevaban el nombre del titular de 2 reservas de la réplica, el código y el enlace a la página de la tarjeta;
  - se volvieron a enviar como 2 `REENVIO` al buzón correcto, ambos `ENVIADO`.
