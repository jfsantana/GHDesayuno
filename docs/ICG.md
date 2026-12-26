# ICG — Contrato de integración

Levantamiento técnico hecho el 2026-12-14 sobre `GESTION_RECREO`, la réplica del ICG (FrontHotel) de GHINN. Solo se miraron estructura y conteos: ningún dato de huéspedes va en este documento.

## Reglas
- La aplicación entra al ICG con una cuenta de SQL Server propia (`gh_desayunos_lectura`) de permisos mínimos.
- **Solo ejecuta** cuatro procedimientos de la base puente: `sp_gh_reserva`, `sp_gh_contacto`, `sp_gh_estados` y `sp_gh_actualizar_contacto`.
- Nunca consulta ni modifica tablas del ICG desde Laravel. La prueba `test_laravel_nunca_consulta_tablas_del_icg` lo vigila.
- Los procedimientos se versionan como scripts en `database/icg/`.

## Tablas del ICG que se usan

| Tabla | Clave | Uso |
|---|---|---|
| `HRESERVASCAB` | `IDHOTEL, SERIE, IDRESERVA` | Cabecera de la reserva: fechas, estado, titular, teléfono y correo |
| `HRESERVAS` | `IDHOTEL, SERIE, IDRESERVA, IDLINEA` | **Habitaciones** de la reserva: estado, número de habitación, régimen, pax, fechas y hora del check-in. Aquí se decide el desayuno |
| `HOCUPANTESRESERVA` | `IDHOTEL, SERIE, IDRESERVA, IDLINEA, ORDEN` | Ocupantes: respaldo del teléfono y el correo |
| `HESTADOSRESERVASCAB` / `HESTADOSRESERVA` | `CODIGO` | Catálogos de estados de la cabecera y de las habitaciones (solo de referencia) |

**Columnas usadas:**
- **`HRESERVASCAB`:** `IDHOTEL`, `SERIE`, `IDRESERVA`, `FECHAENTRADA`, `FECHASALIDA`, `ESTADORESERVA`, `OCUPANTE` (titular), `TELEFONO` (nvarchar 15) y `EMAIL` (nvarchar 255).
- **`HRESERVAS`:** `IDLINEA`, `ESTADO`, `HABITACION`, `REGIMEN`, `PAX`, `PAXNEN`, `FECHAENTRADA`, `FECHASALIDA`, `HORAENTRADA` y `HORASALIDA`.
- **`HOCUPANTESRESERVA`:** `IDLINEA`, `ORDEN`, `TELEFONO` y `EMAIL`.

**Qué significa cada dato:**
- **Número de reserva:** la reserva es `SERIE` + `IDRESERVA`. Recepción escribe solo el `IDRESERVA` (entero). En la réplica hay un hotel (`IDHOTEL` 1) y una serie (`AFAA`), que van en `.env`: `ICG_ID_HOTEL` y `ICG_SERIE`. La serie se muestra solo como dato informativo.
- **Régimen:** está en cada habitación (`HRESERVAS.REGIMEN`); en la cabecera viene vacío.
  - `DI` es alojamiento y desayuno (artículo 2660 "Desayuno Inc", existe desde noviembre de 2026).
  - `SA` es solo alojamiento.
  - Ninguna reserva mezcla regímenes entre sus habitaciones.
- **Pax:** `PAX` son los adultos, `PAXNEN` los niños y `PAXBEBE` los bebés (estos no cuentan).
- **Hora del check-in:** en las habitaciones Ocupada (3) y Check out (5), `HORAENTRADA` trae la fecha y la hora reales del check-in. En las demás trae solo una hora sin fecha.
- **Hora del check-out:** en las habitaciones Check out (5), `HORASALIDA` trae la fecha y la hora reales. Nunca es anterior a `FECHASALIDA` (el ICG la ajusta si el huésped se va antes); en 40 casos al año el check-out fue pasada la medianoche.
- **Estado y número de habitación van juntos:** ninguna habitación Ocupada está sin número, y ninguna Sin ocupar o Preasignada tiene número.
- **No se usan:**
  - `HRESERVAS.PAGADOR`: está vacío en todas las líneas.
  - `CODEMPRESA` y `FACTURARA`: indican a quién se factura.
  - `ESTADORESERVA`: solo cuenta para anular (6 y 7); el desayuno se decide por habitación.
