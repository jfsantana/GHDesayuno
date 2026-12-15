# Resultados · Fase 1.3 (Administración del hotel)

- **Fecha:** 2026-12-14
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test` (migraciones y seeder desde cero en cada prueba)
- **Estado de la fase:** pruebas automáticas en verde. **CERRADA** el 2026-12-14 con el visto bueno del usuario. Etiqueta `fase-1.3`.

## Resumen automático
- `php artisan test`: **62 pruebas, 62 en verde**, 387 verificaciones (`phpunit.txt`, `phpunit-junit.xml`). Incluye las de las fases 1.1 y 1.2.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- Rutas (`rutas.txt`): Panel, Hotel, Periodos, Restaurantes con sus costos, Comidas y Usuarios.
- `npm run build`: sin errores. `php artisan storage:link` hecho para el logo (el enlace no se sube a git).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Caso | Prueba | Estado |
|---|---|---|---|---|
| P1.3-01 | A | Crear, editar y desactivar un restaurante | `test_p1_3_01_...`: se guarda; RESTAURANTES_ALTA y dos RESTAURANTES_CAMBIO con el usuario | **OK** |
| P1.3-10 | A | Restaurante sin empresa, RIF o correo | `test_p1_3_10_...`: rechazado en cada caso con mensaje en español | **OK** |
| P1.3-11 | A | Dos comidas con el mismo código | `test_p1_3_11_...`: rechazada (también en minúsculas) | **OK** |
| P1.3-02 | A | Una comida de cada tipo | `test_p1_3_02_...`: versión 1, acepta coma decimal | **OK** |
| P1.3-12 | A | Costo mayor que el precio o sin costo | `test_p1_3_12_...` | **OK** |
| P1.3-03 | A | Cambio de precio de una comida ya vendida | `test_p1_3_03_...`: versión 1 cerrada, versión 2 con 14 USD; la línea de la tarjeta sigue en 12 USD | **OK** |
| P1.3-13 | A | Costo propio 8 en A, base 9 en B | `test_p1_3_13_...`: el costo que tomará la entrega es 8 en A y 9 en B. La entrega real se prueba en la 2.4 | **OK** |
| P1.3-14 | A | Cambio de costo con entregas hechas | `test_p1_3_14_...`: la entrega anterior conserva 8; el nuevo es 7,50; vacío vuelve a 9 | **OK** |
| P1.3-15 | A | El gerente intenta configurar | `test_p1_3_15_...`: 403 en Hotel, Comidas, Restaurantes, Costos, Usuarios y Periodos | **OK** |
| P1.3-16 | A | Listas con más de una página | `test_p1_3_16_...`: comidas, restaurantes y costos paginados; los filtros se conservan | **OK** |
| P1.3-04 | A | Usuario de restaurante sin restaurante | `test_p1_3_04_y_05_...` | **OK** |
| P1.3-05 | A | Usuario del hotel con restaurante | `test_p1_3_04_y_05_...` | **OK** |
| P1.3-06 | A | Datos de envío y claves del `.env` | `test_p1_3_06_...`: se guardan en `hoteles`; la pantalla no muestra servidor ni claves del ICG, MySQL, correo, WhatsApp ni APP_KEY | **OK** |
| P1.3-07 | A | Ningún request acepta `periodo_id` | `test_p1_3_07_...`: no aparece en ningún archivo de `app/Http` | **OK** |
| P1.3-08 | M | Vocabulario en las pantallas del administrador | Automatizado en parte (`test_pantallas_del_administrador_sin_vocabulario_prohibido`: 12 pantallas sin "evento", "puesto", "iglesia", "cobrar" ni "pago"). Recorrido del usuario | **OK** (visto bueno del usuario) |
| P1.3-09 | M | Comparar con el prototipo presentado | Revisión del usuario | **OK** (visto bueno del usuario) |

## Pruebas adicionales de la fase
- Cambiar solo el nombre de una comida no crea versión.
- Costo de restaurante mayor que el precio de venta: rechazado.
- El logo del hotel se sube y el anterior se borra.
- Probar el ICG sin configurar avisa sin dar detalles.
- Periodos muestra los 12 meses, cierre automático a las 00:00 del mes siguiente, sin botón de cierre.

## Observaciones
- Decisiones de la fase en `docs/DECISIONES.md` §3.3.
- La tasa del día (pantalla Hotel) llega en la 3.1 e Indicadores en la 3.3.
