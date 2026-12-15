# SPEC — Pantallas y comportamiento

Fuente: documento de alcance §4 y arquitectura §5 (`G:\Mi unidad\Facturacion Clientes\GH\proyectos\Desayuno\`), más el prototipo mostrado al hotel. Las reglas de negocio están en `CLAUDE.md` §3; aquí se describe qué ve cada rol.

## 1. Inicio de sesión
- Usuario y contraseña. "Mantener mi sesión abierta". Identidad del hotel (nombre y logo) en lugar de la iglesia.
- Tras entrar, cada rol cae en su pantalla: admin → Panel; gerente → Indicadores; recepcionista → Vender; cajero → Escáner; administrativo de restaurante → su tablero.

## 2. Administrador del hotel (menú de pestañas)
| Pestaña | Reemplaza en `purisima` | Contenido |
|---|---|---|
| Hotel | Iglesias | Nombre, código, ciudad, logo. Remitente del correo, número y plantilla de WhatsApp, texto del mensaje al huésped, correo de alertas y correo del gerente (recibe los reportes de cierre). Estado de conexiones (ICG, correo, WhatsApp), **sin mostrar credenciales**. Tasa del día con su origen y registro manual |
| Periodos | Eventos | Periodos del año en curso (12), comidas entregadas por periodo, estado (Abierto o Cerrado, con la fecha de cierre automático); en cerrados, **Ver reportes**. Sin botón de cierre |
| Restaurantes | Puestos | Lista con empresa, RIF, correo, usuarios y estado. Alta y edición; empresa, RIF y correo obligatorios. **Costos del restaurante:** por cada comida, el costo que se le paga (si se deja vacío, usa el costo base) |
| Comidas | Productos | Nombre, tipo, **precio de venta USD** y **costo base USD**, versión vigente, estado. Editar precio o costo crea versión nueva |
| Usuarios | Equipo | Usuario, nombre, rol, restaurante (solo roles de restaurante), estado |
| Indicadores | Tarjetas | Tablero del hotel (ver §6) |

También aprueba o rechaza las solicitudes de anulación y puede reenviar tarjetas.

## 2b. Gerente del hotel
Pestañas: **Indicadores** (tablero del hotel), **Reportes** (descarga de todos) y **Ajustes de cuadre** (§7b). No configura ni vende.

## 3. Recepcionista
Dos pestañas: **Vender** y **Buscar tarjeta**. Sin tablero.

### 3.1 Vender
- Filtros por tipo (Todas, Desayuno, Almuerzo, Cena, Otro) y búsqueda por nombre.
- Tarjeta por comida con precio USD y botones − / +.
- Pie fijo: total de comidas y total USD, **Vaciar** y **Asignar tarjeta**.
- No hay pago, método de pago, referencia ni nombre libre del cliente (se retiran del sistema base).

### 3.2 Ventana "Asignar tarjeta"
1. Resumen de comidas y total USD.
2. Campos: número de reserva, check-in, check-out.
3. Validar en el ICG con la regla por habitación (DECISIONES §2.15): al menos una habitación Ocupada, con número, régimen DI y sin pasar su salida, y la reserva sin anular → mensaje "Reserva válida" con el nombre del titular, los pax con derecho y las habitaciones; o el motivo del rechazo. *(Esta ventana se rediseña al arrancar la 2.1: el sistema no vende, emite los desayunos que tocan.)*
4. Teléfono (WhatsApp) y correo **de la reserva** traídos del ICG (si la reserva no los tiene, los del ocupante principal), enmascarados y editables. Si falta alguno, recepción lo escribe: no se emite sin él. Lo escrito o corregido se guarda en la reserva del ICG al confirmar.
5. **Confirmar y enviar tarjeta** → genera la tarjeta y encola los envíos por ambos canales.
6. **Si la reserva ya tiene una tarjeta activa**, la ventana lo avisa y el botón pasa a **Agregar a la tarjeta y reenviar**: suma las comidas a esa tarjeta y reenvía el mismo código y QR. Si la tarjeta anterior está anulada, vencida o consumida, se emite una nueva.
7. **Cambio de estadía:** si el huésped extiende o adelanta su salida, recepción usa la misma ventana con las fechas nuevas; lo consumido no cambia, la vigencia toma las fechas del ICG y la tarjeta se reenvía.

### 3.3 Buscar tarjeta
- Busca por número de reserva.
- Las tarjetas de la reserva (como máximo una activa; las anteriores anuladas, vencidas o consumidas se ven como historial): código, estado, fecha y origen (recepción o API ICG), tabla comida / vendidas / entregadas / disponibles, y estado de cada envío por canal.
- Si la reserva se canceló en el ICG (estado 6), la tarjeta ya aparece **Anulada** por el sistema, con motivo "Reserva cancelada en el ICG". Recepción no tiene que hacer nada.
- Acciones en tarjetas activas: **Reenviar por correo**, **Reenviar por WhatsApp**, **Reenviar ambos** (con verificación previa del contacto) y **Solicitar anulación** (pide motivo).

## 4. Mensaje al huésped (correo y WhatsApp)
Nombre del hotel, saludo con el nombre del titular de la reserva, número de reserva, QR, código legible, comidas incluidas con cantidad, vigencia y la frase "Muéstrala en el restaurante del hotel que prefieras". WhatsApp usa la plantilla aprobada por el proveedor.

## 5. Restaurante
### 5.1 Cajero
- Barra "Estás entregando en [restaurante]".
- Escáner de cámara y campo para escribir el código (sirve también para lector USB/Bluetooth).
- Resultado: tarjeta con estado, **nombre del titular** (nunca el número de reserva) y vigencia; por comida, disponibles y botón **Entregar 1**.
- Con anulación solicitada: muestra lo disponible **sin botón de entrega** y el mensaje "Tarjeta en anulación: llame a recepción". Confirmación "Entregado: 1 × … · quedan N · periodo AAAA-MM".
- Rechazos con mensaje claro por motivo. No muestra datos de contacto del huésped.
- **Horario del desayuno:** fuera del horario del hotel (Administración → Hotel) el desayuno se rechaza con "Fuera del horario del desayuno (de HH:MM a HH:MM)". Tope por día: un desayuno por adulto o niño de las habitaciones ocupadas.

### 5.2 Administrativo del restaurante
- Selector de periodo (por defecto el en curso).
- Indicadores: comidas entregadas, por tipo y total de **costo** USD/Bs del periodo. Nunca ve el precio de venta ni el nombre del titular.
- **Entregas de contingencia:** carga de la planilla de su restaurante (ver §9b).
- Tabla por día: desayunos, almuerzos, cenas, total.
- **Descargar reporte** de su restaurante (disponible para periodos cerrados).

## 6. Tablero del hotel (Indicadores)
Indicadores definidos por el usuario (2026-12-14):
- **Total por periodo** (AAAA-MM).
- **Total por año.**
- **Total por tipo de comida** (desayuno, almuerzo, cena, otro).
- **Filtro por reserva:** ver lo vendido y consumido de una reserva.
- **Total costos en bolívares** (con la tasa de cada consumo).
- **Venta contra costo:** precio de venta y costo del periodo, y su diferencia.
- **Total gestionado de pago:** lo que el hotel debe pagar a cada restaurante en el periodo según su corte.
- **Validación de pagos:** cuadre de comidas emitidas por el hotel contra comidas entregadas por cada restaurante, más lo vencido sin consumir (a favor del hotel). No se registran pagos.
- **Alertas:** tarjetas anuladas automáticamente por cancelación, y tarjetas activas cuya reserva está en un estado que no recibe comidas (distinto de 6).

Los totales se muestran en USD y en Bs. Se puede imprimir en PDF.

## 7. Reportes de cierre
Dos por periodo: **cobro por restaurante** (restaurante, fecha, comida, **número de reserva sin nombre**, costo USD, tasa y costo Bs; nunca el precio de venta) y **conciliación del hotel** (lo mismo más precio de venta y diferencia). Formato: **PDF** (toda impresión del sistema es PDF). Cada uno guarda su huella en `cortes_reporte`. Al cerrar el periodo se envían por correo al **gerente del hotel**, no a los restaurantes. El administrador los descarga todos; el administrativo de cada restaurante, solo los suyos.

Las entregas de contingencia sin aprobar al cierre quedan fuera; si se aprueban después, entran en el periodo en curso como "Contingencia AAAA-MM". Los reportes incluyen los **ajustes** como un artículo más, y el saldo vencido no consumido como "a favor del hotel" (no se paga al restaurante).

## 7b. Ajustes de cuadre
Pantalla **solo del gerente del hotel** (`gerente_hotel`): periodo cerrado que se corrige, restaurante, **monto total a cuadrar en USD** escrito a mano (positivo o negativo) y motivo. El sistema muestra y guarda su equivalente en Bs con la tasa del día del registro. Cae en el periodo en curso. No toca tarjetas ni comidas.

## 7c. Paginación y totales
- Toda lista o reporte en pantalla que pueda crecer va paginado en el servidor; los filtros se conservan al cambiar de página.
- Reportes de costos en pantalla: la última línea de cada página muestra **Total de la página** y **Total general del periodo**, en USD y Bs.
- Impresión (PDF): todo el reporte, sin paginar, con el total general al final.

## 8. Procesos programados
- Procesar la cola de envíos cada pocos minutos, con reintentos de espera creciente.
- Marcar `VENCIDA` las tarjetas activas con check-out pasado.
- Cada 15 minutos, revisar en el ICG las reservas de las tarjetas activas o en anulación: estado 6 → **anular la tarjeta automáticamente** y avisar; otro estado que no recibe comidas → solo avisar.
- A las 00:01, traer del API BCV la tasa vigente del día; si falta, alertar al administrador cuando la última tasa tenga más de 3 días.
- Cerrar el periodo del mes a las 12:00 de la medianoche del último día (00:00 del día 1), crear el del mes siguiente y generar los reportes; al arrancar, cerrar cualquier periodo atrasado.

## 9b. Contingencia sin sistema (aprobada por el usuario, 2026-12-14)
Si el portal no responde en un restaurante:
1. El cajero usa la **planilla de contingencia** (PDF que el sistema imprime con anticipación): fecha, hora, **código de 6 caracteres** de la tarjeta (el huésped lo tiene en su correo o WhatsApp aunque no cargue el QR), comida, cantidad y firma del cajero.
2. Cuando vuelve el sistema, el administrativo del restaurante carga la planilla en **Entregas de contingencia**, dentro de las **48 horas**.
3. El sistema valida cada línea: **fecha dentro de check-in/check-out** (si no, se rechaza siempre), tarjeta no anulada ni en anulación en esa fecha, y saldo. La línea aceptada **descuenta el saldo al cargarla**, con fecha, hora y tasa reales, y queda `PENDIENTE`.
4. El administrador del hotel **aprueba o rechaza**. Rechazada, el saldo vuelve a la tarjeta. Lo que no se aprueba no se paga.
5. Al cierre, lo pendiente **queda fuera del reporte**. Si se aprueba después, entra en el periodo en curso como "Contingencia AAAA-MM".
6. Si no hay saldo al cargar (el código se usó dos veces durante la caída), la línea se rechaza y queda registrada para revisión.

## 9. API con el ICG — PENDIENTE DE APROBACIÓN
Pedido nuevo del hotel, **fuera del alcance y de la propuesta aprobados**. No implementar hasta que `docs/PLAN.md` la marque como aprobada.
- El ICG llama a un endpoint del sistema con: número de reserva, check-in, check-out y número de desayunos.
- El sistema valida la reserva, crea la tarjeta (`origen = API_ICG`) con esos desayunos y la envía por correo y WhatsApp sin pasar por recepción.
- Por definir: momento del envío (al confirmar la reserva o al hacer check-in), qué comida de tipo desayuno se asigna, autenticación del ICG, idempotencia ante reenvíos del mismo dato y quién configura el lado del ICG.
