# Propuesta · Fase 2.5 (Contingencia sin sistema)

Proceso confirmado por Jesús el 2026-12-15. Las decisiones quedan en DECISIONES §2.21.

## Planilla
- La imprime el **administrativo del restaurante** desde *Contingencia*, como un PDF generado en el servidor con `barryvdh/laravel-dompdf`, la misma librería que usarán los reportes de la 3.2.
- **Va en blanco:** hotel, restaurante, horario del desayuno y las columnas fecha, hora, código de la tarjeta (6 caracteres), cantidad de desayunos y firma del cajero.
- **No lleva** datos de huéspedes ni la columna "comida": solo hay desayuno.

## Carga (administrativo del restaurante, solo para su restaurante)
Escribe las líneas de la planilla. El sistema valida cada una por separado:

| Motivo | Cuándo |
|---|---|
| `FUERA_DE_PLAZO` | **Nuevo.** Pasaron más de 48 h desde la entrega, o la fecha y hora son futuras |
| `INEXISTENTE` | El código no es de ninguna tarjeta |
| `ANULADO` | En esa fecha y hora la tarjeta ya estaba anulada |
| `EN_ANULACION` | En esa fecha y hora tenía la anulación solicitada |
| `FUERA_DE_HORARIO` | La hora está fuera del horario del desayuno del hotel |
| `VENCIDO` | La fecha está fuera de la vigencia de la tarjeta. Si la tarjeta venció después de esa fecha, la línea sí se acepta |
| `SIN_DERECHO_HOY` | Ese día no le tocaba desayuno, por ejemplo antes del check-in |
| `AGOTADO` | La cantidad pasa de lo que le quedaba ese día. Es el control del código usado dos veces durante la caída |

- **Línea aceptada:** se crea un consumo por desayuno, `CONTINGENCIA` y `PENDIENTE`, con:
  - la fecha y hora reales y el periodo de esa fecha;
  - la tasa de ese día (o la última anterior) y el costo de ese restaurante.
  - Ya descuenta de lo de ese día.
- **Línea rechazada:** queda en `escaneos_rechazados` con origen `CONTINGENCIA`, la fecha, la hora y la cantidad, para revisarla.

## Aprobación (administrador del hotel, pestaña *Contingencia*)
- Ve las líneas pendientes, paginadas, con el restaurante, la fecha y hora, el código, la cantidad y quién las cargó.
- **Aprobar:** la línea pasa a `APROBADO`. Si el periodo de su fecha ya está cerrado, entra en el periodo en curso ("Contingencia AAAA-MM").
- **Rechazar:** la línea pasa a `RECHAZADO` y esos desayunos vuelven a quedar disponibles ese día.
- Todo queda en auditoría.
- Lo que siga pendiente al cierre queda fuera del reporte. El cierre y los reportes son de la Fase 3.2.
