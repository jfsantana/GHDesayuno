# CLAUDE.md — Control de Desayunos y Comidas · GH Hoteles (`ghdesayuno`)

## 1. Contexto
**Es un sistema de control, no de cobro:** su fin es que el número de comidas que cobra cada restaurante cuadre con el número de comidas que emitió el hotel (hoy siempre difieren) y que hotel y restaurantes tengan las cuentas claras. No registra pagos del huésped ni pagos a restaurantes.

Sistema web que controla los desayunos que GH Hoteles otorga a sus huéspedes (régimen DI) y su entrega en los restaurantes del hotel, frente a lo que cobran los restaurantes. El sistema **no vende**. El control se hace con una **tarjeta digital con código QR** que se envía al huésped por correo y WhatsApp.

- **Cliente:** GH Hoteles. Tres instalaciones independientes: **GH Guaparo Inn (GHINN, piloto)**, GH Guaparo Suites y GH Buenaventura. Mismo código, una base de datos y una configuración por hotel; los datos no se comparten entre hoteles.
- **Origen:** se adapta el sistema de tickets QR para eventos `C:\wamp64\www\purisima` (Laravel 13), que cubre cerca del 65% del requerimiento. Equivalencias en `docs/DECISIONES.md` §3.
- **Integración:** el Front Hotel **ICG** (SQL Server) es la fuente de verdad de reservas y huéspedes. Contrato en `docs/ICG.md`.
- **Documentos de referencia** (alcance, arquitectura y propuesta aprobados por el hotel): `G:\Mi unidad\Facturacion Clientes\GH\proyectos\Desayuno\`. Si algo de este archivo choca con ellos, pregunta antes de decidir.

Detalle funcional en `docs/SPEC.md`. Fases de desarrollo y regla de cierre en `docs/PLAN.md`. Casos de prueba de cada fase en `docs/PRUEBAS.md`.

---

## 2. Stack
- **Backend:** Laravel 13 con **PHP 8.3.14 de Wamp** (`C:\wamp64\bin\php\php8.3.14\php.exe`; es la versión que tiene `sqlsrv`; el PHP 8.4 de Wamp no lo tiene). Composer: `php8.3.14\php.exe ~/.config/herd-lite/bin/composer.phar`. MVC estándar, Eloquent. Lógica de negocio en `app/Support/` (servicios simples), como en el sistema base.
- **Base propia:** MySQL 9 local (WampServer), base `ghdesayuno`, collation `utf8mb4_unicode_ci`. Conexión `mysql` (por defecto).
- **ICG:** SQL Server, conexión `icg` con driver `sqlsrv` (solo cuatro procedimientos firmados). En desarrollo apunta a la instancia local `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`, donde está **`GESTION_RECREO`, réplica del ICG de GHINN con datos reales de huéspedes**. Los procedimientos viven en una base puente aparte, `GH_DESAYUNO_ICG`, en la misma instancia (ver `docs/ICG.md`).
- **Frontend:** Blade + Tailwind CSS 4 (Vite) + JavaScript vanilla / Alpine.js.
- **QR:** `html5-qrcode` para escanear; generación del QR en servidor para el correo y WhatsApp.
- **Colas:** `QUEUE_CONNECTION=database`. Los envíos salen por jobs con reintentos; en servidor se corre `php artisan schedule:run` desde el Programador de tareas de Windows.
- **Servidor de desarrollo:** WampServer (Apache), `C:\wamp64\www\GHDesayuno`. Zona horaria `America/Caracas`. Idioma `es`.

---

## 3. Reglas de negocio
1. **Orden de configuración:** restaurantes → comidas (productos) → usuarios → tarjetas.
2. **Periodos:** uno por mes, código `AAAA-MM`, 12 por año. **El periodo es siempre el del mes en curso según la fecha del servidor**; ninguna pantalla permite elegirlo. Se crean por adelantado: el seeder crea el del mes en curso y el proceso de cierre crea el del mes siguiente, así un mes sin consumos también tiene periodo y reporte. Cada consumo queda marcado con el periodo del mes en que se entregó la comida. Los periodos sirven para los cortes de cobro de los restaurantes y **se cierran automáticamente el último día de cada mes a las 12:00 de la medianoche** (00:00 del día 1 del mes siguiente), cubriendo el mes calendario completo; nadie los cierra a mano (decisión del usuario, 2026-12-14).
3. **Restaurantes:** varios por hotel, cada uno con la empresa que lo opera. **Empresa, RIF y correo electrónico son obligatorios.** Una comida se canjea en **cualquier restaurante del mismo hotel**, nunca entre hoteles.
4. **Comidas (productos):** tipo `DESAYUNO | ALMUERZO | CENA | OTRO`, código **interno** (no es un artículo del ICG) y **dos montos en USD**: el **precio de venta** al huésped (ej. 12) y el **costo base** que el hotel paga al restaurante (ej. 9). **Cada restaurante puede tener su propio costo** para una comida (tabla `costos_restaurante`); si no tiene, se usa el costo base. Hoy todos usan el mismo, pero el sistema queda listo para costos distintos.
   - **Precio de venta:** se fija en la tarjeta al vender.
   - **Costo:** se fija **al entregar**, con el costo vigente **del restaurante que entrega** (al vender no se sabe en qué restaurante se consumirá).
   - **Un cambio de precio o de costo cierra el registro y crea una versión nueva**; nada vendido ni entregado cambia de monto. El costo lo ven solo el hotel y el restaurante en su corte; el huésped ve solo el precio de venta.
5. **Tarjeta (emisión en recepción, Fase 2.1 · DECISIONES §2.17):** el sistema **no vende**: controla los desayunos que otorga el hotel (régimen DI) frente a lo que cobran los restaurantes. En **Emitir tarjeta**:
   - Recepción escribe **solo el número de reserva**. El sistema aplica la regla 6 y muestra el titular, las habitaciones con derecho, los adultos y niños, la vigencia, los desayunos de hoy y el horario, o el motivo del rechazo.
   - Recepción verifica el contacto (regla 7b) y pulsa **Emitir y enviar**. Se crea la tarjeta con código y QR y se registran los envíos por correo y WhatsApp.
   - **Sin cantidad ni total:** la tarjeta tiene una línea del producto **Desayuno** (`tarjeta_lineas.cantidad` nula = sin tope total). El tope es el de cada día (regla 7d). `total_usd` no se usa: el precio de referencia y el costo se fijan en cada entrega (`consumos`).
   - **Un solo desayuno**, hoy el único producto que ofrece el hotel. Se puede tomar en **cualquier restaurante del hotel**, y se paga el costo de ese restaurante.
   - **Solo después del check-in:** a quien no está en el hotel no se le da desayuno.

   **Una sola tarjeta activa por reserva.** Si la reserva ya tiene una tarjeta `ACTIVA` (o `ANULACION_SOLICITADA`), no se crea otra: se muestra y se ofrece **Reenviar** el mismo código y QR. Si la tarjeta está `ANULADA` o `VENCIDA` y la reserva vuelve a dar derecho, se emite una nueva.

   **El huésped consulta su tarjeta** en `/t/{token}`, la dirección del QR, **solo para consultar**:
   - ve el estado, la vigencia, el horario, los desayunos de hoy (los que le tocan, los entregados y los pendientes) y los de la estadía (entregados, y los pendientes calculados al momento);
   - **nunca** ve el nombre, la reserva, el teléfono ni el correo;
   - la página tiene límite de consultas por minuto.
6. **Sin reserva validada no hay tarjeta (2026-12-15, DECISIONES §2.15).** Recepción escribe solo el número (`IDRESERVA`; la serie es configuración). La regla mira **cada habitación** (`HRESERVAS`): da derecho si está **Ocupada (`3`, check-in hecho), con número de habitación, régimen `DI`** (`ICG_REGIMEN_DESAYUNO`) y sin pasar su fecha de salida; y la cabecera no está anulada (`6`) ni en no show (`7`). **La reserva es válida si al menos una habitación da derecho** (por ejemplo, una ocupada con DI y otra anulada). Preasignada (`2`) o sin ocupar (`1`): el huésped no ha llegado, no desayuna. SA es solo alojamiento. **Desayunos:** uno por adulto o niño (`PAX` + `PAXNEN`; bebés no) **por día**, solo de las habitaciones que siguen ocupadas; el día del check-in solo si fue antes de la hora de cierre del desayuno del hotel; el día de salida sí, **aunque ya haya hecho check-out ese día** (DECISIONES §2.16). **El desayuno no tomado se pierde**: no se acumula. Hoy el hotel **solo ofrece desayuno**. Todo esto lo implementa `ReservaIcg` y lo da con su motivo en español. Si no es válida, recepción ve el motivo y **conserva su selección de comidas**. Si el ICG no responde, se muestra el error y no se emite (el "código especial aprobado por el gerente" que menciona la arquitectura queda para la **versión 2**: no lo implementes).
7. **Si falla escribir el contacto en el ICG:** no se escribe nada en el ICG; recepción puede reintentar o enviar la tarjeta al contacto escrito sin guardarlo en el ICG.
7b. **Contacto de la tarjeta (2026-12-14, DECISIONES §2.14):** la tarjeta se envía al **contacto de la reserva**, aunque tenga varias habitaciones o huéspedes. Para cada canal se toma el primer dato válido: 1) teléfono y correo de la reserva (cabecera del ICG), 2) los del ocupante principal, 3) si no hay, **recepción lo escribe** y no se emite sin él. Recepción siempre puede corregirlo; la corrección se guarda en la reserva del ICG. No se usa el contacto de la empresa que factura. El nombre es el del **titular de la reserva**.
7c. **Reserva anulada: la tarjeta se anula automáticamente**, sin solicitud ni aprobación. Un proceso revisa en el ICG, **cada 15 minutos**, las reservas de las tarjetas activas o en anulación (`ReservaIcg::estaAnulada()` y `terminoEstadia()`):
   - **Todas las habitaciones con check-out** (`5`): si el check-out fue antes o durante el horario, ese día puede desayunar hasta el cierre. Después del cierre, la tarjeta pasa a `VENCIDA` en la siguiente vuelta (DECISIONES §2.19).
   - **Cualquier cambio en la reserva** (fechas, habitaciones, pax): se **reenvía la tarjeta** con el mismo código y QR, conservando lo consumido (DECISIONES §2.16).
   - Cabecera en `6` o `7`, o todas las habitaciones anuladas: la tarjeta pasa a `ANULADA` con motivo "Reserva cancelada en el ICG" y usuario *sistema*; lo consumido se mantiene y el saldo queda sin efecto. Se avisa a recepción y al administrador, y queda auditado.
   - Reserva en otro estado que no recibe comidas (por ejemplo, volvió a `1`): **solo avisa**, no anula.
   - Si el ICG no responde, no cambia nada y lo intenta en la siguiente vuelta.
7f. **Cambio de estadía (extensión o salida anticipada):** la regla toma siempre las fechas y habitaciones actuales del ICG. Ante cualquier cambio, la tarjeta se **reenvía con el mismo código y QR** y conserva lo consumido (DECISIONES §2.16). No hay venta adicional.
7d. **El QR es al portador:** quien presenta el QR consume la comida. **Tope diario de desayunos:** los que da la regla 6 ese día (uno por adulto o niño de las habitaciones ocupadas); hay grupos de 10 a 15 personas en una sola reserva. **El cajero consulta el ICG en línea**; si tarda más de 5 segundos o falla, usa la foto de `reservas_ref` del proceso de cada 15 minutos. **Horario:** el desayuno solo se entrega entre `hoteles.desayuno_inicio` y `desayuno_cierre` (el mismo todos los días); fuera de ese horario el cajero ve el rechazo y queda en `escaneos_rechazados`. **Cantidad:** el cajero elige cuántos entrega (empieza en 1, hasta lo que le queda hoy); cada desayuno es un `consumo`. **Tasa:** la del día de `COTIZACIONES` del ICG (`sp_gh_tasa`, moneda dólar); si falta, la última; sin ninguna, no se entrega (DECISIONES §2.20). El cajero nunca ve montos.
7e. **El restaurante nunca ve juntos la reserva y el nombre:** la **pantalla del cajero** muestra el **nombre del titular** y nunca el número de reserva; el **reporte del restaurante** muestra el **número de reserva** y nunca el nombre. Ninguna pantalla, reporte ni respuesta para un usuario de restaurante asocia los dos datos. Teléfono y correo nunca.
8. **Vigencia:** la de la regla 6, desde el primer check-in hasta la última salida de las habitaciones con derecho. Un proceso programado marca `VENCIDA` la tarjeta cuando termina la estadía. **El desayuno no tomado en el día se pierde**: no se reembolsa ni se paga al restaurante. Los reportes comparan los desayunos con derecho contra los entregados.
9. **Buscar y reenviar (Fase 2.3):** por número de reserva (índice en `reservas_ref`) o por código de tarjeta. Muestra la tarjeta con su fecha, los desayunos de hoy y de la estadía, su estado y el estado de cada envío. Se reenvía **el mismo QR** (nunca uno nuevo) por correo, WhatsApp o ambos, creando filas nuevas en `envios`. Solo tarjetas `ACTIVA`. Cada búsqueda y cada reenvío quedan auditados.
10. **Entrega en restaurante:** el cajero escanea el QR (o escribe el código), ve lo disponible de cada comida y marca lo que entrega. Cada unidad crea un `consumo` con el periodo en curso, **el restaurante del cajero autenticado**, el precio de venta y el costo USD de la línea, la tasa del día y el **costo en Bs** (lo que se le paga al restaurante).
11. **Resultados de lectura:** `ACEPTADO`, o rechazo `AGOTADO` (ya retiró todo lo de hoy), `VENCIDO` (tarjeta vencida o fuera de su vigencia), `FUERA_DE_HORARIO`, `SIN_DERECHO_HOY` (hoy no le toca: sin check-in, check-out después del cierre o solo alojamiento), `EN_ANULACION` (tiene anulación solicitada: el cajero **ve lo disponible pero no puede entregar**, y el mensaje le pide llamar a recepción), `ANULADO` o `INEXISTENTE`. Todo rechazo se registra en `escaneos_rechazados` con su motivo.
12. **Tasa:** sale **solo** de la tabla `COTIZACIONES` del ICG (moneda dólar), que el hotel alimenta directamente del BCV y por la que se rige todo el hotel. **Nunca se registra a mano** (regla de Jesús, 2026-12-15). Se lee con `sp_gh_tasa` y se guarda con origen `ICG`. **Si el día de la entrega todavía no está la tasa**, el consumo usa **la última anterior**; si no hay ninguna, no se entrega (DECISIONES §2.20). **El monto en Bs que vale para el hotel y para el restaurante es el calculado con la tasa del día en que se marcó la comida en el restaurante**; no se recalcula al pagar.
13. **Cierre y reportes:** un proceso programado cierra el periodo del mes que terminó a las 12:00 de la medianoche del último día (00:00 del día 1) y genera **cinco reportes, una línea por entrega** (DECISIONES §2.23): consolidado y detalle de cada restaurante (el detalle con día, hora y quién escaneó), y del hotel la conciliación completa, la de cantidades y la de dinero. Lo corre `periodos:cerrar` cada hora en producción. Cada uno crea un `cortes_reporte` con su huella y congela el periodo. Los reportes son **PDF** (toda impresión del sistema es PDF). Al cerrar, se **envían por correo al gerente del hotel** (`hoteles.correo_gerente`), **nunca a los restaurantes**; además se descargan desde el portal. Si el servidor estuvo apagado, al arrancar cierra todo periodo `ABIERTO` de un mes ya terminado. El mes en curso nunca se cierra, así que ningún consumo cae en un periodo cerrado.
13b. **Ajustes de cuadre:** un periodo cerrado no se modifica. Si aparece un error, **solo el gerente del hotel** (rol `gerente_hotel`) registra en el **periodo en curso** un **registro de cuadre** por restaurante, con el periodo que corrige, el **monto total a cuadrar en USD, escrito a mano** (positivo o negativo) y el motivo. Se guarda también en **Bs con la tasa del día en que se registra el ajuste** (el ajuste no tiene un consumo propio), y los reportes muestran los dos. **No está ligado a ninguna tarjeta ni descuenta saldo**: corrige dinero, no comidas, así que el cuadre de comidas emitidas contra entregadas no cambia. En los reportes aparece como **un artículo más** ("Ajuste AAAA-MM"). Queda auditado.
13c. **Datos personales mínimos:** el sistema organiza la relación hotel–restaurantes; no guarda datos del huésped salvo el **nombre del titular de la reserva** (para personalizar el mensaje). El teléfono y el correo se leen del ICG al emitir o reenviar y no se guardan en claro: en `envios` y `contacto_cambios` quedan enmascarados (`****4521`, `j***@dominio.com`). Única excepción: `envios.destino_cifrado` guarda el destino real **cifrado con la clave de la app**, solo mientras el envío está `PENDIENTE`; se borra al quedar `ENVIADO` o `FALLIDO`.
13d. **Contingencia sin sistema:** si el portal no responde, el cajero anota las entregas en la planilla PDF de contingencia (código de 6 caracteres, cantidad de desayunos, fecha, hora, firma; DECISIONES §2.21). El administrativo del restaurante la carga en **48 horas**. Detalle en `docs/SPEC.md` §9b.
   - **Fecha fuera de check-in/check-out: se rechaza siempre.** Nunca se descuenta ni se lee una tarjeta para una fecha fuera de su vigencia.
   - **Fecha dentro de la vigencia:** se acepta aunque la tarjeta haya pasado a `VENCIDA` después (la entrega fue en fecha válida). Una tarjeta `ANULADA` o `EN_ANULACION` en la fecha de la entrega se rechaza.
   - **Desayunos del día:** al cargar, la línea **descuenta de inmediato** lo de ese día y queda `PENDIENTE`. Si el administrador la **rechaza, esos desayunos vuelven a quedar disponibles**. Si la cantidad pasa de lo que le quedaba ese día (el código se usó dos veces durante la caída), se rechaza (`AGOTADO`) y queda registrada: ese es el control. También se rechaza fuera del horario del desayuno o pasadas 48 horas (`FUERA_DE_PLAZO`).
   - **Cierre:** las entregas sin aprobar al cierre **quedan fuera del reporte** de ese periodo: no se paga lo que no está aprobado. Si se aprueban después, entran en el **periodo en curso** como "Contingencia AAAA-MM", con su fecha y tasa reales.
14. **Sin internet:** la emisión y la lectura siguen en la red local; los envíos esperan en la bandeja hasta que vuelva la conexión.
15. **API con el ICG (pendiente de aprobación, no cotizada):** ver `docs/SPEC.md` §9. **No la implementes hasta que esté marcada como aprobada en `docs/PLAN.md`.**

### Estados de la tarjeta
`ACTIVA` → `CONSUMIDA` (todo entregado) · `VENCIDA` (pasó el check-out con saldo) · `ANULACION_SOLICITADA` (recepción pide anular con motivo) → `ANULADA` o vuelve a `ACTIVA` según decida el administrador. Además, `ACTIVA` o `ANULACION_SOLICITADA` → `ANULADA` **automático** cuando la reserva pasa a `6` en el ICG. `CONSUMIDA`, `VENCIDA` y `ANULADA` son finales.
En la arquitectura figuran como `ACTIVO`, `CONSUMIDO`, `ANULACION_HOTEL`, `ANULADO`, `VENCIDO`; en código usa los nombres de arriba (los del documento de alcance) y en pantalla: Activa, Consumida, Anulación solicitada, Anulada, Vencida.

---

## 4. Roles (`users.rol`)
| Rol | Lado | Puede |
|---|---|---|
| `admin_all` | Soporte | Todo, en todas las pantallas y roles. El hotel no lo ve en la lista de usuarios y no lo puede editar ni desactivar. Solo `jsantana` |
| `gerente_hotel` | Hotel | **Registrar ajustes de cuadre** (único rol que puede); tablero del hotel y descarga de todos los reportes; recibe los reportes de cierre en `correo_gerente`. No configura, no vende ni aprueba anulaciones (confirmado por el usuario, 2026-12-14) |
| `admin_hotel` | Hotel | Accesos, datos del hotel, restaurantes, comidas (precio, costo base y costo por restaurante) y usuarios; reenviar tarjetas; aprobar o rechazar anulaciones y entregas de contingencia; tablero del hotel; descargar todos los reportes. **No vende** |
| `recepcionista` | Hotel | Vender y asignar tarjeta, buscar y reenviar, solicitar anulación con motivo. No ve tableros ni reportes |
| `cajero_restaurante` | Restaurante | Leer el QR y entregar, solo en su `restaurante_id` |
| `admin_restaurante` | Restaurante | Tablero de su restaurante (comidas entregadas por periodo), descarga de los reportes de su restaurante y carga de planillas de contingencia de su restaurante |

**Administrador principal:** siempre el usuario `jsantana`, con rol `admin_all`, creado por el seeder con `ADMIN_USUARIO` y `ADMIN_PASSWORD` del `.env`. La clave de desarrollo está en `CLAUDE.local.md` (fuera de git); nunca la escribas en otro archivo.

Los usuarios de restaurante son de empresas ajenas al hotel: **nunca ven juntos la reserva y el nombre** (regla 7e) ni contactos de huéspedes, ni el precio de venta: solo los consumos y costos de su restaurante. El hotel trabaja con **cinco roles**: los cuatro del alcance (§7.1) más `gerente_hotel`, agregado por el usuario el 2026-12-14. `admin_all` es nuestro rol de soporte y no cuenta como rol del hotel. No hay "puestos" ni vista pública sin login.

---

## 5. Esquema de datos (base `ghdesayuno`)
Nombres en plural para Laravel. Equivalencia con la arquitectura: `ticket`→`tarjetas`, `ticket_linea`→`tarjeta_lineas`, `personal`→`users`, `version_esquema`→tabla `migrations` de Laravel.

- `hoteles`: codigo (GHINN, GHSUITES, GHBUENA), nombre, ciudad, desayuno_inicio, desayuno_cierre (horario del desayuno, HH:MM), logo, correo_remitente, nombre_remitente, whatsapp_numero, whatsapp_plantilla, mensaje_huesped, correo_alertas, correo_gerente (recibe los reportes de cierre). Una fila por instalación. **Sin claves ni tokens** (ver §6 regla 15).
- `periodos`: hotel_id, anio, mes, codigo `AAAA-MM`, estado (`ABIERTO|CERRADO`), cerrado_en (lo cierra el sistema, no un usuario). unique(hotel_id, anio, mes).
- `restaurantes`: hotel_id, nombre, empresa, rif, email, activo. **Empresa, RIF y email obligatorios.**
- `productos`: hotel_id, tipo, codigo (interno; único por hotel entre las versiones abiertas, columna generada `codigo_abierto`), nombre, precio_venta_usd y costo_base_usd (decimal 10,2; `costo_base_usd <= precio_venta_usd`), version, activo, cerrado_en. Precio o costo nuevo = fila nueva.
- `costos_restaurante`: restaurante_id, producto_codigo, costo_usd, vigente_desde, cerrado_en. Una fila vigente por restaurante y comida; un cambio cierra la fila y crea otra. Si no hay fila vigente, se usa `costo_base_usd`.
- `users`: nativa + usuario (unique), rol, restaurante_id (solo roles de restaurante), activo.
- `reservas_ref`: num_reserva, check_in, check_out, estado_icg, nombre_titular, leida_en, alerta_cancelacion_en, revisada_en (última consulta del estado en el ICG). **Sin teléfono ni correo** (se leen del ICG cuando hacen falta). Foto de lo leído del ICG, no fuente de verdad.
- `tarjetas`: codigo (único, **6 caracteres**, legible, sin `0/O/1/I/L`), token_qr (aleatorio largo, único), reserva_ref_id, reserva_activa_id (columna generada: `reserva_ref_id` si el estado es `ACTIVA` o `ANULACION_SOLICITADA`, si no `NULL`; **única**, así MySQL impide dos tarjetas activas por reserva), valido_desde, valido_hasta, total_usd, estado, origen (`RECEPCION|API_ICG`), emitida_por, emitida_en, motivo_anulacion, anulacion_solicitada_por/en, anulada_por/en. Una tarjeta consumida en parte **se puede anular**: lo consumido se mantiene y el saldo queda sin efecto.
- `tarjeta_lineas`: tarjeta_id, producto_id, cantidad, consumidos (default 0), precio_venta_usd (sin costo: el costo se fija al entregar). **CHECK (consumidos <= cantidad)**.
- `consumos`: tarjeta_linea_id, periodo_id, restaurante_id, producto_id, precio_venta_usd, costo_usd (el del restaurante que entrega, vigente al entregar), tasa_id, costo_bs, escaneado_por, escaneado_en, operacion (uuid único), origen (`ESCANEO|CONTINGENCIA`), estado_aprobacion (`APROBADO|PENDIENTE|RECHAZADO`; los escaneos nacen aprobados), cargado_por, aprobado_por, entregado_en (fecha y hora reales de la entrega, distinta de la carga en contingencia).
- `escaneos_rechazados`: codigo_leido, motivo, restaurante_id, usuario_id, momento.
- `envios`: tarjeta_id, canal (`CORREO|WHATSAPP`), destino_enmascarado, destino_cifrado (cifrado, se borra al terminar), tipo (`ENVIO|REENVIO`), estado (`PENDIENTE|ENVIADO|FALLIDO`), intentos, proximo_intento_en, ultimo_error, enviado_en, solicitado_por.
- `contacto_cambios`: num_reserva, campo, valor_antes_enmascarado, valor_despues_enmascarado, usuario_id, escrito_en_icg.
- `tasas_cambio`: fecha (unique), tasa, origen, usuario_id.
- `ajustes`: periodo_id (en curso, donde se reporta), periodo_ajustado_id, restaurante_id, monto_usd (escrito a mano, positivo o negativo), tasa_id (del día del registro), monto_bs, motivo, creado_por. Sin tarjeta ni comida. Solo `gerente_hotel`.
- `cortes_reporte`: periodo_id, restaurante_id (null en el del hotel), tipo (`RESTAURANTE_CONSOLIDADO|RESTAURANTE_DETALLE|HOTEL_CONCILIACION|HOTEL_CANTIDADES|HOTEL_DINERO`), desayunos, total_usd, total_bs, archivo, generado_por, huella (hash del contenido).
- `auditoria`: momento, usuario_id, accion, entidad, entidad_id, antes (json), despues (json), ip. **Solo inserciones.**

---

## 6. Reglas técnicas obligatorias
1. **Concurrencia:** toda emisión y toda entrega van en `DB::transaction()` con `lockForUpdate()` sobre `tarjetas` y `tarjeta_lineas`. La entrega lleva `operacion` (uuid) para no descontar dos veces el mismo clic.
2. **Validar en servidor** estado, vigencia, saldo y restaurante del cajero antes de escribir, dentro de la transacción. Ocultar botones no basta.
3. **ICG de solo lectura:** la app solo ejecuta los procedimientos firmados `sp_gh_reserva`, `sp_gh_contacto`, `sp_gh_estados` y `sp_gh_actualizar_contacto` de la base puente (`database/icg/`). Prohibido consultar o modificar tablas internas del ICG. Todo acceso pasa por `app/Support/Icg/IcgGateway.php` (interfaz) para poder simularlo en pruebas.
4. **Periodo:** obtenerlo siempre con `Periodo::actual($hotel)`; nunca recibirlo de un request. El cierre automático y el registro de un consumo bloquean la fila del periodo (`lockForUpdate`), para que un consumo de las 23:59:59 no quede fuera del corte.
5. **Envíos asíncronos (DECISIONES §2.18):** nunca enviar correo o WhatsApp dentro de la transacción de emisión. Se crea la fila en `envios`.
   - El primer intento sale después de responder a recepción.
   - Los reintentos los hace `envios:procesar`, que corre cada minuto con `schedule:run`. La espera crece: 1, 5, 15, 60 y 240 minutos, y al sexto intento fallido el envío queda `FALLIDO`.
   - Los canales son independientes: si WhatsApp falla, el correo sale igual.
6. **Secretos fuera del código y de la base:** credenciales del ICG, clave de aplicación del correo y token del proveedor de WhatsApp solo en `.env` (reparto completo en la regla 15). No leer, mostrar ni commitear `.env`.
7. **Auditoría:** emisión, reenvío, corrección de contacto, anulación, cambio de precio, cierre automático de periodo y entrega sin tasa escriben en `auditoria`.
8. **Respaldo sin cámara:** toda pantalla con escáner tiene campo para escribir el código.
9. **HTTPS:** la cámara exige HTTPS; en desarrollo usar el vhost con certificado local de Wamp. Donde no haya cámara, el campo de código sirve también para lectores USB o Bluetooth.
10. **Dinero:** USD con 2 decimales; costo Bs = costo USD × tasa del día del consumo, redondeo a 2 decimales al guardar `costo_bs`. El cobro del restaurante se arma siempre con el **costo**, nunca con el precio de venta.
11. **Sesión:** contraseñas con el hash de Laravel; bloqueo temporal tras 5 intentos fallidos; la sesión vence por inactividad.
12. **Cuentas de base de datos separadas y sin permisos de administrador:** una para la base propia (sin `UPDATE`/`DELETE` sobre `auditoria`) y otra para el ICG (solo `EXECUTE` en los cuatro procedimientos; en la base del ICG, usuario sin permisos).
13. **Red interna:** el portal escucha solo en la red del hotel; no se publica a internet.
14. **Versión visible:** el número de versión (etiqueta git) se muestra al pie del portal.
15. **Reparto de la configuración del hotel** (arquitectura §6: secretos en el archivo de configuración del servidor):

| Dato | Dónde | Lo edita el admin |
|---|---|---|
| Nombre, código, ciudad, logo | tabla `hoteles` | Sí |
| Correo remitente y nombre que ve el huésped | tabla `hoteles` | Sí |
| Número de WhatsApp y nombre de la plantilla aprobada | tabla `hoteles` | Sí |
| Texto del mensaje al huésped | tabla `hoteles` | Sí |
| Correo para alertas de envíos fallidos | tabla `hoteles` | Sí |
| SMTP: host, puerto, cifrado, usuario y **clave de aplicación** | `.env` (`MAIL_*`) | No |
| Proveedor de WhatsApp: URL y **token** | `.env` (`WHATSAPP_*`) | No |
| ICG: servidor, base, usuario y **clave** | `.env` (`ICG_DB_*`) | No |
| URL del API BCV | No se usa: la tasa sale de `COTIZACIONES` del ICG (regla 12) | — |

Nunca guardes claves, tokens ni contraseñas en tablas, seeders, logs ni auditoría. La pantalla Hotel muestra solo el **estado** de cada conexión, nunca credenciales. El repositorio lleva `.env.example` con las claves vacías.
16. **Desarrollo con datos reales:** `GESTION_RECREO` tiene huéspedes reales.
   - En `APP_ENV=local` el correo va a `log` o a un buzón de prueba (`MAIL_DESVIO_PRUEBAS`) y WhatsApp a un número de prueba (`WHATSAPP_DESVIO_PRUEBAS`). El código **debe** desviar todo envío a esos destinos cuando el entorno no es `production`; nunca a un huésped real.
   - `GESTION_RECREO` está **aislada** (confirmado por el usuario el 2026-12-14: no se sincroniza con producción). Se puede probar `sp_gh_actualizar_contacto` contra ella a mano; las pruebas automatizadas (`php artisan test`) siguen usando `IcgFalso`.
   - No copies datos de huéspedes reales a seeders, pruebas, capturas ni documentación.

---

## 7. UI
- Mobile-first: recepción y restaurante se usan en tableta o teléfono. Botones táctiles `min-h-[48px]`. Sin scroll horizontal; en móvil las tablas pasan a tarjetas.
- Estilo del sistema base (tema claro, bordes redondeados, bronce de acción (#8A7048) y arena de pestaña activa (#AB916C)), con identidad del hotel en lugar de la iglesia.
- **Vocabulario visible:** Hotel, Periodos, Restaurantes, Comidas, Usuarios, Indicadores, Tarjeta, Vender, Asignar tarjeta, Buscar tarjeta, Entregar. Nunca "evento", "puesto", "iglesia", "cobrar" ni "pago" en la interfaz.
- Recepción: dos pestañas, **Vender** y **Buscar tarjeta**. Restaurante: cajero ve solo el escáner; administrativo ve solo su tablero.
- **Paginación obligatoria (regla del usuario, 2026-12-14):** toda lista o reporte en pantalla que pueda crecer (tarjetas, consumos, envíos, rechazos, auditoría, usuarios, comidas, restaurantes, tasas, ajustes, contingencias, periodos) se pagina en el servidor (`paginate()`), nunca se carga completo. Los filtros se conservan al cambiar de página.
- **Reportes de costos (regla del usuario, 2026-12-14):** en pantalla van **paginados** y la última línea de cada página muestra **Total de la página** y **Total general del periodo** (USD y Bs; el total general se calcula en la base sobre todo el periodo, no sumando la página). **Al imprimir (PDF) sale todo**, sin paginar, con el total general al final.

---

## 8. Convenciones para Claude
- Todo texto visible (labels, botones, validaciones, correos, WhatsApp) en **español**.
- Trabaja **una fase de desarrollo de `docs/PLAN.md` a la vez**. Una fase se cierra solo con la regla de cierre del PLAN: `php artisan test` completo en verde, `pint --test` limpio, migraciones desde cero, pruebas manuales de `docs/PRUEBAS.md` ejecutadas por el usuario, documentos al día y su visto bueno explícito. Sin eso no empieces la siguiente.
- Escribe las pruebas automatizadas de la fase con el ID del caso en el nombre (`test_p2_4_08_...`, en minúsculas por la regla de Pint). No cambies el resultado esperado de un caso para que pase: si un caso parece equivocado, pregúntale al usuario.
- Antes de copiar algo de `purisima`, léelo y adáptalo; no lo copies a ciegas. No modifiques nada dentro de `purisima`.
- No instales paquetes pesados si Laravel o Tailwind lo resuelven. Excepción aprobada: un generador de PDF (`barryvdh/laravel-dompdf`), porque toda impresión es PDF.
- Tras migraciones: `php artisan migrate` y, si aplica, `php artisan db:seed`. Nunca `migrate:fresh` ni `db:wipe` sin pedirlo.
- Pruebas con `php artisan test`; el ICG se prueba con el doble `IcgFalso`, nunca contra un ICG real.
- Al cerrar una tarea, marca el checklist de `docs/PLAN.md` y anota decisiones nuevas en `docs/DECISIONES.md`.
- **Resultados de pruebas (regla del usuario, 2026-12-14):** cada fase tiene su carpeta `pruebas/fase-X.Y/` con los resultados: reporte JUnit de `php artisan test`, salida de Pint y `resultados.md` con el estado de cada caso de `docs/PRUEBAS.md` (automáticos y manuales). Sin datos reales de huéspedes ni claves.
- **Commits:** uno al cerrar cada fase al 100%, con su etiqueta `fase-X.Y`. Remoto `origin`: `https://github.com/jfsantana/GHDesayuno.git`, rama `main`. No hagas push sin que el usuario lo pida.
- Si una regla de este archivo no alcanza para decidir, pregunta: no inventes reglas de negocio.
