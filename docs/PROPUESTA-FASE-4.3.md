# Propuesta Fase 4.3 · Ticket por habitación

- **Reglas:** `docs/V0.1-ALCANCE.md` R7 a R17 y R19.
- **Rama:** `v0.1`.
- **Base:** los desayunos por habitación y día de la 4.2 (tablas `reserva_habitaciones` y `derechos`), al día cada 2 minutos y por la cola.
- **Qué entrega:**
  - el ticket nace solo, uno por habitación;
  - se actualiza y se envía a los ocupantes;
  - recepción busca por reserva o habitación, ve los ocupantes, corrige su contacto, reenvía, imprime en 80 mm y pide anular.
- **Qué no entrega todavía:**
  - tickets manuales: 4.4;
  - búsqueda por habitación en caja, ocupantes en caja y carta blanca: 4.5;
  - cierre de pago: 4.6.

## 1. Creación y actualización automática (R7 a R10)
- **Cuándo se crea:** al terminar cada relectura de una reserva (4.2), por cada **habitación Ocupada** (check-in hecho) que tenga al menos un desayuno de régimen o adicional.
  - Se crea un ticket si esa habitación no tiene uno activo.
  - Así nace al hacer el check-in, al cargar un adicional o al agregar noches con desayuno.
- **Uno por reserva + habitación:** la base de datos impide dos tickets activos para la misma habitación de la misma reserva.
  - Cada ticket tiene código de 6 caracteres y QR propios.
  - Los ocupantes de la habitación comparten el ticket.
- **Actualización (R9):** si en una relectura cambian los desayunos de esa habitación (por extensión, cambio de personas o adicional nuevo), se **reenvía el mismo código** con un aviso de que sus desayunos cambiaron.
  - **Solo cuando cambian los desayunos**, no cada vez que el ICG toca la reserva por otra cosa. Así no se molesta al huésped (pregunta 2).
  - Lo ya entregado nunca se borra.
- **Vence (R10):** cuando la habitación hace check-out y pasa el cierre del desayuno del día de salida.
  - Lo revisa el proceso de cada 15 minutos que ya existe.
  - Lo no consumido queda a favor del hotel, como en V0.
- **Se anula sola** si en el ICG se anula la reserva o esa habitación. Queda en la auditoría.
- **Recepción ya no emite (R19):**
  - se retira la pantalla "Emitir tarjeta" y la casilla "Guardar en ICG";
  - las tarjetas de V0 (por reserva) quedan como historia;
  - en desarrollo se rehace la base (`migrate:fresh --seed`), como autorizaste.

## 2. Envío a los ocupantes (R12 a R14)
- **Destinatarios:** al crearse, el ticket se envía a **cada ocupante** de la habitación (`HOCUPANTESRESERVA`) que tenga un correo o un teléfono con formato válido.
  - Si ninguno tiene, va al **contacto de la reserva**.
  - Si un ocupante tiene correo y teléfono, se usan los dos canales (pregunta 3).
- **El mensaje no cambia:** sin número de reserva ni datos personales, con el enlace del QR.
- **Se mantiene lo de V0:** reintentos, desvío fuera de producción y el destino cifrado mientras está pendiente.
- **Página del huésped (el enlace del QR):** muestra los desayunos de **esa habitación**:
  - hoy: cuántos le tocan, cuántos se entregaron y cuántos quedan;
  - los días de la estadía.

## 3. Recepción (R15 a R17)
Una sola pantalla, **Buscar ticket**, por **número de reserva** o **número de habitación**. Muestra:
- cada habitación con su ticket: código, estado y desayunos de hoy y de la estadía;
- los **ocupantes**: nombre (`NOMPERSONA`) y contacto **enmascarado**, para validar con el documento de identidad;
- **acciones:**
  - **Corregir el teléfono o el correo de un ocupante** (R16).
    - Se escribe en el ICG con un procedimiento firmado nuevo, `sp_gh_actualizar_ocupante`, como ya se hace con el contacto de la reserva.
    - Necesita el permiso `UPDATE` en `HOCUPANTESRESERVA (TELEFONO, EMAIL)`, que se agrega en `02_firma.sql`. En la réplica lo instalo yo; en producción va en la guía de migración, con tu autorización.
    - En la auditoría queda quién, cuándo y qué cambió, enmascarado.
  - **Reenviar:** a todos los ocupantes con contacto válido, o a un ocupante en particular.
  - **Imprimir** el ticket en **80 mm** (sección 4).
  - **Solicitar la anulación**, con motivo; la aprueba el administrador, como en V0.
- **El administrador** tiene la misma búsqueda (Admin → Tarjetas), con aprobar o rechazar anulaciones.

## 4. Ticket impreso (80 mm)
- **Contenido:**
  - nombre del hotel;
  - QR grande y código de 6 caracteres;
  - **habitación**;
  - fechas de la estadía;
  - desayunos por día (régimen y adicionales);
  - la nota "Presente este ticket en el restaurante".
- **Sin nombres, teléfono ni correo** (pregunta 4).
- Vista propia para impresora térmica: 80 mm de ancho, sin menú, y se abre la ventana de impresión.

