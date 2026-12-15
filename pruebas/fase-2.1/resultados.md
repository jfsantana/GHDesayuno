# Resultados · Fase 2.1 (Emitir tarjeta)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test` · **ICG:** réplica `GESTION_RECREO` por la base puente `GH_DESAYUNO_ICG`.
- **Alcance:** propuesta aprobada en `docs/PROPUESTA-FASE-2.1.md` y DECISIONES §2.17.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-2.1`. Pruebas automáticas en verde y prueba manual en el navegador de escritorio. Jesús decidió cerrar sin la prueba en tableta (P2.1-15).

## Resumen automático
- `php artisan test`: **107 de 107 pruebas en verde**, 2.717 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - 18 son nuevas, en `tests/Feature/Fase2_1/EmitirTarjetaTest.php`.
  - Todas usan `IcgFalso` y ninguna toca el ICG real.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).

## Casos de `docs/PRUEBAS.md`

| ID | Tipo | Cómo se comprobó | Estado |
|---|---|---|---|
| P2.1-01 | A | Una habitación Ocupada con DI (2 adultos y 1 niño).<br>Tarjeta `ACTIVA` con origen `RECEPCION`, vigente del 10 al 13. Tiene una línea **Desayuno** sin cantidad.<br>2 envíos `PENDIENTE` (correo y WhatsApp) con el destino enmascarado; el destino real va cifrado.<br>Auditoría `TARJETA_EMITIDA`: 3 personas por día, sin el contacto completo | **OK** |
| P2.1-02 | A | Reserva inexistente: muestra el motivo y no crea nada | **OK** |
| P2.1-03 | A | Sin check-in (1), preasignada (2), SA, anulada y con check-out: cada una muestra su motivo, no aparece el botón y el POST se rechaza | **OK** |
| P2.1-04 | A | Dos habitaciones, una ocupada y otra anulada: se emite con los 2 pax de la ocupada | **OK** |
| P2.1-05 | A | ICG caído: no aparece el botón y no se crea nada | **OK** |
| P2.1-06 | A | Corrección del contacto:<br>• se escribe en el ICG;<br>• `contacto_cambios` queda enmascarado y marcado como escrito;<br>• los envíos usan el contacto nuevo | **OK** |
| P2.1-07 | A | La escritura en el ICG falla: no se emite y se avisa. Al desmarcar "Guardar en el ICG" se emite y el ICG queda igual | **OK** |
| P2.1-08 | A | Sin teléfono o sin correo, o con datos mal escritos: no se emite. Con los dos datos válidos, sí | **OK** |
| P2.1-09 | A | Con una tarjeta activa no se emite otra; se ofrece Reenviar.<br>Después de extender la reserva en el ICG, el reenvío actualiza la vigencia, conserva lo consumido y registra 2 envíos `REENVIO` y la auditoría | **OK** |
| P2.1-10 | A | Con la tarjeta anterior anulada o vencida se emite otra, con código nuevo | **OK** |
| P2.1-11 | A | Una segunda emisión se rechaza. Además, el índice único de la base impide dos tarjetas activas aunque las emisiones lleguen a la vez | **OK** |
| P2.1-12 | A | Administración, gerencia, cajero y restaurante reciben 403 en consultar, emitir y reenviar | **OK** |
| P2.1-13 | A | 1.000 códigos y tokens:<br>• tokens únicos de 48 caracteres hexadecimales;<br>• códigos de 6 caracteres sin `0 O 1 I L`;<br>• la dirección del QR no contiene la reserva ni el nombre | **OK** |
| P2.1-14 | A | `reservas_ref` guarda el titular y las habitaciones, sin teléfono ni correo. La foto vuelve a calcular la misma regla | **OK** |
| P2.1-15 | M | En el navegador de escritorio, con la réplica (detalle abajo). Falta la tableta | **OK en escritorio** · tableta pendiente |
| P2.1-16 | A | Página del huésped, día 11, con 1 desayuno entregado el día 10 y otro el 11:<br>• hoy: le corresponden 3, entregado 1, pendientes 2;<br>• estadía: entregados 2, pendientes 8;<br>• no muestra nombre, reserva, teléfono ni correo;<br>• con el ICG caído usa la foto y lo avisa | **OK** |
| P2.1-17 | A | La página no tiene formularios ni botones. POST, PUT, PATCH y DELETE responden 405 | **OK** |
| P2.1-18 | A | Token inexistente o mal formado: mensaje sin datos. Tarjeta anulada: muestra "Anulada", sin lo de hoy. La consulta 31 del minuto responde 429 | **OK** |

## Prueba manual (P2.1-15)
- **Montaje:** servidor local en el puerto 8010 con `ICG_REGIMEN_DESAYUNO=SA`, solo en ese proceso. Así hay una reserva con derecho, porque la réplica no tiene habitaciones DI ocupadas hoy. El `.env` no se tocó.
- **Reserva usada:** un grupo de la réplica con 4 habitaciones ocupadas (6 personas), sin dejar datos personales en este archivo.
- **Consultar:** muestra el titular, las 4 habitaciones con sus adultos, la vigencia y 6 desayunos de hoy.
- **Emitir y enviar:** sin corregir el contacto, así que no se escribió nada en el ICG. Muestra el aviso, el código de 6 caracteres y el QR, que apunta a `/t/{token}`.
  - Hoy: 6, entregados 0, pendientes 6.
  - Estadía: pendientes 76, porque las habitaciones salen en fechas distintas.
- **Consultar otra vez:** "Esta reserva ya tiene una tarjeta activa", con el contacto enmascarado y su origen y el botón **Reenviar**.
- **Página del huésped:** código, estado, vigencia, horario, lo de hoy y lo de la estadía. Sin nombre, reserva, teléfono ni correo.
- **Corregido en la prueba:** el aviso de éxito salía dos veces, porque el diseño ya lo muestra.
- **En la base de desarrollo** (`ghdesayuno`) quedaron 1 tarjeta, su foto en `reservas_ref` y 2 envíos `PENDIENTE`. Nada se envía hasta la Fase 2.2.

## Otros cambios de la fase
- Ruta `recepcion.vender` → `recepcion.emitir`. El menú del recepcionista dice "Emitir tarjeta".
- Datos de desarrollo: una sola comida, **Desayuno** (`DES`). Las pruebas de 1.1 y 1.3 se ajustaron al código nuevo.
- Migración `2026_12_17_000001_emitir_tarjeta`:
  - `tarjeta_lineas.cantidad` opcional, con las reglas de la base ajustadas;
  - `reservas_ref.habitaciones`;
  - `envios.destino_cifrado` (cifrado con la clave de la app, para que la 2.2 sepa a dónde enviar).
- P1.1-08: `/t/` ya no da 404, porque ahora es la página del huésped. Un código legible nunca abre una tarjeta.

## Corrección tras la prueba de Jesús (2026-12-15, 13:17)
- **Lo que vio Jesús:** con la tarjeta de la reserva 44207 (estadía del 13 al 18) a las 13:17, la página mostraba 8 pendientes en la estadía. Después del cierre del desayuno (10:30), lo de hoy ya no se puede retirar y se pierde (DECISIONES §2.16).
- **Corrección:**
  - pasada la hora de cierre, hoy queda con 0 pendientes y la estadía cuenta solo los días que faltan: 6 en ese caso;
  - recepción y la página del huésped muestran el aviso "El desayuno de hoy ya cerró (10:30)".
- **Prueba nueva:** `test_despues_del_cierre_lo_de_hoy_ya_no_esta_pendiente`, que compara las 10:30 (9 pendientes) con las 13:17 (6).
- **Suite:** 107 de 107 pruebas en verde.

## Otras correcciones durante la prueba de Jesús
- **Dirección de la app:** abrir la app por `localhost/GHDesayuno/public` usa el PHP 8.4 de Wamp, que no tiene el controlador del ICG, y da "could not find driver". En desarrollo, la app ahora redirige a `APP_URL` (`UsarDireccionDeLaApp`).
- **Registro de fallas del ICG:** `IcgNoDisponible` deja la causa técnica en el registro, sin datos del huésped.
- **`phpunit.xml`:** fuerza `ICG_REGIMEN_DESAYUNO=DI` y quita el desvío de correo, para que las pruebas no dependan del `.env`.
