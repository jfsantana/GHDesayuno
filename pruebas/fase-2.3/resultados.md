# Resultados · Fase 2.3 (Buscar, reenviar y anular)

- **Fecha:** 2026-12-15
- **PHP:** 8.3.14 · **Base de pruebas:** MySQL 9.1 `ghdesayuno_test`.
- **Estado de la fase:** **CERRADA** el 2026-12-15 con el visto bueno de Jesús, etiqueta `fase-2.3`. Pruebas automáticas en verde y prueba en pantalla aprobada por Jesús (P2.3-20).

## Qué se hizo
- **Buscar tarjeta** (recepción y administración): por número de reserva o por código. El código acepta minúsculas y espacios.
  - Lo buscado viaja por POST y queda en la sesión, no en la dirección.
  - Por cada tarjeta muestra el estado, la vigencia, los desayunos de hoy y de la estadía, los últimos envíos y el historial.
  - Tarjetas y envíos se paginan en el servidor.
- **Reenviar** por correo, WhatsApp o ambos, con el mismo código y QR. Se puede corregir el contacto, que se escribe en el ICG como en la emisión.
- **Anulación:**
  - Recepción la pide con un motivo de al menos 10 caracteres.
  - El administrador la aprueba (`ANULADA`) o la rechaza (vuelve a `ACTIVA`) en *Administración › Anulaciones*.
  - Esa pantalla también lista las tarjetas que anuló el ICG.
- **`tarjetas:revisar-icg`** (regla 7c): corre cada 15 minutos y **solo en producción**, como `envios:procesar`.
  - **Reserva anulada en el ICG:** la tarjeta pasa a `ANULADA` con usuario sistema.
  - **Check-out** (estado `5`) **de todas las habitaciones:** antes o durante el horario, ese día puede desayunar hasta el cierre. Después del cierre, la tarjeta pasa a `VENCIDA` ese mismo día (DECISIONES §2.19).
  - **Cambio de fechas, habitaciones o personas:** reenvía con la vigencia nueva y el contacto del ICG.
  - **Reserva que deja de dar desayuno sin estar anulada:** avisa una sola vez.
  - **ICG sin respuesta:** no cambia nada.
- Todo queda en auditoría, incluidas las búsquedas.

## Decisiones confirmadas por Jesús (DECISIONES §2.19)
1. **Toda reserva está en el ICG.** Si una no vuelve, se toma como lectura incompleta: no se cambia nada y se reintenta.
2. **Check-out:** antes o durante el horario todavía desayuna hasta el cierre; después del cierre no. El proceso vence la tarjeta ese mismo día, a más tardar 15 minutos después del cierre.
3. **Aviso:** queda marcado en la reserva (`alerta_cancelacion_en`) y se ve como un cartel amarillo al buscarla.

## Resumen automático
- `php artisan test`: **139 de 139 pruebas en verde**, 2.961 verificaciones (`phpunit.txt`, `phpunit-junit.xml`).
  - Se corre con `XDEBUG_MODE=off`: con Xdebug activo, PHP 8.3.14 se cae (segmentation fault) en P2.2-05 (excepción de conexión simulada). Pasa igual con el código ya cerrado de la 2.2, así que es del entorno y no de esta fase.
  - 21 son nuevas, en `tests/Feature/Fase2_3/BuscarReenviarAnularTest.php`.
- `vendor/bin/pint --test`: sin observaciones (`pint.txt`).
- No se corrió `tarjetas:revisar-icg` contra la réplica: al reenviar por cambios saldrían correos, aunque fuera al buzón de desvío.

## Casos de `docs/PRUEBAS.md`
P2.3-01 a P2.3-19: **OK** (automáticas). P2.3-20 (en pantalla con la réplica): **OK**, Jesús probó búsqueda, reenvío, solicitud y aprobación de la anulación.

Durante la prueba se recompiló el CSS (`npm run build`) porque el menú de 7 pestañas usaba clases nuevas de Tailwind.
