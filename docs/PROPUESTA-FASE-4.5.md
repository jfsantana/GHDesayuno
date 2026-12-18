# Propuesta · Fase 4.5 · Restaurante

- **Rama:** `v0.1`. **Reglas:** R20 a R23 de `docs/V0.1-ALCANCE.md`.
- **Fecha:** 2026-12-17.
- **Forma de trabajo:** por pedido de Jesús, solo para la 4.5 y la 4.6 no hay prueba manual ni aprobación previa. La fase se completa hasta el commit y el push. Las decisiones de §6 las tomó Claude: revísalas y, si alguna no te sirve, se cambia después.

## 1. Qué cambia
- **Búsqueda por habitación en la caja (R20).**
  - El cajero escribe el número de habitación en el mismo campo del código.
  - El sistema busca el ticket activo de esa habitación. Si no hay, busca una contingencia activa de esa habitación.
  - Desde ahí se entrega igual que con el QR.
- **Ocupantes y reserva en pantalla (R21).**
  - Con un ticket de habitación, el cajero ve el número de reserva, la habitación y los nombres de los ocupantes (adulto o niño).
  - Nunca ve teléfono, correo ni montos.
- **Cupo del día (R21).** Además de "Le tocan hoy / Entregados / Quedan", se ven los adicionales que le quedan.
- **Carta blanca VIP (R22).**
  - Al leer, el sistema consulta los campos libres de la reserva en el ICG.
  - Si alguno coincide con los configurados en Admin → Hotel (arranca con `CARGOCOMTC=T`), sale un aviso VIP con los ocupantes y el límite en USD.
  - El límite se lee del campo configurado, que ahora arranca con `LIMITE_CARTA`.
  - El sistema solo avisa: lo de carta blanca el restaurante lo registra en su sistema.
  - El aviso sale aunque el ticket esté agotado, porque ahí es cuando más sirve.
- **Planilla de contingencia (R23):** sin cambios.

## 2. ICG
- Se usan los procedimientos de la 4.2, que ya están firmados: `sp_gh_ocupantes` y `sp_gh_campos_libres`. No hay procedimientos nuevos.
- Si el ICG no responde, se entrega igual: el cupo sale de la base propia (S4). Solo se muestra "El ICG no respondió: sin ocupantes ni carta blanca por ahora".

## 3. Datos
- Lo del ICG no se guarda: los nombres y la carta blanca se piden en cada lectura.
- Migración: si el campo del límite de carta blanca del hotel está vacío, se pone `LIMITE_CARTA`.

## 4. Rechazos
- Habitación sin ticket activo: "La habitación N no tiene ticket activo". Queda en los rechazos como `INEXISTENTE`, con lo escrito.

## 5. Pruebas
- No hay prueba manual (pedido de Jesús).
- La suite automática existente debe seguir pasando, y se agregan pruebas de búsqueda por habitación, ocupantes y carta blanca.

## 6. Decisiones tomadas (para revisar)
1. **Consulta en vivo y no guardada.** Cumple R22 al pie de la letra y no guarda datos personales. El costo es que, con el ICG caído, no hay nombres ni aviso VIP.
2. **Número de habitación en el mismo campo.** De 1 a 5 dígitos es una habitación; 6 caracteres son el código.
3. **Prioridad:** si la habitación tiene ticket del ICG y una contingencia por conciliar, se toma el ticket del ICG.
4. **La regla 7e de V0 cambia como dice R21:** el cajero ve reserva y nombres, pero sigue sin teléfono, correo ni montos.
