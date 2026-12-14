# Resultados · Fase 0 (Entorno)

- **Fecha:** 2026-12-14
- **PHP:** 8.3.14 (Wamp, ZTS x64) con `sqlsrv` y `pdo_sqlsrv`
- **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`
- **Estado de la fase:** **CERRADA** el 2026-12-14 con el visto bueno del usuario. Etiqueta `fase-0`.

## Resumen automático
- `php artisan test`: **242 pruebas, 242 en verde**, 2.372 verificaciones (`phpunit.txt`, `phpunit-junit.xml`). Incluye las 237 heredadas de `purisima`, que se reemplazan en la Fase 1.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Caso | Resultado | Estado |
|---|---|---|---|---|
| P0-01 | M | Abrir el sitio por el vhost HTTPS | `https://ghdesayuno.local` carga el inicio de sesión con certificado verificado por Windows; `http://` redirige a `https://` (301) | **OK** |
| P0-02 | A | `php artisan test` | 242/242 en verde sobre `ghdesayuno_test` | **OK** |
| P0-03 | M | `php artisan migrate` sobre `ghdesayuno` vacía | Corrió sin errores (17 migraciones) | **OK** |
| P0-04 | M | `php artisan icg:probar` | Responde desde `GH_DESAYUNO_ICG` con `gh_desayunos_lectura` (`icg-probar.txt`) | **OK** |
| P0-05 | A | Desvío de correo y WhatsApp fuera de production | 5 pruebas `test_p0_05_*` en verde | **OK** |
| P0-06 | M | `sqlsrv` y `pdo_sqlsrv` en CLI y Apache | CLI: cargadas. Apache (sitio `ghdesayuno.local`): PHP 8.3.14 con `sqlsrv` y `pdo_sqlsrv` cargadas (archivo de comprobación temporal, ya borrado) | **OK** |

## Observaciones
- El título del inicio de sesión todavía dice "Eventos Parroquiales" (marca de `purisima`). Se cambia en la Fase 1.3 al adaptar la identidad del hotel.
- `curl` necesita `--ssl-no-revoke` porque la CA local no publica lista de revocación; los navegadores no lo piden.
