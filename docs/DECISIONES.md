# DECISIONES

Registro de decisiones técnicas. Agregar al final con fecha; no borrar las anteriores.

## 1. Framework: Laravel 13 (2026-12-14)
- El sistema base `purisima` ya está en Laravel 13 y cubre cerca del 65% del requerimiento (alcance §1). Cambiar de framework tiraría ese ahorro, que es la base de la propuesta económica.
- Trae lo que el proyecto necesita sin paquetes extra: migraciones (reemplazan a `version_esquema` de la arquitectura), colas con reintentos, programador de tareas, varias conexiones de base de datos y driver `sqlsrv` nativo.

## 2. Base de datos: MySQL propia + SQL Server solo para el ICG (2026-12-14)
- La arquitectura entregada al hotel (supuestos S2 y S3, §7) define MySQL para la base de desayunos y SQL Server solo para el ICG. Se mantiene para no contradecir lo aprobado.
- El código del sistema base ya está probado sobre MySQL (`lockForUpdate`, restricciones).
- Desarrollo: MySQL 9.1 de Wamp para `ghdesayuno`; SQL Server local `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA` para simular el ICG.
- Alternativa evaluada: todo en SQL Server (un solo motor por hotel). Se descarta por ahora porque cambia la arquitectura aprobada; si el hotel no puede instalar MySQL, se revisa como cambio.

## 2.1 Configuración del hotel: datos en la tabla `hoteles`, secretos en `.env` (2026-12-14)
- En la tabla `hoteles`, editable por el administrador: identidad, correo y nombre remitente, número de WhatsApp, plantilla, texto del mensaje y correo de alertas.
- En `.env`, solo en el servidor: SMTP con la clave de aplicación, URL y token del proveedor de WhatsApp, conexión y clave del ICG, URL del API BCV.
- Motivos: la arquitectura aprobada (§6) exige secretos en el archivo de configuración del servidor; los respaldos de la base no deben llevar claves; cada hotel ya tiene su propio `.env`; la conexión al ICG se necesita antes de leer cualquier tabla.
- Alternativa descartada por ahora: guardar la clave del correo cifrada en la tabla (cast `encrypted`) para que el admin la cambie. Revisable como cambio si el hotel lo pide.

## 2.2 Desarrollo sobre la réplica `GESTION_RECREO` (2026-12-14)
- El servidor SQL local tiene `GESTION_RECREO`, réplica del ICG de GHINN. Se usa para el levantamiento y las vistas en lugar de una base inventada.
- Las vistas y el procedimiento van en una base puente aparte (`GH_DESAYUNO_ICG`) para no crear objetos en la réplica.
- Como tiene datos reales: desvío obligatorio de correo y WhatsApp fuera de producción y sin datos reales en seeders ni pruebas.
- La réplica está aislada y no se sincroniza con producción (confirmado por el usuario el 2026-12-14): se puede probar la escritura de contacto contra ella.

## 2.3 Tasa faltante: se usa la última registrada (2026-12-14)
- Decisión del usuario. Si el día de la entrega no hay tasa (fin de semana, feriado o falla del API), el consumo usa la última tasa registrada. La entrega al huésped nunca se bloquea por la tasa. Alerta al administrador si la última tasa tiene más de 3 días.
- **Reemplazado el 2026-12-15 (§2.20):** la tasa sale solo de `COTIZACIONES` del ICG, nunca a mano; sin ninguna tasa no se entrega.

## 2.4 Periodos: cierre automático al terminar el mes (2026-12-14)
- Decisión del usuario. Los periodos sirven para los cortes de los restaurantes. Cada consumo queda marcado con el mes en que se entregó la comida, y el periodo se cierra solo el último día de cada mes a las 12:00 de la medianoche (00:00 del día 1), con sus reportes.
- "12:00" se interpretó como medianoche, para que el periodo sea el mes calendario completo. Si fuera mediodía, lo entregado esa tarde caería en el mes siguiente: confirmar con el usuario si es así.
- **Cambia lo entregado al hotel:** el documento de alcance (§4.2 y §4.8) y la arquitectura (§5 y §6) dicen que el administrador cierra el periodo a mano. Hay que actualizar esos documentos o avisarle al hotel.

## 2.5 Respuestas del usuario para generar la base (2026-12-14)
- `jsantana` tiene rol **`admin_all`**: soporte con acceso a todo, invisible para el hotel y no editable por él. No cuenta entre los 4 roles del contrato.
- **Una sola tarjeta activa por reserva** (ver §2.9).
- **Vigencia:** del día de check-in al día de check-out, ambos incluidos.
- **Se puede anular una tarjeta consumida en parte:** lo consumido se mantiene y el saldo queda sin efecto.
- **Código de la comida:** interno, no viene del ICG.
- **Restaurante:** empresa, RIF y correo electrónico obligatorios.
- **Reportes de cierre:** ver §2.7 (PDF y envío al gerente).

