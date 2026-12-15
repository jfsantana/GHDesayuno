# Resultados · Fase 3.1 (Tasa de cambio)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Alcance:** DECISIONES §2.20 y §2.22.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-3.1`.

## Qué se hizo
- **La tasa nunca se registra a mano** (regla de Jesús): sale solo de `COTIZACIONES` del ICG, que se alimenta del BCV. No hay pantalla ni ruta para cargarla. Se quitó `BCV_API_URL` de `.env.example` y se corrigieron CLAUDE, SPEC, PLAN, PRUEBAS y DECISIONES.
- **Alerta de tasa vieja:**
  - si la última tasa tiene más de 3 días, el administrador del hotel ve un aviso arriba de todas sus pantallas; con 3 días o menos, no hay aviso, y los demás roles nunca lo ven;
  - el ICG se consulta a lo sumo cada 10 minutos, así que el aviso se va solo cuando llega la tasa nueva;
  - sin ninguna tasa, el aviso dice que no se puede entregar.
- **Pestaña Hotel:** muestra la tasa vigente, su fecha, cuántos días tiene y su origen, solo para consulta.

## Resumen automático
- `php artisan test` (con `XDEBUG_MODE=off`): **180 de 180 pruebas en verde**, 3.214 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 7 son nuevas, en `tests/Feature/Fase3_1/TasaTest.php`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- En la base de desarrollo, con la réplica, la última tasa es la del 14/12/2026 (1 día): no hay aviso.

## Casos de `docs/PRUEBAS.md`
- **P3.1-01 a P3.1-07:** OK (automáticos).
- **P3.1-08 (en pantalla):** OK. Jesús lo probó y confirmó que funciona.
