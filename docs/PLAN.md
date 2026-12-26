# PLAN — Fases de desarrollo y cierre

Las **3 fases del contrato** (documento de alcance §5 y propuesta económica) se dividen en **fases de desarrollo** cortas. Cada fase de desarrollo se cierra con sus pruebas (`docs/PRUEBAS.md`) antes de empezar la siguiente. Una fase del contrato se cierra cuando todas sus fases de desarrollo están cerradas **y** pasa su prueba de aceptación con el hotel.

| Contrato | Fases de desarrollo | Entregable al hotel (alcance §5) |
|---|---|---|
| — | 0 Entorno | — |
| Fase 1. Adaptación de la base | 1.1 Datos · 1.2 Acceso · 1.3 Administración · 1.4 ICG | Restaurantes, comidas y personal de GHINN cargados y la interfaz nueva aprobada por el hotel |
| Fase 2. Tarjetas, envío y lectura | 2.1 Asignar tarjeta · 2.2 Envíos · 2.3 Buscar y reenviar · 2.4 Lectura y entrega · 2.5 Contingencia | GHINN genera y lee tarjetas reales una semana sin entregas por encima de lo vendido |
| Fase 3. Reportes, tableros y despliegue | 3.1 Tasa · 3.2 Cierre y reportes · 3.3 Tableros · 3.4 Piloto GHINN · 3.5 Suites y Buenaventura | Los tres hoteles operando y el primer periodo cerrado con sus reportes en cada uno |

---

## Regla de cierre (aplica a TODAS las fases de desarrollo)
Una fase de desarrollo está **cerrada** solo cuando se cumplen los siete puntos:

1. **Pruebas automatizadas en verde:** `php artisan test` pasa completo, incluidas las de fases anteriores (regresión). Ninguna prueba omitida ni marcada como incompleta.
2. **Estilo:** `vendor/bin/pint --test` sin observaciones.
3. **Base desde cero:** las migraciones y el seeder corren sin error sobre la base de pruebas `ghdesayuno_test`.
4. **Pruebas manuales:** el usuario ejecuta las pruebas manuales de la fase (`docs/PRUEBAS.md`) y Claude marca el resultado de cada una.
5. **Documentos al día:** checklist de esta fase marcado, decisiones nuevas en `docs/DECISIONES.md`, y `CLAUDE.md` o `docs/SPEC.md` actualizados si cambió una regla o pantalla.
6. **Resultados guardados:** los resultados de las pruebas de la fase quedan en `pruebas/fase-X.Y/` (ver `pruebas/README.md`).
7. **Visto bueno:** el usuario escribe que la fase está cerrada (100%). Entonces se hace **commit** y etiqueta `fase-X.Y`. Ningún commit de código con una fase a medias.

Si una prueba falla, la fase sigue abierta: se corrige y se vuelven a correr **todas** las pruebas. No se empieza la siguiente fase con pruebas en rojo.

---

## Fase 0. Entorno
Objetivo: proyecto Laravel corriendo en Wamp, conectado a MySQL y al ICG de desarrollo, sin riesgo de enviar mensajes reales.
- [x] Copiar el código de `C:\wamp64\www\purisima` (sin `.env`, `vendor`, `node_modules`, `storage/logs`, sus documentos ni el logo de la iglesia) e iniciar git propio (`main`).
- [x] `composer install`, `npm install`, `.env` desde `.env.example` (`APP_TIMEZONE=America/Caracas`, `APP_LOCALE=es`, base `ghdesayuno`).
- [x] Base de pruebas `ghdesayuno_test` configurada en `phpunit.xml` (MySQL, no SQLite).
- [x] Unir el `.gitignore` de `purisima` con el existente, conservando `CLAUDE.local.md` y `.env`.
- [x] `.env` local con `ADMIN_USUARIO` y `ADMIN_PASSWORD` según `CLAUDE.local.md`; `.env.example` con esas variables vacías.
- [x] Extensiones `pdo_sqlsrv` y `sqlsrv` en el PHP de Wamp (CLI y Apache) + ODBC Driver 18 for SQL Server. Se usa **PHP 8.3.14** (ya traía los drivers; el `php.ini` de CLI apuntaba a la versión `nts` y se corrigió a `ts`, con respaldo `php.ini.bak-ghdesayuno`).
- [x] Base puente `GH_DESAYUNO_ICG` y cuenta `gh_desayunos_lectura` en `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`.
- [x] Conexión `icg` con variables `ICG_DB_*`, apuntando a `GH_DESAYUNO_ICG`. Comprobación: `php artisan icg:probar`.
- [x] `.env.example` con todas las variables vacías (`MAIL_*`, `WHATSAPP_*`, `ICG_DB_*`, `BCV_API_URL`, `MAIL_DESVIO_PRUEBAS`, `WHATSAPP_DESVIO_PRUEBAS`).
- [x] `.env` de desarrollo con correo a `log` (o buzón de prueba) y WhatsApp desviado a un número de prueba. Desvío en código: `App\Support\Envios\DesvioPruebas`.
- [x] `GESTION_RECREO` aislada de producción (confirmado el 2026-12-14).
- [x] Vhost HTTPS en Wamp para probar la cámara: `https://ghdesayuno.local`. Hecho: `mod_ssl` activo, CA local de desarrollo confiada en Windows (usuario actual), certificado del sitio y vhost con PHP 8.3.14 por FCGI (`conf/extra/ghdesayuno-vhost.conf`). Entrada en `hosts` y reinicio de Apache hechos por el usuario.
- Cierre: pruebas **P0** de `docs/PRUEBAS.md`.

