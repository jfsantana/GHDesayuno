# Reporte: dónde están los desayunos en el ICG (réplica `GESTION_RECREO`)

- **Fecha:** 2026-12-17.
- **Fuente:** réplica local del respaldo del 2026-12-14.
- **Qué se revisó:** solo estructura de tablas, disparadores del ICG y conteos agregados. Ningún nombre, teléfono, correo ni número de reserva.
- **Para qué:** confirmar con Jesús, y con el personal del ICG si hace falta, que apuntamos a las tablas y campos correctos para la v0.1.

## 1. La "tabla de cocina" es `HRESERVASLIN`

No existe una tabla llamada *cocina*. Los cuatro disparadores de cocina del ICG (`HRESERVASLIN_COCINA` y `HRESERVASCARGOS_ADD/UPDATE/DELETECOCINA`) escriben todos en **`HRESERVASLIN`**.

**Qué es una fila:** una habitación de la reserva en un día. Se identifica por `IDHOTEL, SERIE, IDRESERVA, IDLINEA, IDPERIODO`, con la fecha en `DESDE`. Comprobado: nunca hay dos filas para la misma habitación y día.

| Campo | Qué es |
|---|---|
| `IDLINEA` | La habitación de la reserva (la misma `IDLINEA` de `HRESERVAS`) |
| `DESDE` | El día |
| `CODREGIMEN` | Régimen del día: `1` = S A (solo alojamiento), `2660` = Desayuno Inc (DI) |
| `PAX`, `PAXNEN`, `PAXBEBE` | Personas de la habitación ese día |
| **`PAXDESAYUNO`, `PAXDESAYUNONEN`, `PAXDESAYUNOBEBE`** | **Desayunos de cocina de ese día: adultos, niños y bebés** |
| `PAXDESAYUNODEFECTO` | Los desayunos que da el régimen, antes de los extras |
| `FECHAANULACION` | Si tiene valor, la habitación está anulada |

**Lo importante:** `PAXDESAYUNO` ya **suma el régimen y los extras de cocina**. Cuando recepción agrega un extra de desayuno marcado "afecta cocina", el disparador del ICG le suma las unidades a esta tabla. Es la tabla que centraliza "cuántos desayunos tiene esta habitación cada día".

### Comportamiento observado en 2026 (régimen DI, habitaciones no anuladas)

| Día de la estadía | Filas | Pax | Desayunos (`PAXDESAYUNO + NEN`) |
|---|---|---|---|
| Primer día (día del check-in) | 70 | 146 | **146** |
| Días del medio | 65 | 109 | 109 |
| Último día (día del check-out) | 70 | 146 | **0** |

Las reservas S A tienen siempre 0 desayunos de cocina en 2026.

Hay una fila por cada día **incluido el de salida**: 3 noches dan 4 filas.

> ⚠️ **Por confirmar (pregunta G1):** el ICG pone el desayuno en la fila del **día del check-in** y 0 en la del **día de salida**. Tu regla dice lo contrario: el día del check-in no desayuna y el de salida sí.
> - **Lectura probable:** el ICG anota el desayuno en la fila de la **noche** y se sirve **a la mañana siguiente**. Así, la fila del 23 (noche del 23) es el desayuno del 24, y la del 25 es el del 26, día de salida. Con esa lectura, tu regla y el ICG coinciden: se corre todo un día.
> - **Lo que no encaja:** el disparador de extras dice, en su comentario, que "el desayuno siempre se aplica el día siguiente" y suma el extra a la fila del día siguiente. Hay que confirmar con el personal del ICG cómo se interpreta la fecha.

## 2. Consumos adicionales de desayuno: `HRESERVASCARGOS`

Son los cargos a la habitación. Cada fila tiene `IDRESERVA`, `IDLINEA` (la habitación), `DESDE` (fecha), `TIPOARTICULO`, `CODARTICULO`, `DESCRIPCION`, `UNIDADES`, `AFECTACOCINA` y datos del ocupante (`ORDENOCUPANTE`, `IDOCUPANTE`).

| Tipo | Significado | Filas |
|---|---|---|
| `R` | Régimen de la noche (`1` S A o `2660` DI) | 125.517 |
| `H` | Habitación | 132.037 |
| `A` | Artículos y consumos | 65.006 |

**Artículos de desayuno que se cargan como consumo** (`TIPOARTICULO = A`):

| `CODARTICULO` | Descripción | Filas | Unidades | Último uso |
|---|---|---|---|---|
| 1712 | DESAYUNO AMERICANO | 28.467 | 46.599 | 2025-11-24 |
| 2173 | DESAYUNO | 18.977 | 28.789 | 2027-02-04 |
| 1711 | DESAYUNO CRIOLLO | 8.692 | 15.071 | 2025-09-08 |
| 2174 | DESAYUNO CONVENIO | 1.244 | 1.759 | 2025-12-20 |
| 2529 | DESAYUNO EXPRESS | 49 | 74 | 2026-12-13 |

Existen además en `ARTICULOS`, sin cargos recientes: 748 DESAYUNO INC.X, 1237 TICKETS PARA DESAYUNO HUESPED, 1930 DESAYUNO ANDREAS CAFE, 1713/1714 COSTO DESAYUNO.

