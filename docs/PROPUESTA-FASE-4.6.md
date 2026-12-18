# Propuesta · Fase 4.6 · Cierre financiero

- **Rama:** `v0.1`. **Reglas:** R30 a R39 de `docs/V0.1-ALCANCE.md`.
- **Fecha:** 2026-12-17.
- **Forma de trabajo:** por pedido de Jesús, solo para la 4.5 y la 4.6 no hay prueba manual ni aprobación previa. La fase se completa hasta el commit y el push. Las decisiones de §8 las tomó Claude: revísalas y, si alguna no te sirve, se cambia después.

## 1. Cierre de pago (R34)
- Lo hace el **administrador financiero**, en el menú "Cierre de pago".
- **Pasos:**
  1. Elige el restaurante y los días: uno solo o un rango.
  2. El sistema muestra cada día con sus desayunos y su costo en USD, los ajustes de esos días y el total.
  3. Muestra también la **cotización del ICG** del último día del rango, como referencia.
  4. El financiero escribe la **tasa acordada**, marca si se avisa al restaurante y cierra.
- **Al cerrar:**
  - los días quedan **pagados** para ese restaurante;
  - sus entregas y ajustes quedan ligados al cierre;
  - se genera el **reporte en PDF**, con su **huella** (SHA-256) para comprobar que no cambió.
- **El reporte lleva:**
  - restaurante, días, desayunos y USD por día;
  - desayunos por tipo de ticket;
  - ajustes, total en USD, tasa acordada y su equivalente en Bs;
  - quién cerró y cuándo.

## 2. Correos (R35)
- Van al **gerente** y al **financiero** (los correos de Admin → Hotel) y, si se marca, al **restaurante** (el correo de su ficha).
- Llevan el PDF y el texto "Se inició el proceso de pago de este periodo".
- Si el correo falla, el cierre no se pierde: queda en la auditoría y en el registro.

## 3. Bloqueo (R36)
Un día pagado no admite, para ese restaurante:
- líneas de la planilla de contingencia con esa fecha (motivo nuevo `DIA_PAGADO`);
- aprobar una contingencia de ese día;
- ajustes con esa fecha.

## 4. Reverso (R37)
- Solo el **gerente**, con motivo, en "Cierres de pago". Se puede aunque el cierre ya esté pagado.
- **Al revertir:**
  - el cierre queda **revertido** (no se borra; el PDF se conserva);
  - los días vuelven a quedar abiertos;
  - se envía el correo de corrección a quienes recibieron el cierre.

## 5. Ajustes de cuadre (R38)
- Ahora los hace el **financiero**, en "Ajustes".
- **Datos:** restaurante, día, monto en USD (positivo o negativo, distinto de cero) y motivo.
- Solo a un día **no pagado** de ese restaurante.
- Cada ajuste envía un **correo al gerente**.

## 6. Restaurante (R39)
- El administrativo del restaurante ve sus **cierres pagados** (los vigentes) y descarga el mismo PDF.

## 7. Tableros (R30)
- Todo sigue en USD.
- En "A pagar por restaurante" se agregan las columnas **Pagado USD** y **Pendiente USD** de la semana.

## 8. Decisiones tomadas (para revisar)
1. **Solo días anteriores a hoy:** hoy no se puede cerrar, porque el desayuno de hoy sigue abierto. Así la caja nunca choca con un día pagado.
2. **No se cierra con contingencias pendientes** de aprobar en esos días: primero se aprueban o se rechazan.
3. **Sin días vacíos ni solapes:**
   - no se cierra un rango sin desayunos ni ajustes;
   - un día no puede estar en dos cierres vigentes del mismo restaurante.
4. **Cotización de referencia:** la del ICG para el último día del rango. Si el ICG no responde, se cierra igual: la referencia queda vacía.
5. **El reverso no borra nada:** el cierre y su PDF quedan con estado "Revertido". Uno nuevo genera otro PDF.
6. **Ajustes de V0:** los viejos se muestran como están. Los nuevos llevan el día y la semana de ese día.
7. **El gerente ya no hace ajustes:** queda solo con el reverso.

## 9. Pruebas
- No hay prueba manual (pedido de Jesús).
- La suite existente debe seguir pasando, y se agregan pruebas de cierre, bloqueo, reverso, ajustes, correos, PDF con huella y cierres del restaurante.
