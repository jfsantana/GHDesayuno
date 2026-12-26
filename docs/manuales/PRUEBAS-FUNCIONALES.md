# Manual de pruebas funcionales por rol

Guía para que Jesús (y después el hotel) apruebe el sistema **usándolo como lo usará cada persona**.
- Las pruebas automáticas ya comprueban la lógica por dentro.
- Estas pruebas comprueban que **cada rol puede hacer su trabajo en pantalla**, con la réplica del ICG, y que ve solo lo que debe ver.

**Cómo usarlo:**
- Marca cada caso en la columna **Resultado** con ✅ (funciona como dice), ❌ (falla) u ⚠️ (funciona, pero hay algo que mejorar), y escribe la observación.
- Cada caso dice entre paréntesis el caso de `docs/PRUEBAS.md` que cubre.
- Si algo falla, anota qué hiciste, con qué usuario y qué salió (una captura sin datos de huéspedes ayuda). Lo revisamos y se repite el caso.

---

## 0. Preparación

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 0.1 | Abrir `https://ghdesayuno.local` en la computadora y en un teléfono o tableta de la misma red | Abre con candado, sin advertencia de seguridad | | |
| 0.2 | Revisar el `.env` local: `APP_ENV=local`, `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS` con **tu** buzón y número | Todo correo y WhatsApp llega a ti, nunca a un huésped | | |
| 0.3 | `ICG_REGIMEN_DESAYUNO=SA` mientras se prueba con la réplica (no hay habitaciones DI ocupadas en ella) | Se pueden emitir tarjetas de reservas ocupadas | | |
| 0.4 | Elegir en la réplica **3 reservas** de prueba: A) ocupada (en casa), B) ocupada con 2 habitaciones, C) sin check-in o anulada. Anotar solo sus números aquí, nunca nombres | Las tres responden con `php artisan icg:reserva <número>` | | |
| 0.5 | Usuarios de desarrollo: `jsantana` (soporte), `admin`, `gerente`, `recepcion`, `cajero` y `restaurante` (Las Palmas). Crear además en Admin → Usuarios un **cajero de otro restaurante** (por ejemplo, Café del Lobby) | Todos entran con su clave | | |

**Regla en todas las pruebas de recepción:** dejar **sin marcar "Guardar en ICG"**, para no escribir en la réplica.

---

## 1. Inicio de sesión y seguridad (todos los roles)

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 1.1 | Entrar con cada usuario (P1.2-01) | Cada uno cae en su pantalla: admin y soporte → Panel; gerente → Indicadores; recepción → Buscar ticket; cajero → Escáner; administrativo → Tablero | | |
| 1.2 | Revisar el menú de cada uno (P1.2-08) | Cada rol ve **solo** sus opciones. Admin y gerente ven el menú lateral por grupos, con un solo grupo abierto (el de la pantalla actual); abrir otro cierra el anterior. En el teléfono, barra inferior con **Más**, botones grandes y sin desplazamiento horizontal | | |
| 1.3 | Con un usuario, poner mal la clave 5 veces seguidas y luego la correcta (P1.2-02) | Queda bloqueado un rato, con mensaje en español; la correcta no entra hasta que pase el bloqueo | | |
| 1.4 | Desactivar un usuario en Admin → Usuarios e intentar entrar con él (P1.2-03) | No entra | | |
| 1.5 | Con el cajero, escribir a mano en la barra la dirección de otro rol: `/admin`, `/recepcion/emitir`, `/gerente/indicadores` (P1.2-04) | "Acceso no permitido" (403) en todas | | |
| 1.6 | Repetir 1.5 con recepción hacia `/caja/escaner`, `/restaurante/tablero` y `/gerente/ajustes` | 403 en todas | | |
| 1.7 | Dejar una sesión sin tocar más del tiempo configurado (P1.2-06) | Al volver, pide iniciar sesión | | |
| 1.8 | Cerrar sesión con el botón | Vuelve a la pantalla de entrada; con "Atrás" no se ve nada del usuario | | |
| 1.9 | Probar el botón ☰ del encabezado (PM-07) | Oculta y muestra el menú lateral; al recargar, se mantiene la elección | | |
| 1.10 | Crear un usuario con clave de menos de 10 caracteres o sin números (SG-04) | Se rechaza con el aviso en español; con `Clave2026Segura` se acepta | | |
| 1.11 | Mirar la pantalla de entrada (SG-05) | Foto del hotel de fondo, todo el formulario visible sin desplazarse en PC, **sin** "mantener mi sesión abierta"; la pestaña del navegador muestra el logo del hotel o sus iniciales