## 2.6 Respuestas del usuario sobre el ICG (2026-12-14)
- **Estados que reciben comidas:** `3` confirmada y `5` ocupada. No reciben: `1` sin confirmar y `6` anulada (ver §2.9).
- **Reserva cancelada:** actualizado en §2.12: se anula automáticamente.
- **Contacto de envío:** el del cliente que paga la reserva, aunque tenga varias habitaciones o huéspedes.

## 2.7 Reportes y tableros (2026-12-14)
- **Toda impresión es PDF.** Se acepta el paquete `barryvdh/laravel-dompdf`.
- **Los reportes de cierre se envían por correo al gerente del hotel**, no a los restaurantes. Nuevo campo `hoteles.correo_gerente`. Cambia lo dicho antes (solo descarga y envío a restaurantes en la versión 2).
- **Indicadores del tablero del hotel:** total por periodo, total por año, total por tipo de comida, filtro por reserva, total gestionado de pago, total costos en bolívares y validación de pagos.
- **Ojo con el alcance:** el contrato cubre "2 reportes y 2 tableros". Si "validación de pagos" implica registrar pagos a los restaurantes, es una función nueva y se cotiza como cambio (15 USD/h).

## 2.8 Brechas revisadas con el usuario (2026-12-14)
- **Propósito:** es un sistema de **control, no de cobro**. Busca que las comidas que cobra cada restaurante cuadren con las emitidas por el hotel (hoy siempre difieren). No registra pagos del huésped.
- **Saldo vencido:** queda **a favor del hotel**. No se reembolsa ni se paga al restaurante.
- **Error en un periodo cerrado:** el periodo cerrado no se toca. Se registra un **ajuste del mes anterior** en el periodo en curso, que aparece en los reportes como un artículo más. La validación contra el ICG busca que esto sea raro.
- **Tasa:** el monto en Bs, para el hotel y para el restaurante, es el de la tasa del día en que se marcó la comida. No se recalcula al pagar.
- **Reserva cancelada:** actualizado en §2.12.
- **QR al portador, sin tope diario:** quien tiene el QR consume; hay grupos de 10 a 15 personas por reserva.
- **Respaldos:** diferencial diario y completo semanal.
- **Datos personales:** solo se guarda el nombre del pagador. Teléfono y correo se leen del ICG y quedan enmascarados en el historial.
- **Contingencia sin sistema:** aprobada (`docs/SPEC.md` §9b): planilla PDF, carga por el administrativo del restaurante en 48 h, validación como entrega normal con fecha y tasa reales, aprobación del administrador antes del corte (actualizado en §2.10).

## 2.9 Tarjetas por reserva e indicadores (2026-12-14)
- **Estados de la reserva en el ICG:** 1 sin confirmar (no), 3 confirmada (sí), 5 ocupada (sí), 6 anulada (no). Cualquier otro código no recibe comidas. *(Reemplazado el 2026-12-15 por la regla por habitación: §2.15.)*
- **Venta adicional:** se suma a la tarjeta activa de la reserva y se reenvía el mismo código y QR.
- **Tarjeta nueva para la misma reserva:** sí, siempre que no tenga una activa. Con una activa y la reserva vigente, se reenvía.
- **Restricción en la base:** una tarjeta **activa** por reserva (columna generada única en MySQL), no una por reserva.
- **Interpretación tomada:** "activa" incluye `ANULACION_SOLICITADA`, porque todavía puede volver a `ACTIVA`. Una tarjeta `CONSUMIDA` o `VENCIDA` no es activa: se emite una nueva en vez de sumarle comidas.
- **Indicadores confirmados:** "total gestionado de pago" = lo que el hotel debe a cada restaurante según su corte; "validación de pagos" = cuadre de comidas emitidas contra entregadas, con lo vencido aparte. No se registran pagos.

## 2.10 Precios, privacidad, contingencia, ajustes y tasa (2026-12-14)
- **Dos montos por comida:** precio de venta al huésped y costo que se paga al restaurante (menor). El corte del restaurante usa el costo. Costo por restaurante: actualizado en §2.11.
- **Reserva y nombre nunca juntos para el restaurante:** el cajero ve el nombre del pagador, no la reserva; el reporte del restaurante lleva la reserva, no el nombre.
- **Contingencia:** fecha fuera de check-in/check-out se rechaza siempre; lo pendiente al cierre queda fuera del reporte y, si se aprueba después, entra en el periodo en curso.
- **Contingencia, saldo (propuesta respondiendo a tu pregunta):** sí se puede controlar desde que se carga: la línea descuenta saldo al cargarla, como pendiente, y si se rechaza el saldo vuelve. Lo que no se puede controlar es el momento de la caída: si el mismo código se usó en dos restaurantes en papel, la segunda línea que se cargue se rechaza por falta de saldo y queda registrada.
- **Ajustes de cuadre:** monto total escrito a mano, solo el gerente del hotel, sin tarjeta ni comida.
- **Anulación solicitada:** no se entrega comida (resultado `EN_ANULACION`, el restaurante llama al hotel) y no admite venta adicional.
- **Tasa:** la vigente del día, leída a las 00:01.
- **Incoherencias corregidas:** permiso de carga de contingencia al administrativo del restaurante; código de tarjeta de 6 caracteres; el mensaje saluda al pagador; periodos creados por adelantado.

