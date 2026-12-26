# Propuesta · Fase 4.8 · Comidas por tipo con horario, corrección de consumos y preparación para QAS

- **Rama:** `v0.1`.
- **Fecha:** 2026-12-18.
- **Origen:** Jesús tiene asignado un servidor **QAS** (ICG, SQL Server y Wampserver). Quiere cerrar los pendientes de desarrollo antes de pasar. El principal: **horarios por tipo de comida y su consumo en la caja**.
- **Estado:** aceptada por Jesús el 2026-12-18 ("Acepto tus recomendaciones, empieza por la Parte B"). Cerrada el 2026-12-18 sin prueba en pantalla, por pedido de Jesús ("Ciérrala sin probar").
- **Respuestas a §6 (2026-12-18):**
  1. **Corrección del lado del restaurante.** Lo cargado lo corrige el administrativo del restaurante en la aplicación: puede **disminuir** la entrega (anular toda o parte) y **cambiarla a la comida correcta** si el cajero marcó otra. Es su responsabilidad y no necesita aprobación del hotel. El límite es lo que el ICG le dio al huésped: solo se cambia a una comida que el ticket tenía disponible ese día.
  2. La anulación no necesita aprobación del hotel. Queda en la Auditoría y en el tablero del hotel.
  3. **El día de salida solo da desayuno.** La noche N da la cena del día N y el desayuno del día N+1; el almuerzo del día N+1 solo si ese día no es el de salida.
  4. Se quita el tipo `OTRO`.
  5. Los textos generales dicen "comidas"; el sistema sigue llamándose "Desayunos GH".
  6. Todo en la 4.8, primero la Parte B.
- **Cambio pedido por Jesús durante la Parte A (2026-12-18):** los horarios no van en Admin → Hotel sino en los **tipos de comida**, y los tipos **se pueden crear** ("si, hazlo con tipos de comida con horario"). Se confirma además que lo mínimo de cada comida es el número de ocupantes de la habitación, y que lo que el huésped quiera de más debe estar en el ticket (cargado en el ICG). §3.1 queda así.

## 1. Lo que pediste (2026-12-18)

**Alcance de almuerzos y cenas:** dejarlos listos. Salen del régimen del ICG (casillas `ALMUERZO` y `CENA` de `ARTICULOSREGIMENES`) y de los consumos cargados. Si el hotel no los usa, no aparecen.

**Consumo de cada comida:**
- Cada comida se consume por separado, y en cada consumo se presenta el ticket.
- El cajero ve lo disponible y le pregunta al huésped qué va a consumir.
- El horario le dice al cajero qué se puede consumir en ese momento.
- Si el huésped consume varias comidas de un mismo tipo, es decisión suya, siempre que estén cargadas en el ICG.

**Qué día corresponde cada comida del régimen:**
- El check-in es a la 1 p. m., así que ese día solo alcanza la **cena**.
- El **desayuno y el almuerzo** son del día siguiente.
- Para tener más de una comida de un tipo, hay que cargarla antes en el ICG, y así se actualiza el ticket.

**Horarios que se cruzan:** la caja muestra **todas las comidas disponibles en ese horario** y el cajero le pregunta al huésped.

**Nuevo:** el **administrativo del restaurante** debe poder **corregir un consumo que el cajero registró por error**.

## 2. Cómo está hoy

| Qué | Hoy |
|---|---|
| Horario | Uno solo, del desayuno, en Admin → Hotel (06:30 a 10:30) |
| Tipo de comida | Ya existe en cada comida (`DESAYUNO`, `ALMUERZO`, `CENA`, `OTRO`), pero no se usa para nada. Las 2 comidas de desarrollo son de desayuno |
| Qué lee del ICG | Solo si el régimen incluye desayuno (`con_desayuno`). En la réplica solo hay `1` S A y `2660` Desayuno Inc |
| Derechos | Por habitación y día, sin tipo: régimen de la noche N, válido el día N+1; adicional, del día del cargo a la salida |
| Caja | Un número: "Le tocan hoy / Quedan hoy". Primero el régimen y después el adicional |
| Un consumo mal registrado | No se puede corregir |

## 3. Propuesta · Parte A · Comidas por tipo

### 3.1 Horario por tipo (cambiado: pantalla Admin → Tipos de comida)
**Hecho así:** tabla `tipos_comida`, con la pantalla Admin → Tipos de comida. Cada tipo tiene nombre, singular/plural, letra de la planilla, horario, orden, activo y la marca del régimen del ICG que lo da (desayuno, almuerzo, cena o ninguna). Vienen Desayuno (activo, con el horario que tenía el hotel), Almuerzo y Cena (inactivos). El hotel puede crear otros (por ejemplo, Merienda): sin marca del régimen, solo llegan por artículos de consumo. Admin → Hotel ya no tiene horarios. Un tipo inactivo no se vende ni se da. Un tipo que nunca se usó (sin comidas de ninguna versión, sin derechos de desayuno por habitación y sin contingencias) se puede eliminar; si tiene algún registro, solo se desactiva. El desayuno no se elimina (2026-12-21).