---

## 2. Administrador del hotel (`admin`)

### 2.1 Configuración
| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 2.1 | **Hotel:** cambiar el nombre del remitente, el mensaje al huésped, el correo del gerente y el logo; en **Tipos de comida**, el horario del desayuno; guardar (P1.3-06, P1.4-18) | Se guarda y queda en Auditoría. Si el cierre es antes que el inicio, lo rechaza con mensaje en español | | |
| 2.2 | **Hotel:** botón para probar la conexión al ICG | Dice que conecta | | |
| 2.3 | **Hotel:** revisar la tasa (P3.1-08) | Muestra la última tasa del ICG y su fecha. **No hay ningún campo para escribir la tasa** (P3.1-02) | | |
| 2.4 | **Restaurantes:** crear uno con empresa, RIF y correo; editarlo; desactivarlo (P1.3-01) | Se guarda; si falta empresa, RIF o correo, lo rechaza con mensaje (P1.3-10) | | |
| 2.5 | **Restaurantes → Costos:** poner al restaurante un costo propio distinto al costo base (P1.3-13) | Se guarda; las entregas nuevas en ese restaurante usan ese costo | | |
| 2.6 | **Comidas:** revisar el Desayuno; cambiar su precio de venta (P1.3-03) | Se crea una versión nueva; lo ya entregado conserva el precio viejo. Costo mayor que el precio: rechazado (P1.3-12) | | |
| 2.7 | **Usuarios:** crear un cajero **sin** restaurante y un recepcionista **con** restaurante (P1.3-04, P1.3-05) | Ambos rechazados con mensaje en español | | |
| 2.8 | **Usuarios:** crear, editar, cambiar de rol y desactivar uno (P1.2-07) | Funciona y cada acción queda en Auditoría. El usuario de soporte `jsantana` **no aparece** en la lista (P1.2-09) | | |
| 2.9 | **Periodos:** revisar la lista | Se ven los periodos con su estado. **No hay botón para cerrar** un periodo (P3.2-07) | | |
| 2.10 | Recorrer todas las opciones del menú lateral (P1.3-08) | Nunca aparecen las palabras "evento", "puesto", "iglesia", "cobrar" ni "pago" | | |

### 2.2 Operación
| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 2.11 | **Tarjetas:** buscar la reserva A por número y por código de tarjeta en minúsculas o con espacios (P2.3-16, P2.3-08) | La encuentra; muestra estado, desayunos y envíos. La búsqueda queda en Auditoría | | |
| 2.12 | **Tarjetas:** reenviar una tarjeta activa | Te llega otra vez, con el **mismo código y QR** | | |
| 2.13 | **Anulaciones:** aprobar una solicitud hecha por recepción (ver 3.9) (P2.3-06) | La tarjeta pasa a Anulada, con quién y cuándo | | |
| 2.14 | **Anulaciones:** rechazar otra solicitud (P2.3-07) | La tarjeta vuelve a Activa | | |
| 2.15 | **Contingencia:** aprobar una línea cargada por el restaurante (ver 5.4) (P2.5-02) | Pasa a Aprobado y entra en las cifras del restaurante | | |
| 2.16 | **Contingencia:** rechazar otra línea (P2.5-04) | Pasa a Rechazado y esos desayunos vuelven a estar disponibles ese día | | |
| 2.17 | **Indicadores:** revisar el periodo actual y cambiar al anterior; imprimir PDF (P3.3-01, P3.3-03) | Las cifras cambian con el periodo; el PDF tiene las mismas cifras que la pantalla | | |
| 2.18 | **Auditoría:** filtrar por una acción y pasar de página (P3.3-08) | Se ven quién, cuándo, qué y desde qué IP. No hay forma de editar ni borrar | | |
| 2.19 | **Alerta de tasa** (P3.1-06): si la última tasa tiene más de 3 días | Aparece la alerta arriba solo para el administrador; los demás roles no la ven | | |
| 2.20 | Intentar registrar un **ajuste de cuadre** por la dirección `/gerente/ajustes` (P3.2-16) | 403: los ajustes solo los hace el gerente | | |

