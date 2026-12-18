# Propuesta Fase 4.4 · Tickets manuales

- **Reglas:** `docs/V0.1-ALCANCE.md` R24 a R29.
- **Rama:** `v0.1`.
- **Base:**
  - el ticket por habitación de la 4.3: código de 6 caracteres, QR, envío con reintentos y desvío, impreso de 80 mm, página del huésped y anulación;
  - el cupo diario en caja (`CupoHabitacion`).
- **Qué entrega:**
  - recepción y gerente crean tickets de cortesía, de contingencia y de personal interno, para beneficiarios que se guardan para reusarlos;
  - la caja los entrega con su propio cupo;
  - salen aparte en los tableros, por tipo;
  - el de contingencia se concilia con la habitación cuando el ICG vuelve.
- **Qué no entrega todavía:**
  - búsqueda por habitación, ocupantes y carta blanca en caja: 4.5;
  - cierre de pago y reportes en PDF por tipo: 4.6.

## 1. Tipos y quién los crea (R24)

| Tipo | Recepción | Gerente | Para qué |
|---|---|---|---|
| Cortesía | Sí | Sí | Un invitado del hotel, alojado o no |
| Contingencia | Sí | — | El ICG no responde y un huésped con check-in no tiene su ticket |
| Personal interno | — | Sí | Un trabajador del hotel |

- Un rol que no puede crear un tipo no lo ve en la pantalla, y si lo intenta recibe 403.
- El administrador del sistema, el financiero, el cajero y el restaurante no crean tickets manuales.

## 2. Datos del ticket (R25, R27)
- **Beneficiario** (obligatorio): se elige de la lista o se crea en el momento.
- **Tipo.**
- **Cantidad:** **por día** (N cada día de la vigencia) o **total** (N para toda la vigencia, en los días que quiera).
- **Vigencia:** desde y hasta. El desde puede ser hoy o un día futuro, nunca pasado.
- **Habitación:** opcional en cortesía y personal interno, y **obligatoria en contingencia** (la necesita la conciliación).
- **Número de reserva:** opcional, solo en contingencia. Si recepción lo conoce, la conciliación es directa.
- **Observación:** texto libre, obligatoria en cortesía y en contingencia, para que el gerente entienda el porqué al revisar.
- **Siempre queda registrado** quién lo creó, con fecha y hora, en el ticket y en la auditoría.
- **Comida:** la de desayuno de Admin → Comidas, con su precio y costo. Al restaurante se le paga igual que un desayuno normal (R28).

## 3. Beneficiarios (R25)
- Tabla propia con: nombre, tipo (**trabajador** o **externo**), documento (opcional, para distinguir homónimos), correo y teléfono (opcionales), y si está activo.
- El correo y el teléfono se guardan **cifrados** y se muestran **enmascarados**, como el destino de los envíos.
- **Reutilizar:** al crear un ticket se busca al beneficiario por nombre o documento. Si no existe, se crea ahí mismo.
- **Quién los administra:** recepción y gerente los crean y corrigen. Nadie los borra; se desactivan, para no perder la historia.
- Los trabajadores solo se pueden elegir en tickets de personal interno, y los externos en los demás.

## 4. Entrega al beneficiario (R26)
- El que crea el ticket decide en el momento: **correo**, **WhatsApp**, **impreso**, o varios.
- Correo y WhatsApp usan el contacto del beneficiario, o uno escrito en el momento. El escrito se puede guardar en su ficha.
- Mismo mensaje que el ticket por habitación, saludando al beneficiario. Mismos reintentos, desvío fuera de producción y cifrado del destino mientras está pendiente.
- El impreso de 80 mm lleva el tipo, el código, el QR, la vigencia y los desayunos (ver la pregunta 4).
- Desde Buscar ticket se puede reenviar e imprimir otra vez.

