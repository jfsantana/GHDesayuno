# Estado del proyecto y siguiente paso

**Actualizado:** 2026-12-15, al cerrar la Fase 2.2 (Envío por correo y WhatsApp).

Este documento sirve para retomar el trabajo, con Claude o sin él, sin depender de la conversación anterior. Lectura recomendada para empezar, en este orden:
1. `CLAUDE.md`
2. este documento
3. `docs/PLAN.md`
4. `docs/DECISIONES.md`

## 1. Qué está hecho

| Fase | Qué incluye | Etiqueta en GitHub | Resultados |
|---|---|---|---|
| 0 | Entorno: Laravel 13, PHP 8.3.14 de Wamp, MySQL 9.1, HTTPS local `ghdesayuno.local`, conexión al SQL Server local | (commit `4c5ddf3`) | — |
| 1.1 | Modelo de datos: hotel, periodos, restaurantes, comidas y costos, tarjetas, consumos, envíos, auditoría | `fase-1.1` | `pruebas/fase-1.1/` |
| 1.2 | Acceso con usuario y contraseña, 6 roles, bloqueo por intentos, cierre por inactividad, auditoría de accesos y usuarios | `fase-1.2` | `pruebas/fase-1.2/` |
| 1.3 | Administración del hotel: datos y logo, periodos, restaurantes con costos, comidas con precios, usuarios; listas paginadas con filtros | `fase-1.3` | `pruebas/fase-1.3/` |
| 1.4 | Conexión con el ICG: procedimientos firmados, lógica de contacto, consulta y corrección de reservas | `fase-1.4` | `pruebas/fase-1.4/` |
| 2.1 | Emitir tarjeta: consulta por número de reserva con la regla DI, contacto verificado, tarjeta con código y QR, envíos registrados (se envían en la 2.2), reenvío y página del huésped `/t/{token}` de solo consulta | `fase-2.1` | `pruebas/fase-2.1/` |
| 2.2 | Envío por correo (QR incrustado, Gmail) y WhatsApp (conector de Meta, sin proveedor todavía); reintentos con espera creciente, solo automáticos en producción; desvío fuera de producción | `fase-2.2` | `pruebas/fase-2.2/` |
| 2.3 | Buscar tarjeta por reserva o código, reenvío por correo, WhatsApp o ambos, anulación con aprobación del administrador, y `tarjetas:revisar-icg` cada 15 min en producción (anula, vence tras el check-out, reenvía por cambios, avisa) | `fase-2.3` | `pruebas/fase-2.3/` |
| 2.4 | Pantalla del cajero: lectura por QR, código o lector USB; entrega con selector de cantidad, bloqueo y `operacion` única; tasa del día desde `COTIZACIONES` del ICG (`sp_gh_tasa`); 7 motivos de rechazo registrados | `fase-2.4` | `pruebas/fase-2.4/` |
| 2.5 | Contingencia sin sistema: planilla PDF en blanco (dompdf), carga de líneas en 48 h por el administrativo del restaurante con 8 motivos de rechazo, y aprobación o rechazo del administrador del hotel | `fase-2.5` | `pruebas/fase-2.5/` |
| 3.1 | Tasa de cambio: solo de COTIZACIONES del ICG (nunca a mano), alerta al administrador con más de 3 días y tasa vigente en la pestaña Hotel | `fase-3.1` | `pruebas/fase-3.1/` |
| 3.2 | Cierre automático del periodo (`periodos:cerrar`), 5 reportes en PDF con huella (consolidado y detalle por restaurante; conciliación completa, de cantidades y de dinero del hotel), correo al gerente, desayunos no consumidos y ajustes de cuadre | `fase-3.2` | `pruebas/fase-3.2/` |
| 3.3 | Tableros: indicadores del hotel (resumen, año, a pagar por restaurante, cuadre, búsqueda por reserva, alertas, rechazos y tasas, PDF), tablero del restaurante y pestaña de Auditoría | `fase-3.3` | `pruebas/fase-3.3/` |

Repositorio: https://github.com/jfsantana/GHDesayuno, rama `main`. Pruebas automáticas: **207 de 207 en verde** (correr con `XDEBUG_MODE=off`, ver §5).

### Fase 1.4 en pocas palabras
- **Tablas del ICG:**
  - `HRESERVASCAB`: la cabecera de la reserva, con fechas, estado, titular, teléfono y correo.
  - `HOCUPANTESRESERVA`: los ocupantes, que respaldan el teléfono y el correo.
- **Número de reserva:** `IDRESERVA`.
- **Regla del desayuno (2026-12-15, DECISIONES §2.15):**
  - **Quién desayuna:** basta una habitación de `HRESERVAS` Ocupada (check-in hecho), con número y régimen `DI`, en una reserva sin anular. Preasignada o sin ocupar: no ha llegado. SA: solo alojamiento.
  - **Cuántos:** uno por adulto o niño (no los bebés) por día. El día del check-in solo si fue antes del cierre del desayuno; el día de salida sí.
  - **Horario:** inicio y cierre del desayuno en Administración → Hotel, el mismo todos los días.
  - **El sistema no vende:** controla lo que otorga el hotel frente a lo que cobra el restaurante.
  - **Día del check-out** (estado `5`): si el check-out fue antes o durante el horario, desayuna hasta el cierre; después del cierre no (DECISIONES §2.19). El desayuno no tomado se pierde, y hoy el hotel solo ofrece desayuno.