> ⚠️ **Hallazgos para confirmar (G2 y G3):**
> - **Ningún cargo de desayuno está marcado `AFECTACOCINA = 1`**. Hoy los adicionales **no pasan** a `HRESERVASLIN`: hay que leerlos de `HRESERVASCARGOS` y sumarlos.
> - Los cargos de desayuno tienen siempre la habitación (`IDLINEA`), pero **nunca el ocupante** (`ORDENOCUPANTE` vacío). Se pueden asociar a la habitación, no a una persona.
> - **Cuáles artículos cuentan como desayuno:** ¿2173 y 2529, que se usan hoy? ¿También 1712, 1711 y 2174, que tienen historia? Propongo una lista configurable en el sistema.
> - **El "invitado a un tercero"** se ve como un cargo de desayuno más en la habitación; no hay un campo que lo distinga.

## 3. Ocupantes y su contacto: `HOCUPANTESRESERVA`

- Una fila por ocupante de cada habitación: `IDRESERVA, IDLINEA, ORDEN`.
- **`NOMPERSONA`** es el campo "persona" que ves en el ICG. También tiene `NOMBRE1`, `APELLIDO1` y `APELLIDO2`.
- Contacto: **`EMAIL`** y **`TELEFONO`**, además de `NIF20` (documento) y `ADULTO`.
- El contacto de la reserva sigue en `HRESERVASCAB` (`TELEFONO`, `EMAIL`).

> ⚠️ **Permiso nuevo en el ICG (G4):** para que recepción corrija el teléfono y el correo **del ocupante**, la firma del ICG necesita `UPDATE` sobre `HOCUPANTESRESERVA (TELEFONO, EMAIL)`. Hoy solo tiene `UPDATE` sobre la cabecera de la reserva. Hay que pedirle esa aprobación al cliente, como se hizo el 2026-12-15.

## 4. Campos libres de la reserva (para la carta blanca): `RESERVACAMPOSLIBRES`

- Una fila por reserva (44.422 filas), con `IDHOTEL, SERIE, IDRESERVA`.
- Ya existen campos configurados en `CAMPOSLIBRESCONFIG` (tabla 14). Son marcas T/F con la etiqueta del ICG:

| Campo | Etiqueta en el ICG | Reservas con T |
|---|---|---|
| `CARGOHABTC` | Habitación / Room | 15 |
| `CARGOCOMTC` | Comida / Food | 1 |
| `CARGOLICTC` | Licor / Beer | 0 |
| `CARGOTEINC` | Teléf. internacional | 3 |
| `CARGOLAVTC`, `CARGOTINTC`, `CARGOTELTC`, `CARGOTENTC`, `CARGOTECTC` | Lavandería, tintorería, teléfonos | — |

- También: `CODIGO_CONVENIO`, `INFO_GRUPO`, `INFO_EVENTOS_OTROS`, `CODIGO_PROMOCIONES`, `CODIGO_RESERVA` y `TASA_DL` (cotización del día).

> ⚠️ **Por confirmar (G5):** estas marcas parecen indicar qué cargos asume la empresa, que es justo lo que se pide para la carta blanca. ¿La carta blanca se basa en estos campos (por ejemplo `CARGOCOMTC = T` = comida autorizada) o el hotel creará campos nuevos, como "carta blanca" y "límite en USD"? El sistema quedará con los nombres de campo configurables.

## 5. Cómo enterarnos de los cambios (automático)

- **`HRESERVASCAB.MODIFICADO`:** el ICG ya tiene disparadores que actualizan esta fecha cada vez que cambia algo de la reserva. Eso incluye `HRESERVAS`, `HRESERVASLIN`, `HRESERVASCARGOS` y `HOCUPANTESRESERVA`. Todas las reservas la tienen; la última es del 2026-12-15 14:43.
- **`REGISTROAUDITORIA`:** es la auditoría del punto de venta (tickets, cajas y artículos, con 242.149 filas). No registra las reservas. Probablemente sea la tabla que mencionó el personal del ICG, pero para los desayunos **la fuente correcta es `MODIFICADO`**.

**Propuesta (G6), en dos vías que no chocan:**
1. **Revisión periódica (respaldo):** cada pocos minutos, un procedimiento firmado devuelve las reservas con `MODIFICADO` posterior a la última revisión. El sistema relee esas habitaciones. No toca el ICG.
2. **Aviso inmediato (opcional):** un disparador nuestro en la base puente o sobre `HRESERVASCAB` avisa a la API del sistema con un token.
   - Agregar un disparador a una tabla del ICG **es modificar el ICG** y necesita aprobación del cliente.
   - Desde SQL Server, llamar a una API REST requiere habilitar `OLE Automation` o un componente CLR: es una decisión de seguridad del servidor del ICG.

**Para que no choquen:** las dos vías hacen lo mismo, "releer la habitación X", y el sistema la procesa con un candado por habitación. Si llegan juntas, la segunda espera unos segundos y encuentra todo al día. No hay deadlock: el ICG solo se **lee** y el candado está en nuestra base, no en la del ICG.