## Fase 1. Adaptación de la base (contrato)

### 1.1 Modelo de datos
Objetivo: la base `ghdesayuno` completa según `CLAUDE.md` §5, con lo que no aplica del sistema base retirado.
- [x] Revisión de `purisima`: qué se reutiliza, adapta o retira, anotado en `docs/DECISIONES.md`.
- [x] Migraciones de todas las tablas, con claves foráneas, únicos y la restricción `CHECK (consumidos <= cantidad)`.
- [x] Retiro de lo que no aplica: lotes preimpresos, pagos, vista pública `/t/{codigo}`, nombre libre del cliente, categorías.
- [x] Modelos Eloquent con relaciones y estados como constantes.
- [x] `Periodo::actual($hotel)`: crea el periodo del mes si no existe.
- [x] Seeder de desarrollo con datos inventados: GHINN, 3 restaurantes, comidas de cada tipo, un usuario por rol.
- Cierre: pruebas **P1.1**.

### 1.2 Acceso, roles y auditoría
Objetivo: cada rol entra y ve solo lo suyo; todo queda auditado.
- [x] Login con usuario y contraseña, "mantener sesión", cierre por inactividad.
- [x] Bloqueo temporal tras 5 intentos fallidos.
- [x] Middleware de los 5 roles del hotel (incluido `gerente_hotel`) más `admin_all` (soporte, `jsantana`) y redirección a la pantalla de cada rol.
- [x] Cajero y administrativo atados a su restaurante.
- [x] Servicio de auditoría de solo inserción.
- Cierre: pruebas **P1.2**.

### 1.3 Administración del hotel
Objetivo: el administrador deja el hotel listo para operar.
- [x] Pantalla Hotel: identidad, datos de envío editables y estado de conexiones sin credenciales.
- [x] Restaurantes: alta, edición, activar y desactivar.
- [x] Comidas: alta y edición con precio de venta y costo base; un cambio de cualquiera de los dos crea versión nueva.
- [x] Costos por restaurante: costo propio por comida con versión; si no hay, se usa el costo base.
- [x] Usuarios: alta, edición, rol, restaurante, activar y desactivar (adelantado en la 1.2).
- [x] Periodos: lista del año en curso con su estado (el cierre automático llega en 3.2).
- [x] Interfaz con tema hotelero y el vocabulario de `CLAUDE.md` §7.
- Cierre: pruebas **P1.3**.