---

## 3. Recepción (`recepcion`)

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 3.1 | **Buscar ticket** por número de reserva de un huésped con check-in (P2.3-01) | Muestra el ticket de cada habitación con estado, vigencia, entregados y pendientes de hoy y de la estadía, ocupantes y envíos | | |
| 3.2 | Buscar por **habitación** y por **código** de 6 caracteres | Encuentra el mismo ticket; una reserva sin desayuno dice "La habitación no tiene desayunos en el ICG" | | |
| 3.3 | **Reenviar** el ticket solo a un ocupante por WhatsApp; corregir su teléfono sin guardar en el ICG (P2.3-02) | El reenvío llega con el **mismo** código; el correo y el WhatsApp no llevan reserva, teléfono ni correo del huésped (P2.2-10) | | |
| 3.4 | **Imprimir (80 mm)** un ticket | Sale con QR, horario de cada comida y las comidas de cada día | | |
| 3.5 | **Solicitar anulación** con un motivo corto y luego con uno de 10 letras o más (P2.3-05) | El corto se rechaza; el otro deja el ticket "En anulación" esperando al administrador; la caja no entrega con él | | |
| 3.6 | Intentar reenviar un ticket anulado o en anulación (P2.3-03) | No lo permite | | |
| 3.7 | **Tickets manuales:** crear una cortesía para un beneficiario externo nuevo, primero sin observación y luego con ella (P4.4) | Sin observación no deja; con ella crea el ticket y se puede imprimir | | |
| 3.8 | Buscar un tipo "Personal interno" al crear un ticket manual (P4.4) | Recepción no tiene ese tipo: es del gerente | | |
| 3.9 | Revisar el menú de recepción | Solo Buscar ticket, Tickets manuales y Beneficiarios; nada de Emitir | | |
| 3.10 | Revisar que recepción **no** ve Indicadores, Reportes, Tablero ni Escáner (P3.3-04) | No están en su menú y por dirección dan 403 | | |
| 3.11 | Abrir **Beneficiarios** y **Tickets manuales** con un trabajador creado por el gerente (P4.4-30 a P4.4-32) | Recepción no ve ni puede editar al trabajador (por dirección da 404); solo ve externos | | |

---

## 4. Cajero del restaurante (`cajero`)

