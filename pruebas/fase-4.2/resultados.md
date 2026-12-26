# Resultados · Fase 4.2 · ICG y desayunos por habitación

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.2.md`, aceptada por Jesús el 2026-12-17, con la cola como aviso inmediato.
- **Fecha:** 2026-12-17.
- **Estado:** cerrada el 2026-12-17 ("Probé todo, ciérrala"), etiqueta `v0.1-fase-4.2`.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 204 de 204, 3523 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.2-01 a 11 | 11 pruebas en `tests/Feature/Fase4_2/DesayunosPorHabitacionTest.php` | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración en la base de desarrollo | Aplicada (`2026_12_21_000001_desayunos_por_habitacion`) | — |

## En la réplica del ICG (solo conteos, sin datos de huéspedes)
- Scripts instalados:
  - `01_procedimientos.sql`: 6 procedimientos nuevos;
  - `02_firma.sql`: firmas y permisos;
  - `03_carta_blanca.sql`: `LIMITE_CARTA` con 200;
  - `04_cola.sql`: cola y disparador.

  Los cuatro se pueden correr de nuevo sin efectos.
- Con la cuenta de la aplicación (`gh_desayunos_lectura`):
  - se ejecutan los procedimientos;
  - la consulta directa a la cola se rechaza.
- Disparador: dos guardados seguidos de una reserva la anotan **una sola vez**. `sp_gh_cola_tomar` la devuelve y la cola queda vacía.
- Primera carga (`php artisan icg:sincronizar`): 141 reservas con salida desde hoy, 564 habitaciones y 3225 filas de desayunos, en 11 s, sin fallas.
- **Comparación con el ICG** (mismas reservas, sin habitaciones anuladas ni no show):

  | Qué | Sistema | ICG |
  |---|---|---|
  | Desayunos de régimen | 8 en 213 días | 8 en 213 días (`PAXDESAYUNO + PAXDESAYUNONEN` de la noche anterior) |
  | Adicionales `2173` | 344 cargos, 486 unidades | 344 cargos, 486 unidades |

  En la réplica casi todas las reservas de 2026 son S A, por eso hay tan pocos desayunos de régimen.

## Qué se hizo
- **ICG:**
  - procedimientos `sp_gh_noches`, `sp_gh_adicionales`, `sp_gh_ocupantes`, `sp_gh_campos_libres`, `sp_gh_modificadas` y `sp_gh_cola_tomar`, todos firmados;
  - cola `GH_DESAYUNOS_COLA` y disparador `GH_DESAYUNOS_AVISO` en la base del ICG (`04_cola.sql`); se retiran con `97_retirar_cola.sql`.
- **Cálculo (R1 a R4):** está en `App\Support\Derechos\CalculoDerechos`.
  - **Régimen:** cada noche da desayunos para la mañana siguiente, que valen solo ese día.
  - **Adicionales:** valen del día del cargo a la salida. Un cargo anterior a la entrada vale desde la entrada; uno posterior a la salida, no vale.
  - **Bebés:** cuentan según Admin → Hotel.
  - **Anulaciones:** lo anulado o en no show no da desayunos.
- **Sincronización (`Sincronizador`):** cada relectura toma un candado por reserva y reemplaza las habitaciones y los desayunos de esa reserva.
  - **Revisión periódica:** cada 2 minutos. Guarda una marca de `MODIFICADO` y reintenta las pendientes.
  - **Cola:** cada 10 segundos. Las dos tareas corren solo en producción.
  - **A mano:** `icg:sincronizar [número]` e `icg:cola`.
- **Tablas:** `reserva_habitaciones` y `derechos`. `reservas_ref` guarda cuándo se releyó y si quedó pendiente; `hoteles` guarda la marca de la revisión.
- **Pantalla:** Admin → Desayunos por habitación, solo para el administrador.
  - Busca por reserva o por habitación.
  - Muestra los días, las noches y los adicionales, sin nombres ni contacto.
  - "Leer/Releer del ICG" queda en la auditoría como `DERECHOS_RELEIDOS`.
- **Sin cambios para el usuario:** la emisión de tarjetas y la entrega siguen como en V0 hasta la 4.3 y la 4.5.

## Manual
- P4.2-12: Jesús comparó reservas reales en la pantalla contra el ICG: OK (2026-12-17).
