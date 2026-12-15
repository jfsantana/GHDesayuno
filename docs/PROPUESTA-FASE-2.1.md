# Propuesta · Fase 2.1 "Emitir tarjeta" (para aprobar antes de programar)

**Fecha:** 2026-12-15 · **Estado:** aprobada e implementada en la Fase 2.1 (etiqueta `fase-2.1`).

Reemplaza la 2.1 "Vender y asignar tarjeta", porque el sistema **no vende**: controla los desayunos que el hotel otorga con el régimen DI frente a lo que cobran los restaurantes (DECISIONES §2.15 y §2.16). Cuando se apruebe, el contenido pasa a `CLAUDE.md` regla 5, `docs/SPEC.md` §3, `docs/PLAN.md` 2.1 y `docs/PRUEBAS.md` P2.1.

## 1. Qué cambia respecto del diseño anterior

| Antes ("Vender") | Ahora ("Emitir tarjeta") |
|---|---|
| Recepción elige comidas y cantidades, con un total en USD | Recepción **solo escribe el número de reserva**. Los desayunos los calcula el sistema con la regla DI |
| Escribe número, check-in y check-out, y se comparan con el ICG | Solo el número. Las fechas salen del ICG |
| Válida si la cabecera está en 3 o 5 | Válida con la **regla por habitación**: Ocupada, con número, régimen DI, reserva sin anular |
| "Venta adicional" que suma comidas | **No hay venta adicional.** Si la reserva cambia, la tarjeta se actualiza y se reenvía con el mismo QR |
| Tope: lo comprado | Tope **por día**: uno por adulto o niño de las habitaciones con derecho. Lo no tomado se pierde |

## 2. Pantalla de recepción

**Menú:** "Vender" pasa a **"Emitir tarjeta"**. "Buscar tarjeta" se mantiene y se construye en la 2.3.

**Flujo:**
1. **Número de reserva:** un campo, solo números, y el botón **Consultar**. La serie (`AFAA`) se muestra como dato informativo.
2. **Si la reserva no da derecho:** se muestra el motivo en español y no se puede emitir. Por ejemplo: "El huésped todavía no hizo check-in", "La reserva es solo alojamiento" o "La reserva está anulada en el ICG".
3. **Si la reserva da derecho, se muestra:**
   - el titular;
   - las habitaciones con derecho, con sus adultos y niños;
   - la vigencia, del primer al último día;
   - los desayunos de hoy (sin estimado de la estadía);
   - el horario del desayuno del hotel.
4. **Contacto:** teléfono (WhatsApp) y correo enmascarados, con su origen (reserva u ocupante principal), y editables. Si falta alguno, recepción lo escribe; no se emite sin los dos. Lo corregido se guarda en el ICG al emitir, y si falla se puede reintentar o emitir sin guardarlo (como ya decía la regla 7).
5. **Emitir y enviar:** se crean la tarjeta, su código de 6 caracteres y su QR, se registran los envíos por correo y WhatsApp (se envían en la 2.2) y queda en la auditoría.
6. **Si la reserva ya tiene una tarjeta activa,** no se emite otra:
   - se muestra esa tarjeta, con lo consumido y lo disponible hoy;
   - el botón pasa a **Reenviar**, con el mismo código y QR, verificando antes el contacto.
   - Si la tarjeta anterior está anulada o terminada y la reserva vuelve a dar derecho, se emite una nueva.

## 2b. Página del huésped (pedida por Jesús, 2026-12-15)

Al escanear su QR con el teléfono, o al abrir el enlace del correo o del WhatsApp, el huésped ve su tarjeta **solo para consultar**: desde esa página no se puede entregar, anular ni cambiar nada.

| Muestra | Ejemplo |
|---|---|
| Hotel y estado de la tarjeta | GH Guaparo Inn · Activa |
| Vigencia y horario del desayuno | Del 10 al 13 de diciembre · de 06:30 a 10:30 |
| **Hoy: desayunos, entregados y pendientes** | Hoy le corresponden 3 · entregados 1 · **pendientes 2** |
| Desayunos por día | 3 por día (2 adultos y 1 niño) |
| **En la estadía: entregados y pendientes** | Entregados en la estadía: 4 · **pendientes: 2 de hoy + 3 por día hasta el 13/12** |
| Aviso | "El desayuno no tomado en el día no se acumula" |

**Cómo se calcula:**
- **Los de hoy** salen de la regla DI con los datos del ICG, o de la foto de los últimos 15 minutos si el ICG tarda.
- **Los pendientes de la estadía** se calculan al mostrar la página: los pendientes de hoy más los días restantes × desayunos por día. No se guarda ningún estimado.
- **Si la reserva cambia,** la página lo refleja sola. Por ejemplo, con una extensión aparecen más días.

**Privacidad (el QR es al portador):**
- No muestra el nombre del huésped, el número de reserva, el teléfono ni el correo.
- La dirección usa el token del QR, que es aleatorio y no contiene la reserva.
- La página tiene límite de consultas por minuto.

Se construye en la 2.1, junto con la emisión. Sus pruebas son P2.1-16 a P2.1-18 (ver §4).

## 3. Qué guarda la tarjeta

- **`tarjetas`:**
  - vigencia: primer y último día con derecho, según el ICG;
  - estado, origen (`RECEPCION`, y `API_ICG` cuando exista la API), quién la emitió y cuándo.
  - **Sin estimado ni total** (respuesta de Jesús): `total_usd` deja de usarse. El precio de referencia y el costo se fijan en cada entrega, en `consumos`.
