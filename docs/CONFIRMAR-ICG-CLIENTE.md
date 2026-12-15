# Confirmación con el cliente · Conexión con el ICG (Fase 1.4)

Documento para revisar con GH Hoteles. Resume qué datos toma el sistema del ICG, de qué tablas, y qué hay que confirmar. Lo que se confirme se anota al final y se pasa a `docs/DECISIONES.md`. El detalle técnico está en `docs/ICG.md`.

## 1. Preguntas para el cliente

| # | Pregunta | Lo que se aplicó (aprobado por Jesús, 2026-12-14) | Confirmar |
|---|---|---|---|
| 1 | ¿Qué número escribe recepción para buscar una reserva? | El **número de reserva del ICG** (`IDRESERVA`), el que aparece en la ficha de la reserva. No el localizador externo de la agencia o la web (`SURESERVA`) | ¿Recepción conoce y usa ese número? |
| 2 | ¿A quién se envía la tarjeta? | Al **contacto de la reserva**. Para cada canal: 1) teléfono y correo de la reserva; 2) si faltan, los del primer ocupante; 3) si tampoco, recepción los escribe y no se emite sin ellos. Lo que recepción escribe o corrige se guarda en la reserva del ICG | ¿Están de acuerdo con este orden? |
| 3 | Si la reserva la paga una **empresa o agencia**, ¿se le envía la tarjeta a ella? | **No.** El correo de la empresa suele ser de cuentas por pagar; la tarjeta debe llegarle a quien desayuna | ¿Hay algún caso (grupos, empresas) en que deba ir a la empresa? |
| 4 | ¿Qué nombre ve el cajero del restaurante? | El del **titular de la reserva**, como está en la ficha del ICG. Antes se llamaba "pagador": el ICG no tiene un pagador separado por reserva | ¿Es el nombre correcto para saludar y para el cajero? |
| 5 | ¿Qué estados reciben comidas? | Solo **3 Confirmada** y **5 Ocupada** | Ver la pregunta 6 |
| 6 | El ICG tiene estados que no estaban en la lista original: **0 Presupuestada, 7 No show, 9 Sin facturar y 10 Finalizada.** | Ninguno recibe comidas | ¿Alguno debería recibir comidas? Por ejemplo, ¿"Sin facturar" puede ser un huésped que aún está en el hotel? |
| 7 | Si se corrige el teléfono o el correo en el sistema, ¿se puede cambiar en la reserva del ICG? | **Sí:** se cambian solo el teléfono y el correo de la cabecera de la reserva. El ICG anota por su cuenta la fecha de modificación | ¿El hotel acepta que el sistema escriba esos dos campos? |
| 8 | Para producción hay que crear en la base del ICG **un certificado y dos usuarios** (ver punto 3) | Es la forma más segura: la aplicación no puede leer ni cambiar tablas del ICG directamente | ¿Quién pide el permiso al proveedor del ICG? ¿Cuál es el nombre de la base del ICG en GHINN? |
| 9 | En GHINN, ¿el hotel es `IDHOTEL` 1 y la serie de reservas es `AFAA`? En la réplica es así | Se configuró así (`ICG_ID_HOTEL=1`, `ICG_SERIE=AFAA`) | ¿Es igual en producción? ¿Y en Suites y Buenaventura? |

## 2. Qué toma el sistema del ICG (tablas y columnas)

Todo sale de dos tablas. El sistema nunca toca otras.

**`HRESERVASCAB`: cabecera de la reserva (una fila por reserva).** Clave: `IDHOTEL` + `SERIE` + `IDRESERVA`.

| Columna del ICG | Para qué la usa el sistema |
|---|---|
| `IDRESERVA` | Número de reserva que escribe recepción |
| `FECHAENTRADA` / `FECHASALIDA` | Check-in y check-out: vigencia de la tarjeta, incluidos los dos días |
| `ESTADORESERVA` | Si la reserva recibe comidas (3 y 5) o si hay que anular la tarjeta (6) |
| `OCUPANTE` | Nombre del titular: saludo del mensaje y pantalla del cajero |
| `TELEFONO` / `EMAIL` | Primer contacto para enviar la tarjeta. Son las **únicas** columnas que el sistema puede cambiar |

**`HOCUPANTESRESERVA`: ocupantes de la reserva.** Solo se leen `TELEFONO` y `EMAIL` del primer ocupante que los tenga (ordenado por línea y orden), cuando la cabecera no los trae.

