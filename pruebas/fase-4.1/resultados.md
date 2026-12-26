# Resultados · Fase 4.1 · Base de la v0.1

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.1.md`, aceptada por Jesús el 2026-12-17.
- **Fecha:** 2026-12-17.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 193 de 193, 3417 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.1-01 a 10 | 8 pruebas en `tests/Feature/Fase4_1/BaseV01Test.php`; P4.1-03 está en P2.4-16 y P4.1-04 en P1.1-03 a 05 | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración en la base de desarrollo | Aplicada (`2026_12_20_000001_v01_base`). No había entregas que reubicar | — |

## Qué cambió
- **Rol nuevo** `admin_financiero` ("Administrador financiero"), que entra a Indicadores (`/financiero/indicadores`) y para todo lo demás recibe 403. El sembrado de desarrollo crea el usuario `financiero`.
- **Solo USD:**
  - se quitaron los Bs y la tasa de los tableros, los PDF, Admin → Hotel y el correo;
  - se quitó la alerta de tasa vieja;
  - la entrega y la contingencia ya no exigen tasa;
  - `tasa_id` y `costo_bs` quedan vacíos y guardados como historia.
- **Periodos semanales** `AAAA-Snn`, de lunes a domingo, en Caracas.
  - Admin → Periodos lista las semanas.
  - Indicadores tiene selector de semana y "Últimas 12 semanas".
  - La contingencia aprobada otra semana queda en la semana de la entrega.
- **Aviso semanal** (`avisos:semanal`): los lunes a las 07:00, solo en producción, a gerente, financiero y otros correos, sin repetir.
- **Admin → Hotel:** correo del financiero, otros correos, artículos de desayuno adicional (`2173`), los bebés desayunan (No), campos de carta blanca (`CARGOCOMTC=T`) y campo del límite. Las listas se guardan normalizadas y quedan en la auditoría.
- **Comidas:** campo "Artículo del ICG".
- **Retirado hasta la 4.6:**
  - el cierre automático (`periodos:cerrar` y su tarea);
  - los reportes mensuales de admin, gerente y restaurante;
  - los ajustes de cuadre del gerente;
  - el correo de cierre.
  - Los periodos mensuales de V0 y sus cortes quedan en la base como historia.

## Pruebas de V0 reescritas o retiradas
Ver `docs/PRUEBAS.md` §P4.1.

## Manuales (Jesús, 2026-12-17)
- P4.1-11: recorrido con admin, gerente, financiero y restaurante: OK.
- P4.1-12: `avisos:semanal` en local, con el desvío activo: OK.

**Fase cerrada** el 2026-12-17, etiqueta `v0.1-fase-4.1`.