## 2.11 Gerente, moneda del ajuste y costos por restaurante (2026-12-14)
- **Nuevo rol `gerente_hotel`:** el único que registra ajustes de cuadre; además ve el tablero del hotel, descarga todos los reportes y recibe los de cierre por correo. No configura, no vende ni aprueba anulaciones (confirmado). El hotel pasa de 4 a 5 roles (cambio frente al alcance §7.1).
- **Ajuste en USD:** se escribe en dólares; se guarda y se muestra también en Bs. *Interpretación:* como el ajuste no tiene consumo propio, usa la tasa del día en que se registra.
- **Costo por restaurante:** hoy todos cobran igual (venta 12 USD, costo 9 USD), pero se diseña para que cada restaurante tenga su costo. Costo base en la comida y costo propio opcional por restaurante.
- **Consecuencia:** el costo ya no se fija al vender, sino **al entregar**, con el costo vigente del restaurante que entrega.

## 2.12 Últimas respuestas del ICG (2026-12-14)
- **Estados 2 y 4:** no se usan.
- **Cambio de estadía:** con la reserva abierta (3 o 5) se adicionan comidas sin alterar lo consumido y se reenvía la tarjeta por correo y WhatsApp. La vigencia toma las fechas actuales del ICG cada vez que se valida otra vez la reserva (confirmado).
- **Reserva cancelada (6):** la tarjeta se anula automáticamente, sin aprobación. El proceso corre cada 15 minutos (confirmado; no solo de noche) para que la tarjeta no siga sirviendo horas después de cancelada. Otros estados que no reciben comidas solo generan aviso.