- **Diseño de la Fase 2 ya definido (DECISIONES §2.16):**
  - **Emisión:** recepción en el web, y una API desde el ICG que falta aprobar.
  - **Cambios en la reserva:** se reenvía la tarjeta con el mismo QR.
  - **Cajero:** consulta el ICG en línea; si tarda más de 5 segundos, usa la foto de los últimos 15 minutos.
- **Contacto:** primero el de la reserva, luego el del primer ocupante, y si no hay ninguno lo escribe recepción. Lo corregido se guarda en el ICG. No se usa el de la empresa que factura.
- **"Pagador" ahora es "titular de la reserva".**
- **Seguridad:** la app solo ejecuta 4 procedimientos firmados con certificado. No puede leer ni cambiar tablas del ICG directamente; está comprobado.
- **Detalle técnico:** `docs/ICG.md`.
- **Para la reunión con el cliente:** `docs/CONFIRMAR-ICG-CLIENTE.md`, con las preguntas, las consultas SQL para probar y una tabla para anotar las respuestas.

## 2. Qué falta antes de seguir

| Pendiente | Responsable | Dónde |
|---|---|---|
| Confirmar con el cliente las 9 preguntas del ICG | Jesús con GH Hoteles | `docs/CONFIRMAR-ICG-CLIENTE.md` |
| Pasar las respuestas a `docs/DECISIONES.md` y ajustar el código si alguna cambia | Claude, con las respuestas | §2.14 y §3.4 |
| Aceptación de la Fase 1 con el hotel: cargar restaurantes, comidas, precios, costos y personal reales de GHINN, y aprobar la interfaz | Hotel | `docs/PLAN.md`, Fase 1 |
| ~~Permiso para crear en producción el certificado y los 2 usuarios~~ **Aprobado** (2026-12-15); la base de producción es `GESTION_RECREO` | — | `docs/ICG.md`, Seguridad |
| ~~Hotel y serie de GH Suites y GH Buenaventura~~ Mismo montaje que GHINN; se confirma hotel y serie al instalar | — | Fase 3.5 |
| Horario real del desayuno de GHINN (se carga en Administración → Hotel) | Hotel | — |
| Aceptación escrita de los cambios de alcance | Hotel | — |
| Elegir proveedor de WhatsApp (hace falta en la 2.2) | Hotel | — |
| Actualizar la presentación y los documentos Word (todavía dicen "pagador" y cierre manual de periodos) | Jesús | — |

**Si el cliente cambia una respuesta, qué se toca:**
- **Regla del desayuno:** `ReservaIcg` / `LineaReservaIcg` y sus pruebas (`tests/Feature/Fase1_4/ReglaDesayunoTest.php`); el régimen en `ICG_REGIMEN_DESAYUNO`.
- **Pregunta 2 o 3 (contacto):** `ContactoIcg` y `sp_gh_contacto`. Al cambiar un procedimiento hay que volver a correr `02_firma.sql`.
- **Pregunta 9 (hotel y serie):** solo el `.env`.

## 3. Siguiente paso: aceptación de la Fase 2 y Fase 3.4

**La Fase 2 está completa** (2.1 a 2.5).
- **Aceptación con el hotel** (`docs/PLAN.md`, Fase 2): demostrar en GHINN los casos de P2.1 a P2.4 indicados en PRUEBAS y operar **una semana** sin entregas por encima de lo que toca. Necesita el pase a producción de GHINN (§6).
- **Fase 3**, cuando Jesús lo indique; antes hay que confirmar el proceso con él:
  - **3.4 Piloto en GHINN:** pase a producción (tareas de §6), carga de datos reales, capacitación y manuales por rol; incluye la confirmación de los indicadores con el hotel (P3.3-05). Antes hay que confirmar el plan con Jesús.
  - **Desarrollo:** noviembre 2026 quedó cerrado y vacío para la prueba de la 3.2. El hotel de desarrollo no tiene correo del gerente; en producción hay que cargarlo antes del primer cierre.

**Pendientes fuera del código:**
- **WhatsApp:** definir el proveedor con el cliente. Para Meta hace falta `WHATSAPP_API_URL`, `WHATSAPP_TOKEN` y la plantilla aprobada en Admin → Hotel. En desarrollo, además, `WHATSAPP_DESVIO_PRUEBAS`.
- **`.env` de desarrollo:** el correo sale por Gmail y el desvío va al buzón de prueba de Jesús. `ICG_REGIMEN_DESAYUNO` está en `SA` a propósito (ver §6).
- **Producción:** las tareas del pase están en §6.
- **Paquetes:** Composer avisa de vulnerabilidades en Laravel, Guzzle y Carbon. Hay que actualizarlos en un paso aparte.
- **Reserva 44207 de la réplica:** quedó con el teléfono y el correo de Jesús. Jesús decidió no restaurarla.
- **Dirección de la app:** siempre `https://ghdesayuno.local`.