- **Disparador del ICG:** `HRESERVASCAB_UPDATEMODIFICADO` pone `MODIFICADO = GETDATE()` en cada cambio de la cabecera, incluida la corrección de contacto. Es el comportamiento normal del ICG.

## Estados

**Habitación (`HRESERVAS.ESTADO`, catálogo `HESTADOSRESERVA`):**

| Código | Estado | Para el desayuno |
|---|---|---|
| 0 | Presupuestada | No |
| 1 | Sin ocupar | No: el huésped no ha llegado |
| 2 | Preasignada | No: el huésped no ha llegado |
| 3 | Ocupada | **Sí**, si tiene número de habitación y régimen DI |
| 5 | Check out | **Solo el día del check-out**. Si todas están así, la tarjeta termina al día siguiente |
| 6 | Anulada | No. Si todas están así, se anula la tarjeta |
| 7 | No show | No. Si todas están así, se anula la tarjeta |

**Cabecera (`HRESERVASCAB.ESTADORESERVA`, catálogo `HESTADOSRESERVASCAB`):** 0 Presupuestada, 1 Sin confirmar, 3 Confirmada, 5 Ocupada, 6 Anulada, 7 No show, 9 Sin facturar y 10 Finalizada. Solo importa si es **6 o 7**: la reserva y todas sus tarjetas quedan anuladas.

## Regla del desayuno (DECISIONES §2.15)
Implementada en `App\Support\Icg\ReservaIcg` y `LineaReservaIcg`.

1. **Una habitación da derecho a desayuno** si cumple todo esto:
   - está Ocupada (3);
   - tiene número (`HABITACION > 0`);
   - su régimen es `DI`;
   - el día todavía no pasó su fecha de salida;
   - la cabecera no está en 6 ni 7.

   **También da derecho** una habitación con **Check out (5) hecho ese mismo día** (hora real en `HORASALIDA`): el huésped puede desayunar antes de irse (DECISIONES §2.16).
2. **La reserva es válida si al menos una habitación da derecho.**
   - **Vigencia:** desde el primer check-in hasta la última salida de esas habitaciones.
   - **Pax con derecho:** la suma de adultos y niños de esas habitaciones.
3. **Desayunos de un día:** uno por adulto o niño de cada habitación con derecho.
   - **Día del check-in:** solo si fue **antes de la hora de cierre del desayuno** del hotel.
   - **Día de salida:** sí, aunque ya haya hecho check-out ese día.
   - **El desayuno no tomado se pierde:** no se acumula.
   - Si una habitación hace check-out antes, deja de sumar.
4. **Motivo para recepción** cuando no hay derecho, revisando en este orden:
   1. reserva anulada;
   2. sin habitaciones;
   3. solo alojamiento (SA);
   4. pasó la fecha de salida;
   5. todavía no hizo check-in;
   6. ya hizo check-out;
   7. "ninguna habitación ocupada con desayuno incluido", para combinaciones como una habitación con check-out y otra sin llegar.
5. **Horario del desayuno:** `hoteles.desayuno_inicio` y `desayuno_cierre`, el mismo todos los días, en Administración → Hotel.

## Contacto de la tarjeta (DECISIONES §2.14)
Para cada canal (WhatsApp y correo), el primer dato válido en este orden:
1. Teléfono y correo de la reserva (`HRESERVASCAB`).
2. Los del ocupante principal: el primero, por línea y orden, que tenga ese dato.
3. Si no hay ninguno válido, **recepción lo escribe** y no se emite la tarjeta sin él. Se guarda en la reserva del ICG.

Válido: un correo con formato correcto, y un teléfono de al menos 7 dígitos. Cobertura medida en la réplica: de 94 reservas activas (estados 3 y 5), 83 tienen correo y 91 teléfono en la cabecera; con el ocupante suben a 86 y 93; una no tiene ningún dato.

## Procedimientos (base puente `GH_DESAYUNO_ICG`)

