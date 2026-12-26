# Estructuras y consultas al ICG

De dónde sale cada dato que el sistema muestra: qué procedimiento del ICG se ejecuta, qué tablas del ICG toca y en qué pantalla o proceso se usa. Los scripts completos están en `database/icg/`; el contrato general, en `docs/ICG.md`.

## 1. Cómo se habla con el ICG

- El sistema **no consulta tablas del ICG directamente**: ejecuta procedimientos firmados que viven en una base puente (`GH_DESAYUNO_ICG`, en la misma instancia). Todo pasa por `app/Support/Icg/IcgSqlServer.php` (en pruebas, por el doble `IcgFalso`).
- Parámetros comunes: `@idhotel` (`ICG_ID_HOTEL`, 1 en GHINN) y `@serie` (`ICG_SERIE`, `AFAA`).
- Base del ICG en desarrollo: `GESTION_RECREO` (réplica de GHINN).
- **Lo que se escribe en el ICG es solo el contacto** (teléfono y correo): `sp_gh_actualizar_contacto` y `sp_gh_actualizar_ocupante`. **Una entrega en el restaurante no escribe nada en el ICG**: queda únicamente en la base propia `ghdesayuno` (tabla `consumos`).
- Lo único que se instala dentro de la base del ICG: el campo `LIMITE_CARTA` (`03_carta_blanca.sql`) y la cola de avisos con su disparador (`04_cola.sql`). Ambos necesitan autorización del cliente en producción.

| Procedimiento | Lee / escribe | Se usa en |
|---|---|---|
| `sp_gh_reserva` | lee | Buscar la reserva y sus habitaciones (Tickets, Desayunos por habitación, relectura) |
| `sp_gh_noches` | lee | Desayunos, almuerzos y cenas **por régimen** |
| `sp_gh_adicionales` | lee | Comidas **por consumo adicional** (cargos) |
| `sp_gh_ocupantes` | lee | Nombres y contacto de los ocupantes de cada habitación |
| `sp_gh_contacto` | lee | Contacto de la reserva para enviar el ticket |
| `sp_gh_campos_libres` | lee | Límite de carta blanca de la reserva |
| `sp_gh_estados` | lee | Estado de varias reservas. Existe y está en la interfaz, pero **hoy ningún proceso lo llama**: lo reemplazó la relectura por `sp_gh_modificadas` y la cola |
| `sp_gh_modificadas` | lee | Reservas cambiadas desde la última revisión (cada 2 min) |
| `sp_gh_cola_tomar` | lee y vacía la cola | Aviso inmediato de cambios (cada 10 s) |
| `sp_gh_tasa` | lee | Tasa del dólar del día |
| `sp_gh_articulos` | lee | Pantalla Comidas: elegir el artículo del ICG de cada comida |
| `sp_gh_actualizar_contacto` | **escribe** | Corregir teléfono/correo de la reserva |
| `sp_gh_actualizar_ocupante` | **escribe** | Corregir teléfono/correo de un ocupante |

---

## 2. De dónde sacamos las reservaciones

**Procedimiento:** `sp_gh_reserva` · **Tablas del ICG:** `HRESERVASCAB` (cabecera) y `HRESERVAS` (una fila por habitación).

```sql
SELECT c.IDRESERVA AS num_reserva,
       CAST(c.FECHAENTRADA AS DATE) AS check_in,
       CAST(c.FECHASALIDA AS DATE)  AS check_out,
       c.ESTADORESERVA AS estado,
       c.OCUPANTE AS titular,
       l.IDLINEA AS linea,
       l.ESTADO AS estado_linea,
       l.HABITACION AS habitacion,
       l.REGIMEN AS regimen,
       l.PAX AS pax,
       l.PAXNEN AS ninos,
       CAST(l.FECHAENTRADA AS DATE) AS entrada,
       CAST(l.FECHASALIDA AS DATE)  AS salida,
       CASE WHEN l.ESTADO IN (3, 5) THEN l.HORAENTRADA END AS checkin_en,
       CASE WHEN l.ESTADO = 5 THEN l.HORASALIDA END AS checkout_en
FROM HRESERVASCAB c
LEFT JOIN HRESERVAS l
       ON l.IDHOTEL = c.IDHOTEL AND l.SERIE = c.SERIE AND l.IDRESERVA = c.IDRESERVA
WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie AND c.IDRESERVA = @idreserva
ORDER BY l.IDLINEA;
```

