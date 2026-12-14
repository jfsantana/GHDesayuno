# Resultados · Fase 1.1 (Modelo de datos)

- **Fecha:** 2026-12-14
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test` (migraciones y seeder desde cero en cada prueba)
- **Estado de la fase:** pruebas automáticas en verde. Base de desarrollo `ghdesayuno` recreada con `migrate:fresh --seed` (con permiso del usuario): 25 tablas, hotel GHINN, periodo 2026-12, 3 restaurantes, 5 comidas y 6 usuarios. **CERRADA** el 2026-12-14 con el visto bueno del usuario. Etiqueta `fase-1.1`.

## Resumen automático
- `php artisan test`: **23 pruebas, 23 en verde**, 54 verificaciones (`phpunit.txt`, `phpunit-junit.xml`). Ya no quedan pruebas de `purisima`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- Rutas que quedan (`rutas.txt`): `/`, `login`, `logout` y la pantalla provisional `/panel`.

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Caso | Prueba | Estado |
|---|---|---|---|---|
| P1.1-01 | A | Migraciones y seeder sobre base vacía | `test_p1_1_01_...`: hotel GHINN, un usuario por cada uno de los 6 roles, 3 restaurantes, comidas de los 4 tipos | **OK** |
| P1.1-02 | A | `consumidos` por encima de `cantidad` | `test_p1_1_02_...`: MySQL rechaza la escritura (CHECK) | **OK** |
| P1.1-03 | A | `Periodo::actual()` sin periodo del mes | `test_p1_1_03_...`: 2027-01-01 02:00 UTC da `2026-12` (hora de Caracas) | **OK** |
| P1.1-04 | A | `Periodo::actual()` dos veces | `test_p1_1_04_...`: mismo periodo; la base rechaza un duplicado | **OK** |
| P1.1-05 | A | Último minuto del mes y primero del siguiente | `test_p1_1_05_...`: `2026-12` y `2027-01` | **OK** |
| P1.1-06 | A | Código o token repetido | `test_p1_1_06_...` (dos pruebas): la base rechaza la segunda | **OK** |
| P1.1-07 | A | `UPDATE` o `DELETE` sobre `auditoria` | `test_p1_1_07_...` (tres pruebas): el modelo lo impide, también en masa | **OK** |
| P1.1-08 | M | Sin tablas ni rutas de pagos, lotes, vista pública ni categorías | Automatizado en parte (`test_p1_1_08_...`: no existen las tablas y `/t/{codigo}` da 404) y `rutas.txt` | **OK** |

## Pruebas adicionales de la fase
- Una sola tarjeta activa por reserva; anulada, se puede emitir otra.
- Una sola versión abierta por código de comida.
- La base impide un costo mayor que el precio de venta.
- Costo por restaurante: usa el propio o el costo base.
- La aplicación arranca: el inicio de sesión muestra el hotel y `jsantana` entra al panel.

## Observaciones
- Se retiró de GHDesayuno todo el dominio de `purisima` (detalle en `docs/DECISIONES.md` §3.1). `purisima` no se tocó.
- Mientras llega la Fase 1.2, todos los roles entran a una pantalla provisional.