**Catálogo de estados (`HESTADOSRESERVASCAB`):**

| Código | Estado | ¿Recibe comidas? |
|---|---|---|
| 0 | Presupuestada | No |
| 1 | Sin confirmar | No |
| 3 | Confirmada | **Sí** |
| 5 | Ocupada | **Sí** |
| 6 | Anulada | No: anula la tarjeta automáticamente |
| 7 | No show | No |
| 9 | Sin facturar | No |
| 10 | Finalizada | No |

**Lo que se revisó y no se usa:**
- `HRESERVAS.PAGADOR`: vacío en todas las líneas.
- `CODEMPRESA` y `FACTURARA`: a quién se factura (empresa o agencia).
- `CLIENTES`: la ficha de clientes y empresas.
- `HRESERVAS.ESTADO`: otro catálogo de estados, de las líneas.

**Lo que se encontró en la réplica** (solo conteos, sin ver datos):
- En las 94 reservas activas (estados 3 y 5), 83 traen correo válido y 91 teléfono en la cabecera.
- Con el ocupante suben a 86 y 93.
- Una no tiene ningún dato. Por eso existe el paso 3 de la pregunta 2: que recepción lo escriba.

## 3. Cómo se conecta (seguridad)

- La aplicación entra con la cuenta `gh_desayunos_lectura` a una base propia, `GH_DESAYUNO_ICG`. No entra directo a la base del ICG.
- **Solo puede ejecutar cuatro procedimientos:**
  - `sp_gh_reserva`: datos de la reserva;
  - `sp_gh_contacto`: teléfono y correo, de la reserva y del primer ocupante;
  - `sp_gh_estados`: estado de varias reservas, para el proceso de cada 15 minutos;
  - `sp_gh_actualizar_contacto`: cambia el teléfono y el correo y devuelve los anteriores.
- **Firma con certificado:** los procedimientos están firmados con un certificado. Dentro de la base del ICG, ese certificado solo puede leer las columnas de la tabla del punto 2 y cambiar `TELEFONO` y `EMAIL`. La clave para firmar se borró al terminar.
- **Objetos creados en la base del ICG:**
  - el certificado `gh_desayunos_firma`;
  - el usuario `gh_desayunos_firma`, ligado al certificado y sin login;
  - el usuario `gh_desayunos_lectura`, **sin ningún permiso**. Hace falta porque el ICG tiene un disparador que anota la fecha de modificación cuando cambia una reserva.

  No se crean tablas, vistas ni procedimientos en el ICG.
- **Comprobado en la réplica:** con la cuenta de la app, leer o modificar cualquier tabla del ICG directamente es **rechazado** por SQL Server.

## 4. Cómo probarlo uno mismo (con una reserva conocida)

En SQL Server Management Studio, conectado a la instancia con un usuario administrador. Cambia `44520` por un número de reserva que conozcas.

**a) Lo que el sistema lee.** Compáralo con la ficha de la reserva en el ICG:
```sql
EXEC GH_DESAYUNO_ICG.dbo.sp_gh_reserva 1, 'AFAA', 44520;   -- número, check-in, check-out, estado, titular
EXEC GH_DESAYUNO_ICG.dbo.sp_gh_contacto 1, 'AFAA', 44520;  -- teléfono y correo de la reserva y del primer ocupante
```

**b) La misma reserva directo en las tablas del ICG.** Debe dar lo mismo:
```sql
SELECT IDRESERVA, FECHAENTRADA, FECHASALIDA, ESTADORESERVA, OCUPANTE, TELEFONO, EMAIL
FROM GESTION_RECREO.dbo.HRESERVASCAB
WHERE IDHOTEL = 1 AND SERIE = 'AFAA' AND IDRESERVA = 44520;

SELECT IDLINEA, ORDEN, NOMPERSONA, TELEFONO, EMAIL
FROM GESTION_RECREO.dbo.HOCUPANTESRESERVA
WHERE IDHOTEL = 1 AND SERIE = 'AFAA' AND IDRESERVA = 44520
ORDER BY IDLINEA, ORDEN;
```

