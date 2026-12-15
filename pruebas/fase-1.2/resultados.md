# Resultados · Fase 1.2 (Acceso, roles y auditoría)

- **Fecha:** 2026-12-14
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test` (migraciones y seeder desde cero en cada prueba)
- **Estado de la fase:** pruebas automáticas en verde. **CERRADA** el 2026-12-14 con el visto bueno del usuario. Etiqueta `fase-1.2`.

## Resumen automático
- `php artisan test`: **43 pruebas, 43 en verde**, 188 verificaciones (`phpunit.txt`, `phpunit-junit.xml`). Incluye las 23 de la Fase 1.1.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- Rutas (`rutas.txt`): acceso, pantalla de cada rol y Usuarios del administrador.
- `npm run build`: sin errores (se retiró el modo PIN del acceso).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Caso | Prueba | Estado |
|---|---|---|---|---|
| P1.2-01 | A | Cada rol entra y cae en su pantalla | `test_p1_2_01_...`: admin y jsantana → Panel, gerente → Indicadores, recepción → Vender, cajero → Escáner, administrativo → Tablero | **OK** |
| P1.2-09 | A | `admin_hotel` lista, edita o desactiva usuarios | `test_p1_2_09_...` (4 pruebas): jsantana no aparece, editarlo da 404, nadie asigna el rol de soporte, alta y desactivación funcionan | **OK** |
| P1.2-10 | A | `admin_all` entra a todas las pantallas | `test_p1_2_10_...` | **OK** |
| P1.2-02 | A | 5 intentos fallidos | `test_p1_2_02_...`: el 6.º, con la clave correcta, se rechaza con mensaje en español; a los 16 minutos vuelve a entrar | **OK** |
| P1.2-03 | A | Usuario desactivado | `test_p1_2_03_...` (3 pruebas): usuario desactivado, restaurante desactivado y desactivado con la sesión abierta | **OK** |
| P1.2-04 | A | Cada rol pide las rutas de los otros | `test_p1_2_04_...`: 403 en todas | **OK** |
| P1.2-05 | A | Roles de restaurante piden datos del hotel | `test_p1_2_05_...`: 403 en Usuarios, Vender e Indicadores. Aún no hay pantallas con reservas ni contactos | **OK** |
| P1.2-11 | A | Pantalla del cajero | Se ejecuta en la 2.4, donde nace la pantalla | Pasa a 2.4 |
| P1.2-12 | A | Reporte y tablero del restaurante | Se ejecuta en la 3.2 y la 3.3, donde nacen | Pasa a 3.2 y 3.3 |
| P1.2-06 | A | Sesión inactiva | `test_p1_2_06_...`: con sesiones en la base, a los 119 minutos sigue adentro y a los 121 sin actividad vuelve al acceso | **OK** |
| P1.2-07 | A | Auditoría de acceso y usuarios | `test_p1_2_07_...` (3 pruebas): LOGIN, LOGIN_FALLIDO, LOGOUT, LOGIN_BLOQUEADO, USUARIO_ALTA y USUARIO_CAMBIO_ROL con usuario, momento e IP; ninguna clave ni hash en la auditoría | **OK** |
| P1.2-08 | M | Cada rol desde un teléfono | Revisión del usuario | **OK** (visto bueno del usuario) |

## Pruebas adicionales de la fase
- Usuario de restaurante sin restaurante y usuario del hotel con restaurante: rechazados con mensaje en español.
- La lista de usuarios se pagina y conserva los filtros.
- Nadie cambia su propio rol ni se desactiva.
- Cada rol ve solo su menú.

## Observaciones
- Decisiones de la fase en `docs/DECISIONES.md` §3.2. La pantalla Usuarios se adelantó de la 1.3.
- Las pantallas de Panel, Indicadores, Vender, Escáner y Tablero son provisionales hasta su fase.
