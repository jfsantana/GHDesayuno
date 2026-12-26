# Resultados · Fase 4.6 · Cierre financiero

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.6.md`.
- **Fecha:** 2026-12-17.
- **Estado:** cerrada el 2026-12-17 sin prueba manual ni aprobación previa, por pedido de Jesús (solo 4.5 y 4.6). Etiqueta `v0.1-fase-4.6`. Las decisiones de §8 de la propuesta quedan para que Jesús las revise.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 233 de 233, 1832 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.6-01 a 10 | `tests/Feature/Fase4_6/CierrePagoTest.php` | ídem |
| P4.1-10 adaptada | Acepta los ajustes del financiero (R38) | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración `2026_12_25_000001_cierre_de_pago` | Aplicada, revertida y vuelta a aplicar dos veces en la base de desarrollo | — |

## Qué se hizo
- **Cierre de pago (financiero):**
  - restaurante y días (uno o un rango, solo anteriores a hoy);
  - detalle por día, ajustes, total en USD y la cotización del ICG como referencia;
  - tasa acordada y equivalente en Bs;
  - las entregas y los ajustes quedan ligados al cierre;
  - PDF con huella SHA-256.
- **Correos:** al gerente y al financiero con el PDF, y al restaurante si se marca. Si fallan, el cierre sigue y queda en la auditoría.
- **Bloqueo de días pagados:** contingencias (motivo `DIA_PAGADO`), aprobación de contingencias y ajustes.
- **Reverso (gerente):**
  - con motivo, aunque esté pagado;
  - el cierre queda "Revertido", los días se reabren y va un correo de corrección.
- **Ajustes de cuadre:** del financiero, por día no pagado, con correo al gerente.
- **Restaurante:** "Cierres pagados", con descarga del PDF.
- **Tablero del hotel:** columnas Pagado USD y Pendiente USD (pantalla y PDF).

## Sin probar a mano
- Las pantallas nuevas no se revisaron en el navegador.
- No se envió ningún correo real: en las pruebas los correos son simulados.