**c) Desde la aplicación.** El contacto sale enmascarado y se indica de dónde salió (reserva u ocupante):
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe C:\wamp64\www\GHDesayuno\artisan icg:reserva 44520
```

**d) Que la cuenta de la app no pueda entrar a las tablas.** Conéctate en Management Studio como `gh_desayunos_lectura` (clave en el `.env`) y ejecuta:
```sql
SELECT TOP 1 * FROM GESTION_RECREO.dbo.HRESERVASCAB;   -- debe dar error de permiso
```

**e) Estados que existen en el ICG del hotel:**
```sql
SELECT CODIGO, DESCRIPCION FROM GESTION_RECREO.dbo.HESTADOSRESERVASCAB ORDER BY CODIGO;
```

## 5. Observaciones de la prueba

- La corrección de contacto se probó sobre una reserva finalizada de 2021 de la réplica:
  - las otras 28 columnas que se compararon no cambiaron;
  - el teléfono y el correo se restauraron, pero no idénticos: se perdieron espacios o vacíos;
  - la fecha de modificación quedó con la de la prueba, por el disparador del ICG.

  La réplica está aislada y no se sincroniza con producción. Jesús decidió dejarla así. El código ya se corrigió para devolver el valor exacto.
- Las pruebas automáticas (73) nunca tocan el ICG real: usan un ICG simulado con datos inventados.

## 6. Primeras respuestas (2026-12-15, antes de la reunión) y lo que se comprobó

**Lo que indicó Jesús:**
- La reserva se valida en **`HRESERVAS`**, las líneas o habitaciones de la reserva, no en la cabecera.
- **Estado 1 con habitación 0:** reserva que todavía no llega al hotel.
- **Estado 3 con habitación asignada:** reserva que ya está en el hotel.
- **Estado 6:** cancelada.
- La reserva es **`SERIE` + `IDRESERVA`**. En la práctica se usa el `IDRESERVA`.

**Lo que confirma la réplica** (solo conteos, entradas de los últimos 12 meses):
- `HRESERVAS` usa otro catálogo de estados (`HESTADOSRESERVA`): 0 Presupuestada, **1 Sin ocupar**, **2 Preasignada**, **3 Ocupada**, 5 Check out, **6 Anulada** y 7 No show.
- **Estado y habitación van juntos:**
  - en estado 3 todas las líneas tienen habitación;
  - en estados 1, 2, 6 y 7 ninguna tiene.
  - La condición de la habitación coincide con el estado, y sirve como control adicional.
- **Una reserva puede tener varias líneas con estados distintos:** 145 reservas en el año, por ejemplo una habitación ocupada y otra anulada.
- **Las fechas de cada línea pueden ser distintas de la cabecera:** 13% de las líneas.
- **Solo existe la serie `AFAA`.** Hay además 22 reservas de prueba con hotel 0 y serie vacía.
- **Líneas vigentes hoy** (salida desde el 14/12):

  | Estado | Líneas |
  |---|---|
  | 1 Sin ocupar | 311 |
  | 2 Preasignada | 220 |
  | 3 Ocupada | 33 |
  | 5 Check out | 60 |
  | 6 Anulada | 66 |

**Preguntas nuevas para la reunión:**

| # | Pregunta | Propuesta |
|---|---|---|
| A | El estado **2 Preasignada** (220 líneas vigentes) no estaba en la regla. ¿Recibe comidas como el 1? | Sí, igual que el 1 |
| B | La línea en estado 1 no distingue si la reserva está **confirmada o sin confirmar** (la cabecera sí: 232 líneas son de reservas sin confirmar). ¿Se vende a una reserva sin confirmar? | Vender si la línea está en 1, 2 o 3, sin mirar la cabecera |
| C | Si una reserva tiene varias habitaciones con estados distintos, ¿cuándo es válida? | Válida si **al menos una** línea está en 1, 2 o 3. La tarjeta se anula solo si **todas** quedan anuladas (6) |
| D | ¿Qué fechas valen para la tarjeta si las habitaciones tienen fechas distintas? | Desde la entrada más temprana hasta la salida más tardía de las líneas válidas |
| E | **5 Check out:** ¿la tarjeta deja de servir cuando el huésped hace check out antes de la fecha de salida? | Sí, si todas las líneas están en 5 |
| F | ¿Recepción escribe solo el número (`IDRESERVA`) y la serie va fija en la configuración? | Sí, mientras solo exista `AFAA` |

**Qué cambiaría en el sistema:** quedó reemplazado por la regla de la §7, aplicada el 2026-12-15.
- **`sp_gh_reserva` y `sp_gh_estados`:** pasan a leer las líneas de `HRESERVAS` (estado, habitación y fechas). La cabecera se sigue usando para el titular y el contacto.
- **Permisos del certificado:** se agrega `SELECT` sobre esas columnas de `HRESERVAS`.
- **Estados con servicio:** el catálogo pasa a ser el de líneas. Se cambian `config/desayunos.php`, `ReservaIcg` y `docs/ICG.md`.
- **Pruebas:** se rehacen las de la 1.4 que miran estados, y la comparación contra la réplica.

## 7. Regla de validación (2026-12-15, a partir de lo indicado por Jesús) · **APLICADA**

Todas las preguntas G–M fueron respondidas por Jesús. La regla está implementada y probada (DECISIONES §2.15, `pruebas/fase-1.4/resultados.md`). Queda confirmarla con el cliente.

### Lo que indicó Jesús
- La tarjeta solo vale si el huésped **ya hizo check-in**, la reserva está **confirmada**, la habitación tiene **número asignado** y el régimen es **DI** (alojamiento y desayuno). **SA** es solo alojamiento.
- **Preasignada (2):** el huésped todavía no está en el hotel, así que no desayuna.
- **Reserva anulada:** se anulan todas sus tarjetas.
- **Varias habitaciones:** si el huésped hace check-in en una, anula la otra y se queda con régimen DI, la tarjeta **sí** vale.
- **La tarjeta deja de servir** cuando todas las habitaciones hicieron check-out o cuando se consumieron los desayunos asignados (uno por pax).
- **Número de reserva:** recepción solo escribe el número (`IDRESERVA`). La serie es configuración y se muestra como dato informativo.

### Lo que se encontró en la réplica
- **El régimen va en cada línea** (`HRESERVAS.CODREGIMEN` / `REGIMEN`). En la cabecera está vacío.
  - Hay dos regímenes: `1` "S A" y `2660` "Desayuno Inc" (DI).
  - **DI existe desde noviembre de 2026:** 70 líneas en el año, contra 17.478 en SA.
  - Ninguna reserva mezcla regímenes entre sus habitaciones.
- **Pax por línea:** `PAX` (de 1 a 4), `PAXNEN` (niños: 219 líneas) y `PAXBEBE` (bebés: 88).
- **No hay inconsistencias:**
  - ninguna línea "Ocupada" sin habitación;
  - ninguna línea "Sin ocupar" o "Preasignada" con habitación.

### La regla, habitación por habitación
Una **línea** de `HRESERVAS` da derecho a desayuno hoy si cumple todo esto:
1. su estado es **3 Ocupada** (el huésped hizo check-in);
2. tiene **habitación asignada** (`HABITACION > 0`);
3. su régimen es **DI** (código `2660`, configurable);
4. **hoy** está entre su fecha de entrada y su fecha de salida;
5. la **cabecera** de la reserva no está anulada (6) ni en no show (7).

**La reserva es válida si al menos una línea cumple las cinco condiciones.**
- La vigencia va de la entrada más temprana a la salida más tardía de esas líneas.
- Los pax son la suma de los pax de esas líneas.

**Resultado de la regla y mensaje para recepción**, revisando en este orden:

| Situación | Resultado | Mensaje |
|---|---|---|
| El número no existe | Rechazada | "La reserva no existe en el ICG." |
| Cabecera anulada (6) o no show (7) | Rechazada; sus tarjetas se **anulan** | "La reserva está anulada en el ICG." |
| Al menos una línea cumple | **Válida** | "Reserva válida: X pax, habitación(es) N." |
| Hay habitación ocupada pero su régimen es SA | Rechazada | "La reserva es solo alojamiento (SA): no incluye desayuno." |
| Todas sin check-in (1 Sin ocupar o 2 Preasignada) | Rechazada | "El huésped todavía no hizo check-in." |
| Todas con check-out (5) | Rechazada; sus tarjetas **terminan** | "El huésped ya hizo check-out." |
| Todas anuladas (6), aunque la cabecera no lo esté | Rechazada; sus tarjetas se **anulan** | "Todas las habitaciones de la reserva están anuladas." |
| Otra combinación sin línea válida (por ejemplo, una con check-out y otra anulada) | Rechazada | "Ninguna habitación de la reserva está ocupada con desayuno." |

**El escenario de Jesús:** dos habitaciones; check-in en una con DI y la otra anulada. La primera línea cumple, así que la reserva es **válida**. En la réplica hay hoy una reserva así.

**Proceso de cada 15 minutos:** vuelve a aplicar la regla a las tarjetas activas.
- Si ya no queda ninguna línea válida por check-out, la tarjeta **termina** y no se puede usar más.
- Si es por anulación, se **anula**.
- También termina cuando se consumen los desayunos asignados.

**Simulación sobre la réplica**, con fecha del 14/12 y 79 reservas vigentes ese día:

| Resultado | Reservas |
|---|---|
| Anuladas por cabecera | 28 |
| En el hotel pero con SA | 11 |
| Sin check-in | 15 |
| Con check-out | 24 |
| Una con check-out y otra anulada | 1 |
| **Válidas** | **0** |

Ninguna es válida porque ese día no había huéspedes en casa con DI: las reservas DI de diciembre todavía no habían hecho check-in.

### Lo que hace falta definir para cerrar la regla

| # | Pregunta | Propuesta |
|---|---|---|
| G | ¿Cuántos desayunos le tocan a la reserva? | **Respondida por Jesús (2026-12-15):** un desayuno por pax, solo si el régimen es DI. El régimen DI no incluye almuerzo ni cena: esas comidas serán productos que se agreguen aparte. **Confirmado:** uno por pax **por cada día** de la reserva |
| H | ¿Cuentan los niños (`PAXNEN`) y los bebés (`PAXBEBE`)? | **Respondida (2026-12-15):** niños sí y bebés no. Desayunos por día = `PAX` + `PAXNEN` |
| I | ¿El desayuno se da desde la mañana siguiente al check-in hasta la mañana del check-out? | **Respondida (2026-12-15): depende de la hora del check-in.** La hora real del check-in está en `HRESERVAS.HORAENTRADA` (fecha y hora completas en las líneas Ocupada y Check out). En el año, 984 check-ins fueron entre las 0:00 y las 6:59. Propuesta: el día de entrada hay desayuno si el check-in fue **antes de la hora de cierre del desayuno del hotel** (pregunta M). El día de salida sí hay desayuno |
| J | **Cambio de modelo:** con DI el desayuno ya viene en la tarifa. ¿Recepción ya no "vende" el desayuno, sino que el sistema calcula los desayunos que corresponden y solo emite la tarjeta? ¿Almuerzo, cena y otros siguen vendiéndose aparte, y a reservas SA también? | **Respondida (2026-12-15):** el sistema **no vende**. Controla los desayunos que otorga el hotel frente a lo que cobran los restaurantes. El costo del desayuno ya está en la tarifa; el sistema reporta el costo de los desayunos entregados contra lo que cobra el restaurante. **Hay que ajustar la pantalla "Vender" de la Fase 2.1 y el SPEC** (ver más abajo) |
| K | Si una de dos habitaciones hace check-out antes, ¿bajan los desayunos diarios? | **Respondida (2026-12-15):** sí, a los pax de las habitaciones que siguen ocupadas |
| L | ¿El DI se reconoce por el código `2660` o por el texto "DI"? | **Respondida (2026-12-15):** por el texto `DI` de `HRESERVAS.REGIMEN`, como se ve en el ICG. Va en la configuración (`ICG_REGIMEN_DESAYUNO=DI`) |

### M. Horario del desayuno en los datos del hotel (pedido por Jesús, 2026-12-15)
- **Pedido:** en Administración → Hotel, un campo con la **hora de cierre del desayuno**, para que no se pueda retirar un desayuno a las 6 de la tarde.
- **Propuesta:**
  - **Campos:** hora de **inicio** y hora de **cierre** del desayuno, por hotel.
  - **Escáner del cajero:** fuera de ese horario rechaza el desayuno con el mensaje "Fuera del horario del desayuno (de HH:MM a HH:MM)" y lo deja en `escaneos_rechazados`.
  - **Check-in:** la hora de cierre también decide si el huésped que hace check-in ese día desayuna esa mañana (pregunta I).
  - **Auditoría:** el cambio de horario queda registrado como `HOTELES_CAMBIO`.
- **Respondido por Jesús (2026-12-15):** hora de **inicio y de cierre**. Es el **mismo horario todos los días**.

### Consecuencia de J para la Fase 2.1 (por revisar con Jesús antes de arrancarla)
- **La pantalla "Vender" se convierte en "Emitir tarjeta":**
  - recepción escribe el número de reserva;
  - el sistema valida, muestra los pax con derecho y la vigencia, y verifica el contacto;
  - al emitir, la tarjeta lleva los desayunos que tocan. No se eligen comidas ni cantidades, y no hay "total USD".
- **Precio de venta y costos, respondido por Jesús (2026-12-15):** se mantienen tal como están. Hay precio de venta por comida y costo por comida y por restaurante, con sus versiones. El precio de venta es la **referencia para los reportes**; el costo es lo que se le paga al restaurante. No cambia nada de la Fase 1.3.
- **Reportes:** desayunos entregados × costo del restaurante, que es lo que el hotel le paga a cada restaurante.

### Qué cambió en el sistema (aplicado el 2026-12-15)
- **`sp_gh_reserva`:** devuelve las líneas (estado, habitación, régimen, pax y fechas) además de la cabecera.
- **`sp_gh_estados`:** lo mismo, para varias reservas.
- **Certificado:** gana `SELECT` sobre esas columnas de `HRESERVAS`.
- **`ReservaIcg`:** pasa a aplicar la regla de esta sección y a dar el motivo.
- **Configuración:** el texto del régimen DI y la hora límite del check-in van en la configuración.
- **Documentación y pruebas:** se actualizan `docs/ICG.md`, `DECISIONES` y las pruebas de la 1.4.

## 8. Funcionamiento de la tarjeta (respondido por Jesús, 2026-12-15)

| # | Pregunta | Respuesta | Estado |
|---|---|---|---|
| N | ¿Quién emite la tarjeta? | **Las dos vías.** Recepción la emite en el sistema web, escribiendo el número de reserva. Y una **API** que se dispara desde el ICG cuando corresponde, que hay que desarrollar | Diseño de la Fase 2. La API sigue en "Pendiente de aprobación" del PLAN |
| O | ¿Desayuna el día del check-out si ya hizo check-out? | **Sí**, si el check-out fue ese mismo día, todavía le quedan desayunos y está dentro del horario del desayuno | **Aplicado:** la regla usa la hora real del check-out (`HRESERVAS.HORASALIDA`) |
| P | ¿Los desayunos no tomados se acumulan? | **No:** el desayuno no consumido ese día se pierde | Así estaba la regla (tope por día) |
| Q | ¿Almuerzo, cena y otros? | Hoy el hotel **solo ofrece desayuno**. Las otras comidas quizá más adelante | El catálogo los admite; para GHINN se carga solo el desayuno |
| R | Si cambia la reserva (por ejemplo, extensión), ¿se reenvía la tarjeta? | **Sí:** todo cambio en la reserva reenvía la tarjeta, **con el mismo código y QR**, y mantiene lo ya consumido | Diseño de la Fase 2 (proceso de cada 15 minutos y reenvío) |
| S | ¿El cajero consulta el ICG en línea o usa la foto de cada 15 minutos? | **En línea.** Si la respuesta tarda más de **5 segundos**, usa la foto de los últimos 15 minutos | Diseño de la Fase 2.4 |

**Lo que encontró la réplica sobre O:** en las habitaciones con check-out, `HORASALIDA` trae la fecha y la hora reales.
- En 12.509 de 12.549 coinciden con la fecha de salida.
- En 40, el check-out fue pasada la medianoche del día siguiente. Para la regla, ese día siguiente es el día del check-out.
- Ningún check-out aparece antes de la fecha de salida: el ICG ajusta la fecha de salida cuando el huésped se va antes.

## 9. Respuestas del cliente

| # | Respuesta | Fecha | Quién confirmó |
|---|---|---|---|
| 1 | | | |
| 2 | | | |
| 3 | | | |
| 4 | | | |
| 5–6 | | | |
| 7 | | | |
| 8 | **Aprobado** el permiso para crear en el ICG de producción el certificado y los dos usuarios. La base del ICG en producción se llama **`GESTION_RECREO`** | 2026-12-15 | Jesús |
| 9 | GHINN: la `GESTION_RECREO` local es una copia **exacta** de producción de hace dos días (misma estructura, serie y nombres): hotel `1`, serie `AFAA`. **GH Suites y GH Buenaventura** son una copia del mismo montaje: misma versión de base de datos, mismo Wampserver, misma estructura. Cada hotel tiene su servidor y su instalación del sistema; el hotel y la serie se configuran en el `.env` de cada uno y se verifican al instalar con `icg:reserva` | 2026-12-15 | Jesús |
| Horario | Se configura en Administración → Hotel (inicio y cierre); por ahora de 06:30 a 10:30. **Falta:** el horario real de GHINN | | |