## 5. Uso en caja
- El cajero lee el QR o el código como siempre. La caja muestra el tipo ("Cortesía", "Contingencia", "Personal interno") y el beneficiario.
- **Cupo:**
  - **Por día:** N cada día de la vigencia; lo no usado en el día no se acumula, igual que el régimen.
  - **Total:** lo que le quede, en cualquier día de la vigencia.
- Mismos rechazos que hoy:
  - anulado, vencido o en anulación;
  - fuera de horario;
  - agotado;
  - "Hoy no le corresponde", si todavía no empieza la vigencia.
- La contingencia en planilla del restaurante (R23) acepta también estos códigos, con las mismas reglas de cupo.
- **Vence solo:** el proceso de cada 15 minutos lo vence pasado el cierre del desayuno del último día de vigencia, con lo no consumido registrado.

## 6. Buscar y anular
- **Buscar ticket** (recepción y administrador) encuentra también los manuales:
  - por **código**;
  - por **habitación**, si la tienen;
  - por **beneficiario**, con un criterio nuevo.
- Se muestran el tipo, el beneficiario, quién lo creó y cuándo.
- **Anulación:** igual que los demás. Se solicita con motivo y la aprueba el administrador (ver la pregunta 3).
- El gerente tiene su pantalla "Tickets manuales": crea, lista los suyos y los del hotel con filtros por tipo, beneficiario y fechas, y pide anular.

## 7. Contingencia y conciliación (R29)
- **Cuándo se usa:**
  - el ICG no responde y un huésped que ya hizo check-in no tiene su ticket;
  - si el ICG responde, la pantalla avisa que el ticket por habitación ya existe o va a nacer solo, y no deja crear el de contingencia para esa habitación.
- **Cuando el ICG vuelve:** en cada relectura, si nace (o ya existe) el ticket automático de una habitación que tiene un ticket de contingencia activo, ese ticket queda **"por conciliar"**.
  - Sale un aviso en Buscar ticket, en el panel de recepción y en las alertas del tablero.
- **Conciliar** (recepción, un botón sobre el aviso):
  - el ticket de contingencia se cierra como **conciliado** y deja de servir en caja;
  - sus entregas **se suman al cupo de ese día de la habitación**, para que el huésped no retire dos veces lo mismo (pregunta 1);
  - el huésped sigue con su ticket automático;
  - queda en la auditoría quién concilió.
- **Si recepción no concilia,** el sistema lo hace solo al terminar ese día, para que nunca haya dos tickets vivos para la misma habitación el día siguiente (pregunta 2).
- **Si el ICG no trae ticket para esa habitación** (por ejemplo, era S A sin desayunos): la contingencia sigue hasta su vigencia y el aviso dice "La habitación no tiene desayunos en el ICG". Recepción decide si la anula.

## 8. Reportes y tableros (R28)
- Cada entrega guarda el **tipo de ticket**: habitación, cortesía, contingencia o personal interno.
- **Indicadores del hotel y del restaurante:** una tabla nueva "Por tipo de ticket" con desayunos, costo y precio en USD de cada tipo. El total a pagar no cambia, porque se paga igual.
- El detalle de cortesías y personal interno muestra el beneficiario, quién lo creó y la observación (solo gerente, financiero y administrador).
- Los reportes en PDF por tipo y el cierre de pago son de la 4.6.

## 9. Datos (resumen técnico)
- **Tabla `beneficiarios`:** nombre, tipo, documento, correo y teléfono cifrados, activo, quién lo creó.
- **Columnas nuevas en `tarjetas`:**
  - `tipo`: HABITACION, CORTESIA, CONTINGENCIA o INTERNO;
  - `beneficiario_id`, `modo_cantidad` (POR_DIA o TOTAL) y `cantidad`;
  - `observacion` y `num_reserva_declarada`;
  - `conciliada_con_id` y `conciliada_en`.
- **`reserva_ref_id` pasa a ser opcional:** los tickets manuales no tienen reserva del ICG. Se llena al conciliar.
- **Estado nuevo `CONCILIADA`** y origen nuevo `MANUAL`.
- La regla "un solo ticket activo por habitación" sigue solo para los tickets de habitación. Los manuales no la ocupan.
- Migración con su `down()` probado, como en la 4.3.

