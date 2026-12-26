# Resultados · Fase 4.5 · Restaurante

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.5.md`.
- **Fecha:** 2026-12-17.
- **Estado:** cerrada el 2026-12-17 sin prueba manual ni aprobación previa, por pedido de Jesús (solo 4.5 y 4.6). Etiqueta `v0.1-fase-4.5`. Las decisiones de §6 de la propuesta quedan para que Jesús las revise.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 223 de 223, 1692 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.5-01 a 09 | `tests/Feature/Fase4_5/RestauranteTest.php` | ídem |
| P2.4-10 adaptada | Acepta la reserva en la lectura (R21); sigue sin contacto ni montos | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración `2026_12_24_000001_restaurante_carta_blanca` | Aplicada, revertida y vuelta a aplicar en la base de desarrollo | — |

## Qué se hizo
- **Caja:**
  - acepta el código, el QR o el número de habitación (de 1 a 5 dígitos);
  - con la habitación toma el ticket activo del ICG o, si no hay, la contingencia activa de esa habitación.
- **Lectura (`InfoHabitacion`):**
  - muestra la reserva, la habitación y los nombres de los ocupantes, con adulto o niño;
  - avisa la carta blanca VIP con el límite en USD;
  - todo se pide al ICG al leer y no se guarda;
  - con el ICG caído se entrega igual, con un aviso;
  - la entrega no vuelve a consultar el ICG.
- **Cupo:** también se ven los adicionales que le quedan hoy.
- **Configuración:** el campo del límite de carta blanca arranca con `LIMITE_CARTA`.