- Una fila por habitación, con la cabecera repetida. Se busca por **número de reserva (`IDRESERVA`)**; la serie es configuración.
- Estados que importan: cabecera `6` = anulada, `7` = no show. Habitación `1` sin ocupar, `2` preasignada, **`3` ocupada (check-in hecho)**, `5` check-out.
- `HORAENTRADA` / `HORASALIDA` dan la hora real del check-in y check-out.
- El sistema guarda una foto de lo leído (`reservas_ref` y `reserva_habitaciones`); el ICG sigue siendo la fuente de verdad.

### 2.1 Estado de varias reservas

**Procedimiento:** `sp_gh_estados` · **Tablas del ICG:** `HRESERVASCAB` y `HRESERVAS`.

Recibe una lista de números de reserva separados por coma (`@reservas`) y devuelve, para cada una, su cabecera y sus habitaciones. Es la misma consulta de la sección 2 pero sin el titular y para varias reservas a la vez.

```sql
SELECT c.IDRESERVA AS num_reserva,
       CAST(c.FECHAENTRADA AS DATE) AS check_in,
       CAST(c.FECHASALIDA AS DATE)  AS check_out,
       c.ESTADORESERVA AS estado,
       l.IDLINEA AS linea,
       l.ESTADO AS estado_linea,
       l.HABITACION AS habitacion,
       l.REGIMEN AS regimen,
       l.PAX AS pax,
       l.PAXNEN AS ninos,
       CAST(l.FECHAENTRADA AS DATE) AS entrada,
       CAST(l.FECHASALIDA AS DATE)  AS salida,
       CASE WHEN l.ESTADO IN (3, 5) THEN l.HORAENTRADA END AS checkin_en,
       CASE WHEN l.ESTADO = 5 THEN l.HORASALIDA END AS checkout_en
FROM HRESERVASCAB c
JOIN (SELECT DISTINCT TRY_CAST(value AS INT) AS id
      FROM STRING_SPLIT(@reservas, ',')) r ON r.id = c.IDRESERVA
LEFT JOIN HRESERVAS l
       ON l.IDHOTEL = c.IDHOTEL AND l.SERIE = c.SERIE AND l.IDRESERVA = c.IDRESERVA
WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie
ORDER BY c.IDRESERVA, l.IDLINEA;
```

- `STRING_SPLIT(@reservas, ',')` convierte la lista en filas; `TRY_CAST` ignora lo que no sea número y `DISTINCT` evita repetidas.
- Una fila por habitación de cada reserva pedida. El sistema la pide en lotes de hasta 500 reservas.
- Está disponible en el contrato (`IcgGateway::estados`), pero **hoy ningún proceso la ejecuta**: la relectura por `sp_gh_modificadas` y la cola la reemplazaron.

### 2.2 Qué reservas hay que releer
**`sp_gh_modificadas`**: reservas cuya `HRESERVASCAB.MODIFICADO` es igual o posterior a la última revisión, con salida desde hoy.

```sql
SELECT c.IDRESERVA AS num_reserva, c.MODIFICADO AS modificado
FROM HRESERVASCAB c
WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie
  AND c.FECHASALIDA >= @salida_desde
  AND ((@desde IS NULL AND c.ESTADORESERVA <> 6) OR c.MODIFICADO >= @desde)
ORDER BY c.MODIFICADO;
```