## 4. Reglas de trabajo que siguen vigentes

**Cómo se trabaja:**
- En español.
- Una fase a la vez. Antes de arrancar una fase se confirma con Jesús.
- Cuando Jesús solo pregunta, se responde sin editar nada.

**Cierre de una fase:**
- Las pruebas de la fase se guardan en `pruebas/fase-X.Y/`.
- Se hace commit y etiqueta `fase-X.Y` solo con la fase al 100% y el visto bueno de Jesús.
- Se sube a GitHub solo cuando Jesús lo pide.

**Datos y secretos:**
- Nunca datos reales de huéspedes de `GESTION_RECREO` en el código, las pruebas, los documentos, las capturas o los commits: solo conteos o valores enmascarados.
- Las pruebas automáticas usan siempre `IcgFalso`, nunca el ICG real.
- Los secretos solo van en `.env`: no se leen, no se muestran y no se suben.
- Fuera de producción, todo correo y WhatsApp se desvía a las direcciones de prueba.

**Antes de hacer ciertas cosas:**
- No ejecutar `migrate:fresh` ni `db:wipe` sin preguntar.
- No tocar el proyecto `purisima`.
- No implementar la API del ICG mientras no esté aprobada.

**Pantallas:**
- Toda lista que pueda crecer se pagina en el servidor y conserva los filtros.
- Los reportes de costos en pantalla se paginan y su última línea muestra el total de la página y el total del periodo. Al imprimir sale todo.

## 5. Cómo comprobar rápido que todo funciona

```powershell
cd C:\wamp64\www\GHDesayuno
```
```powershell
$env:XDEBUG_MODE='off'; C:\wamp64\bin\php\php8.3.14\php.exe artisan test
```
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe artisan icg:probar
```
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe artisan icg:reserva 44520
```
Resultado esperado:
- `artisan test`: 207 pruebas en verde. Con Xdebug activo, PHP se cae (segmentation fault) en P2.2-05; por eso `XDEBUG_MODE=off`.
- Si se cambian clases de Tailwind en las vistas, correr `npm run build`.
- `icg:probar`: "ICG responde. Base: GH_DESAYUNO_ICG. Cuenta: gh_desayunos_lectura."
- `icg:reserva`: la reserva, con sus habitaciones, si desayuna hoy y el contacto enmascarado.

La aplicación se abre en `https://ghdesayuno.local`, con el usuario `jsantana`; la clave está solo en tu `.env`.

## 6. Tareas del pase a producción

El paso a paso completo, con el ensayo en local primero, está en `docs/MIGRACION-PRODUCCION.md`. Las pruebas funcionales por rol para aprobar el sistema están en `docs/manuales/PRUEBAS-FUNCIONALES.md`.

Se hacen al instalar en el servidor de cada hotel, no antes.

| # | Tarea | Por qué |
|---|---|---|
| 1 | **`ICG_REGIMEN_DESAYUNO=DI`**. En producción, no ponerlo en el `.env` (vale `DI` por defecto). En el servidor local, volverlo a `DI` en ese momento | En local está en `SA` a propósito desde el 2026-12-15: la réplica no tiene habitaciones DI ocupadas (8 sin ocupar, 13 con check-out y 49 anuladas), y con `SA` se pueden probar las emisiones |
| 2 | Crear la tarea programada de Windows que corre `php artisan schedule:run` cada minuto, y comprobar P2.2-07. **Nunca en el servidor local** | Con `APP_ENV=production` corren los reintentos de envíos (DECISIONES §2.18) `tarjetas:revisar-icg` cada 15 minutos (§2.19) y `periodos:cerrar` cada hora (§2.23) |
| 3 | Generar una clave de aplicación de Gmail nueva para la cuenta que envía | La actual se compartió en el chat |
| 4 | `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS` vacíos y `APP_ENV=production` | Fuera de producción todo envío se desvía al buzón y al número de prueba |
| 5 | WhatsApp: `WHATSAPP_API_URL`, `WHATSAPP_TOKEN` y la plantilla aprobada en Admin → Hotel | Sin eso, los WhatsApp esperan sin enviarse |
| 6 | Actualizar Laravel, Guzzle y Carbon (avisos de Composer) y volver a correr las pruebas | Vulnerabilidades de severidad media o baja |
| 7 | Crear en el ICG de producción el certificado y los 2 usuarios (`database/icg`: `01_procedimientos.sql` y `02_firma.sql`, ya con `sp_gh_tasa`) y comprobar el `CODMONEDA` del dólar (`ICG_MONEDA_DOLAR`, 2 en GHINN) | Aprobado por el cliente el 2026-12-15 |
| 8 | `APP_URL` con la dirección real del hotel | El QR y el botón del correo abren `APP_URL/t/{token}` |
