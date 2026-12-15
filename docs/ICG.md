# ICG — Contrato de integración

Levantamiento técnico hecho el 2026-12-14 sobre `GESTION_RECREO`, la réplica del ICG (FrontHotel) de GHINN. Solo se miraron estructura y conteos: ningún dato de huéspedes va en este documento.

## Reglas
- La aplicación entra al ICG con una cuenta de SQL Server propia (`gh_desayunos_lectura`) de permisos mínimos.
- **Solo ejecuta** cuatro procedimientos de la base puente: `sp_gh_reserva`, `sp_gh_contacto`, `sp_gh_estados` y `sp_gh_actualizar_contacto`.
- Nunca consulta ni modifica tablas del ICG desde Laravel. La prueba `test_laravel_nunca_consulta_tablas_del_icg` lo vigila.
- Los procedimientos se versionan como scripts en `database/icg/`.

## Tablas del ICG que se usan

| Tabla | Clave | Uso |
|---|---|---|
| `HRESERVASCAB` | `IDHOTEL, SERIE, IDRESERVA` | Cabecera de la reserva: fechas, estado, titular, teléfono y correo |
| `HOCUPANTESRESERVA` | `IDHOTEL, SERIE, IDRESERVA, IDLINEA, ORDEN` | Ocupantes: respaldo del teléfono y el correo |
| `HESTADOSRESERVASCAB` | `CODIGO` | Catálogo de estados de la cabecera (solo de referencia) |

Columnas usadas de `HRESERVASCAB`: `IDHOTEL`, `SERIE`, `IDRESERVA`, `FECHAENTRADA`, `FECHASALIDA`, `ESTADORESERVA`, `OCUPANTE` (titular), `TELEFONO` (nvarchar 15) y `EMAIL` (nvarchar 255). De `HOCUPANTESRESERVA`: `IDLINEA`, `ORDEN`, `TELEFONO` y `EMAIL`.

- **Número de reserva:** `IDRESERVA`, entero, único dentro de `IDHOTEL` + `SERIE`. Es el que escribe recepción. En la réplica hay un hotel (`IDHOTEL` 1) y una serie (`AFAA`). Van en `.env`: `ICG_ID_HOTEL` y `ICG_SERIE`.
- **Fechas:** `FECHAENTRADA` y `FECHASALIDA` de la cabecera, sin hora.
- **Estado:** `ESTADORESERVA` de la cabecera. Las líneas (`HRESERVAS.ESTADO`) usan otro catálogo (`HESTADOSRESERVA`) y no se usan.
- **No se usan:** `HRESERVAS.PAGADOR` está vacío en todas las líneas. `CODEMPRESA` y `FACTURARA` indican a quién se factura (empresa o agencia), no a quién enviar la tarjeta.
- **Disparador del ICG:** `HRESERVASCAB_UPDATEMODIFICADO` pone `MODIFICADO = GETDATE()` en cada cambio de la cabecera, incluida la corrección de contacto. Es el comportamiento normal del ICG.

## Estados de la reserva (`HESTADOSRESERVASCAB`)

| Código | Estado | ¿Recibe comidas? |
|---|---|---|
| 0 | Presupuestada | No |
| 1 | Sin confirmar | No |
| 3 | Confirmada | **Sí** |
| 5 | Ocupada | **Sí** |
| 6 | Anulada | No (anula la tarjeta automáticamente) |
| 7 | No show | No |
| 9 | Sin facturar | No |
| 10 | Finalizada | No |

Los códigos 2 y 4 no existen en el ICG (el usuario confirmó que no se usan). Los que reciben comidas van en `config/desayunos.php` (`icg.estados_con_servicio`).

## Contacto de la tarjeta (DECISIONES §2.14)
Para cada canal (WhatsApp y correo), el primer dato válido en este orden:
1. Teléfono y correo de la reserva (`HRESERVASCAB`).
2. Los del ocupante principal: el primero, por línea y orden, que tenga ese dato.
3. Si no hay ninguno válido, **recepción lo escribe** y no se emite la tarjeta sin él. Se guarda en la reserva del ICG.

Válido: un correo con formato correcto, y un teléfono de al menos 7 dígitos. Cobertura medida en la réplica: de 94 reservas activas (estados 3 y 5), 83 tienen correo y 91 teléfono en la cabecera; con el ocupante suben a 86 y 93; una no tiene ningún dato.

## Procedimientos (base puente `GH_DESAYUNO_ICG`)