### 1.4 Conexión con el ICG
Objetivo: el sistema consulta reservas y huéspedes de la réplica por la puerta controlada.
- [x] Levantamiento técnico sobre `GESTION_RECREO`: tablas, claves, estados que permiten el servicio, dónde viven teléfono y correo (completar `docs/ICG.md`).
- [x] Procedimientos firmados `sp_gh_reserva`, `sp_gh_contacto`, `sp_gh_estados` y `sp_gh_actualizar_contacto` en `GH_DESAYUNO_ICG`, como scripts en `database/icg/` (reemplazan las vistas: DECISIONES §3.4).
- [x] Permisos de `gh_desayunos_lectura`: solo `EXECUTE` en los procedimientos; en la base del ICG, usuario sin permisos.
- [x] `IcgGateway`, implementación `IcgSqlServer` y doble `IcgFalso`.
- [x] Regla del desayuno por habitación (`HRESERVAS`: Ocupada, con número, régimen DI) y horario del desayuno en los datos del hotel (2026-12-15, DECISIONES §2.15).
- Cierre: pruebas **P1.4**.

**Aceptación de la Fase 1 con el hotel** (alcance §8): alta de usuarios con cada rol; consumo de prueba asignado al periodo del mes sin poder elegir otro; carga de restaurantes y comidas; consulta de una reserva real del ICG. Entregable: restaurantes, comidas y personal de GHINN cargados y la interfaz aprobada por el hotel.

## Fase 2. Tarjetas, envío y lectura (contrato)

### 2.1 Emitir tarjeta (DECISIONES §2.17)
- [x] Documentos al día: `CLAUDE.md` regla 5, SPEC §3 y P2.1 (propuesta aprobada en `docs/PROPUESTA-FASE-2.1.md`).
- [x] Base: `tarjeta_lineas.cantidad` opcional y `reservas_ref.habitaciones` (foto de las habitaciones).
- [x] Servicio de emisión en una transacción: regla DI, una tarjeta activa por reserva, código y token únicos, línea Desayuno, foto en `reservas_ref`, envíos registrados y auditoría.
- [x] Pantalla Emitir tarjeta: consulta por número, motivo del rechazo, verificación y corrección del contacto (escritura en el ICG y `contacto_cambios`), Emitir y enviar, y Reenviar.
- [x] Página del huésped `/t/{token}`, solo consulta.
- Cierre: pruebas **P2.1**.

### 2.2 Envío por correo y WhatsApp (DECISIONES §2.18)
- [x] Primer intento después de responder a recepción. Reintentos con `envios:procesar` cada minuto y espera creciente (1, 5, 15, 60 y 240 min); `FALLIDO` al sexto intento.
- [x] Correo con el QR incrustado (`chillerlan/php-qrcode`) y WhatsApp por WhatsApp Cloud API de Meta con la plantilla del hotel; canales independientes.
- [x] Desvío obligatorio a destinos de prueba fuera de `production`.
- [x] `destino_cifrado` se borra al terminar el envío.
- [x] Tarea programada de Windows para `schedule:run`: se crea al instalar en producción, nunca en el servidor local.
- Cierre: pruebas **P2.2**.

### 2.3 Buscar, reenviar y anular
- [x] Búsqueda por número de reserva **o por código de tarjeta** (6 caracteres, sin distinguir mayúsculas), con detalle de cada tarjeta y de sus envíos.
- [x] Reenvío del mismo QR por correo, WhatsApp o ambos, con verificación previa del contacto.
- [x] Solicitud de anulación con motivo y aprobación o rechazo por el administrador.
- [x] `tarjetas:revisar-icg` cada 15 minutos (solo en producción). Hace lo siguiente:
  - anula las tarjetas de reservas anuladas;
  - las vence tras el cierre del día del check-out;
  - las reenvía si cambió la reserva;
  - avisa del resto (DECISIONES §2.19).
- Cierre: pruebas **P2.3**.

### 2.4 Lectura del QR y entrega
Detalle en `docs/PROPUESTA-FASE-2.4.md` y DECISIONES §2.20.
- [x] Pantalla del cajero: escáner, código escrito o lector USB; desayunos de hoy (tocan, entregados, quedan) y selector de cantidad (empieza en 1).
- [x] Consulta del ICG en línea al leer y al entregar; si tarda más de 5 s o falla, la última lectura guardada.
- [x] Entrega en transacción con bloqueo y `operacion` uuid: un consumo por desayuno, con periodo, restaurante, precio, costo, tasa y costo Bs.
- [x] Pantalla con el nombre del titular, sin número de reserva, teléfono, correo ni montos; `EN_ANULACION` sin entrega.
- [x] Rechazos registrados: `INEXISTENTE`, `ANULADO`, `VENCIDO`, `EN_ANULACION`, `FUERA_DE_HORARIO`, `SIN_DERECHO_HOY`, `AGOTADO`.
- [x] Tasa del día desde `COTIZACIONES` del ICG (procedimiento firmado `sp_gh_tasa`); si falta, la última; sin ninguna, no se entrega.
- Cierre: pruebas **P2.4**.

