# Resultados · Fase 3.2 (Cierre del periodo y reportes)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Alcance:** `docs/PROPUESTA-FASE-3.2.md` y DECISIONES §2.23.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-3.2`.

## Qué se hizo
- **Cierre automático** (`periodos:cerrar`, cada hora en producción):
  - a las 00:00 del día 1 cierra el mes anterior, y si el servidor estuvo apagado, también los atrasados;
  - crea el periodo en curso y genera los reportes;
  - envía por correo al gerente los 3 reportes del hotel y el consolidado de cada restaurante;
  - nadie cierra a mano: no hay botón ni ruta;
  - un consumo aprobado de un mes cerrado no se puede cambiar ni borrar.
- **5 reportes en PDF por mes**, una línea por entrega:
  - consolidado y detalle de cada restaurante; el detalle trae día, hora y quién escaneó;
  - conciliación completa del hotel, de cantidades y de dinero;
  - cada uno guarda su huella SHA-256 en `cortes_reporte`. Si alguien altera el archivo, no se descarga y queda en la auditoría.
- **En pantalla:** reportes paginados, con el total de la página y el total general del periodo. El PDF sale completo, con el total general al final.
- **Quién ve qué:**
  - el administrador y el gerente ven todos;
  - el administrativo de cada restaurante ve solo los suyos, sin el nombre del huésped.
- **Desayunos no consumidos:**
  - al vencer por check-out, la tarjeta guarda los desayunos que le tocaban y no usó;
  - aparecen en las conciliaciones de cantidades y de dinero, a favor del hotel, valorados al costo con la tasa de ese día;
  - no se pagan.
- **Ajustes de cuadre** (solo el gerente): eligen el mes cerrado que se corrige, el restaurante, el monto en USD (positivo o negativo) y el motivo. El equivalente en Bs sale con la tasa del día y el ajuste cae en el mes en curso como "Ajuste AAAA-MM".
- **Contingencias aprobadas después del cierre:** entran en el mes en curso como "Contingencia AAAA-MM".
- **Migración** `2026_12_19_000001_cierre_y_reportes`: los 5 tipos de reporte y la columna `desayunos` en `cortes_reporte`, y en `tarjetas` las columnas `vencida_en` y `desayunos_no_consumidos`.
- **PDF:** usan la fuente Helvetica. DejaVu agotaba la memoria al generar varios PDF seguidos. El cierre corre con 1 GB de memoria.

## Resumen automático
- `php artisan test` (con `XDEBUG_MODE=off`): **199 de 199 pruebas en verde**, 3.412 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 19 son nuevas, en `tests/Feature/Fase3_2/CierreYReportesTest.php`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- **Muestras con datos inventados** en `muestras/`: los 5 reportes de un mes con tres restaurantes, un ajuste y una tarjeta vencida con desayunos sin usar.

## Casos de `docs/PRUEBAS.md`
- **P3.2-01 a P3.2-08 y P3.2-10 a P3.2-20:** OK (automáticos).
- **P3.2-09 (en pantalla):** OK. Jesús probó los reportes, la descarga, los ajustes y los permisos en desarrollo, con noviembre 2026 vacío y cerrado, y confirmó que funciona. La comparación con el tablero queda para la 3.3.