| Procedimiento | Parámetros | Devuelve |
|---|---|---|
| `sp_gh_reserva` | `@idhotel, @serie, @idreserva` | **Una fila por habitación**, con la cabecera repetida. De la cabecera: `num_reserva, check_in, check_out, estado, titular`. De la habitación: `linea, estado_linea, habitacion, regimen, pax, ninos, entrada, salida, checkin_en, checkout_en`. `checkin_en` solo viene en las habitaciones Ocupada o Check out, y `checkout_en` solo en Check out. Si la reserva no tiene habitaciones, viene una fila con estos campos en nulo |
| `sp_gh_contacto` | `@idhotel, @serie, @idreserva` | `num_reserva, titular, telefono_reserva, correo_reserva, telefono_ocupante, correo_ocupante` |
| `sp_gh_estados` | `@idhotel, @serie, @reservas` (lista separada por comas) | Lo mismo que `sp_gh_reserva` (sin el titular), para varias reservas |
| `sp_gh_actualizar_contacto` | `@idhotel, @serie, @idreserva, @telefono, @correo` | `telefono_antes, correo_antes`. Un parámetro nulo no cambia el campo. Si la reserva no existe, error 50001 |
| `sp_gh_tasa` | `@moneda, @fecha` | `fecha, tasa`: la cotización del dólar de ese día o la última anterior |
| `sp_gh_noches` (v0.1) | `@idhotel, @serie, @idreserva` | Una fila por habitación y día de `HRESERVASLIN`, sin las anuladas: `linea, fecha, cod_regimen, regimen, con_desayuno, adultos, ninos, bebes`. Incluye la fila del día de salida, que Laravel descarta. Desde la Fase 4.7 `cod_regimen` decide la comida de esos desayunos |
| `sp_gh_adicionales` (v0.1) | `@idhotel, @serie, @idreserva, @articulos` (códigos separados por comas) | Cargos tipo `A` de `HRESERVASCARGOS` con esos artículos: `linea, fecha, articulo, descripcion, unidades`. Desde la Fase 4.7 `@articulos` son los artículos de las comidas activas (Admin → Comidas), no un campo del hotel |
| `sp_gh_articulos` (Fase 4.7) | `@buscar, @codigo` | Artículos de `ARTICULOS` (como mucho 30) cuyo código o descripción contiene `@buscar`, o el de `@codigo` exacto: `codigo, descripcion, es_regimen, con_desayuno` (de `ARTICULOSREGIMENES`). Para elegir el artículo de cada comida; no lee datos de huéspedes |
| `sp_gh_ocupantes` (v0.1) | `@idhotel, @serie, @idreserva` | `linea, orden, nombre, adulto, telefono, correo` de `HOCUPANTESRESERVA` (se usa desde la 4.3; en la 4.5 también en la caja, solo los nombres) |
| `sp_gh_campos_libres` (v0.1) | `@idhotel, @serie, @idreserva` | Todos los campos de `RESERVACAMPOSLIBRES` (se usa en la 4.5: carta blanca al leer en la caja, sin guardar nada) |
| `sp_gh_modificadas` (v0.1) | `@idhotel, @serie, @desde, @salida_desde` | `num_reserva, modificado` de las reservas con salida desde `@salida_desde`: sin `@desde`, las no anuladas; con `@desde`, las de `MODIFICADO >= @desde` |
| `sp_gh_actualizar_ocupante` (v0.1, 4.3) | `@idhotel, @serie, @idreserva, @idlinea, @orden, @telefono, @correo` | `telefono_antes, correo_antes`. Corrige el teléfono y/o el correo de un ocupante en `HOCUPANTESRESERVA`; un parámetro nulo no cambia el campo. Si el ocupante no existe, error 50002 |
| `sp_gh_cola_tomar` (v0.1) | `@idhotel, @serie, @max` | Toma y borra hasta `@max` reservas de la cola `GH_DESAYUNOS_COLA` (aviso inmediato); nada si la cola no está instalada |