### 2.5 Contingencia sin sistema (SPEC §9b)
Detalle en `docs/PROPUESTA-FASE-2.5.md` y DECISIONES §2.21.
- [x] Planilla PDF en blanco (dompdf), sin datos de huéspedes y solo con desayunos.
- [x] Carga de las entregas en 48 h por el administrativo del restaurante, línea por línea, con los rechazos registrados (incluido `FUERA_DE_PLAZO`).
- [x] Aprobación o rechazo del administrador del hotel; lo aprobado de un periodo cerrado entra en el periodo en curso.
- Cierre: pruebas **P2.5**.

**Aceptación de la Fase 2 con el hotel** (alcance §8): venta con reserva válida e inválida; corrección de contacto reflejada en el ICG; envío por ambos canales; búsqueda por número de reserva y reenvío con el mismo QR; lectura de cada resultado, incluidas dos lecturas simultáneas. Entregable: GHINN generando y leyendo tarjetas reales **una semana** sin entregas por encima de lo vendido.

## Fase 3. Reportes, tableros y despliegue (contrato)

### 3.1 Tasa de cambio
- [x] Tasa del día desde `COTIZACIONES` del ICG (se adelantó a la 2.4, DECISIONES §2.20). Ya no se usa el API del BCV.
- [x] Alerta al administrador si la última tasa tiene más de 3 días (DECISIONES §2.22).
- [x] Tasa vigente visible en la pestaña Hotel, solo consulta.
- Cierre: pruebas **P3.1**.

### 3.2 Cierre de periodo y reportes
- [x] Cierre automático del periodo a las 12:00 de la medianoche del último día del mes (00:00 del día 1), con recuperación de periodos atrasados al arrancar; el mes queda sin cambios.
- [x] Cinco reportes por periodo, una línea por entrega (DECISIONES §2.23): consolidado y detalle de cada restaurante; conciliación completa, de cantidades y de dinero del hotel; con huella en `cortes_reporte`.
- [x] Reportes en PDF; descarga: el administrador todos, el administrativo solo los de su restaurante.
- [x] Envío automático por correo de los reportes al gerente del hotel al cerrar el periodo.
- [x] Ajustes de cuadre (monto USD escrito a mano con su equivalente en Bs, solo `gerente_hotel`) en el periodo en curso, mostrados como un artículo más en los reportes.
- [x] Entregas de contingencia aprobadas después del cierre, incluidas en el periodo en curso como "Contingencia AAAA-MM".
- [x] Saldo vencido no consumido reportado como "a favor del hotel".
- Cierre: pruebas **P3.2**.

### 3.3 Tableros
- [x] Tablero del hotel (DECISIONES §2.24): resumen del periodo, total por año, a pagar por restaurante, cuadre de desayunos, búsqueda por reserva, alertas, rechazos, historial de tasas e impresión en PDF. Sin total por tipo de comida (solo hay desayunos).
- [x] Tablero del restaurante con desayunos entregados por periodo y por día, costo en USD y Bs, contingencias por aprobar e impresión en PDF.
- [x] Pestaña de Auditoría de consulta para el administrador.
- Cierre: pruebas **P3.3**.

### 3.4 Despliegue piloto en GHINN
Paso a paso manual: `docs/MIGRACION-PRODUCCION.md` (2026-12-15). La presentación al hotel es en una semana; mientras tanto se optimiza y se corrigen errores.
- [ ] Paquete de instalación, `.env.example` y scripts de cuentas de base de datos y objetos ICG.
- [ ] Respaldos de `ghdesayuno`: **completo semanal y diferencial diario** (en MySQL, el diario se hace con el binlog), con prueba de restauración.
- [ ] Instalación en el servidor de GHINN, conexión al ICG real y validación de los procedimientos.
- [ ] Carga de restaurantes, comidas y usuarios reales; capacitación; manuales por rol en `docs/manuales/`.
- Cierre: pruebas **P3.4**.