Lo ejecuta `icg:sincronizar` cada 2 minutos. La primera vez (`@desde` nulo) trae todas las que no están anuladas.

### 2.3 Aviso inmediato (cola)
Tabla `GH_DESAYUNOS_COLA` y disparador `GH_DESAYUNOS_AVISO` sobre `HRESERVASCAB` (`04_cola.sql`): cuando el ICG cambia `MODIFICADO` de una reserva, el disparador anota su número en la cola. **`sp_gh_cola_tomar`** toma y borra hasta 200 reservas de la cola; `icg:cola` lo corre cada 10 segundos y relee esas reservas.

```sql
DELETE TOP (@max) q
OUTPUT deleted.IDRESERVA INTO @tomadas
FROM GH_DESAYUNOS_COLA q
WHERE q.IDHOTEL = @idhotel AND q.SERIE = @serie;
```

---

## 3. De dónde sacamos las comidas por régimen

**Procedimiento:** `sp_gh_noches` · **Tablas del ICG:** `HRESERVASLIN` (una fila por habitación y noche) y `ARTICULOSREGIMENES` (qué comidas incluye cada régimen).

```sql
SELECT n.IDLINEA AS linea,
       CAST(n.DESDE AS DATE) AS fecha,
       n.CODREGIMEN AS cod_regimen,
       n.REGIMEN AS regimen,
       CAST(ISNULL(ar.DESAYUNO, 0) AS BIT) AS con_desayuno,
       CAST(ISNULL(ar.ALMUERZO, 0) AS BIT) AS con_almuerzo,
       CAST(ISNULL(ar.CENA, 0) AS BIT)     AS con_cena,
       ISNULL(n.PAX, 0)     AS adultos,
       ISNULL(n.PAXNEN, 0)  AS ninos,
       ISNULL(n.PAXBEBE, 0) AS bebes
FROM HRESERVASLIN n
LEFT JOIN ARTICULOSREGIMENES ar ON ar.CODARTICULO = n.CODREGIMEN
WHERE n.IDHOTEL = @idhotel AND n.SERIE = @serie AND n.IDRESERVA = @idreserva
  AND n.FECHAANULACION IS NULL
ORDER BY n.IDLINEA, n.DESDE;
```

Cómo se convierte en derechos (`app/Support/Derechos/CalculoDerechos.php`):

- **Qué cuenta como comida del régimen:** las marcas `DESAYUNO`, `ALMUERZO` y `CENA` de `ARTICULOSREGIMENES` para el régimen de esa noche (`HRESERVASLIN.CODREGIMEN`). Cada marca se asigna al **tipo de comida** del hotel (pantalla Tipos de comida) y a la **comida** cuyo artículo del ICG es el del régimen (pantalla Comidas, campo Artículo del ICG).
- **Cuándo vale:** la noche N da la **cena del día N** y el **desayuno del día N+1**; el **almuerzo del día N+1** solo si ese día no es el de salida. El día de entrada no hay desayuno de régimen; el de salida sí.
- **Cuántos:** uno por adulto y por niño de esa noche (`adultos + ninos`); los bebés solo si el hotel lo activa.
- **Se descartan:** noches anuladas (`FECHAANULACION`), la fila del día de salida (no es una noche), habitaciones anuladas o en no show y cabeceras anuladas o en no show.
- Un régimen con comida marcada pero **sin una comida del hotel enlazada** da 0 y se avisa en el tablero ("sin comida").
- El régimen que incluye desayuno se configura con `ICG_REGIMEN_DESAYUNO` (por defecto `DI`); `SA` es solo alojamiento.

---

## 4. De dónde sacamos las comidas por consumo adicional

**Procedimiento:** `sp_gh_adicionales` · **Tabla del ICG:** `HRESERVASCARGOS` (cargos de la reserva).