## Seguridad: firma con certificado (DECISIONES §3.4)
- Los cuatro procedimientos están **firmados** con el certificado `gh_desayunos_firma`. La clave privada se genera al azar y se borra al firmar: nadie puede firmar otra cosa con él.
- En la base del ICG existe el mismo certificado (solo la parte pública) y un **usuario ligado al certificado, sin login**, con `SELECT` solo en las columnas listadas arriba (de `HRESERVASCAB`, `HRESERVAS` y `HOCUPANTESRESERVA`) y `UPDATE` solo en `TELEFONO` y `EMAIL` de `HRESERVASCAB`.
- `gh_desayunos_lectura` tiene `EXECUTE` en los cuatro procedimientos y nada más. En la base del ICG tiene un usuario **sin ningún permiso**: lo exige el disparador del ICG, que corre fuera de la firma. Sus consultas directas se rechazan.
- Objetos creados en la base del ICG: el certificado `gh_desayunos_firma`, el usuario `gh_desayunos_firma` y el usuario `gh_desayunos_lectura`. **Permiso para crearlos en producción: aprobado (2026-12-15).**
- **Desde la v0.1** (aprobado por Jesús el 2026-12-17), también en la base del ICG:
  - **`03_carta_blanca.sql`:** la columna `LIMITE_CARTA` en `RESERVACAMPOSLIBRES`, con 200 por defecto, y su registro en `CAMPOSLIBRESCONFIG`. Se retira con `98_retirar_carta_blanca.sql`.
  - **`04_cola.sql`:** la tabla `GH_DESAYUNOS_COLA` y el disparador `GH_DESAYUNOS_AVISO` sobre `HRESERVASCAB`. Cuando cambia `MODIFICADO`, el disparador anota la reserva en la cola, sin repetirla. Se retira con `97_retirar_cola.sql`.
    - **Por qué la cola está en la base del ICG y no en la puente:** el disparador corre con la cuenta de quien guarda en el ICG. Al escribir en una tabla de la misma base y del mismo dueño no necesita permisos, así que nunca puede frenar un guardado del ICG por un permiso.
    - **No llama a la red:** el ICG no espera por nuestro servidor.
- **Desde la v0.1 (Fase 4.3):** el usuario del certificado puede hacer `UPDATE` solo en `TELEFONO` y `EMAIL` de `HOCUPANTESRESERVA`, para que recepción corrija el contacto de un ocupante. Lo agrega `02_firma.sql`. **En producción, con la autorización del cliente** (Jesús, 2026-12-17: se prueba con su usuario local y él asigna el de producción).
- El usuario del certificado también lee, columna por columna, `HRESERVASLIN`, `HRESERVASCARGOS`, `ARTICULOSREGIMENES` y `MODIFICADO`. Lee completos `RESERVACAMPOSLIBRES` (sin datos personales) y `GH_DESAYUNOS_COLA`, en la que además puede borrar.
- **Producción de GHINN:** la base del ICG se llama `GESTION_RECREO`, igual que la réplica local, que es una copia exacta (estructura, hotel `1`, serie `AFAA`). Los scripts se corren con `ICG_BASE=GESTION_RECREO`.
- **GH Suites y GH Buenaventura:** su montaje es una copia del de GHINN (misma versión de SQL Server, Wampserver y estructura del ICG). Cada hotel tiene su propio servidor e instalación; `ICG_ID_HOTEL` e `ICG_SERIE` se confirman en cada uno al instalar (Fase 3.5).

### Instalación
```
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> PUENTE=GH_DESAYUNO_ICG -i database/icg/01_procedimientos.sql
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> PUENTE=GH_DESAYUNO_ICG -i database/icg/02_firma.sql
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> -i database/icg/03_carta_blanca.sql
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> -i database/icg/04_cola.sql
```
Cada vez que se cambie un procedimiento hay que volver a correr `02_firma.sql`, porque modificarlo borra su firma. Para deshacer todo está `99_retirar.sql`. La base puente, el login y su clave se crearon en la Fase 0; la clave solo está en `.env`.

## En Laravel
- Interfaz `App\Support\Icg\IcgGateway`:
  - `buscarReserva($numero): ?ReservaIcg`
  - `contacto($numero): ?ContactoIcg`
  - `actualizarContacto($numero, $telefono, $correo): ContactoAnterior`
  - `estados(array $numeros): array`
  - v0.1: `noches`, `adicionales`, `ocupantes`, `camposLibres`, `modificadas`, `tomarCola` y `actualizarOcupante($numero, $linea, $orden, $telefono, $correo): ContactoAnterior` (4.3) y `responde(): bool` (4.4: un `SELECT 1` en la base puente, para permitir la contingencia solo con el ICG caído)
