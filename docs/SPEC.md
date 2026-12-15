# SPEC — Pantallas y comportamiento

Fuente: documento de alcance §4 y arquitectura §5 (`G:\Mi unidad\Facturacion Clientes\GH\proyectos\Desayuno\`), más el prototipo mostrado al hotel. Las reglas de negocio están en `CLAUDE.md` §3; aquí se describe qué ve cada rol.

## 1. Inicio de sesión
- Usuario y contraseña. "Mantener mi sesión abierta". Identidad del hotel (nombre y logo) en lugar de la iglesia.
- Tras entrar, cada rol cae en su pantalla: admin → Panel; gerente → Indicadores; recepcionista → Emitir tarjeta; cajero → Escáner; administrativo de restaurante → su tablero.

## 2. Administrador del hotel (menú de pestañas)
| Pestaña | Reemplaza en `purisima` | Contenido |
|---|---|---|
| Hotel | Iglesias | Nombre, código, ciudad, logo. Remitente del correo, número y plantilla de WhatsApp, texto del mensaje al huésped, correo de alertas y correo del gerente (recibe los reportes de cierre). Estado de conexiones (ICG, correo, WhatsApp), **sin mostrar credenciales**. Tasa del día con su origen (`COTIZACIONES` del ICG), solo consulta: nunca se registra a mano |
| Periodos | Eventos | Periodos del año en curso (12), comidas entregadas por periodo, estado (Abierto o Cerrado, con la fecha de cierre automático); en cerrados, **Ver reportes**. Sin botón de cierre |
| Restaurantes | Puestos | Lista con empresa, RIF, correo, usuarios y estado. Alta y edición; empresa, RIF y correo obligatorios. **Costos del restaurante:** por cada comida, el costo que se le paga (si se deja vacío, usa el costo base) |
| Comidas | Productos | Nombre, tipo, **precio de venta USD** y **costo base USD**, versión vigente, estado. Editar precio o costo crea versión nueva |
| Usuarios | Equipo | Usuario, nombre, rol, restaurante (solo roles de restaurante), estado |
| Indicadores | Tarjetas | Tablero del hotel (ver §6) |

También aprueba o rechaza las solicitudes de anulación y puede reenviar tarjetas.

## 2b. Gerente del hotel
Pestañas: **Indicadores** (tablero del hotel), **Reportes** (descarga de todos) y **Ajustes de cuadre** (§7b). No configura ni vende.

## 3. Recepcionista
Dos pestañas: **Emitir tarjeta** y **Buscar tarjeta**. Sin tablero. El sistema no vende (DECISIONES §2.17).

### 3.1 Emitir tarjeta
1. **Número de reserva** (solo números) y el botón **Consultar**. La serie del ICG se muestra como dato informativo.
2. **Si la reserva no da derecho:** se muestra el motivo en español y no se puede emitir. Si el ICG no responde, se muestra el error y no se emite.
3. **Si da derecho:**
   - titular;
   - habitaciones con derecho, con sus adultos y niños;
   - vigencia;
   - desayunos de hoy;
   - horario del desayuno.
4. **Contacto:** teléfono (WhatsApp) y correo de la reserva (si no los tiene, los del ocupante principal), enmascarados y con su origen.
   - Recepción puede corregirlos. Si falta alguno, tiene que escribirlo: no se emite sin los dos.
   - Lo escrito o corregido se guarda en el ICG al emitir. Si esa escritura falla, se puede reintentar o emitir sin guardarlo en el ICG.
5. **Emitir y enviar:** crea la tarjeta (código de 6 caracteres y QR), registra los envíos por correo y WhatsApp y la muestra con su QR.
6. **Si la reserva ya tiene una tarjeta activa:** se muestra esa tarjeta, con lo consumido y lo disponible hoy, y el botón **Reenviar**, que usa el mismo código y QR tras verificar el contacto.

### 3.2 Página del huésped (`/t/{token}`, sin sesión, solo consulta)
- **Arriba:** hotel, estado de la tarjeta, vigencia y horario del desayuno.
- **Hoy:** desayunos que le corresponden, entregados y **pendientes**.
- **En la estadía:** entregados y pendientes (los de hoy más los días restantes × desayunos por día, calculado al momento).
- **Aviso:** "El desayuno no tomado en el día no se acumula".
- **Nunca muestra** el nombre, la reserva, el teléfono ni el correo. No tiene acciones.

### 3.3 Buscar tarjeta (Fase 2.3)
- Busca por **número de reserva** o por **código de tarjeta**: 6 caracteres y sin distinguir mayúsculas. Sirve cuando el huésped llega con el código y no recuerda su reserva.
- Muestra las tarjetas de la reserva: como máximo una activa, y las anteriores (anuladas o vencidas) como historial. De cada una:
  - código, estado, fecha y origen (recepción o API ICG);
  - desayunos de hoy (le corresponden, entregados, pendientes) y de la estadía (entregados, pendientes), como en la 2.1;
  - estado de cada envío por canal.
- Si la reserva se canceló en el ICG (estado 6), la tarjeta ya aparece **Anulada** por el sistema, con el motivo "Reserva cancelada en el ICG". Recepción no tiene que hacer nada.
- Acciones en tarjetas activas:
  - **Reenviar por correo**, **Reenviar por WhatsApp** y **Reenviar ambos**, con verificación previa del contacto;
  - **Solicitar anulación** (pide motivo).

## 4. Mensaje al huésped (correo y WhatsApp)
**Correo** (remitente: nombre y correo del hotel; asunto "Su tarjeta de desayuno · {hotel}"):
- nombre del hotel y saludo con el nombre del titular;
- **QR** incrustado como imagen y código de 6 caracteres;
- vigencia, desayunos por día y horario del desayuno;
- el mensaje al huésped que configura el hotel;
- la frase "Muéstrala en el restaurante del hotel que prefieras";
- un botón **Ver mi tarjeta**, que abre la página de consulta (`/t/{token}`).

Sin número de reserva, teléfono ni correo.

**WhatsApp:** usa la plantilla aprobada del hotel, con el nombre del titular, el código, la vigencia y el enlace a la página de consulta. El primer conector es WhatsApp Cloud API de Meta; si el cliente elige otro proveedor, se agrega su conector.

## 5. Restaurante
### 5.1 Cajero
- Barra "Estás entregando en [restaurante]".
- Escáner de cámara y campo para escribir el código (sirve también para lector USB/Bluetooth).
- Resultado: tarjeta con estado, **nombre del titular** (nunca el número de reserva) y vigencia; desayunos de hoy (tocan, entregados y quedan), **selector de cantidad** (empieza en 1) y botón **Entregar**. Nunca ve montos.
- Con anulación solicitada: muestra lo disponible **sin botón de entrega** y el mensaje "Tarjeta en anulación: llame a recepción". Confirmación "Entregado: N × Desayuno · quedan M hoy · periodo AAAA-MM".
- Rechazos con mensaje claro por motivo. No muestra datos de contacto del huésped.
- **Horario del desayuno:** fuera del horario del hotel (Administración → Hotel) el desayuno se rechaza con "Fuera del horario del desayuno (de HH:MM a HH:MM)". Tope por día: un desayuno por adulto o niño de las habitaciones ocupadas.

### 5.2 Administrativo del restaurante
- Selector de periodo (por defecto el en curso).
- Indicadores: comidas entregadas, por tipo y total de **costo** USD/Bs del periodo. Nunca ve el precio de venta ni el nombre del titular.
- **Entregas de contingencia:** carga de la planilla de su restaurante (ver §9b).
- Tabla por día: desayunos, almuerzos, cenas, total.
- **Descargar reporte** de su restaurante (disponible para periodos cerrados).

## 6. Tablero del hotel (Indicadores)
**Actualizado el 2026-12-15 (DECISIONES §2.24): ver `docs/PROPUESTA-FASE-3.3.md`.**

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
**Actualizado el 2026-12-15 (DECISIONES §2.23): cinco reportes por periodo, una línea por entrega; ver `docs/PROPUESTA-FASE-3.2.md`.** Texto original: **cobro por restaurante** (restaurante, fecha, comida, **número de reserva sin nombre**, costo USD, tasa y costo Bs; nunca el precio de venta) y **conciliación del hotel** (lo mismo más precio de venta y diferencia). Formato: **PDF** (toda impresión del sistema es PDF). Cada uno guarda su huella en `cortes_reporte`. Al cerrar el periodo se envían por correo al **gerente del hotel**, no a los restaurantes. El administrador los descarga todos; el administrativo de cada restaurante, solo los suyos.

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
- Tasa del día: se lee de `COTIZACIONES` del ICG al entregar (DECISIONES §2.20); alertar al administrador cuando la última tasa tenga más de 3 días.
- Cerrar el periodo del mes a las 12:00 de la medianoche del último día (00:00 del día 1), crear el del mes siguiente y generar los reportes; al arrancar, cerrar cualquier periodo atrasado.

## 9b. Contingencia sin sistema (aprobada por el usuario, 2026-12-14)
Si el portal no responde en un restaurante:
1. El cajero usa la **planilla de contingencia** (PDF que el sistema imprime con anticipación): fecha, hora, **código de 6 caracteres** de la tarjeta (el huésped lo tiene en su correo o WhatsApp aunque no cargue el QR), cantidad de desayunos y firma del cajero. Va en blanco, sin datos de huéspedes.
2. Cuando vuelve el sistema, el administrativo del restaurante carga la planilla en **Entregas de contingencia**, dentro de las **48 horas**.
3. El sistema valida cada línea: **fecha dentro de check-in/check-out** (si no, se rechaza siempre), tarjeta no anulada ni en anulación en esa fecha, hora dentro del horario del desayuno y que no pase de lo que le quedaba ese día. La línea aceptada **descuenta de lo de ese día al cargarla**, con fecha, hora y tasa reales, y queda `PENDIENTE`.
4. El administrador del hotel **aprueba o rechaza**. Rechazada, esos desayunos vuelven a quedar disponibles ese día. Lo que no se aprueba no se paga.
5. Al cierre, lo pendiente **queda fuera del reporte**. Si se aprueba después, entra en el periodo en curso como "Contingencia AAAA-MM".
6. Si al cargar ya no le quedaba ese día (el código se usó dos veces durante la caída), la línea se rechaza y queda registrada para revisión. También se rechaza pasadas las 48 horas.

## 9. API con el ICG — PENDIENTE DE APROBACIÓN
Pedido nuevo del hotel, **fuera del alcance y de la propuesta aprobados**. No implementar hasta que `docs/PLAN.md` la marque como aprobada.
- El ICG llama a un endpoint del sistema con: número de reserva, check-in, check-out y número de desayunos.
- El sistema valida la reserva, crea la tarjeta (`origen = API_ICG`) con esos desayunos y la envía por correo y WhatsApp sin pasar por recepción.
- Por definir: momento del envío (al confirmar la reserva o al hacer check-in), qué comida de tipo desayuno se asigna, autenticación del ICG, idempotencia ante reenvíos del mismo dato y quién configura el lado del ICG.