### 3.5 GH Guaparo Suites y GH Buenaventura
- [ ] Instalación en cada hotel con su `.env`, su ICG y sus datos.
- Cierre: pruebas **P3.5** en cada hotel.

**Aceptación de la Fase 3 con el hotel** (alcance §8): tasa del día desde `COTIZACIONES` del ICG; cierre de un periodo con reportes cuadrados contra los consumos en USD y Bs; tablero del hotel y del restaurante filtrados por rol. Entregable: los tres hoteles operando, con el primer periodo cerrado y sus reportes en cada uno.

---

## Versión 0.1 (rama `v0.1`, desde `v0`)
Cambios acordados en la presentación al hotel. Reglas y fases en `docs/V0.1-ALCANCE.md` §2 y §4. Cada fase se cierra con la etiqueta `v0.1-fase-N`.
- [x] 4.1 Base: administrador financiero, solo USD, periodos semanales, correo informativo y configuración nueva. Cerrada el 2026-12-17, etiqueta `v0.1-fase-4.1` (`pruebas/fase-4.1/`).
- [x] 4.2 ICG y derechos: procedimientos nuevos, derechos por habitación y día, revisión periódica (2 min) y aviso inmediato por cola con disparador (10 s). Cerrada el 2026-12-17, etiqueta `v0.1-fase-4.2` (`pruebas/fase-4.2/`).
- [x] 4.3 Ticket por habitación: creación automática, envío a ocupantes, recepción por reserva o habitación. Cerrada el 2026-12-17, etiqueta `v0.1-fase-4.3` (`pruebas/fase-4.3/`).
- [x] 4.4 Tickets manuales: cortesía, contingencia y personal interno. Cerrada el 2026-12-17, etiqueta `v0.1-fase-4.4` (`pruebas/fase-4.4/`).
- [x] 4.5 Restaurante: búsqueda por habitación, ocupantes y carta blanca. Cerrada el 2026-12-17 sin prueba manual (pedido de Jesús), etiqueta `v0.1-fase-4.5` (`pruebas/fase-4.5/`).
- [x] 4.6 Cierre financiero: cierre de pago por restaurante, tasa acordada, reverso, ajustes, reportes y tableros en USD. Cerrada el 2026-12-17 sin prueba manual (pedido de Jesús), etiqueta `v0.1-fase-4.6` (`pruebas/fase-4.6/`).
- [x] 4.7 La comida sale del artículo del ICG: el artículo va en cada comida (buscador del ICG), no en el hotel; régimen y consumo con su comida; una línea por comida en el ticket; primero el régimen (docs/PROPUESTA-FASE-4.7.md). Cerrada el 2026-12-18, etiqueta `v0.1-fase-4.7` (`pruebas/fase-4.7/`).
- [x] 4.8 Comidas por tipo con horario, corrección de consumos y preparación para QAS (docs/PROPUESTA-FASE-4.8.md). Parte B: versión al pie, aviso del ICG incompleto, entorno `qas`, documentos. Parte A: Admin → Tipos de comida con su horario, almuerzo y cena desde el régimen del ICG, caja por tipo, correcciones del restaurante. Cerrada sin prueba en pantalla, por pedido de Jesús.
- [x] 4.9 Puesta a punto antes de QAS: paquetes sin vulnerabilidades (`composer audit` sin avisos, Laravel 13.48.0), documento de estado al día (docs/PROPUESTA-FASE-4.9.md). Cerrada sin prueba en pantalla, por pedido de Jesús.
- [ ] 4.10 Asistente de instalación entre ambientes (script de PowerShell). Decisiones de Jesús (2026-12-18): fase aparte; escribe el `.env` del servidor con copia del anterior; clona de GitHub por etiqueta; base MySQL en limpio. Jesús propuso después que sea una página `/instalar`. Propuesta en docs/PROPUESTA-FASE-4.10.md, espera aprobación.

## Pendiente de aprobación (no implementar)
- [ ] **API con el ICG** (`docs/SPEC.md` §9). Estado: **NO APROBADA**. Jesús confirmó (2026-12-15, DECISIONES §2.16) que existirá como segunda vía de emisión, disparada desde el ICG. Falta aprobar su alcance y su costo; si se aprueba, entra como fase 2.5 con sus propias pruebas.
