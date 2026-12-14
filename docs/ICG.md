# ICG — Contrato de integración

Fuente: arquitectura técnica §4. **El esquema real del ICG todavía no se conoce**; se levanta en GHINN en la Fase 1. Todo lo marcado *por confirmar* sale de ese levantamiento.

## Reglas
- La aplicación entra al ICG con una cuenta de SQL Server propia (`gh_desayunos_lectura`) de permisos mínimos.
- **Lee solo** las vistas `v_gh_reserva` y `v_gh_huesped`.
- **Escribe solo** ejecutando `sp_gh_actualizar_contacto` (permiso `EXECUTE`), que cambia teléfono y correo **del pagador de la reserva** en una transacción y devuelve el valor anterior.
- Nunca consultar ni modificar tablas internas del ICG desde Laravel.
- Las vistas y el procedimiento se crean en la base del ICG o en una base propia de la misma instancia, según admita el proveedor del ICG. Se versionan como scripts en `database/icg/`.

## Vistas (columnas mínimas, nombres de origen por confirmar)
`v_gh_reserva`: `num_reserva`, `check_in`, `check_out`, `estado`, `id_pagador`, `nombre_pagador`.
`v_gh_huesped`: `id_pagador`, `nombre`, `telefono`, `correo`. Devuelve el contacto **de quien paga la reserva**, no de cada huésped o habitación.

## Respuestas del usuario (2026-12-14)
- **Estados de la reserva:**

  | Código | Estado | ¿Recibe comidas? |
  |---|---|---|
  | 1 | Sin confirmar | No |
  | 3 | Confirmada | **Sí** |
  | 5 | Ocupada | **Sí** |
  | 6 | Anulada | No |

  Los códigos **2 y 4 no se usan** (confirmado por el usuario). Cualquier otro código que aparezca **no** recibe comidas. Los códigos permitidos van en configuración (`config/desayunos.php`), no en el código.
- **Contacto:** el del cliente que paga la reserva, aunque tenga varias habitaciones o huéspedes.
- **Cancelación:** si la reserva pasa a `6`, la tarjeta se anula **automáticamente** (proceso cada 15 minutos), sin aprobación.
- **Cambio de estadía:** con la reserva en `3` o `5` se pueden adicionar comidas; la vigencia toma las fechas actuales del ICG.

Por confirmar en el levantamiento:
- Tablas y claves de reservas y huéspedes.
- Cómo se identifica al pagador de la reserva y dónde viven su teléfono y correo.
- Permisos y disparadores que se activan al cambiar esos campos.

## Procedimiento
`sp_gh_actualizar_contacto @id_pagador, @telefono, @correo` → devuelve `telefono_antes`, `correo_antes`. Los parámetros nulos no cambian el campo.

## En Laravel
- Interfaz `App\Support\Icg\IcgGateway` con `buscarReserva(string $numero): ?ReservaIcg`, `contactoPagador(string $idPagador): ?ContactoIcg` y `actualizarContacto(string $id, ?string $tel, ?string $correo): ContactoAnterior`.
- Implementación real `IcgSqlServer` (conexión `icg`). Doble para pruebas `IcgFalso` (en memoria).
- Toda falla de conexión se traduce a una excepción de dominio con mensaje en español para recepción.

## Desarrollo local
Instancia `DESKTOP-MVCGQ34\SQL_LOCAL_JSANTA`:
- **`GESTION_RECREO`**: réplica del ICG de GHINN, con su estructura y **datos reales de huéspedes**. Es la base del levantamiento técnico de la Fase 1. **No se crean objetos dentro de ella.**
- **`GH_DESAYUNO_ICG`**: base puente propia en la misma instancia. Aquí van las vistas `v_gh_reserva` y `v_gh_huesped` (leen `GESTION_RECREO` con nombres de tres partes), el procedimiento `sp_gh_actualizar_contacto` y la cuenta `gh_desayunos_lectura`. Es el mismo esquema que se instalará en cada hotel, según admita el proveedor del ICG.
- Laravel se conecta solo a `GH_DESAYUNO_ICG` (conexión `icg`), nunca directo a `GESTION_RECREO`.

### Cuidados con datos reales
- **Escritura de contacto:** la réplica está aislada y no se sincroniza hacia el ICG de producción. Estado: **CONFIRMADO** por el usuario el 2026-12-14. Se puede probar `sp_gh_actualizar_contacto` contra `GESTION_RECREO`; las pruebas automatizadas siguen con `IcgFalso`.
- **Envíos:** fuera de `production`, todo correo y WhatsApp se desvía a `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS`; nunca sale a un contacto leído del ICG.
- **Privacidad:** ningún nombre, teléfono, correo ni número de reserva real va a seeders, pruebas, capturas, documentación ni commits. Para pruebas automatizadas se usan datos inventados con `IcgFalso`.

## Variables de `.env`
`ICG_DB_HOST`, `ICG_DB_PORT`, `ICG_DB_DATABASE` (`GH_DESAYUNO_ICG`), `ICG_DB_USERNAME` (`gh_desayunos_lectura`), `ICG_DB_PASSWORD`, `ICG_DB_ENCRYPT`, `ICG_DB_TRUST_SERVER_CERTIFICATE`. Nunca en la tabla `hoteles`.