- **`tarjeta_lineas`:** una línea con el producto **Desayuno**. Hoy es el único que ofrece el hotel; el catálogo admite otros para el futuro.
  - **Sin cantidad comprada:** el derecho de cada día lo calcula la regla DI y lo controla el cajero.
  - `consumidos` = entregados.
  - **Cambio en la base:** `cantidad` pasa a ser opcional (nula = sin tope total) y se ajustan las restricciones. Es una migración nueva, sin borrar datos.
- **Cualquier restaurante del hotel** puede entregar el desayuno. Cada entrega registra el restaurante, el periodo, el **costo de ese restaurante** y el precio de referencia (`consumos`, ya existe).
- **`reservas_ref`:** foto de la reserva para el respaldo del cajero cuando el ICG tarda más de 5 segundos.
  - Se agrega una columna `habitaciones` (JSON) con el estado, el número, el régimen, los pax, las fechas y las horas de check-in y de check-out de cada habitación.
  - No guarda teléfono ni correo.
- **Estados de la tarjeta:**

  | Estado | Cuándo |
  |---|---|
  | `ACTIVA` | Emitida y vigente |
  | `VENCIDA` | Terminó la estadía (día siguiente al check-out o a la última salida) |
  | `CONSUMIDA` | No aplica: sin tope total, la tarjeta no se "agota" |
  | `ANULACION_SOLICITADA` / `ANULADA` | Como estaba previsto |

## 4. Pruebas propuestas de la 2.1 (reemplazan P2.1)

| ID | Caso | Resultado esperado |
|---|---|---|
| P2.1-01 | Reserva con una habitación Ocupada con DI (2 adultos y 1 niño) | 1 tarjeta `ACTIVA`, una línea Desayuno sin cantidad, vigencia, origen `RECEPCION`, envíos registrados y auditoría |
| P2.1-02 | Reserva inexistente | No se crea nada; motivo |
| P2.1-03 | Sin check-in (1), preasignada (2), SA, anulada, con check-out (día siguiente) | No se crea nada; cada motivo en español |
| P2.1-04 | Dos habitaciones: una Ocupada con DI y otra anulada | Se emite con los pax de la ocupada |
| P2.1-05 | ICG sin conexión | No se crea nada; mensaje del ICG |
| P2.1-06 | Corrección de teléfono y correo al emitir | Se escribe en el ICG; `contacto_cambios` con los valores enmascarados; la tarjeta usa el nuevo contacto |
| P2.1-07 | Falla al escribir el contacto en el ICG | No se escribe nada en el ICG; reintentar o emitir sin guardar |
| P2.1-08 | Falta teléfono o correo y recepción no lo escribe | No permite emitir |
| P2.1-09 | Reserva con tarjeta activa | No se crea otra; se ofrece Reenviar con el mismo código y QR |
| P2.1-10 | Reserva con tarjeta anulada o terminada que vuelve a dar derecho | Tarjeta nueva con código y QR nuevos |
| P2.1-11 | Doble clic y dos emisiones simultáneas | Una sola tarjeta activa |
| P2.1-12 | Administrador, cajero o restaurante intentan emitir | 403 |
| P2.1-13 | 1.000 tarjetas | Códigos y tokens únicos, sin `0 O 1 I L`; el token no contiene la reserva ni datos personales |
| P2.1-14 | Foto en `reservas_ref` | Guarda las habitaciones y el titular; nunca el teléfono ni el correo |
| P2.1-15 | Emisión real contra la réplica en tableta (manual) | Flujo completo con una reserva DI ocupada |
| P2.1-16 | Página del huésped con una tarjeta activa | Muestra los desayunos de hoy, los entregados, los pendientes de hoy y los de la estadía; sin nombre, reserva, teléfono ni correo |
| P2.1-17 | Página del huésped: intentos de cambiar algo | Solo lectura: no hay formularios ni acciones; cualquier POST da error |
| P2.1-18 | Página con un token inexistente, o con una tarjeta anulada o vencida | Mensaje claro, sin datos de otras tarjetas; límite de consultas por minuto |

## 5. Respuestas de Jesús (2026-12-15)

1. **Un solo desayuno, por ahora.** Se puede consumir en **cualquier restaurante registrado en el hotel**, y se paga el costo de ese restaurante. El catálogo conserva los tipos para el futuro.
2. **Sin estimado.** Lo que interesa es **cruzar lo generado contra lo que facturan los restaurantes**.
3. **Solo después del check-in.** No se le da desayuno a quien no está en el hotel.

## 6. El cruce con lo que facturan los restaurantes

Es el objetivo del sistema, y lo cubren los reportes de la Fase 3.2. Lo adelanto para confirmar que este es el cruce que buscas:

| Columna | De dónde sale |
|---|---|
| Restaurante y periodo (mes) | `consumos` |
| **Desayunos entregados** | Cada lectura del QR que el cajero confirmó |
| **Costo a pagar** (USD y Bs) | Entregados × costo de ese restaurante, con la tasa del día de la entrega |
| Precio de referencia | Entregados × precio de venta, solo como referencia |
| **Factura del restaurante** | Monto que el restaurante factura, que el gerente carga para cuadrar ("ajustes de cuadre", ya previsto) |
| **Diferencia** | Factura − costo calculado. Debería ser 0 |

Además, por hotel: **desayunos con derecho** (lo que generó la regla DI cada día) frente a **desayunos entregados**. La diferencia son los desayunos no tomados, que se pierden.

**Lo que cambia de base para la 2.1:**
- `tarjeta_lineas.cantidad` pasa a ser opcional;
- `reservas_ref.habitaciones` (JSON) guarda la foto de las habitaciones;
- `tarjetas.total_usd` queda sin uso.