## 5. Entrega en el restaurante, durante la 4.3 (pregunta 1)
**Problema:** hoy la caja calcula el cupo del día **por reserva**, con la regla de V0, consultando el ICG en el momento. Con tickets por habitación, una reserva de 3 habitaciones dejaría retirar en cada ticket el cupo de las 3: **se entregaría de más**.

**Propuesta:** adelantar a la 4.3 solo el cálculo del cupo, que es la parte invisible de la 4.5.
- **Cupo del día (R11):** desayunos del régimen de hoy, más los adicionales vigentes no usados, menos lo entregado hoy.
- **Cómo se descuenta:** lo entregado cada día descuenta primero el régimen de ese día. Lo que pase del régimen descuenta adicionales.
- **De dónde sale:** de la tabla de desayunos de la 4.2. La caja **ya no consulta el ICG** al entregar (S4).
- **La pantalla del cajero no cambia** hasta la 4.5: lee el QR o el código igual que hoy. La 4.5 agrega la búsqueda por habitación, los ocupantes y la carta blanca.

## 6. Pruebas (P4.3)
| ID | Caso | Resultado esperado |
|---|---|---|
| P4.3-01 | Check-in de una reserva de 2 habitaciones con DI | Nacen 2 tickets, uno por habitación, con códigos distintos |
| P4.3-02 | Habitación sin check-in, o S A sin adicionales | No hay ticket; al cargar un adicional, nace |
| P4.3-03 | Relectura sin cambios en los desayunos | No crea otro ticket ni reenvía |
| P4.3-04 | Extensión o adicional nuevo | Mismo código, reenvío con el aviso de cambio; lo entregado se mantiene |
| P4.3-05 | Anulación de la habitación o de la reserva en el ICG | El ticket se anula solo y queda en la auditoría |
| P4.3-06 | Check-out y cierre del desayuno del día de salida | El ticket vence; lo no consumido queda registrado |
| P4.3-07 | Ocupantes con contacto válido, inválido y sin contacto | Se envía a cada uno con contacto válido; si ninguno tiene, al contacto de la reserva; todo desviado fuera de producción |
| P4.3-08 | Búsqueda por reserva y por habitación | Habitaciones, tickets y ocupantes con contacto enmascarado |
| P4.3-09 | Corregir el contacto de un ocupante | Se escribe en el ICG (doble en pruebas); auditoría enmascarada; formato inválido rechazado |
| P4.3-10 | Reenviar, imprimir y solicitar anulación | Funcionan; el impreso no lleva nombres ni contacto |
| P4.3-11 | Cupo en caja: 2 personas DI y 1 adicional | Día del check-in: 1. Día siguiente: 3. Si ese día retira 2, al otro tiene 3 (el adicional sigue) |
| P4.3-12 | Dos tickets de la misma reserva en caja | Cada uno retira solo lo de su habitación |
| P4.3-13 | Página del huésped | Muestra los desayunos de su habitación, sin datos personales |
| P4.3-14 | Manual, en la réplica | Jesús hace un check-in y un cargo adicional en el ICG y ve nacer y actualizarse el ticket, con el envío en el buzón de desvío |

## 7. Preguntas
1. **Cupo en caja:** ¿adelanto a la 4.3 el cálculo del cupo por habitación (sección 5)? Si no, en el tiempo entre la 4.3 y la 4.5 la caja podría entregar de más en reservas de varias habitaciones.
2. **Reenvío por cambios:** ¿se reenvía **solo cuando cambian los desayunos** de la habitación?
3. **Ocupante con correo y teléfono:** ¿se le envía por **los dos canales**, como en V0?
4. **Ticket impreso:** ¿sin nombres de los ocupantes, solo con la habitación? Así, si se pierde, no expone datos.

## 8. Decisiones (Jesús, 2026-12-17, "Acepto la propuesta")
1. **Cupo en caja:** el cálculo por habitación se adelanta a la 4.3. La caja ya no consulta el ICG al entregar: usa los desayunos guardados en la relectura.
2. **Reenvío:** solo cuando cambian los desayunos de la habitación (fechas de la estadía, régimen, personas o adicionales).
3. **Ocupante con correo y teléfono:** recibe por los dos canales. Un mismo correo o teléfono compartido por dos ocupantes recibe un solo envío.
4. **Ticket impreso:** solo la habitación, el QR, el código, las fechas y los desayunos por día. Sin nombres, contacto ni número de reserva.

**Detalles de la implementación:**
- No se vuelve a crear un ticket anulado en recepción o vencido. Sí uno anulado porque el ICG canceló la reserva y después la reactivó; en ese caso se borra el aviso anterior del ICG.
- Si una habitación con ticket vuelve a "sin llegar", se avisa una sola vez, como en V0, y el ticket sigue activo.
- Si el ICG no responde al leer los ocupantes, el envío se intenta en la próxima relectura.
- Las tarjetas de V0, por reserva y sin habitación, quedan como historia. En caja salen como vencidas.