```sql
SELECT g.IDLINEA AS linea,
       CAST(g.DESDE AS DATE) AS fecha,
       g.CODARTICULO AS articulo,
       g.DESCRIPCION AS descripcion,
       g.UNIDADES AS unidades
FROM HRESERVASCARGOS g
JOIN (SELECT DISTINCT TRY_CAST(LTRIM(RTRIM(value)) AS INT) AS codigo
      FROM STRING_SPLIT(@articulos, ',')) a
  ON a.codigo = g.CODARTICULO
WHERE g.IDHOTEL = @idhotel AND g.SERIE = @serie AND g.IDRESERVA = @idreserva
  AND g.TIPOARTICULO = 'A'
ORDER BY g.IDLINEA, g.DESDE, g.IDLIN;
```

- `@articulos` son los **códigos de artículo del ICG de las comidas del hotel** (pantalla Comidas → Artículo del ICG). Así sirve también para reservas en `SA` que se cargan un desayuno extra.
- Solo cargos de tipo artículo (`TIPOARTICULO = 'A'`).
- Cómo se convierte en derechos (`CalculoDerechos::adicionales`): cada cargo da sus **unidades**; valen **desde el día del cargo hasta la salida** y **no se pierden** (a diferencia del régimen, que vale solo su día). Un cargo anterior a la entrada vale desde la entrada; uno posterior a la salida no vale. El tipo es el de la comida cuyo artículo es el del cargo.

---

## 5. Contacto y ocupantes

### 5.1 Contacto de la reserva

**Procedimiento:** `sp_gh_contacto` · **Tablas del ICG:** `HRESERVASCAB` y `HOCUPANTESRESERVA`.

```sql
SELECT r.IDRESERVA AS num_reserva,
       r.OCUPANTE AS titular,
       r.TELEFONO AS telefono_reserva,
       r.EMAIL AS correo_reserva,
       (SELECT TOP 1 o.TELEFONO FROM HOCUPANTESRESERVA o
         WHERE o.IDHOTEL = r.IDHOTEL AND o.SERIE = r.SERIE AND o.IDRESERVA = r.IDRESERVA
           AND LTRIM(RTRIM(ISNULL(o.TELEFONO, N''))) <> N''
         ORDER BY o.IDLINEA, o.ORDEN) AS telefono_ocupante,
       (SELECT TOP 1 o.EMAIL FROM HOCUPANTESRESERVA o
         WHERE o.IDHOTEL = r.IDHOTEL AND o.SERIE = r.SERIE AND o.IDRESERVA = r.IDRESERVA
           AND LTRIM(RTRIM(ISNULL(o.EMAIL, N''))) <> N''
         ORDER BY o.IDLINEA, o.ORDEN) AS correo_ocupante
FROM HRESERVASCAB r
WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie AND r.IDRESERVA = @idreserva;
```

- Trae **una sola fila** con el contacto de la cabecera (`TELEFONO` y `EMAIL` de `HRESERVASCAB`) y, como respaldo, el del **primer ocupante que tenga ese dato** (se ordena por habitación y por orden).
- Laravel elige, **por canal**, el primer dato válido: 1) el de la reserva, 2) el del ocupante, 3) lo que escriba recepción.
- El teléfono y el correo **no se guardan en claro** en la base propia: se leen del ICG al enviar y se enmascaran al registrar.

### 5.2 Ocupantes de cada habitación

**Procedimiento:** `sp_gh_ocupantes` · **Tabla del ICG:** `HOCUPANTESRESERVA`.

```sql
SELECT o.IDLINEA AS linea,
       o.ORDEN AS orden,
       o.NOMPERSONA AS nombre,
       CAST(ISNULL(o.ADULTO, 1) AS BIT) AS adulto,
       o.TELEFONO AS telefono,
       o.EMAIL AS correo
FROM HOCUPANTESRESERVA o
WHERE o.IDHOTEL = @idhotel AND o.SERIE = @serie AND o.IDRESERVA = @idreserva
ORDER BY o.IDLINEA, o.ORDEN;
```