Hacerlo **dentro del horario del desayuno** configurado en 2.1 (se puede ajustar el horario para la prueba). Usar el teléfono o tableta con cámara.

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 4.1 | Leer con la cámara el QR de la tarjeta de A (el que llegó al correo) (P2.4-20) | Muestra el **nombre del titular** y los desayunos que le quedan hoy. **No** muestra número de reserva, teléfono, correo ni montos (P2.4-10) | | |
| 4.2 | Entregar 1 desayuno (P2.4-01) | Confirmación "Entregado: 1 × Desayuno · quedan N hoy · periodo AAAA-MM" | | |
| 4.3 | Escribir el código a mano en minúsculas o con espacios; y si hay lector USB, usarlo (P2.4-18, P2.4-20) | La encuentra igual | | |
| 4.4 | Entregar varios de una vez hasta agotar los de hoy, y luego pedir uno más (P2.4-02, P2.4-03) | Entrega lo pedido; al pasarse, dice que ya no le quedan hoy y no entrega nada | | |
| 4.5 | Leer la misma tarjeta con el **cajero de otro restaurante** (P2.4-09) | Comparte el total del día: solo puede entregar lo que queda | | |
| 4.6 | Leer una tarjeta anulada, una en anulación y un código que no existe (P2.4-05, P2.4-13, P2.4-06) | Rechazo con su motivo en español; en anulación pide llamar a recepción | | |
| 4.7 | Leer fuera del horario del desayuno (P2.4-11) | "Fuera de horario", con el horario del hotel | | |
| 4.8 | Dos teléfonos leen la misma tarjeta con 1 desayuno pendiente y entregan casi a la vez (P2.4-21) | Solo uno entrega | | |
| 4.9 | Revisar el menú del cajero | Solo Escáner; nada de tableros, reportes ni montos | | |

---

## 5. Administrativo del restaurante (`restaurante`)

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 5.1 | **Tablero:** revisar el periodo actual (P3.3-02) | Solo cuenta lo de **su** restaurante (Las Palmas): desayunos, costo USD y Bs, contingencias por aprobar y la tabla por día | | |
| 5.2 | Revisar lo que **no** debe ver (P1.2-12) | Nunca el precio de venta ni el nombre del huésped; no aparecen otros restaurantes | | |
| 5.3 | **Contingencia:** descargar la planilla (P2.5-08) | PDF en blanco con hotel, restaurante, horario y columnas; sin datos de huéspedes | | |
| 5.4 | Cargar 3 líneas: una válida (código de A, fecha y hora de hoy dentro del horario), una con un código que no existe y una con más de 48 horas (P2.5-01, P2.5-12, P2.5-06) | La válida queda Pendiente; las otras dos se rechazan cada una con su motivo | | |
| 5.5 | Cargar una línea con hora fuera del horario del desayuno (P2.5-09) | Rechazada: fuera de horario | | |
| 5.6 | **Reportes:** abrir un periodo cerrado, ver en pantalla e imprimir el consolidado y el detalle (P3.2-03, P3.2-20) | El detalle trae fecha y hora, reserva sin nombre, desayunos, costo, tasa y quién escaneó; el PDF cuadra con la pantalla | | |
| 5.7 | Pedir por dirección el reporte de **otro** restaurante (P3.2-06) | 403 | | |
| 5.8 | **Tablero:** imprimir PDF (P3.3-10) | Mismas cifras que en pantalla, sin precio ni nombres | | |
| 5.9 | **Proyección de comidas:** en el Tablero, cambiar el rango (P3.3-11 a P3.3-16) | Por defecto hoy a 7 días; máximo 15; paginada; separa En casa y Por llegar; sin reservas ni nombres | | |

---

## 6. Gerente del hotel (`gerente`)

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 6.1 | **Indicadores:** revisar resumen, año, a pagar por restaurante y cuadre (P3.3-01, P3.3-09) | Cifras en USD y Bs; los totales por restaurante suman el total del periodo | | |
| 6.2 | Comparar con lo hecho en las pruebas 4 y 5 | Los desayunos entregados y aprobados coinciden con lo que entregaste; las contingencias pendientes aparecen como "por aprobar" | | |
| 6.3 | **Buscar por reserva** con el número de A (P3.3-06) | Lo entregado por día y restaurante, y lo no consumido | | |
| 6.4 | **Alertas:** revisar si hay tarjetas anuladas por el ICG o activas sin derecho | Las muestra con su reserva y tarjeta | | |
| 6.5 | **Rechazos del periodo** e **historial de tasas** | Se ven los rechazos de las pruebas 4 y 5; las tasas vienen del ICG; ambas listas paginadas | | |
| 6.6 | Imprimir PDF de Indicadores (P3.3-07) | Mismas cifras que en pantalla | | |
| 6.7 | **Ajustes de cuadre:** registrar uno de +18 USD y otro negativo a un restaurante, sobre un periodo **cerrado** (por ejemplo 2026-11) y con un motivo de 10 letras o más (P3.2-13, P3.2-14) | Caen en el periodo en curso; el positivo suma y el negativo resta al total del restaurante en "A pagar"; se ven en Bs con la tasa del día | | |
| 6.8 | **Reportes:** abrir un periodo cerrado y los reportes del hotel: conciliación, cantidades y dinero (P3.2-09) | Se ven y se imprimen; cuadran con Indicadores de ese periodo | | |
| 6.9 | Intentar entrar a Admin → Usuarios, Comidas o Restaurantes (P1.3-15) | 403 | | |
| 6.10 | **Proyección de comidas** desde el menú Inicio (P3.3-17) | Misma tabla que el restaurante; recepción y cajero por dirección reciben 403 | | |

