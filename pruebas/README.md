# Resultados de pruebas por fase

Una carpeta por fase de desarrollo de `docs/PLAN.md`. Cada una guarda la evidencia con la que se cerró la fase (regla de cierre, punto 6).

| Archivo | Contenido |
|---|---|
| `resultados.md` | Fecha, versión de PHP, resumen y estado de **cada caso** de `docs/PRUEBAS.md` de la fase (automático `A` o manual `M`), con observaciones. |
| `phpunit-junit.xml` | Reporte JUnit de `php artisan test` completo (incluye la regresión de fases anteriores). |
| `phpunit.txt` | Salida resumida de `php artisan test`. |
| `pint.txt` | Salida de `vendor/bin/pint --test`. |
| Capturas (`.png`) | Solo de pruebas manuales que lo necesiten, **sin datos reales de huéspedes**. |

Reglas:
- Nunca guardar claves, el contenido de `.env` ni datos reales de `GESTION_RECREO`.
- Si una prueba falla, la fase sigue abierta: se corrige y se vuelven a generar **todos** los resultados.
- Con la fase al 100% y el visto bueno del usuario, se hace commit y etiqueta `fase-X.Y`.
