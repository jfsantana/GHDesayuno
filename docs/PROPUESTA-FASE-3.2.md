# Propuesta · Fase 3.2 · Cierre del periodo y reportes

Confirmada por Jesús el 2026-12-15 (DECISIONES §2.23).

## Cierre automático
- El proceso `periodos:cerrar` corre cada hora en producción. A las 00:00 del día 1 cierra el mes anterior.
- Si el servidor estuvo apagado, cierra los meses atrasados en la siguiente vuelta.
- Nadie cierra a mano: no hay botón ni ruta.
- Al cerrar el mes:
  1. el periodo pasa a `CERRADO`;
  2. se crea el periodo del mes en curso;
  3. se generan los 5 reportes en PDF, cada uno con su huella SHA-256 en `cortes_reporte`;
  4. se envían por correo al gerente del hotel.
- Un consumo aprobado de un mes cerrado no se puede cambiar ni borrar.
- Las contingencias pendientes al cierre quedan fuera. Si se aprueban después, entran en el mes en curso como "Contingencia AAAA-MM".

## Los 5 reportes
Solo cuentan los consumos aprobados. Una línea por **entrega**, no por desayuno.

| # | Reporte | Contenido | Quién lo ve |
|---|---|---|---|
| 1 | Consolidado del restaurante | Por día: entregas, desayunos, costo USD, tasa y costo Bs. Luego las contingencias de meses anteriores, los ajustes y el total a cobrar | Su restaurante y el hotel |
| 2 | Detalle del restaurante | Por entrega: fecha y hora, reserva sin nombre, desayunos, costo USD, tasa, costo Bs, quién escaneó (o quién cargó y aprobó la contingencia) | Su restaurante y el hotel |
| 3 | Conciliación completa del hotel | Por restaurante y día: desayunos, precio de venta USD y Bs, costo USD y Bs, diferencia, con la tasa de ese día | Administrador y gerente |
| 4 | Conciliación de cantidades | Por restaurante y día: desayunos escaneados y de contingencia, sin dinero. Desayunos no consumidos de las tarjetas que vencieron ese mes, a favor del hotel | Administrador y gerente |
| 5 | Conciliación de dinero | Por restaurante: costo USD y Bs, contingencias anteriores, ajustes y total a pagar; total del hotel. Como información, el valor al costo de los desayunos no consumidos (no se paga a nadie) | Administrador y gerente |

- **En pantalla:** paginados en el servidor; cada página termina con el total de la página y el total general del periodo.
- **En PDF:** todo el reporte, sin paginar, con el total general al final.
- Al descargar se comprueba la huella: si el archivo fue alterado, no se entrega y se avisa.

## Desayunos no consumidos
- Al vencer una tarjeta por check-out, el sistema guarda cuántos desayunos le tocaban en su estadía y no se usaron. Para eso cuenta con el ICG los desayunos de cada día.
- Se muestran en los reportes 4 y 5 solo como información: no se le pagan al restaurante.

## Ajustes de cuadre
- Pantalla solo del gerente (`gerente_hotel`), con:
  - el mes cerrado que se corrige;
  - el restaurante;
  - el monto en USD, positivo o negativo;
  - el motivo.
- El sistema calcula el equivalente en Bs con la tasa del día del registro.
- El ajuste cae en el mes en curso como "Ajuste AAAA-MM". No toca tarjetas ni comidas, y queda auditado.

## Fuera de esta fase
- Tableros: Fase 3.3.
