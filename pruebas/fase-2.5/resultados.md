# Resultados · Fase 2.5 (Contingencia sin sistema)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Alcance:** `docs/PROPUESTA-FASE-2.5.md` y DECISIONES §2.21.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-2.5`. Pruebas automáticas en verde y prueba en pantalla aprobada por Jesús (P2.5-16).

## Qué se hizo
- **Planilla en PDF** (`barryvdh/laravel-dompdf` 3.1, dompdf 3.1.6):
  - va en blanco, con el hotel, el restaurante, el horario del desayuno y las columnas fecha, hora, código, desayunos y firma;
  - no lleva datos de huéspedes ni la columna "comida".
- **Carga** (administrativo del restaurante, *Contingencia*):
  - hasta 10 líneas por carga; las filas vacías no cuentan y cada línea se valida por separado;
  - **rechazos:** `FUERA_DE_PLAZO` (nuevo), `INEXISTENTE`, `ANULADO`, `EN_ANULACION`, `FUERA_DE_HORARIO`, `VENCIDO`, `SIN_DERECHO_HOY` y `AGOTADO`. Quedan en `escaneos_rechazados` con origen `CONTINGENCIA`, la fecha, la hora y la cantidad;
  - **línea aceptada:** se guarda en `contingencias`, con un consumo `PENDIENTE` por desayuno que lleva la fecha, la hora, el periodo y la tasa reales y el costo del restaurante. Descuenta de lo de ese día;
  - **lo que tocaba ese día** se cuenta con las habitaciones que estaban en el hotel, aunque ya hayan hecho check-out (`desayunosQueTocaban`);
  - el restaurante ve solo el código de la tarjeta, nunca el titular ni la reserva.
- **Aprobación** (administrador del hotel, pestaña *Contingencia*):
  - **aprobar:** la línea pasa a `APROBADO` y, si su periodo ya está cerrado, entra en el periodo en curso;
  - **rechazar:** pasa a `RECHAZADO` y esos desayunos vuelven a quedar disponibles;
  - todo queda auditado.
- **Migración** `2026_12_18_000002_contingencia_sin_sistema`: tabla `contingencias`, `consumos.contingencia_id` y, en `escaneos_rechazados`, el origen, la fecha y hora de la entrega, la cantidad y el motivo `FUERA_DE_PLAZO`.

## Resumen automático
- `php artisan test` (con `XDEBUG_MODE=off`): **173 de 173 pruebas en verde**, 3.184 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 15 son nuevas, en `tests/Feature/Fase2_5/ContingenciaTest.php`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- `composer audit`: dompdf no agrega avisos. Siguen los 14 de Laravel, Guzzle y Carbon, que están anotados para el pase a producción.

## Casos de `docs/PRUEBAS.md`
- **P2.5-01 a P2.5-15:** OK (automáticos).
- **P2.5-16 (en pantalla):** OK. Jesús probó la planilla, la carga y la aprobación, y confirmó que funciona.