- Una fila por persona: `IDLINEA` (a qué habitación pertenece), `ORDEN`, nombre (`NOMPERSONA`), si es adulto (`ADULTO`, por defecto sí) y su teléfono y correo.
- Se usa en el ticket por habitación (enviarlo al ocupante de esa habitación) y en la pantalla Buscar ticket (**Ocupantes**).

### 5.3 Escritura (la única hacia el ICG)

```sql
-- sp_gh_actualizar_contacto: cabecera de la reserva; un parámetro nulo no cambia el campo
UPDATE r SET TELEFONO = ISNULL(@telefono, r.TELEFONO), EMAIL = ISNULL(@correo, r.EMAIL)
FROM HRESERVASCAB r
WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie AND r.IDRESERVA = @idreserva;

-- sp_gh_actualizar_ocupante: un ocupante de una habitación
UPDATE o SET TELEFONO = ISNULL(@telefono, o.TELEFONO), EMAIL = ISNULL(@correo, o.EMAIL)
FROM HOCUPANTESRESERVA o
WHERE o.IDHOTEL = @idhotel AND o.SERIE = @serie AND o.IDRESERVA = @idreserva
  AND o.IDLINEA = @idlinea AND o.ORDEN = @orden;
```

Ambos devuelven el valor anterior (para la auditoría) y fallan con error 50001 / 50002 si la reserva o el ocupante no existen.

---

## 6. Tasa del dólar

**Procedimiento:** `sp_gh_tasa` · **Tabla del ICG:** `COTIZACIONES`.

```sql
SELECT TOP 1 CAST(t.FECHA AS DATE) AS fecha, CAST(t.COTIZACION AS DECIMAL(18, 8)) AS tasa
FROM COTIZACIONES t
WHERE t.CODMONEDA = @moneda
  AND t.FECHA < DATEADD(DAY, 1, CAST(@fecha AS DATETIME))
  AND t.COTIZACION > 0
ORDER BY t.FECHA DESC;
```

La del día pedido o, si todavía no está cargada, la última anterior. `@moneda` es el código del dólar (`ICG_MONEDA_DOLAR`, 2 en GHINN). La tasa **nunca se escribe a mano**. Se usa al entregar (costo en Bs) y en los cierres de pago.

---

## 7. Límite de carta blanca

**Procedimiento:** `sp_gh_campos_libres` · **Tabla del ICG:** `RESERVACAMPOSLIBRES`.

```sql
SELECT c.*
FROM RESERVACAMPOSLIBRES c
WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie AND c.IDRESERVA = @idreserva;
```

- Devuelve **todos** los campos personalizados de la reserva (una fila). El sistema usa el campo que se configura en la pantalla Hotel: el límite (por defecto `LIMITE_CARTA`, en USD) y la marca que identifica al huésped con carta blanca (por ejemplo `CARGOCOMTC = 'T'`).
- **El campo del límite lo crea nuestro script** `03_carta_blanca.sql`, que lo agrega a `RESERVACAMPOSLIBRES` y lo registra en `CAMPOSLIBRESCONFIG` (tabla 14) para que el ICG lo muestre en la ficha de la reserva:

```sql
-- Columna nueva (valor fijo 200 USD, también en las reservas que ya existen)
ALTER TABLE dbo.RESERVACAMPOSLIBRES
    ADD LIMITE_CARTA float NULL CONSTRAINT DF_RESERVACAMPOSLIBRES_LIMITE_CARTA DEFAULT (200) WITH VALUES;

-- Registro del campo para que el ICG lo muestre
INSERT INTO dbo.CAMPOSLIBRESCONFIG (TABLA, CAMPO, ETIQUETA, POSICION, TIPO, TAMANY, TIPOVALOR, VALORDEFECTO, OBLIGATORIO, AVISAR_VACIO)
SELECT 14, N'LIMITE_CARTA', N'Limite carta blanca (USD)', ISNULL(MAX(POSICION), 0) + 1, 1, 0, 1, N'200', 0, 0
FROM dbo.CAMPOSLIBRESCONFIG WHERE TABLA = 14;
```