## 2.13 Entorno (Fase 0, 2026-12-14)
- **PHP 8.3.14 de Wamp** para este proyecto: ya tiene `sqlsrv`/`pdo_sqlsrv` (el 8.4.0 no). `purisima` también fija la plataforma en 8.3.14.
- **Pruebas sobre MySQL** (`ghdesayuno_test`), no SQLite: hacen falta `CHECK`, columnas generadas y `lockForUpdate` reales.
- **Nombres de pruebas en minúsculas** (`test_p0_05_...`): Pint los exige así.
- **P0-04 se comprueba con `php artisan icg:probar`**, no con `php artisan test`, para que las pruebas automatizadas nunca toquen el ICG.
- **HTTPS de desarrollo:** CA propia "GHDesayuno CA desarrollo local" (solo en este equipo, almacén del usuario) y certificado para `ghdesayuno.local`, en `C:\wamp64\bin\apache\apache2.4.62.1\conf\ssl\ghdesayuno\`. `mod_ssl` y `mod_socache_shmcb` activados en `httpd.conf`. El sitio usa PHP 8.3.14 por FCGI; el resto de Wamp no cambia. Respaldos: `httpd.conf.bak-ghdesayuno` y `httpd-vhosts.conf.bak-ghdesayuno`. Para tabletas reales (Fase 3.4) se instalará la CA de cada hotel en sus equipos.
- **Migraciones heredadas:** `ghdesayuno` tiene por ahora las tablas de `purisima`. La Fase 1 las reemplaza y necesitará `migrate:fresh` (se pedirá permiso).

## 2.14 Contacto y número de reserva (levantamiento del ICG, 2026-12-14)
- **El ICG no tiene un pagador por reserva:** `HRESERVAS.PAGADOR` está vacío en todas las líneas, y `CODEMPRESA`/`FACTURARA` indican a quién se factura (empresa o agencia). Ninguna fuente sola cubre el 100% de las reservas.
- **Regla aprobada por el usuario:** la tarjeta va al **contacto de la reserva**. Para cada canal se toma el primer dato válido: 1) el de la cabecera de la reserva; 2) el del ocupante principal; 3) si no hay, **recepción lo escribe** y no se emite sin él. Lo escrito o corregido se guarda en la reserva del ICG. El contacto de la empresa que factura no se usa: la tarjeta debe llegarle a quien desayuna.
- **"Pagador" pasa a ser "titular de la reserva"** (`OCUPANTE` de la cabecera). El cajero ve el nombre del titular. En la base: `reservas_ref.nombre_titular` y `contacto_cambios.num_reserva` (migración `2026_12_16_000001`; se retira `id_pagador_icg`).
- **Número de reserva:** `IDRESERVA` del ICG (aprobado por el usuario).
- **Estados extra del ICG:** 0 Presupuestada, 7 No show, 9 Sin facturar y 10 Finalizada. *(Desde el 2026-12-15 el servicio no se decide por el estado de la cabecera sino por habitación: §2.15.)*

## 2.15 Regla del desayuno por habitación y horario (definida por Jesús, 2026-12-15)
Reemplaza la validación por el estado de la cabecera (3 y 5) de §2.14. Preguntas y respuestas en `docs/CONFIRMAR-ICG-CLIENTE.md` §6 y §7.
- **El sistema no vende:** controla los desayunos que otorga el hotel (régimen DI, incluido en la tarifa) frente a lo que cobran los restaurantes. Precio de venta y costos por comida y restaurante se mantienen como en la 1.3: el precio es referencia de los reportes.
- **Se valida por habitación** (`HRESERVAS`, catálogo `HESTADOSRESERVA`). Una habitación da derecho si:
  - está **Ocupada (3)**, es decir, el huésped hizo check-in;
  - tiene **número de habitación**;
  - su régimen es **`DI`** (texto de `HRESERVAS.REGIMEN`, configurable en `ICG_REGIMEN_DESAYUNO`);
  - no pasó su fecha de salida.

  Además, la cabecera no puede estar anulada (6) ni en no show (7).
- **La reserva es válida si al menos una habitación da derecho.** Ejemplo: el huésped reservó dos habitaciones, hizo check-in en una con DI y anuló la otra; la tarjeta vale.
- **Quién no desayuna:**
  - Sin ocupar (1) y Preasignada (2): el huésped no ha llegado.
  - SA: es solo alojamiento.
- **Anulación y fin de la estadía:**
  - Cabecera anulada o no show, o todas las habitaciones anuladas: se anulan **todas** las tarjetas de la reserva.
  - Todas las habitaciones con check-out: la tarjeta **termina**; no es una anulación.
- **Cuántos desayunos:** uno por adulto o niño (`PAX` + `PAXNEN`; los bebés no cuentan) por **cada día**, solo de las habitaciones que siguen ocupadas o que hicieron check-out ese día (§2.16).
  - **Día del check-in:** se usa la hora real del check-in (`HORAENTRADA`). Hay desayuno ese día solo si el check-in fue antes del cierre del desayuno, lo que cubre a quien llega de madrugada.
  - **Día de salida:** sí hay desayuno.
- **El régimen DI no incluye almuerzo ni cena.** Si algún día se ofrecen, serán productos aparte.
- **Horario del desayuno:** `hoteles.desayuno_inicio` y `desayuno_cierre`, el mismo todos los días (por defecto de 06:30 a 10:30), en Administración → Hotel. Fuera de ese horario no se entrega desayuno. El cambio queda auditado como `HOTELES_CAMBIO`.
- **Número de reserva:** recepción escribe solo el `IDRESERVA`. La serie (`AFAA`) es configuración y se muestra solo como dato informativo.
- **Pendiente para la Fase 2.1:** la pantalla "Vender" pasa a ser "Emitir tarjeta", con los desayunos que calcula la regla. La regla 5 de `CLAUDE.md` y el SPEC §3 se reescriben al arrancarla.

## 2.16 Funcionamiento de la tarjeta (definido por Jesús, 2026-12-15)
- **Emisión por dos vías:** recepción en el sistema web (escribe el número de reserva) y una **API disparada desde el ICG**, que hay que desarrollar. La API sigue sin aprobar en el PLAN hasta definir su alcance y su costo.
- **Día del check-out:** si el check-out fue ese mismo día (hora real en `HRESERVAS.HORASALIDA`), el huésped todavía desayuna, dentro del horario y con desayunos disponibles. Al día siguiente, la tarjeta termina. **Aplicado** en `LineaReservaIcg::salioEse()` y `ReservaIcg::terminoEstadia($dia)`.
- **Desayunos no tomados se pierden:** el tope es por día y no se acumula.
- **Solo desayuno:** hoy el hotel solo ofrece desayuno. El catálogo conserva los tipos de comida para el futuro, pero GHINN carga solo el desayuno.
- **Cambio en la reserva:** cualquier cambio (fechas, habitaciones, pax) **reenvía la tarjeta con el mismo código y QR** y conserva lo consumido. Lo detecta el proceso de cada 15 minutos.
- **Consulta del cajero:** en línea al ICG en cada lectura. Si tarda más de **5 segundos** o falla, usa la foto que guarda el proceso de cada 15 minutos (`reservas_ref`).

## 2.17 Emitir tarjeta (Fase 2.1, aprobada por Jesús el 2026-12-15)
Detalle en `docs/PROPUESTA-FASE-2.1.md`.
- **"Vender" pasa a "Emitir tarjeta":** recepción escribe solo el número de reserva; no elige comidas ni cantidades, y las fechas salen del ICG.
- **Un solo desayuno, por ahora.** Se consume en cualquier restaurante del hotel, al costo de ese restaurante.
- **Sin estimado ni total en la tarjeta:**
  - `tarjeta_lineas.cantidad` es nula (sin tope total) y `tarjetas.total_usd` queda sin uso;
  - el tope es diario, según la regla DI;
  - el objetivo es cruzar los desayunos entregados (y su costo) contra lo que facturan los restaurantes. Son los reportes de la 3.2.
- **Solo después del check-in.**
- **Página del huésped `/t/{token}`:** solo consulta. Muestra lo de hoy (le toca, entregados, pendientes) y lo de la estadía (entregados y pendientes calculados al momento), sin datos personales.
- **El QR lleva la dirección `/t/{token}`.** El cajero lo lee con su escáner (2.4) y el huésped, con la cámara del teléfono.
- **Estado `CONSUMIDA`:** no aplica a la tarjeta de desayunos, porque sin tope total no se agota.

## 2.18 Envío por correo y WhatsApp (Fase 2.2, aprobada por Jesús el 2026-12-15)
Detalle en `docs/PROPUESTA-FASE-2.2.md`.
- **Sin cola ni `queue:work`:** con Wamp no hay `supervisor`.
  - El primer intento sale después de responder a recepción (`defer`).
  - Los reintentos los hace `envios:procesar`, cada minuto con `schedule:run`, que se lanza con el programador de tareas de Windows.
  - Espera creciente de 1, 5, 15, 60 y 240 minutos; `FALLIDO` al sexto intento.
- **Destino del envío:** `envios.destino_cifrado` guarda el destino cifrado mientras está pendiente y se borra al terminar.
- **QR del correo:** se genera en el servidor con `chillerlan/php-qrcode` (MIT) y GD, y va incrustado en el correo.
- **WhatsApp:**
  - el primer conector es WhatsApp Cloud API de Meta (`WHATSAPP_API_URL` y `WHATSAPP_TOKEN`), con la plantilla del hotel;
  - sin configurar, los envíos de WhatsApp esperan sin gastar intentos.
- **El mensaje no lleva el número de reserva.**
- **Reintentos automáticos solo en producción** (pedido por Jesús el 2026-12-15): `envios:procesar` está programado únicamente con `APP_ENV=production`, porque en desarrollo se trabaja con una copia de los datos de producción. En el servidor local no se crea la tarea de Windows y los reintentos se lanzan a mano. El desvío de pruebas se mantiene igual.

## 2.19 Buscar, reenviar, anular y check-out (Fase 2.3, confirmado por Jesús el 2026-12-15)
- **Check-out** (habitación en estado `5` en el ICG: el huésped terminó su estadía):
  - si lo hace **antes de que abra o durante** el horario del desayuno y ese día no desayunó, todavía puede desayunar hasta la hora de cierre;
  - si lo hace **después del cierre**, ya no le queda desayuno.
  - Lo que ya retiró ese día se descuenta.
  - Con todas las habitaciones en `5`, `tarjetas:revisar-icg` pasa la tarjeta a `VENCIDA` en su primera vuelta después del cierre de ese día, es decir, a más tardar 15 minutos después. No espera al día siguiente.
  - En un check-out parcial, la tarjeta sigue con las demás habitaciones.
- **Toda reserva está en el ICG.** Si una no vuelve en la consulta, es una lectura incompleta: el proceso no cambia nada y lo intenta en la siguiente vuelta, igual que cuando el ICG no responde.
- **`tarjetas:revisar-icg`**, cada 15 minutos y solo en producción:
  - reserva anulada: `ANULADA`, con usuario sistema;
  - fechas, habitaciones o personas cambiadas: reenvío con el mismo código;
  - reserva que deja de dar desayuno sin estar anulada: un solo aviso.
- **Reenvío:** por correo, WhatsApp o ambos.
- **Anulación:** recepción la pide con un motivo de al menos 10 caracteres y el administrador la aprueba o la rechaza.

## 2.20 Lectura del QR y entrega (Fase 2.4, confirmado por Jesús el 2026-12-15)
Detalle en `docs/PROPUESTA-FASE-2.4.md`.
- **Cantidad:** el cajero elige cuántos desayunos entrega, con un selector que empieza en 1 y llega hasta lo que le queda hoy. Cada desayuno es un `consumo`.
- **Tasa:**
  - se toma de `COTIZACIONES` del ICG (moneda dólar, `ICG_MONEDA_DOLAR`, `2` en GHINN) con el procedimiento firmado `sp_gh_tasa`, y se guarda con origen `ICG`;
  - si falta la del día, se usa la última; sin ninguna tasa, no se entrega;
  - reemplaza al API del BCV de la Fase 3.1;
  - **nunca se registra a mano:** `COTIZACIONES` se alimenta directamente del BCV y rige todo el hotel (Jesús, 2026-12-15);
  - el cajero nunca ve montos.
- **Rechazos nuevos registrados:** `FUERA_DE_HORARIO` y `SIN_DERECHO_HOY`. Sirven para atender reclamos ("no me dieron desayuno") y para que el gerente vea intentos raros.
- **Contingencia sin sistema:** pasa a la Fase 2.5.

## 2.21 Contingencia sin sistema (Fase 2.5, confirmado por Jesús el 2026-12-15)
Detalle en `docs/PROPUESTA-FASE-2.5.md`.
- **Planilla:** PDF generado en el servidor con `barryvdh/laravel-dompdf`, la misma librería de los reportes de la 3.2. Va en blanco y solo con desayunos (sin columna "comida").
- **Hora fuera del horario del desayuno:** la línea se rechaza (`FUERA_DE_HORARIO`), igual que en la caja.
- **Plazo de 48 horas:** pasado el plazo, la línea se rechaza (`FUERA_DE_PLAZO`, motivo nuevo).
- **Lo que tocaba ese día:** se cuenta con las habitaciones que estaban en el hotel ese día, aunque hoy ya hayan hecho check-out.
- **Línea aceptada:** descuenta de lo del día al cargarla y queda `PENDIENTE`. Si el administrador la rechaza, ese desayuno vuelve a quedar disponible.

## 2.22 Tasa solo del ICG y alerta de tasa vieja (Fase 3.1, confirmado por Jesús el 2026-12-15)
- **La tasa nunca se registra a mano.** Sale solo de `COTIZACIONES` del ICG (dólar), que el hotel alimenta directamente del BCV y rige todo el hotel. No hay pantalla ni ruta para cargarla; se quitó `BCV_API_URL`.
- **Alerta:** si la última tasa tiene **más de 3 días** (`desayunos.tasa.dias_alerta`), el administrador del hotel (y `admin_all`) ve un aviso arriba de todas sus pantallas: los consumos se siguen registrando con esa tasa y hay que revisar que el ICG reciba la del BCV. Con 3 días o menos, no hay aviso. Sin ninguna tasa, el aviso dice que no se puede entregar.
- Para la alerta se mira el ICG a lo sumo cada 10 minutos (la misma lectura de la entrega), así que se va sola cuando `COTIZACIONES` recibe la tasa nueva.
- La pestaña Hotel muestra la tasa vigente, su fecha y su origen, solo para consulta.

## 2.23 Cierre y reportes (Fase 3.2, confirmado por Jesús el 2026-12-15)
- **Una línea por entrega**, no por desayuno: 3 desayunos entregados juntos son una línea con "3".
- **Cinco reportes por mes:** consolidado y detalle de cada restaurante (en el detalle, fecha y hora de la entrega y quién la escaneó); y del hotel, la conciliación completa (cantidad, precio y costo en USD y Bs con la tasa de cada día, y diferencia), la de cantidades (solo comidas) y la de dinero (solo montos). Ver `docs/PROPUESTA-FASE-3.2.md`.
- **Desayunos no consumidos:** al vencer la tarjeta por check-out se guardan los desayunos que le tocaban y no usó. Van en los reportes del hotel solo como información, a favor del hotel; no se pagan.
- **Ajustes de cuadre:** se mantienen como en SPEC §7b.
- **Cierre:** `periodos:cerrar` cada hora en producción (cubre las 00:00 del día 1 y los meses atrasados). Correo al gerente con los reportes del hotel y los consolidados de cada restaurante. Un consumo aprobado de un mes cerrado no se cambia.

## 2.24 Tableros (Fase 3.3, aceptado por Jesús el 2026-12-15)
- Se quita el total por tipo de comida (solo hay desayunos) y, en la búsqueda por reserva, "lo vendido" se cambia por lo entregado y lo no consumido.
- Se agregan al tablero del hotel los rechazos del periodo y el historial de tasas, y una pestaña de Auditoría de consulta para el administrador; todo paginado.
- Ver `docs/PROPUESTA-FASE-3.3.md`.

## 2.24b Proyección de comidas en el tablero del restaurante (Jesús, 2026-12-21)
- El administrativo del restaurante consulta en su tablero cuántas comidas, por día y tipo, tienen derecho los huéspedes del hotel. Por defecto, de hoy a 7 días; puede cambiar el rango, desde hoy y hasta 15 días hacia adelante.
- Son cantidades del hotel, no del restaurante: la comida se canjea en cualquiera. Sin número de reserva ni nombre (regla 7e). "Por régimen" es lo de ese día; "adicionales vigentes" son los cargos aparte, que se pueden retirar cualquiera de sus días, por eso no se suman entre días.
- Va paginada. Regla del usuario: todo reporte que muestre un listado lleva paginación.

## 2.25 Versión 0.1: cambios de la presentación al hotel (Jesús, 2026-12-17)
- Las reglas completas están en `docs/V0.1-ALCANCE.md`, y la base técnica del ICG en `docs/REPORTE-ICG-DESAYUNOS.md`.
- **Prevalencia:** donde ese documento contradiga §2.1 a §2.24, manda él.
- **Reemplaza:**
  - §2.15: la regla del desayuno pasa a ser pax de la habitación por noche con régimen con desayuno, más los adicionales; el día del check-in no se desayuna.
  - §2.16 y §2.17: un ticket automático por habitación; recepción ya no emite.
  - §2.14: el envío va a los ocupantes y, si no hay, a la reserva.
  - §2.20, en la privacidad del cajero: ya puede ver reserva y nombres.
  - §2.22 y §2.23: solo USD; la tasa se acuerda al cerrar; periodos semanales; cierre manual por restaurante hecho por el administrador financiero.
  - §2.10 y §2.11, en los ajustes: los hace el financiero, con correo al gerente.
- **Nuevo:**
  - rol de administrador financiero;
  - tickets manuales (cortesía, contingencia y personal interno);
  - carta blanca;
  - sincronización con el ICG por revisión periódica y API.
- **Se mantiene:** la contingencia en planilla del restaurante (§2.21), hasta que el hotel defina el talonario pre-numerado.
- **Rama:** `v0.1`, desde la rama `v0` (prototipo presentado, que no se toca).

## 3. Equivalencias con `purisima`
| purisima | GHDesayuno |
|---|---|
| empresas (iglesias) | hoteles |
| eventos | periodos (automáticos por mes, no se eligen) |
| puestos | restaurantes |
| productos (con puesto de retiro) | productos/comidas (sin restaurante: se canjean en cualquiera) |
| categorias | tipo fijo DESAYUNO/ALMUERZO/CENA/OTRO |
| users rol caja | recepcionista (no cobra) |
| users rol puesto | cajero_restaurante |
| admin | admin_hotel |
| — | admin_restaurante (nuevo) |
| tarjetas preimpresas en lote (virgen) | tarjeta digital creada al asignar la reserva; **se retiran los lotes e impresión** |
| venta_items | tarjeta_lineas |
| pagos | **se retira** |
| entregas_log | consumos (con periodo, restaurante, tasa y Bs) |
| vista pública `/t/{codigo}` | **se retira** (el QR viaja por correo y WhatsApp) |
| nombre_cliente libre | reserva validada en el ICG |
| cierre de caja + CSV | cierre de periodo con dos reportes PDF y huella |
| superadmin | admin_all (soporte, solo jsantana) |
| — | gerente_hotel (nuevo) |

### 3.1 Revisión de `purisima` en la Fase 1.1 (2026-12-14)
- **Se conserva:** acceso (`SesionController`, `LoginRequest` con límite de intentos), middleware `rol`, layouts y componentes de pantalla, estilos, `Dinero`, `Marca` (ahora toma el hotel), `DesvioPruebas`, JavaScript de caja y despacho (se adapta en Fase 2).
- **Se retira de GHDesayuno** (sigue intacto en `purisima` como referencia para adaptar pantallas en 1.2, 1.3 y Fase 2): modelos, migraciones, controladores, vistas y pruebas de empresas, eventos, puestos, productos por puesto, categorías, tarjetas en lote, venta, pagos, despacho, cierre CSV, vista pública `/t/{codigo}` y comando `tarjetas:demo`.
- **Mientras llegan las pantallas de cada rol** (1.2), todos entran a una pantalla provisional `/panel`.
- **Seeder en production:** no hay forma de comparar con la clave de desarrollo sin escribirla en el código; por eso exige al menos 12 caracteres (la de desarrollo tiene menos).
- **Una versión abierta por comida y un costo vigente por restaurante y comida:** columnas generadas únicas en MySQL (igual que la tarjeta activa por reserva).

### 3.2 Decisiones de la Fase 1.2 (2026-12-14)
- **Solo contraseña, sin PIN:** se retira el modo PIN del acceso heredado. Mínimo 8 caracteres para todos los roles.
- **Bloqueo:** 5 claves erradas seguidas bloquean al usuario 15 minutos (`ACCESO_BLOQUEO_MINUTOS`), desde cualquier equipo. Además, 30 intentos por minuto por conexión.
- **Inactividad:** la da `SESSION_LIFETIME` (120 minutos). "Mantener mi sesión abierta" la conserva a propósito.
- **Ruta de otro rol:** responde 403 (antes redirigía a la pantalla propia). `admin_all` entra a todas.
- **Pantalla Usuarios adelantada de la 1.3 a la 1.2:** la pide P1.2-09. Con paginación y filtros. `admin_all` no aparece, no se puede editar ni asignar desde ella. No se borran usuarios: se desactivan (la auditoría los referencia).
- **Al desactivar o cambiar clave, rol o restaurante** se cierran las sesiones abiertas de esa persona.
- **Auditoría de acceso y usuarios:** LOGIN, LOGOUT, LOGIN_FALLIDO (guarda el usuario escrito, nunca la clave), LOGIN_BLOQUEADO, USUARIO_ALTA, USUARIO_CAMBIO y USUARIO_CAMBIO_ROL. De la clave solo queda "cambiada".
- **P1.2-11 y P1.2-12** se ejecutan cuando nacen sus pantallas (2.4, 3.2 y 3.3).

### 3.3 Decisiones de la Fase 1.3 (2026-12-14)
- **Pestañas del administrador:** Hotel, Periodos, Restaurantes, Comidas y Usuarios. Indicadores llega en la 3.3 y la tasa del día de la pantalla Hotel en la 3.1.
- **Panel:** resumen de restaurantes, comidas y usuarios activos, y aviso si falta el correo del gerente.
- **Conexiones en Hotel:** solo "Configurada" o "Sin configurar". El botón Probar del ICG responde sí o no, sin el error ni el servidor; queda en la auditoría.
- **Restaurantes y comidas no se borran:** se desactivan. Al desactivar un restaurante se cierran las sesiones de su personal.
- **Código de comida:** en mayúsculas, se fija al crear y no se repite entre versiones. El precio de venta no puede quedar por debajo del costo propio de algún restaurante.
- **Costos por restaurante:** pantalla paginada; se guarda la página que se envía. Vacío vuelve al costo base. Nunca se modifica un costo: se cierra y se abre otro.
- **Periodos:** una página por año, con los 12 meses. "Ver reportes" llega en la 3.2.
- **Auditoría de configuración:** `HOTELES_`, `RESTAURANTES_`, `PRODUCTOS_` y `COSTOS_RESTAURANTE_` con `ALTA` o `CAMBIO`, e `ICG_PRUEBA`.

### 3.4 Decisiones de la Fase 1.4 (2026-12-14)
- **Firma con certificado en vez de vistas** (elegido por el usuario): para leer la base del ICG sin dar acceso a sus tablas, SQL Server exige crear algo en ella. Se usan cuatro procedimientos firmados en la base puente y un usuario de certificado en el ICG con permisos por columna. Las vistas no se pueden firmar; por eso se cambian por procedimientos. No se enciende el encadenamiento entre bases.
- **Usuario sin permisos de la app en la base del ICG:** el disparador `HRESERVASCAB_UPDATEMODIFICADO` del ICG corre fuera de la firma y exige que la cuenta tenga entrada a la base. Sin `DENY`, porque anularía los permisos del certificado. En la base del ICG, `public` no tiene permisos sobre tablas del ICG (verificado).
- **Objetos en la base del ICG:** certificado y usuario `gh_desayunos_firma`, y usuario `gh_desayunos_lectura`. **Permiso para producción aprobado** (2026-12-15). La base de producción de GHINN es `GESTION_RECREO`, idéntica a la réplica local (hotel `1`, serie `AFAA`).
- **Comprobaciones manuales sin ver datos:** se comparan huellas (hash) entre los procedimientos y las tablas; el comando `icg:reserva` muestra el contacto enmascarado.
- **Reserva de la réplica tocada en P1.4-05:** una reserva finalizada de 2021. Su teléfono y correo se restauraron, pero no quedaron idénticos: el valor anterior se recortó de espacios. `MODIFICADO` cambió por el disparador del ICG. Ya se corrigió `ContactoAnterior` para devolver el valor exacto. Ver resultados de la 1.4.

## 4. Abiertas (reglas de negocio por definir)

### Antes de generar la base
Ninguna. Todas las reglas que afectan la base están resueltas (2026-12-14).

### Del levantamiento del ICG (Fase 1.4)
Resuelto el 2026-12-14 (§2.14 y §3.4). El permiso para los objetos de §3.4 en producción quedó aprobado el 2026-12-15. GH Suites y GH Buenaventura tienen el mismo montaje que GHINN (misma versión de base de datos, Wampserver y estructura); solo se confirman su hotel y serie al instalar (Fase 3.5).

### Fuera del alcance aprobado
- API con el ICG (`docs/SPEC.md` §9).

### Versión 2 (fuera de esta versión)
- **Código especial del gerente cuando el ICG no responde** (arquitectura §4): requiere un código generado al azar tipo token, y eso complica esta versión. Mientras tanto, sin ICG no se emite tarjeta.

### Operativas (no son reglas de negocio)
- Proveedor de WhatsApp de cada hotel.

## 2.25 Correcciones de la revisión de seguridad (Jesús, 2026-12-26)
- **Cabeceras en toda respuesta web** (`CabecerasDeSeguridad`): sin marcos (`X-Frame-Options: DENY`), `nosniff`, `Referrer-Policy`, `Permissions-Policy` (cámara solo para el propio sitio, por el escáner), HSTS solo bajo HTTPS y política de contenido (`default-src 'self'`; scripts propios o con nonce). Los scripts y manejadores en línea se sustituyeron (`data-autoenviar`, `data-imprimir`).
- **Contraseñas nuevas:** mínimo 10 caracteres con letras y números (antes 8). Las existentes siguen valiendo hasta que se cambien.
- **Sin «Mantener mi sesión abierta»:** la sesión vence por inactividad (CLAUDE.md §6.11); el acceso ya no lo ofrece ni lo acepta.
- **`.env.example`** nace seguro: `APP_ENV=production`, `APP_DEBUG=false`, `ICG_DB_TRUST_SERVER_CERTIFICATE=false`. El instalador y el `.env` de desarrollo fijan sus propios valores.
- **Tablero del restaurante:** solo soporte (`admin_all`) puede elegir restaurante por la dirección; el resto ve el suyo o recibe 403.
- `league/commonmark` actualizado: `composer audit` sin avisos.
- La prueba `test_p4_8_01` ya no borra el `VERSION` del desarrollador: lo aparta y lo devuelve.

## 2.26 Proyección: en casa y por llegar, también para el gerente (Jesús, 2026-12-26)
- Los derechos se calculan para toda reserva leída del ICG, haya o no check-in; el ticket, en cambio, nace con el check-in. Por eso la proyección mostraba reservas futuras mezcladas con huéspedes ya alojados.
- Cada columna se separa en **En casa** (habitación ocupada o con salida: ya hizo check-in) y **Por llegar** (reserva futura o preasignada: previsión que puede cambiar). Los totales no cambian.
- El **gerente del hotel** ve la misma proyección en Proyección de comidas (`gerente.proyeccion`); soporte también. Sigue sin reservas ni nombres.
