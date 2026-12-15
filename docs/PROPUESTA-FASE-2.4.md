# Propuesta · Fase 2.4 (Lectura del QR y entrega)

Proceso confirmado por Jesús el 2026-12-15. Las decisiones quedan en DECISIONES §2.20.

## Qué hace el cajero
1. **Entra** y solo ve su pantalla, con la barra "Estás entregando en [restaurante]".
2. **Lee la tarjeta** de una de tres formas:
   - con la cámara, que lee el QR con la dirección `/t/{token}`;
   - con el código de 6 caracteres escrito;
   - con un lector USB o Bluetooth, que escribe como un teclado.
3. **El sistema consulta el ICG en línea.** Si tarda más de 5 segundos o falla, usa la última lectura guardada (`reservas_ref`) y lo indica en pantalla.
4. **Ve en pantalla:**
   - el nombre del titular, nunca el número de reserva, el teléfono ni el correo;
   - la vigencia;
   - los desayunos que le tocan hoy, los entregados y los que le quedan.
5. **Elige la cantidad:** el selector empieza en 1 y llega hasta lo que le queda hoy. Luego pulsa **Entregar**.
6. **Confirmación:** "Entregado: N × Desayuno · quedan M hoy · periodo AAAA-MM".

## Entrega segura
- **Bloqueo:** la tarjeta se bloquea en una transacción y lo que queda se vuelve a calcular dentro de ella. Nunca se entrega más de lo que le queda hoy, aunque dos cajeros la lean a la vez.
- **Operación única:** cada entrega lleva un identificador (`operacion`). Si llega dos veces, se registra una sola.
- **Un consumo por desayuno**, con:
  - el periodo del mes y el restaurante del cajero;
  - el precio de la comida y el costo vigente de ese restaurante;
  - la tasa y el costo en Bs.
- **El cajero nunca ve montos.**

## Tasa de cambio
- Se lee de la tabla `COTIZACIONES` del ICG (moneda `2`, dólar) con un procedimiento firmado nuevo, `sp_gh_tasa`, de solo lectura. Se guarda en `tasas_cambio` con origen `ICG`.
- Si el ICG todavía no tiene la tasa del día, se usa la última anterior.
- Si no hay ninguna tasa, no se entrega: el cajero ve "No hay tasa de cambio: avisa al administrador" y queda en auditoría.
- La Fase 3.1 ya no necesita el API del BCV. Solo queda el registro manual de respaldo y la alerta de tasa vieja.

## Rechazos (todos se registran en `escaneos_rechazados`)

| Motivo | Cuándo |
|---|---|
| `INEXISTENTE` | El código no es de ninguna tarjeta |
| `ANULADO` | La tarjeta está anulada |
| `VENCIDO` | La tarjeta venció o hoy está fuera de su vigencia |
| `EN_ANULACION` | Tiene la anulación solicitada: ve lo disponible, no puede entregar y se le pide llamar a recepción |
| `FUERA_DE_HORARIO` | **Nuevo.** Fuera del horario del desayuno del hotel |
| `SIN_DERECHO_HOY` | **Nuevo.** Hoy no le toca desayuno: sin check-in, check-out después del cierre o solo alojamiento |
| `AGOTADO` | Ya retiró todo lo de hoy |

## Fuera de esta fase
- **Contingencia sin sistema** (planilla PDF, carga en 48 h y aprobación): pasa a la **Fase 2.5**.
