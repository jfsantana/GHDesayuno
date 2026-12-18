# Manual del Administrador financiero

Menú: **Indicadores** · **Cierre de pago** · **Ajustes**.

## 1. Indicadores

Los mismos del gerente (ver [04-gerente.md](04-gerente.md) §1). Lo que más te sirve:
- **A pagar por restaurante:** Total, **Pagado** y **Pendiente** en USD de la semana.
- **Cuadre de desayunos.**

## 2. Cierre de pago

Un cierre le paga a **un restaurante** unos **días**, en USD convertidos con la **tasa acordada**.

1. **Nuevo cierre** → restaurante → **Desde** / **Hasta (incluido)** → **Ver los días**.
2. Revisa el detalle: desayunos y costo USD de cada día, **Ajustes** y **Total a pagar**.
3. Escribe la **Tasa acordada (Bs por USD)**. Arriba sale la cotización del ICG de ese día como referencia; si el ICG no la dio, igual escribes la acordada.
4. **Enviar también el correo al restaurante** si tiene correo en su ficha.
5. Cerrar.

**Al cerrar, esos días quedan pagados:** ya no admiten contingencias ni ajustes, y la caja no puede cargar entregas en ellos. Solo el **gerente** puede revertirlo.

No deja cerrar si:
- algún día ya está pagado ("Ya pagado: … Elige otros días");
- hay contingencias por aprobar en esos días. El administrador del hotel debe decidirlas antes.

La lista de cierres filtra por restaurante y estado (pagados o revertidos). Cada uno tiene **Descargar PDF**.

## 3. Ajustes de cuadre

Para corregir un monto a un restaurante **en un día que no está pagado**:
- restaurante, día, **monto en USD** (negativo para descontar, por ejemplo `-12,50`) y **motivo**;
- el ajuste entra en el siguiente cierre de ese día;
- **cada ajuste le llega por correo al gerente**.

Un ajuste en un día ya pagado no se permite: el gerente tendría que revertir ese cierre primero.
