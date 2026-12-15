# Propuesta · Fase 2.2 "Envío por correo y WhatsApp" (para aprobar antes de programar)

**Fecha:** 2026-12-15 · **Estado:** aprobada e implementada en la Fase 2.2 (etiqueta `fase-2.2`). Cambio posterior: los reintentos automáticos solo corren en producción (DECISIONES §2.18).

La 2.1 deja, por cada emisión o reenvío, 2 filas `PENDIENTE` en `envios` (correo y WhatsApp), con el destino enmascarado y el destino real cifrado. La 2.2 hace que esos envíos salgan de verdad, sin frenar a recepción y sin perder ninguno si se cae internet.

## 1. Lo que ya existe y se reutiliza
- **Datos del envío:** `envios` con canal, tipo `ENVIO`/`REENVIO`, estado, `intentos`, `ultimo_error`, `enviado_en` y `destino_cifrado`.
- **Desvío de pruebas** (`DesvioPruebas`), fuera de producción:
  - el correo va a `MAIL_DESVIO_PRUEBAS`, hoy tu buzón de prueba;
  - WhatsApp va a `WHATSAPP_DESVIO_PRUEBAS`; si está vacío, no se envía.
- **Datos del hotel** (Admin → Hotel): `correo_remitente`, `nombre_remitente`, `whatsapp_numero`, `whatsapp_plantilla` y `mensaje_huesped`.
- **Dirección de la tarjeta:** `Tarjeta::urlConsulta()` (`/t/{token}`), la misma que lleva el QR.

## 2. Cómo saldrían los envíos
1. **Primer intento al momento:** al emitir o reenviar, el primer intento sale justo después de mostrar la pantalla a recepción, fuera de la transacción de emisión (CLAUDE.md, Seguridad 5). Recepción no espera al proveedor.
2. **Reintentos sin cola ni procesos extra:**
   - un comando programado (`envios:procesar`) corre cada minuto con el programador de tareas de Windows (`schedule:run`);
   - toma los envíos `PENDIENTE` cuya espera ya pasó;
   - con Wamp no hay `supervisor` para mantener un `queue:work` vivo, por eso se usa el programador.
3. **Espera creciente:** 1, 5, 15, 60 y 240 minutos. Después del intento 6, el envío pasa a `FALLIDO` con su `ultimo_error`, que verá recepción en la 2.3.
4. **Canales independientes:** si WhatsApp falla, el correo sale igual, y al revés.
5. **Destino cifrado:** al quedar `ENVIADO` o `FALLIDO`, se borra `destino_cifrado`. Solo queda el destino enmascarado.
6. **Sin internet:** la emisión funciona igual y los envíos salen solos cuando vuelve la conexión (P2.2-07).

## 3. El correo
- **Remitente:** `nombre_remitente` y `correo_remitente` del hotel. El servidor de correo y la clave salen de las variables `MAIL_` del `.env`.
- **Asunto:** "Su tarjeta de desayuno · {hotel}".
- **Contenido:**
  - nombre del hotel y saludo con el nombre del titular;
  - **QR** como imagen incrustada en el correo, no como enlace a otro sitio, para que Gmail y Outlook la muestren;
  - código de 6 caracteres;
  - vigencia;
  - desayunos por día y horario del desayuno;
  - el `mensaje_huesped` del hotel;
  - la frase "Muéstrala en el restaurante del hotel que prefieras";
  - un botón **Ver mi tarjeta**, que abre la página de consulta.
- **Sin número de reserva** en el correo, porque el SPEC lo pedía pero no hace falta: el nombre basta para personalizar.
- **QR en el servidor:** hace falta una librería PHP para generar el QR como PNG. GD ya está instalado. Propongo `chillerlan/php-qrcode`: licencia MIT y sin otras dependencias. **Instalarla con composer requiere tu OK.**

## 4. WhatsApp
- El texto sale de la **plantilla aprobada** del hotel (`whatsapp_plantilla`), con estas variables:
  - nombre del titular;
  - código de la tarjeta;
  - vigencia;
  - enlace a `/t/{token}`.
- **El proveedor todavía no está definido.** Mientras tanto se programa así:
  - una interfaz `CanalWhatsapp` con un conector para **WhatsApp Cloud API de Meta**: URL y token en `WHATSAPP_API_URL` y `WHATSAPP_TOKEN`;
  - otro conector **"registro"**, que solo escribe en el log;
  - si el proveedor final es otro, solo se agrega su conector.
- **Sin proveedor configurado,** los envíos de WhatsApp quedan `PENDIENTE` con el error "WhatsApp sin configurar" y no agotan reintentos. Salen solos cuando se configure.

## 5. Ajustes de documentos
- **CLAUDE.md:**
  - línea 6: "vender comidas" pasa a "controlar los desayunos";
  - regla 9 y modelo de datos de `envios`: reflejar `destino_cifrado` (cifrado con la clave de la app y borrado al terminar);
  - regla 13c: igual.
- **SPEC §4:** contenido del mensaje según el punto 3.
- **PRUEBAS P2.2:** ajustar P2.2-01 (ya no son "2 jobs") y P2.2-02 (desayunos, no "comidas").
  - Agregar: espera creciente, borrado del destino al terminar, WhatsApp sin configurar.
  - Agregar: el correo no lleva el número de reserva ni el teléfono.

## 6. Decisiones que necesito de ti
1. **Librería de QR:** ¿instalo `chillerlan/php-qrcode` con composer?
2. **WhatsApp:** ¿programo el conector de WhatsApp Cloud API de Meta mientras el cliente define el proveedor, o dejo WhatsApp solo en "registro" por ahora?
3. **Programador de Windows:** para los reintentos hace falta una tarea programada de Windows que corra `php artisan schedule:run` cada minuto. Te dejo el comando para crearla, porque es un cambio del sistema.
4. **Correo de prueba:** tu `.env` tiene `MAIL_MAILER=log`, así que hoy ningún correo sale, aunque las credenciales estén. Para recibirlo en tu buzón hay que cambiarlo a `smtp`. ¿Lo cambias tú o lo cambio yo, sin leer el resto del `.env`?
