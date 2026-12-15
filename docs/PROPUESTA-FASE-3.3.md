# Propuesta · Fase 3.3 · Tableros

Aceptada por Jesús el 2026-12-15 (DECISIONES §2.24). El sistema no vende y hoy solo maneja desayunos.

## Tablero del hotel (Indicadores)
Lo ven el administrador (pestaña *Indicadores*) y el gerente (*Indicadores*, su pantalla de inicio). El **selector de periodo** viene por defecto en el mes en curso. Solo cambia lo que se ve, nunca dónde caen los consumos.

1. **Resumen del periodo:** desayunos entregados, costo en USD y en Bs, y precio de referencia con su diferencia contra el costo.
2. **Total por año:** los 12 meses con desayunos, costo USD y costo Bs, y el total del año.
3. **A pagar por restaurante:** desayunos, consumos, ajustes y total a pagar de cada uno. Es la conciliación de dinero, pero en vivo.
4. **Cuadre de desayunos:**
   - entregados por cada restaurante;
   - contingencias por aprobar;
   - desayunos no consumidos de las tarjetas que vencieron en el mes, a favor del hotel.
5. **Buscar por reserva:** su tarjeta, los desayunos entregados por día y restaurante, su costo y los no consumidos si ya venció.
6. **Alertas:**
   - tarjetas anuladas automáticamente en el mes por cancelación en el ICG;
   - tarjetas activas cuya reserva está en un estado que no da desayuno;
   - la alerta de tasa vieja (Fase 3.1).
7. **Rechazos del periodo** (código, motivo, restaurante y momento) e **historial de tasas** del ICG, los dos paginados.
8. **Imprimir:** el tablero sale en PDF.

## Tablero del restaurante
Lo ve su administrativo como pantalla de inicio, con el mismo selector de periodo:
- desayunos entregados, costo en USD y en Bs, y contingencias por aprobar;
- tabla por día con entregas, desayunos y costo;
- se imprime en PDF;
- nunca muestra el precio de venta ni el nombre del huésped.

## Auditoría
- Pestaña nueva del administrador, solo de consulta.
- Paginada en el servidor y con filtro por acción.

## Lo que se dejó fuera
- **Total por tipo de comida:** solo hay desayunos. Se agrega si algún día hay otras comidas.
- **"Lo vendido" de una reserva:** el sistema no vende; se muestra lo entregado y lo no consumido.