## 10. Pruebas (P4.4)

| ID | Tipo | Caso | Resultado esperado |
|---|---|---|---|
| P4.4-01 | A | Recepción crea cortesía y contingencia; gerente crea cortesía e interno | Cada uno solo los tipos que le tocan; los demás roles reciben 403 |
| P4.4-02 | A | Datos obligatorios y validaciones | Sin beneficiario, vigencia pasada, cantidad 0, contingencia sin habitación u observación: rechazado con mensaje claro |
| P4.4-03 | A | Beneficiario nuevo y reusado | Se crea una vez; en el segundo ticket se elige de la lista; contacto cifrado y enmascarado |
| P4.4-04 | A | Entrega por correo, WhatsApp e impreso | Envíos con reintentos y desvío; impreso de 80 mm con lo de la pregunta 4 |
| P4.4-05 | A | Cupo por día en caja | N cada día; lo no usado no pasa al otro día; antes de la vigencia "Hoy no le corresponde" |
| P4.4-06 | A | Cupo total en caja | Lo usa en los días que quiera hasta agotarlo |
| P4.4-07 | A | Vencimiento | Pasado el cierre del último día vence, con lo no consumido |
| P4.4-08 | A | Contingencia con ICG en línea | No deja crearla para una habitación que ya tiene o tendrá su ticket |
| P4.4-09 | A | El ICG vuelve: conciliación manual | Queda por conciliar con aviso; al conciliar, el cupo de la habitación ese día descuenta lo entregado con la contingencia |
| P4.4-10 | A | Conciliación automática al terminar el día | Nunca quedan dos tickets vivos para la habitación al día siguiente |
| P4.4-11 | A | Tableros por tipo | Desayunos y USD por tipo cuadran con el total |
| P4.4-12 | A | Buscar por beneficiario y anular | Se encuentra y se anula con el flujo de siempre |
| P4.4-13 | A | Auditoría | Quién, fecha y hora en crear, enviar, imprimir, conciliar y anular, sin contacto en claro |
| P4.4-14 | M | Jesús, en la réplica | Crea un ticket de cada tipo, lo entrega en caja y concilia una contingencia apagando y prendiendo el ICG |

## 11. Preguntas
1. **Conciliación:** al conciliar, ¿lo entregado con la contingencia ese día se descuenta del cupo de la habitación, para que no retire dos veces, como propongo?
2. **Conciliación automática:** si recepción no concilia, ¿el sistema la hace solo al terminar el día?
3. **Anular un ticket manual:** ¿con el mismo flujo de siempre (se solicita y lo aprueba el administrador), o el gerente anula directo los que él creó?
4. **Impreso de un ticket manual:** el de habitación no lleva nombres. ¿El manual lleva el nombre del beneficiario? Ayuda a que el restaurante sepa de quién es, pero si se pierde lo expone.
5. **Topes:** ¿hay un máximo de desayunos o de días por ticket de cortesía o de personal interno? Si no hay, no pongo tope y queda todo en la auditoría y el tablero.

## 12. Decisiones (Jesús, 2026-12-17, "Acepto la propuesta")
1. **Conciliación:** lo entregado ese día con la contingencia se descuenta del cupo de la habitación, como se propuso.
2. **Conciliación automática:** si recepción no concilia, el sistema la hace solo al terminar el día.
3. **Anulación de un ticket manual:** cualquier recepcionista la solicita, con motivo, y la **aprueba o rechaza el gerente**, no el administrador.
   - Los tickets por habitación siguen con el administrador.
   - El gerente anula directo, con motivo, los tickets manuales: él es quien aprueba. Queda en la auditoría.
4. **Impreso:** sin el nombre del beneficiario, igual que el de habitación.
5. **Topes:** no hay. Todo queda en la auditoría y en el tablero por tipo.
