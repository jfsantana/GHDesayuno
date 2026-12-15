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