---

## 7. Huésped (página de la tarjeta)

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 7.1 | Abrir el enlace del correo desde el teléfono (P2.1-16) | Muestra los desayunos de hoy, entregados y pendientes, y los de la estadía. **Sin** nombre, número de reserva, teléfono ni correo | | |
| 7.2 | Después de entregar en 4.2, recargar la página | Los entregados de hoy suben y los pendientes bajan | | |
| 7.3 | Abrir el enlace de una tarjeta anulada, y uno inventado (cambiar letras del final) (P2.1-18) | Mensaje claro, sin ningún dato | | |

---

## 8. Procesos automáticos (se corren a mano en local)

En local **no** existe la tarea programada. Se corren una vez a mano, con los desvíos activos, para ver que funcionan.

| # | Qué hacer | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 8.1 | Apagar internet, emitir una tarjeta, volver a conectar y correr `php artisan envios:procesar` (P2.2-07) | La emisión funcionó sin internet; al correr el proceso llegan el correo y el WhatsApp | | |
| 8.2 | `php artisan tarjetas:revisar-icg` (P2.3-11 a P2.3-14) | Termina sin error; las tarjetas cuya reserva se canceló o terminó en el ICG cambian de estado, y aparecen en Alertas de Indicadores | | |
| 8.3 | `php artisan periodos:cerrar` a mitad de mes (P3.2-08) | No cierra el mes en curso | | |

---

## 9. Recorrido completo (de punta a punta)

Un solo caso que une todo, con la reserva B:

| # | Paso | Resultado esperado | Resultado | Observación |
|---|---|---|---|---|
| 9.1 | Recepción emite la tarjeta de B | Llega correo y WhatsApp | | |
| 9.2 | El cajero de Las Palmas entrega 1; el del Lobby entrega 1 | Ambos dentro del total del día | | |
| 9.3 | El administrativo de Las Palmas carga 1 entrega por contingencia | Pendiente | | |
| 9.4 | El administrador aprueba la contingencia | Aprobada | | |
| 9.5 | El gerente ve Indicadores y busca la reserva B | 3 desayunos: 2 en Las Palmas y 1 en el Lobby, con su costo en USD y Bs | | |
| 9.6 | Cada administrativo ve su tablero | Las Palmas ve 2 y el Lobby ve 1; ninguno ve al otro | | |
| 9.7 | Recepción solicita anular B y el administrador aprueba | Anulada; lo entregado se mantiene en las cifras; la página del huésped dice "Anulada"; el cajero ya no puede entregar | | |

---

## 10. Aprobación

| Rol | Probado por | Fecha | Resultado (Aprobado / Con observaciones / No aprobado) |
|---|---|---|---|
| Administrador del hotel | | | |
| Recepción | | | |
| Cajero del restaurante | | | |
| Administrativo del restaurante | | | |
| Gerente del hotel | | | |
| Huésped (página de la tarjeta) | | | |
| Procesos automáticos | | | |
| Recorrido completo | | | |

**Observaciones pendientes:**

**Aprobado por:** ______________________  **Fecha:** ____________
