# Estado del proyecto y siguiente paso

**Actualizado:** 2026-12-15, al cerrar la Fase 2.1 (Emitir tarjeta).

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

Repositorio: https://github.com/jfsantana/GHDesayuno, rama `main`. Pruebas automáticas: **107 de 107 en verde**.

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
  - **Día del check-out:** todavía desayuna. El desayuno no tomado se pierde, y hoy el hotel solo ofrece desayuno.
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

## 3. Siguiente paso: Fase 2.2, envío por correo y WhatsApp

Se arranca cuando Jesús lo indique. Según `docs/PLAN.md`:
- **Envíos:** procesar las filas `PENDIENTE` de `envios` que deja la 2.1. El destino real está en `envios.destino_cifrado`. Cada envío por cola, con reintentos de espera creciente; correo y WhatsApp son independientes.
- **Mensajes:** correo con el QR y el código; WhatsApp con la plantilla del hotel. El enlace es `Tarjeta::urlConsulta()`.
- **Desvío obligatorio fuera de producción:** `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS`, en `App\Support\Envios\DesvioPruebas`.
- **Antes de arrancarla:**
  - ajustar SPEC §4 (el mensaje habla de "comidas incluidas con cantidad");
  - definir el proveedor de WhatsApp con el cliente.

**Pendientes de la prueba manual de la 2.1:**
- **Tableta (P2.1-15):** la prueba en tableta no se hizo. Jesús cerró la fase con la prueba en escritorio.
- **`.env` de desarrollo:** quedó con `ICG_REGIMEN_DESAYUNO=SA` para probar con la réplica. Hay que volverlo a `DI`.
- **Reserva 44207 de la réplica:** tiene el teléfono y el correo de Jesús, que se guardaron durante la prueba. Se pueden restaurar desde el respaldo `C:\miIa\GESTION_RECREO_backup_2026_12_14_133428_8029777.bak`.
- **Dirección de la app:** siempre `https://ghdesayuno.local`. `localhost/GHDesayuno/public` usa el PHP 8.4 de Wamp, que no tiene el controlador del ICG; en desarrollo la app redirige sola.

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
C:\wamp64\bin\php\php8.3.14\php.exe artisan test
```
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe artisan icg:probar
```
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe artisan icg:reserva 44520
```
Resultado esperado:
- `artisan test`: 89 pruebas en verde.
- `icg:probar`: "ICG responde. Base: GH_DESAYUNO_ICG. Cuenta: gh_desayunos_lectura."
- `icg:reserva`: la reserva, con sus habitaciones, si desayuna hoy y el contacto enmascarado.

La aplicación se abre en `https://ghdesayuno.local`, con el usuario `jsantana`; la clave está solo en tu `.env`.