Lo propuesto originalmente era Admin → Hotel, en la sección "Horario de las comidas", con un horario por tipo:

| Tipo | Inicio | Cierre | Ejemplo |
|---|---|---|---|
| Desayuno | obligatorio | obligatorio | 06:30 a 10:30 (el que existe hoy) |
| Almuerzo | opcional | opcional | 12:00 a 15:00 |
| Cena | opcional | opcional | 19:00 a 22:00 |

- **Los horarios se pueden cruzar.**
- Si un tipo **no tiene horario**, no se puede crear una comida de ese tipo.
- El horario es el mismo todos los días.

### 3.2 Comidas y artículo del ICG
- **Consumo:** se mantiene la regla de la 4.7, un artículo en una sola comida. El tipo lo dice la comida (por ejemplo `1969 CENAS` va en una comida de tipo Cena).
- **Régimen:** el mismo artículo puede estar en **una comida por cada tipo que incluya**. Por ejemplo, una pensión completa da tres comidas (Desayuno PC, Almuerzo PC y Cena PC), cada una con su precio y su costo.
  - Al guardar se comprueba en el ICG que el régimen incluya ese tipo. Por ejemplo, `2660` solo puede ir en una comida de Desayuno.
- El buscador de artículos muestra lo que incluye cada régimen: "2660 · Desayuno Inc (régimen: desayuno)".

### 3.3 Qué le toca a cada habitación (derechos)

| Origen | Desayuno | Almuerzo | Cena |
|---|---|---|---|
| **Régimen de la noche N** (personas de esa noche) | día N+1 | día N+1 | **día N** |
| **Consumo cargado en el ICG** | del día del cargo a la salida | igual | igual |

**Ejemplo:** una pensión completa con check-in el lunes y salida el miércoles (2 noches):
- **Lunes:** cena.
- **Martes:** desayuno, almuerzo y cena.
- **Miércoles:** solo desayuno (respuesta 3: el día de salida no da almuerzo).

Otras reglas:
- La cena del día del check-in solo se puede consumir con el check-in hecho, como hoy.
- Lo del régimen no se acumula: la comida que no se tomó en su día se pierde.
- El adicional no se pierde hasta la salida.
- **Sin comida creada para un régimen o consumo, no hay derecho ni ticket**, como en la 4.7. La alerta del tablero dirá el tipo que falta.

### 3.4 Ticket
- Sigue siendo **un ticket por habitación**, con una línea por comida.
- El impreso y la página del huésped muestran **por día y por tipo** lo incluido y los adicionales.
- El mensaje al huésped lleva el horario de cada tipo que tiene.

### 3.5 Caja
Al leer el ticket, la caja muestra **las comidas de todos los tipos que están en su horario en ese momento**, cada una con:
- **le tocan hoy**, **entregados hoy** y **quedan hoy**;
- su **selector de cantidad**.

El cajero le pregunta al huésped y entrega lo que pida, de uno o varios tipos a la vez.
- Dentro de cada tipo se gasta **primero el régimen y después el adicional**.
- Los tipos fuera de horario se ven en gris ("Cena: de 19:00 a 22:00") y no se pueden entregar.
- El rechazo "Fuera de horario" solo sale si **ningún** tipo del ticket está en horario.
- La confirmación dice todo lo entregado, por ejemplo "Entregado: 2 × Almuerzo PC, 1 × Cena adicional".

### 3.6 Corrección de consumos (administrativo del restaurante)
Nueva opción **Correcciones** en su menú. Busca las entregas de **su** restaurante por día, código del ticket o habitación, y permite:
- **Anular la entrega** completa o **parte** de ella, con un motivo obligatorio.
- La entrega **no se borra**: queda "Anulada" con quién, cuándo y por qué, y sale en la Auditoría y en el tablero del hotel ("Correcciones de la semana").
- Deja de pagarse.

Límites:
- Solo dentro de las **48 horas** y si el **día no está pagado**.
- Lo anulado **vuelve al ticket**: si es del régimen, solo sirve si su día y su horario siguen abiertos; si es adicional, sirve hasta la salida.
- Si el cajero eligió la comida equivocada, se anula y el cajero vuelve a entregar la correcta (ver la duda 1).