| Procedimiento | Parámetros | Devuelve |
|---|---|---|
| `sp_gh_reserva` | `@idhotel, @serie, @idreserva` | `num_reserva, check_in, check_out, estado, titular` |
| `sp_gh_contacto` | `@idhotel, @serie, @idreserva` | `num_reserva, titular, telefono_reserva, correo_reserva, telefono_ocupante, correo_ocupante` |
| `sp_gh_estados` | `@idhotel, @serie, @reservas` (lista separada por comas) | `num_reserva, check_in, check_out, estado` de cada una |
| `sp_gh_actualizar_contacto` | `@idhotel, @serie, @idreserva, @telefono, @correo` | `telefono_antes, correo_antes`. Un parámetro nulo no cambia el campo. Si la reserva no existe, error 50001 |

## Seguridad: firma con certificado (DECISIONES §3.4)
- Los cuatro procedimientos están **firmados** con el certificado `gh_desayunos_firma`. La clave privada se genera al azar y se borra al firmar: nadie puede firmar otra cosa con él.
- En la base del ICG existe el mismo certificado (solo la parte pública) y un **usuario ligado al certificado, sin login**, con `SELECT` solo en las columnas listadas arriba y `UPDATE` solo en `TELEFONO` y `EMAIL` de `HRESERVASCAB`.
- `gh_desayunos_lectura` tiene `EXECUTE` en los cuatro procedimientos y nada más. En la base del ICG tiene un usuario **sin ningún permiso**: lo exige el disparador del ICG, que corre fuera de la firma. Sus consultas directas se rechazan.
- Objetos creados en la base del ICG: el certificado `gh_desayunos_firma`, el usuario `gh_desayunos_firma` y el usuario `gh_desayunos_lectura`. No se crean tablas, vistas ni procedimientos ahí. **En producción hay que pedir permiso al proveedor del ICG para estos tres objetos.**

### Instalación
```
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> PUENTE=GH_DESAYUNO_ICG -i database/icg/01_procedimientos.sql
sqlcmd -S <instancia> -E -v ICG_BASE=<base del ICG> PUENTE=GH_DESAYUNO_ICG -i database/icg/02_firma.sql
```
Cada vez que se cambie un procedimiento hay que volver a correr `02_firma.sql`, porque modificarlo borra su firma. Para deshacer todo está `99_retirar.sql`. La base puente, el login y su clave se crearon en la Fase 0; la clave solo está en `.env`.

## En Laravel
- Interfaz `App\Support\Icg\IcgGateway`:
  - `buscarReserva($numero): ?ReservaIcg`
  - `contacto($numero): ?ContactoIcg`
  - `actualizarContacto($numero, $telefono, $correo): ContactoAnterior`
  - `estados(array $numeros): array`
- `ReservaIcg` sabe si recibe comidas y, si no, da el motivo en español. `ContactoIcg` aplica el orden del contacto.
- Implementación real `IcgSqlServer` (conexión `icg`, espera de conexión de 5 segundos). Doble `IcgFalso` en memoria: `tests/TestCase.php` lo usa siempre.
- Toda falla de conexión lanza `IcgNoDisponible`, con mensaje en español para recepción. Una reserva inexistente al corregir el contacto lanza `ReservaInexistente`.
- Comandos de consola:
  - `php artisan icg:probar`: comprueba la conexión.
  - `php artisan icg:reserva <número>`: consulta una reserva, con el contacto enmascarado.

## Desarrollo local
Instancia `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`:
- **`GESTION_RECREO`:** réplica restaurada del respaldo del 2026-12-14, con **datos reales de huéspedes**.
- **`GH_DESAYUNO_ICG`:** base puente con los procedimientos y la cuenta `gh_desayunos_lectura`. Laravel se conecta solo aquí.

### Cuidados con datos reales
- **Escritura de contacto:** la réplica está aislada y no se sincroniza hacia el ICG de producción (CONFIRMADO por el usuario el 2026-12-14). Las pruebas automatizadas usan `IcgFalso`.
- **Envíos:** fuera de `production`, todo correo y WhatsApp se desvía a `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS`.
- **Privacidad:** ningún nombre, teléfono, correo ni número de reserva real va a seeders, pruebas, capturas, documentación ni commits. Las comprobaciones manuales comparan con huellas (hash), sin mostrar datos.

## Variables de `.env`
`ICG_DB_HOST`, `ICG_DB_PORT`, `ICG_DB_DATABASE` (`GH_DESAYUNO_ICG`), `ICG_DB_USERNAME` (`gh_desayunos_lectura`), `ICG_DB_PASSWORD`, `ICG_DB_ENCRYPT`, `ICG_DB_TRUST_SERVER_CERTIFICATE`, `ICG_ID_HOTEL` y `ICG_SERIE`. Nunca en la tabla `hoteles`.
