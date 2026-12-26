# Manual del Administrativo de restaurante

Menú: **Tablero** · **Contingencia** · **Correcciones** · **Cierres pagados**. Solo ves **tu** restaurante.

## 1. Tablero

Semana de lunes a domingo, con cifras en vivo y en USD. Se cambia de semana con el selector.
- **Por tipo de ticket:** desayunos y costo de habitación, cortesía, contingencia y personal interno.
- **Por día:** entregas y costo de cada día.
- **Imprimir (PDF)** saca el tablero.

El costo es lo que el hotel le paga al restaurante por cada comida.

### Proyección de comidas

Más abajo en el Tablero, para que el restaurante se prepare. Por defecto va de **hoy a 7 días**; puedes cambiar **Desde** y **Hasta** (como máximo 15 días desde hoy) y pulsar **Consultar**. Es una lista paginada con una fila por día y comida:

| Columna | Qué quiere decir |
|---|---|
| **Por régimen · En casa** | Desayunos incluidos en la habitación de huéspedes que **ya hicieron check-in** |
| **Por régimen · Por llegar** | Desayunos incluidos en reservas **futuras**: es una previsión, puede cambiar o no presentarse |
| **Adicionales · En casa** | Comidas que huéspedes ya alojados compraron aparte. Se pueden retirar **cualquier día** hasta su salida, por eso **no se suman entre días**: es un máximo posible |
| **Adicionales · Por llegar** | Lo mismo, de reservas que aún no llegan |

Solo son cantidades: nunca se ve una reserva ni un nombre. Cambia si la reserva cambia en el ICG.

## 2. Contingencia (cuando el sistema no funcionó)

1. **Antes:** **Descargar planilla (PDF)** e imprimir algunas para tener en la caja.
2. **Durante la caída:** el cajero anota en papel fecha, hora, código del ticket, la letra de la comida (está en la planilla, con su horario) y la cantidad de cada entrega.
3. **Después, dentro de las 48 horas:** en **Cargar la planilla**, escribe una fila por cada línea del papel, con su **Comida**, y pulsa **Cargar planilla**. Las filas vacías no cuentan.

Cada línea se valida por separado, y **Resultado de la carga** dice cuáles entraron y cuáles no. Una línea se rechaza, por ejemplo, si:
- pasaron más de 48 horas;
- la hora está fuera del horario de esa comida;
- el ticket no existe o no tenía esa comida ese día;
- ese día ya está pagado.

Las líneas cargadas quedan **por aprobar** por el administrador del hotel. **Lo que no se aprueba no se paga.** Abajo ves tus **Líneas cargadas** con su estado y las **Líneas rechazadas** con su motivo.

## 3. Correcciones (entregas hechas por error)

Si el cajero marcó una comida de más o la equivocada, **Correcciones** muestra las entregas de tu restaurante de las **últimas 48 horas**. En cada una:
- **Anular (no se entregó):** ya no se cobra y la comida vuelve a quedar disponible para el huésped.
- **Cambiar a …:** solo salen las comidas que el ticket todavía tenía ese día (por ejemplo, "Cambiar a Cena (Cena PC)"). El costo pasa a ser el de esa comida.
- El **motivo** es obligatorio.

No necesita aprobación del hotel, pero queda en la Auditoría y el hotel lo ve en sus Indicadores ("Correcciones de la semana"). No se corrige lo de un día ya pagado ni lo de otro restaurante. Abajo ves las **Correcciones hechas**.

## 4. Cierres pagados

Cada vez que el hotel te paga unos días, sale aquí un **cierre** con:
- días, desayunos, total USD, tasa acordada y total en Bs;
- **Descargar PDF**, el reporte del pago.

Si el hotel tiene tu correo en la ficha del restaurante, también te llega por correo.

Si el gerente **revierte** un cierre, esos días vuelven a quedar abiertos y te llega un correo de corrección.
