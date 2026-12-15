# Resultados · Fase 2.4 (Lectura del QR y entrega)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Alcance:** `docs/PROPUESTA-FASE-2.4.md` y DECISIONES §2.20.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-2.4`. Pruebas automáticas en verde y prueba en pantalla aprobada por Jesús (P2.4-20 y P2.4-21).

## Qué se hizo
- **Pantalla del cajero** (`/caja/escaner`):
  - lee con la cámara (la dirección del QR), con el código escrito o con un lector USB;
  - muestra el titular, la vigencia y lo de hoy (le tocan, entregados, quedan);
  - el selector de cantidad empieza en 1 y llega hasta lo que queda;
  - después de entregar confirma "Entregado: N × Desayuno · quedan M hoy · periodo AAAA-MM".
- **Entrega segura:**
  - el ICG se consulta en línea; con más de 5 s de espera o una falla, se usa la última lectura;
  - la transacción bloquea la tarjeta, y si la misma `operacion` se reenvía, no se repite;
  - se crea un consumo por desayuno, con periodo, restaurante, precio, costo, tasa y costo Bs.
- **Tasa:**
  - procedimiento firmado nuevo `sp_gh_tasa` (solo lectura de `COTIZACIONES`, moneda `ICG_MONEDA_DOLAR`=2);
  - se guarda en `tasas_cambio` con origen `ICG`; si falta la del día se usa la última, y sin ninguna no se entrega.
  - Se aplicó a la réplica local con `01_procedimientos.sql` y `02_firma.sql`. Con la cuenta de la app devolvió la tasa del 14/12.
- **Rechazos registrados:** `INEXISTENTE`, `ANULADO` (también si el ICG ya la anuló), `VENCIDO`, `EN_ANULACION`, `FUERA_DE_HORARIO` y `SIN_DERECHO_HOY` (los dos nuevos) y `AGOTADO`.
- **Migración** `2026_12_18_000001_entrega_en_restaurante`: motivos nuevos y origen `ICG` de la tasa.
- `npm run build`: el JavaScript nuevo `resources/js/cajero.js` y `@stack('scripts')` en el diseño.

## Resumen automático
- `php artisan test` (con `XDEBUG_MODE=off`): **158 de 158 pruebas en verde**, 3.091 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 19 son nuevas, en `tests/Feature/Fase2_4/EntregaTest.php`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).

## Casos de `docs/PRUEBAS.md`
- **P2.4-01 a P2.4-19:** OK (automáticos).
  - P2.4-08 comprueba el bloqueo con entregas seguidas sobre el último desayuno. La prueba con dos teléfonos a la vez es la P2.4-21 (manual).
- **P2.4-20 y P2.4-21 (en pantalla):** OK. Jesús probó la lectura y la entrega y confirmó que funciona.