### 3.7 Contingencia y tickets manuales
- **Planilla de contingencia:** se agrega la columna **Comida** (D, A o C). La validación usa el horario de ese tipo.
- **Ticket manual:** se elige la **comida** (cortesía de almuerzo, por ejemplo). Por defecto, desayuno.

### 3.8 Tableros y cierre de pago
- Los tableros separan **por tipo de comida**.
- El cierre de pago ya paga cada comida a su costo, así que no cambia. El PDF agrega la columna del tipo.

### 3.9 ICG (solo lectura, firmado como siempre)
- `sp_gh_noches` y `sp_gh_articulos` devuelven además `con_almuerzo` y `con_cena`.
- Hay que reinstalar `01_procedimientos.sql` y `02_firma.sql` en la réplica y en QAS.

## 4. Propuesta · Parte B · Preparación para QAS
1. **Versión al pie del portal (P3.4-06):** "Desayunos GH · v0.1-fase-4.8". Sale de la etiqueta de git al armar el paquete (archivo `VERSION`), así el servidor no necesita git.
2. **El aviso del ICG distingue los casos:**
   - "El ICG no responde" cuando no hay conexión;
   - "Falta instalar el procedimiento X en el ICG" cuando falta un procedimiento.
3. **`ESTADO-Y-SIGUIENTE-PASO.md` al día:** la v0.1 completa, las fases 4.1 a 4.8 y el número de pruebas.
4. **`MIGRACION-PRODUCCION.md` al día:**
   - quitar lo de la V0 ("emitir tarjeta", `ICG_REGIMEN_DESAYUNO`, "Guardar en ICG");
   - una **parte nueva para instalar en QAS**, con la lista y el orden de los pasos;
   - las comidas por tipo con su horario.
5. **Manuales por rol (`docs/manuales`):** al día con los tipos de comida y las correcciones.

## 5. Cambios previstos

| Área | Cambio |
|---|---|
| Base | Tabla `horarios_comida` (hotel, tipo, inicio, cierre) con el horario actual del desayuno. `derechos.tipo`. `consumos`: estado anulado, quién, cuándo, motivo y cantidad anulada. Índice único del artículo por (hotel, artículo, tipo); el request impide que un consumo esté en dos comidas |
| ICG | `con_almuerzo` y `con_cena` en dos procedimientos |
| Derechos | Cálculo por tipo con la regla de §3.3 |
| Caja | Varias comidas por lectura (§3.5) |
| Restaurante | Pantalla de Correcciones (§3.6) |
| Admin | Horarios por tipo; validación régimen/tipo en Comidas |
| Otros | Ticket, página del huésped, mensaje, contingencia, tickets manuales, tableros y PDF |
| Parte B | Versión, aviso del ICG, documentos y manuales |

Pruebas: las existentes se adaptan y se agrega una carpeta `Fase4_8` con los casos P4.8-xx. Los resultados van a `pruebas/fase-4.8/`.

## 6. Dudas (respóndelas antes de empezar)

1. **Comida equivocada fuera de horario.** El cajero registró una cena en vez de un almuerzo y ya cerró el almuerzo. ¿Qué hace el administrativo?
   - **Recomiendo:** solo **anular**. Si se anula fuera de horario, el almuerzo se pierde, y si el huésped lo reclama se le da una cortesía.
   - Alternativa: permitirle registrar la correcta, pero quedaría **por aprobar** por el administrador del hotel, como la contingencia.
2. **¿La anulación necesita aprobación del hotel?**
   - **Recomiendo que no:** baja lo que se le paga al restaurante. Queda en la Auditoría y en el tablero del hotel.
3. **Día de salida:** según tu regla, la última noche da **desayuno y almuerzo** del día de salida, aunque el check-out sea antes del almuerzo. ¿Correcto, o el día de salida solo da desayuno?
4. **Tipo `OTRO`:** ninguna comida lo usa. **Recomiendo quitarlo** y dejar solo Desayuno, Almuerzo y Cena. Se agrega cuando haga falta, con su horario.
5. **Textos:** el sistema dice "desayuno" en todas partes ("Entregar desayunos", "Mi tarjeta de desayuno"…).
   - **Recomiendo** que los textos generales digan "comidas" ("Entregar comidas", "Mi ticket de comidas") y que el nombre del sistema siga siendo "Desayunos GH".
   - ¿O el nombre también cambia?
6. **Tamaño:** la Parte A es grande (toca derechos, caja, ticket, contingencia y tableros).
   - **Recomiendo hacer las dos partes en la 4.8**, como acordamos, pero empezando por la **Parte B**, que es corta. Así la guía de QAS queda lista primero.
   - Si lo prefieres, la Parte B puede ser una fase 4.9 aparte.