- `ReservaIcg` (con sus habitaciones `LineaReservaIcg`) aplica la regla del desayuno:
  - `recibeComidas($dia)`, `motivoSinServicio($dia)`;
  - `personasConDerecho($dia)`, `desayunosDelDia($dia, $horaCierre)`, `vigencia()`, `habitaciones()`;
  - `estaAnulada()`, `terminoEstadia()`.
- `ContactoIcg` aplica el orden del contacto.
- `Hotel::desayunoAbierto($momento)` y `horarioDesayuno()` resuelven el horario.
- Implementación real `IcgSqlServer` (conexión `icg`, espera de conexión de 5 segundos). Doble `IcgFalso` en memoria: `tests/TestCase.php` lo usa siempre.
- Toda falla de conexión lanza `IcgNoDisponible`, con mensaje en español para recepción. Una reserva inexistente al corregir el contacto lanza `ReservaInexistente`.
- Comandos de consola:
  - `php artisan icg:probar`: comprueba la conexión.
  - `php artisan icg:reserva <número>`: consulta una reserva, con sus habitaciones, si desayuna hoy y el contacto enmascarado.
  - `php artisan icg:sincronizar [número]` (v0.1): sin número, una vuelta de la revisión periódica; con número, relee esa reserva.
  - `php artisan icg:cola` (v0.1): relee las reservas que anotó el disparador.
- **Desayunos por habitación (v0.1, Fase 4.2):**
  - `App\Support\Derechos\CalculoDerechos` aplica R1 a R4.
  - `Sincronizador` relee con un candado por reserva, en nuestra base: revisión periódica cada 2 minutos y cola cada 10 segundos, solo en producción.
  - Las tablas son `reserva_habitaciones` y `derechos`. La pantalla de consulta está en Admin → Desayunos por habitación.
- **Ticket por habitación (v0.1, Fase 4.3):**
  - Después de cada relectura, `App\Support\Tarjetas\TicketsHabitacion` crea, reenvía o anula los tickets de la reserva.
  - `CupoHabitacion` calcula lo que le toca a cada ticket en el día, a partir de los desayunos guardados: la caja ya no consulta el ICG al entregar.
  - `php artisan tarjetas:vencer`, cada 15 minutos en producción, vence los tickets de las habitaciones con check-out pasado el cierre del día de salida. Reemplaza a `tarjetas:revisar-icg` de V0. Desde la 4.4 también vence los tickets manuales pasado el cierre de su último día y concilia sola la contingencia que quedó por conciliar de un día anterior.

## Desarrollo local
Instancia `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`:
- **`GESTION_RECREO`:** réplica restaurada del respaldo del 2026-12-14, con **datos reales de huéspedes**.
- **`GH_DESAYUNO_ICG`:** base puente con los procedimientos y la cuenta `gh_desayunos_lectura`. Laravel se conecta solo aquí.

### Cuidados con datos reales
- **Escritura de contacto:** la réplica está aislada y no se sincroniza hacia el ICG de producción (CONFIRMADO por el usuario el 2026-12-14). Las pruebas automatizadas usan `IcgFalso`.
- **Envíos:** fuera de `production`, todo correo y WhatsApp se desvía a `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS`.
- **Privacidad:** ningún nombre, teléfono, correo ni número de reserva real va a seeders, pruebas, capturas, documentación ni commits. Las comprobaciones manuales comparan con huellas (hash), sin mostrar datos.

## Variables de `.env`
`ICG_DB_HOST`, `ICG_DB_PORT`, `ICG_DB_DATABASE` (`GH_DESAYUNO_ICG`), `ICG_DB_USERNAME` (`gh_desayunos_lectura`), `ICG_DB_PASSWORD`, `ICG_DB_ENCRYPT`, `ICG_DB_TRUST_SERVER_CERTIFICATE`, `ICG_ID_HOTEL`, `ICG_SERIE` e `ICG_REGIMEN_DESAYUNO` (`DI`). Nunca en la tabla `hoteles`.
