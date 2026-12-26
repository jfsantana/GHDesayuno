# Resultados · Fase 4.7 · La comida sale del artículo del ICG

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.7.md`, aceptada por Jesús el 2026-12-18.
- **Estado:** cerrada el 2026-12-18 a pedido de Jesús ("cierra 4.7"). Etiqueta `v0.1-fase-4.7`.
  - P4.7-10 OK: el buscador funciona.
  - P4.7-11 (relectura y entrega en caja) sin resultado informado.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 242 de 242, 1888 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.7-01 a 09 | `tests/Feature/Fase4_7/ComidaPorArticuloTest.php` | ídem |
| Pruebas adaptadas | P1.1-01, P1.3-02/03 y otra de comidas, P4.1-08/09, P4.2-06 | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración `2026_12_26_000001_comida_por_articulo_icg` | Aplicada, revertida y vuelta a aplicar dos veces en la base de desarrollo | — |

## Manuales (pendientes, Jesús)
1. **P4.7-10:** instalar el procedimiento nuevo en la réplica (01 y luego 02, porque cambiar procedimientos borra las firmas):
   ```
   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database/icg/01_procedimientos.sql
   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database/icg/02_firma.sql
   ```
   Luego, en Admin → Comidas, buscar "desayuno" en el campo "Artículo del ICG".
   - **2026-12-18:** Claude lo instaló en la réplica a pedido de Jesús (01 y 02, sin errores).
     - Desde la aplicación, "desay" trae 11 artículos (2660 Desayuno Inc primero, como régimen con desayuno), y 2660 y 2173 se encuentran exactos.
     - Se corrigió el procedimiento: la base del ICG distingue mayúsculas y "desayuno" no encontraba "DESAYUNO". Ahora busca sin distinguir mayúsculas ni acentos.
     - Falta que Jesús lo vea en pantalla.
2. **P4.7-11:** `php artisan icg:sincronizar` para releer las reservas.
   - Ver que un ticket con régimen DI y un adicional tiene las dos comidas.
   - Entregar en la caja: primero el régimen.
   - Ver los costos en Indicadores.
