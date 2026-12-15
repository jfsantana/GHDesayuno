# Resultados · Fase 1.4 (Conexión con el ICG)

- **Fecha:** 2026-12-14
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test` · **ICG:** réplica `GESTION_RECREO` y base puente `GH_DESAYUNO_ICG` en `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`
- **Estado de la fase:** pruebas automáticas y manuales en verde. **CERRADA** el 2026-12-14 con el visto bueno del usuario. Etiqueta `fase-1.4`.

## Resumen automático
- `php artisan test`: **73 pruebas, 73 en verde**, 479 verificaciones (`phpunit.txt`, `phpunit-junit.xml`). Siempre con `IcgFalso`: ninguna prueba toca el ICG real.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- `php artisan icg:probar`: responde con la cuenta `gh_desayunos_lectura` (`icg-probar.txt`).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Caso | Cómo se comprobó | Estado |
|---|---|---|---|---|
| P1.4-01 | M | Reservas conocidas por la conexión `icg` | 6 reservas de la réplica (2 en estado 5, 2 en 3, una en 6 y una en 1). Con la cuenta de la app, `sp_gh_reserva` devuelve número, check-in, check-out, estado y titular. Su huella coincide con la de la tabla en las 6 (`icg-comparacion.txt`, sin datos) | **OK** |
| P1.4-02 | M | Contacto de esas reservas | La huella de teléfono y correo de `sp_gh_contacto` coincide con la de la tabla en las 6. Una tiene teléfono pero no correo válido: recepción tendría que escribirlo | **OK** |
| P1.4-09 | M | Estados 1, 3, 5 y 6 en la réplica | Catálogo `HESTADOSRESERVASCAB`: 1 Sin confirmar, 3 Confirmada, 5 Ocupada, 6 Anulada, igual que `docs/ICG.md`. Además existen 0, 7, 9 y 10, que no reciben comidas | **OK** |
| P1.4-03 | M | `SELECT` directo a una tabla del ICG con la cuenta de la app | Rechazado por permiso, también sobre `CLIENTES` | **OK** |
| P1.4-04 | M | `UPDATE` directo sobre ocupantes y reservas con la misma cuenta | Rechazado por permiso | **OK** |
| P1.4-05 | M | `sp_gh_actualizar_contacto` sobre una reserva de la réplica | Cambió solo teléfono y correo y devolvió los anteriores. La huella de las demás 28 columnas no cambió. `MODIFICADO` lo actualiza el disparador del ICG. Una reserva inexistente da `ReservaInexistente` | **OK** · ver Observaciones |
| P1.4-06 | A | `IcgFalso`: existente, inexistente y sin servicio | `test_p1_4_06_...`: devuelve la reserva, null o el motivo en español (anulada, sin confirmar, finalizada) | **OK** |
| P1.4-07 | A | ICG sin conexión | `test_p1_4_07_...` (2 pruebas): `IcgNoDisponible` con mensaje en español, en el doble y en la implementación real sin configurar | **OK** |
| P1.4-08 | M | `docs/ICG.md` completo | Tablas, claves, estados, contacto, procedimientos, firma, instalación y variables | **OK** (visto bueno del usuario) |

## Pruebas adicionales de la fase
- Contacto en orden: reserva, luego ocupante principal, luego recepción. Teléfonos de menos de 7 dígitos y correos mal formados no cuentan.
- Los estados que reciben comidas salen de la configuración.
- Un número que no es de reserva no consulta el ICG.
- Corregir el contacto devuelve los anteriores; una reserva inexistente se rechaza.
- Estado de varias reservas a la vez (para el proceso de cada 15 minutos).
- Contacto enmascarado.
- Ningún archivo de `app/` ni `routes/` menciona tablas del ICG.

## Observaciones
- **Reserva de la réplica tocada en P1.4-05:** es una reserva finalizada de 2021. Sus 28 columnas restantes no cambiaron. El teléfono y el correo se restauraron, pero no quedaron idénticos: el valor anterior se recortó de espacios o vacíos al devolverlo. Ya se corrigió `ContactoAnterior` para devolver el valor exacto. `MODIFICADO` quedó con la fecha de la prueba, por el disparador del ICG. La réplica está aislada (no se sincroniza con producción). El usuario decidió dejarla así.
- Decisiones de la fase en `docs/DECISIONES.md` §2.14 (contacto y número de reserva) y §3.4 (firma con certificado).
- Migración nueva `2026_12_16_000001_contacto_de_la_reserva`: "pagador" pasa a "titular de la reserva". Ya se aplicó en la base de desarrollo, con `migrate`, sin borrar nada.
- Pendiente fuera del sistema: permiso del proveedor del ICG para crear en producción el certificado y los dos usuarios de `docs/ICG.md`.

---

# Ampliación del 2026-12-15 · Regla del desayuno por habitación y horario

- **Estado:** aplicada y en verde. **Sin commit:** espera el visto bueno de Jesús.
- **Origen:** respuestas de Jesús a las preguntas A–M de `docs/CONFIRMAR-ICG-CLIENTE.md`.
- **Decisión:** `docs/DECISIONES.md` §2.15.

## Qué cambió
- **Procedimientos:** `sp_gh_reserva` y `sp_gh_estados` devuelven ahora una fila por habitación de `HRESERVAS` (estado, número, régimen, pax, niños, fechas y hora del check-in). Se volvieron a firmar.
- **Certificado:** gana `SELECT` solo sobre esas columnas de `HRESERVAS`.
- **Regla del desayuno en `ReservaIcg` y `LineaReservaIcg`:**
  - basta una habitación Ocupada, con número, régimen `DI` y sin pasar su salida, en una reserva sin anular;
  - un desayuno por adulto o niño por día;
  - el día del check-in solo si fue antes del cierre del desayuno;
  - motivo en español cuando no hay derecho.
- **Horario del desayuno:** `hoteles.desayuno_inicio` y `desayuno_cierre` (migración `2026_12_16_000002`, por defecto de 06:30 a 10:30), en Administración → Hotel, con su validación y auditoría.
- **Configuración:** `ICG_REGIMEN_DESAYUNO=DI`. Se retiran `estados_con_servicio` y `estado_anulada`.
- **Comando:** `icg:reserva` muestra las habitaciones y si la reserva desayuna hoy.

## Resultados
- `php artisan test`: **88 pruebas, 88 en verde**, 535 verificaciones (`phpunit.txt`).
- `pint --test`: sin observaciones.

| ID | Tipo | Caso | Estado |
|---|---|---|---|
| P1.4-01 (ampliada) | M | 21 reservas de la réplica: DI, con habitaciones de estados mezclados, ocupadas y preasignadas (62 habitaciones). Lo que devuelven los procedimientos coincide con `HRESERVAS` en las 21 (huellas, `icg-regla-desayuno.txt`) | **OK** |
| P1.4-03 (repetida) | M | `SELECT` directo a `HRESERVAS` con la cuenta de la app: denegado | **OK** |
| P1.4-10 a P1.4-17 | A | Regla por habitación: válida, sin check-in o preasignada, SA, una ocupada y otra anulada, cabecera anulada, check-out, desayunos por hora de check-in, salida anticipada de una habitación (`ReglaDesayunoTest`) | **OK** |
| P1.4-18 y P1.4-19 | A | Horario del desayuno: se guarda, queda auditado, valida que el cierre sea posterior al inicio, y está abierto solo dentro del horario (`HorarioDesayunoTest`) | **OK** |
| P1.4-20 | M | Simulación de la regla con Laravel sobre las 79 reservas vigentes el 14/12, comparada con la misma regla escrita en SQL directo | **OK** |

**Detalle de P1.4-20** (la misma regla se calculó por separado con Laravel y con SQL directo):
- **Régimen `DI`:** 0 reservas válidas en los dos. Ese día no había huéspedes DI en casa.
- **Prueba de la ruta "válida":** se cambió el régimen a `SA` en la configuración. Los dos dieron 11 reservas válidas y 62 pax.
- **Motivos de las 79 reservas con `DI`:**

  | Motivo | Reservas |
  |---|---|
  | Anuladas | 28 |
  | Con check-out | 24 |
  | Sin check-in | 14 |
  | Solo alojamiento | 11 |
  | Ninguna habitación ocupada con desayuno | 2 |

  Las 2 últimas mezclan una habitación con check-out y otra sin llegar.

## Pendiente
- Confirmar la regla con el cliente (`docs/CONFIRMAR-ICG-CLIENTE.md` §7).
- Antes de la Fase 2.1: reescribir la regla 5 de `CLAUDE.md` y el SPEC §3. "Vender" pasa a "Emitir tarjeta".

## Ajuste del 2026-12-15 (tarde) · Desayuno el día del check-out
- **Respuesta de Jesús (pregunta O):** el huésped que hace check-out ese mismo día todavía desayuna, dentro del horario y con desayunos disponibles.
- **Procedimientos:** devuelven además `checkout_en` (`HRESERVAS.HORASALIDA`, la hora real del check-out). El certificado gana `SELECT` sobre esa columna y se volvió a firmar.
- **Regla:**
  - `LineaReservaIcg::salioEse($dia)` da derecho el día del check-out;
  - `ReservaIcg::terminoEstadia($dia)` no termina la tarjeta hasta el día siguiente.
- `php artisan test`: **89 de 89 en verde** (nueva P1.4-21).
- **Contra la réplica** (`icg-regla-desayuno.txt`):
  - Los procedimientos coinciden con `HRESERVAS` en 21 de 21 reservas, incluida la hora de check-out.
  - **Simulación del 14/12** sobre 81 reservas, vigentes o con check-out ese día:

    | Régimen | Laravel | SQL directo |
    |---|---|---|
    | `DI` | 1 reserva válida, 2 pax | igual |
    | `SA` (prueba) | 38 reservas válidas, 186 pax | igual |

    La reserva DI válida es de un huésped que hizo check-out ese día.
  - La cuenta de la app sigue sin poder leer `HRESERVAS` directamente.
- Las demás respuestas (N, P, Q, R y S) quedan registradas como diseño de la Fase 2 en DECISIONES §2.16.