- Se muestra al cajero junto con la información de la habitación (`InfoHabitacion`). Para deshacerlo: `98_retirar_carta_blanca.sql`.

---

## 8. Artículos (pantalla Comidas)

**Procedimiento:** `sp_gh_articulos` · **Tablas del ICG:** `ARTICULOS` y `ARTICULOSREGIMENES`.

```sql
SELECT TOP (30)
       a.CODARTICULO AS codigo,
       a.DESCRIPCION AS descripcion,
       CAST(CASE WHEN r.CODARTICULO IS NULL THEN 0 ELSE 1 END AS BIT) AS es_regimen,
       CAST(ISNULL(r.DESAYUNO, 0) AS BIT) AS con_desayuno,
       CAST(ISNULL(r.ALMUERZO, 0) AS BIT) AS con_almuerzo,
       CAST(ISNULL(r.CENA, 0) AS BIT)     AS con_cena
FROM ARTICULOS a
LEFT JOIN ARTICULOSREGIMENES r ON r.CODARTICULO = a.CODARTICULO
WHERE (@codigo IS NOT NULL AND a.CODARTICULO = @codigo)
   OR (@codigo IS NULL AND (CAST(a.CODARTICULO AS NVARCHAR(20)) LIKE @patron
       OR a.DESCRIPCION COLLATE Latin1_General_CI_AI LIKE @patron COLLATE Latin1_General_CI_AI))
ORDER BY CASE WHEN r.CODARTICULO IS NULL THEN 1 ELSE 0 END, a.DESCRIPCION, a.CODARTICULO;
```

Solo código y descripción: **no lee datos de huéspedes**. Permite elegir y comprobar el artículo del ICG de cada comida (un régimen sale marcado con las comidas que incluye).

---

## 9. Procesos programados que consultan el ICG

| Proceso | Frecuencia | Procedimientos |
|---|---|---|
| `icg:cola` | cada 10 segundos | `sp_gh_cola_tomar` y relectura (`sp_gh_reserva`, `sp_gh_noches`, `sp_gh_adicionales`) |
| `icg:sincronizar` | cada 2 minutos | `sp_gh_modificadas` y relectura de cada reserva |
| `tarjetas:vencer` | cada 15 minutos | ninguno: vence los tickets terminados con lo ya guardado (la anulación y los cambios de reserva los hace la relectura de arriba) |
| `envios:procesar` | cada minuto | (no consulta el ICG; reintenta envíos) |

Si el ICG no responde, la reserva queda pendiente y se reintenta en la vuelta siguiente; el cajero usa la última foto guardada.

## 10. Tablas del ICG que se tocan (resumen)

| Tabla | Para qué | Operación |
|---|---|---|
| `HRESERVASCAB` | Cabecera: fechas, estado, titular, contacto | lee; escribe teléfono y correo |
| `HRESERVAS` | Habitaciones: estado, régimen, pax, horas de check-in/out | lee |
| `HRESERVASLIN` | Noches de cada habitación (régimen, pax por noche) | lee |
| `HRESERVASCARGOS` | Cargos de comidas adicionales | lee |
| `HOCUPANTESRESERVA` | Ocupantes y su contacto | lee; escribe teléfono y correo |
| `ARTICULOSREGIMENES` | Comidas que incluye cada régimen | lee |
| `ARTICULOS` | Descripción de los artículos | lee |
| `COTIZACIONES` | Tasa del dólar | lee |
| `RESERVACAMPOSLIBRES` / `CAMPOSLIBRESCONFIG` | Límite de carta blanca | lee; el campo lo crea el script 03 |
| `GH_DESAYUNOS_COLA` | Cola de avisos de cambios | la llena el disparador; el sistema la vacía |
