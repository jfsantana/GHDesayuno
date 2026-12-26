# PRUEBAS — Casos que cierran cada fase

Cada fase de desarrollo de `docs/PLAN.md` se cierra cuando **todos** sus casos pasan y se cumple la regla de cierre del PLAN.

- **A = automatizada:** prueba PHPUnit en `tests/Feature/` o `tests/Unit/`, sobre `ghdesayuno_test`, con el ICG simulado (`IcgFalso`) y envíos falsos (`Mail::fake`, `Queue::fake`, cliente de WhatsApp falso). El ID del caso va en el nombre de la prueba (por ejemplo `test_P2_4_05_dos_lecturas_simultaneas`).
- **M = manual:** la ejecuta el usuario en el navegador o en el equipo indicado. Claude anota el resultado en la columna **Estado**: `OK`, `FALLA (motivo)` o pendiente.
- Datos de prueba siempre inventados. Ningún dato real de `GESTION_RECREO` en pruebas, capturas ni commits.

---

## P0 · Entorno
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P0-01 | M | Abrir el sitio por el vhost HTTPS | Carga la pantalla de inicio de sesión sin error de certificado en el equipo de desarrollo | |
| P0-02 | A | `php artisan test` con la prueba de ejemplo | Pasa sobre `ghdesayuno_test` | |
| P0-03 | M | `php artisan migrate` sobre `ghdesayuno` vacía | Corre sin errores | |
| P0-04 | M | `php artisan icg:probar` (consulta `SELECT 1` por la conexión `icg`; no va en `php artisan test`, que usa `IcgFalso`) | Responde desde `GH_DESAYUNO_ICG` con la cuenta `gh_desayunos_lectura` | |
| P0-05 | A | Envío de correo y WhatsApp con `APP_ENV=local` a un destino cualquiera | Sale al destino de desvío de pruebas, nunca al destino original | |
| P0-06 | M | `php -m` en CLI y `phpinfo()` en Apache | Aparecen `sqlsrv` y `pdo_sqlsrv` | |

## P1.1 · Modelo de datos
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P1.1-01 | A | Migraciones y seeder sobre base vacía | Corren sin error; existe una fila en `hoteles` y un usuario por rol | |
| P1.1-02 | A | Actualizar `consumidos` por encima de `cantidad` en `tarjeta_lineas` | La base rechaza la escritura (restricción CHECK) | |
| P1.1-03 | A | `Periodo::actual()` sin periodo del mes | Crea `AAAA-MM` del mes del servidor en `America/Caracas` | |
| P1.1-04 | A | `Periodo::actual()` dos veces el mismo mes | Devuelve el mismo periodo; no duplica (único hotel+año+mes) | |
| P1.1-05 | A | `Periodo::actual()` con la fecha simulada en el último minuto del mes y en el primero del siguiente | Devuelve el periodo correcto en cada caso | |
| P1.1-06 | A | Crear dos tarjetas con el mismo código o el mismo token | La base rechaza la segunda | |
| P1.1-07 | A | Intentar `UPDATE` o `DELETE` sobre `auditoria` por el modelo | El modelo lo impide | |
| P1.1-08 | M | Revisar que no queden tablas ni rutas de pagos, lotes, vista pública ni categorías | No existen | |

## P1.2 · Acceso, roles y auditoría
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P1.2-01 | A | Login correcto de cada uno de los 5 roles del hotel y de `admin_all` | Entra y cae en su pantalla: admin y admin_all → Panel, gerente → Indicadores, recepcionista → Vender, cajero → Escáner, administrativo → su tablero | |
| P1.2-09 | A | `admin_hotel` lista, edita o desactiva usuarios | `jsantana` (`admin_all`) no aparece y no se puede editar ni desactivar | |
| P1.2-10 | A | `admin_all` entra a las pantallas de todos los roles | Acceso permitido en todas | |
| P1.2-02 | A | 5 intentos fallidos seguidos | El usuario queda bloqueado temporalmente; el 6.º intento correcto es rechazado con mensaje en español | |
| P1.2-03 | A | Usuario desactivado intenta entrar | Rechazado | |
| P1.2-04 | A | Cada rol pide por URL las rutas de los otros roles | Responde 403 en todas | |
| P1.2-05 | A | Cajero o administrativo de restaurante pide datos de reservas o contactos de huéspedes | 403; ninguna respuesta incluye teléfono ni correo, y ninguna asocia número de reserva con nombre | |
| P1.2-11 | A | Pantalla del cajero tras leer una tarjeta | Muestra el nombre del titular y no el número de reserva | Se ejecuta en la 2.4 (la pantalla nace ahí) |
| P1.2-12 | A | Reporte y tablero del restaurante | Muestran número de reserva y costo; nunca el nombre del titular ni el precio de venta | Se ejecuta en la 3.2 y la 3.3 (las pantallas nacen ahí) |
| P1.2-06 | A | Sesión inactiva más del tiempo configurado | Pide iniciar sesión de nuevo | |
| P1.2-07 | A | Inicio de sesión, falla de sesión, alta de usuario y cambio de rol | Cada uno deja una fila en `auditoria` con usuario, momento e IP | |
| P1.2-08 | M | Entrar con cada rol desde un teléfono | Ve solo su menú; botones táctiles y sin scroll horizontal | |

## P1.3 · Administración del hotel
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P1.3-01 | A | Crear, editar y desactivar un restaurante | Se guarda y se audita | |
| P1.3-10 | A | Crear un restaurante sin empresa, sin RIF o sin correo | Rechazado en cada caso con mensaje en español | |
| P1.3-11 | A | Dos comidas con el mismo código interno | Rechazada la segunda | |
| P1.3-02 | A | Crear una comida de cada tipo con precio de venta y costo USD | Se guarda con versión 1 | |
| P1.3-12 | A | Crear una comida con costo mayor que el precio de venta o sin costo | Rechazada con mensaje en español | |
| P1.3-03 | A | Cambiar el precio de venta de una comida que ya está en una tarjeta | Se cierra la versión anterior y se crea una nueva; la línea de la tarjeta conserva el precio viejo | |
| P1.3-13 | A | Restaurante A con costo propio de 8 y restaurante B sin costo propio (base 9) | Una entrega en A guarda costo 8; en B guarda 9 | |
| P1.3-14 | A | Cambiar el costo de un restaurante después de entregas hechas | Las entregas anteriores conservan su costo; las nuevas usan el nuevo | |
| P1.3-15 | A | `gerente_hotel` intenta configurar comidas, restaurantes o usuarios | 403 | |
| P1.3-16 | A | Listas de usuarios, comidas y restaurantes con más registros que una página | Se paginan; los filtros se conservan al cambiar de página | |
| P1.3-04 | A | Crear usuario de restaurante sin restaurante | Rechazado con mensaje en español | |
| P1.3-05 | A | Crear usuario de hotel con restaurante | Rechazado con mensaje en español | |
| P1.3-06 | A | Guardar datos de envío en la pantalla Hotel | Se guardan en `hoteles`; ninguna respuesta ni vista contiene claves del `.env` | |
| P1.3-07 | A | Ningún formulario o request acepta un `periodo_id` para registrar consumos | No existe ese campo; el periodo lo pone el sistema | |
| P1.3-08 | M | Recorrer todas las pantallas del administrador | Vocabulario correcto: nunca "evento", "puesto", "iglesia", "cobrar" ni "pago" | |
| P1.3-09 | M | Comparar las pantallas con el prototipo presentado | Mismo orden de pestañas y mismo contenido; diferencias anotadas y aprobadas por el usuario | |

## P1.4 · Conexión con el ICG
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P1.4-01 | M | Buscar por la conexión `icg` 5 reservas conocidas de `GESTION_RECREO` | `sp_gh_reserva` devuelve número, check-in, check-out, estado y titular correctos, y cada habitación (estado, número, régimen, pax, fechas y hora de check-in) igual que `HRESERVAS` | |
| P1.4-02 | M | Consultar el contacto de esas reservas | `sp_gh_contacto` devuelve el teléfono y correo de cada reserva (y del ocupante principal) | |
| P1.4-09 | M | Revisar en `GESTION_RECREO` reservas en estado 1, 3, 5 y 6 | Los códigos coinciden con `docs/ICG.md` | |
| P1.4-03 | M | Con la cuenta `gh_desayunos_lectura`, `SELECT` directo a una tabla de `GESTION_RECREO` | Permiso denegado | |
| P1.4-04 | M | Con la misma cuenta, `UPDATE` directo sobre una tabla de huéspedes | Permiso denegado | |
| P1.4-05 | M | Ejecutar `sp_gh_actualizar_contacto` sobre un huésped de la réplica | Cambia solo teléfono y correo, devuelve los valores anteriores; ningún otro campo cambia | |
| P1.4-06 | A | `IcgFalso`: reserva existente, inexistente y en estado sin servicio | El gateway devuelve la reserva, nulo o el motivo correspondiente | |
| P1.4-07 | A | ICG sin conexión | El gateway lanza la excepción de dominio con mensaje en español | |
| P1.4-08 | M | `docs/ICG.md` completo | Tablas, claves, estados válidos y ubicación de teléfono y correo documentados | |
| P1.4-10 | A | Habitación Ocupada, con número y régimen DI | La reserva es válida; pax con derecho, habitaciones y vigencia correctos | |
| P1.4-11 | A | Habitación Sin ocupar (1) o Preasignada (2) | No desayuna: "El huésped todavía no hizo check-in." | |
| P1.4-12 | A | Habitación Ocupada con régimen SA | No desayuna: solo alojamiento | |
| P1.4-13 | A | Dos habitaciones: una Ocupada con DI y otra anulada | La reserva es válida con los pax de la ocupada | |
| P1.4-14 | A | Cabecera anulada con una habitación ocupada | No válida; la reserva queda anulada | |
| P1.4-15 | A | Todas las habitaciones con check-out | No válida; la estadía terminó (la tarjeta termina, no se anula) | |
| P1.4-16 | A | Desayunos por día según la hora del check-in | Uno por adulto o niño; el día del check-in solo si fue antes del cierre; el día de salida sí; después, no | |
| P1.4-17 | A | Una de dos habitaciones hace check-out antes | Los desayunos del día bajan a los pax de la que sigue ocupada | |
| P1.4-18 | A | Administración → Hotel: horario del desayuno | Se guarda inicio y cierre, queda auditado; cierre debe ser posterior al inicio | |
| P1.4-19 | A | Horario abierto o cerrado | Abierto de inicio a cierre (ambos incluidos); cerrado antes y después | |
| P1.4-21 | A | Check-out el mismo día | Ese día todavía desayuna (y la tarjeta no termina); al día siguiente, no y la tarjeta termina | |
| P1.4-20 | M | Regla contra la réplica | La simulación con Laravel da los mismos resultados que la misma regla escrita en SQL | |

**Aceptación Fase 1 (hotel):** P1.2-01, P1.3-01 a 03, P1.3-07 y P1.4-01 repetidos con el hotel sobre los datos de GHINN, más aprobación de la interfaz.

## P2.1 · Emitir tarjeta
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P2.1-01 | A | Reserva con una habitación Ocupada con DI (2 adultos y 1 niño) | 1 tarjeta `ACTIVA` con una línea Desayuno sin cantidad, vigencia de la regla, origen `RECEPCION`, envíos por correo y WhatsApp registrados y auditoría | OK |
| P2.1-02 | A | Reserva inexistente | No se crea nada; motivo | OK |
| P2.1-03 | A | Sin check-in (1), preasignada (2), SA, anulada, con check-out de un día anterior | No se crea nada; cada motivo en español | OK |
| P2.1-04 | A | Dos habitaciones: una Ocupada con DI y otra anulada | Se emite con los pax de la ocupada | OK |
| P2.1-05 | A | ICG sin conexión | No se crea nada; mensaje del ICG | OK |
| P2.1-06 | A | Corrección de teléfono y correo al emitir | Se escribe en el ICG; `contacto_cambios` con los valores enmascarados; los envíos usan el contacto nuevo | OK |
| P2.1-07 | A | Falla al escribir el contacto en el ICG | No se emite; se puede reintentar o emitir sin guardar en el ICG | OK |
| P2.1-08 | A | Falta teléfono o correo y recepción no lo escribe, o lo escribe mal | No permite emitir | OK |
| P2.1-09 | A | Reserva con tarjeta activa | No se crea otra; Reenviar registra envíos nuevos con el mismo código y QR | OK |
| P2.1-10 | A | Reserva con tarjeta anulada o vencida que vuelve a dar derecho | Tarjeta nueva con código y QR nuevos | OK |
| P2.1-11 | A | Dos emisiones para la misma reserva (doble clic) | Una sola tarjeta activa | OK |
| P2.1-12 | A | Administrador, cajero o restaurante intentan emitir | 403 | OK |
| P2.1-13 | A | 1.000 tarjetas | Códigos y tokens únicos, sin `0 O 1 I L`; el token no contiene la reserva ni datos personales | OK |
| P2.1-14 | A | Foto en `reservas_ref` | Guarda las habitaciones y el titular; nunca el teléfono ni el correo | OK |
| P2.1-15 | M | Emisión real contra la réplica en tableta | Flujo completo con una reserva DI ocupada | OK en escritorio · tableta pendiente |
| P2.1-16 | A | Página del huésped con una tarjeta activa | Desayunos de hoy, entregados y pendientes, y los de la estadía; sin nombre, reserva, teléfono ni correo | OK |
| P2.1-17 | A | Página del huésped: intentos de cambiar algo | Solo lectura; cualquier POST da error | OK |
| P2.1-18 | A | Página con un token inexistente, o con una tarjeta anulada o vencida | Mensaje claro, sin datos; límite de consultas por minuto | OK |

## P2.2 · Envío por correo y WhatsApp
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P2.2-01 | A | Emisión de una tarjeta | 2 filas en `envios` (correo y WhatsApp) y un intento de cada una después de responder; la emisión no espera al proveedor | OK |
| P2.2-02 | A | Correo exitoso | `ENVIADO`, `enviado_en` lleno, `destino_cifrado` borrado. El correo lleva el QR incrustado, el código, la vigencia, los desayunos por día, el horario, el nombre del hotel y el enlace a `/t/{token}` | OK |
| P2.2-03 | A | WhatsApp falla y el correo no | Correo `ENVIADO`; WhatsApp sigue `PENDIENTE` con `ultimo_error`, `intentos` 1 y próximo intento en 1 minuto | OK |
| P2.2-04 | A | Esperas crecientes y agotamiento | Esperas de 1, 5, 15, 60 y 240 minutos; al sexto intento fallido queda `FALLIDO` y se borra `destino_cifrado` | OK |
| P2.2-05 | A | El envío ocurre fuera de la transacción de emisión | Si el proveedor falla, la tarjeta ya existe y no se revierte | OK |
| P2.2-06 | A | `APP_ENV` distinto de `production` | Todo correo va a `MAIL_DESVIO_PRUEBAS` y todo WhatsApp a `WHATSAPP_DESVIO_PRUEBAS`; sin desvío de WhatsApp, no se envía | OK |
| P2.2-07 | M | Sin internet: emitir una tarjeta y luego reconectar | La emisión funciona; los envíos salen solos con `envios:procesar` al volver la conexión | Al instalar en producción |
| P2.2-08 | M | Recibir en el buzón de prueba | El QR se ve en Gmail y abre la página del huésped; el texto está en español | OK |
| P2.2-09 | A | WhatsApp sin proveedor configurado | Sigue `PENDIENTE` con el error "WhatsApp sin configurar", sin gastar intentos; sale cuando se configura | OK |
| P2.2-10 | A | Datos que nunca salen | El correo y el WhatsApp no llevan el número de reserva, el teléfono ni el correo del huésped | OK |
| P2.2-11 | A | Tarjeta anulada antes de enviarse | El envío queda `FALLIDO` con el motivo y no se manda | OK |
| P2.2-12 | A | Conector de Meta | Arma el mensaje de plantilla con número internacional (`0424…` → `58424…`), idioma `es` y las 4 variables; si el proveedor responde con error, se guarda el error | OK |

## P2.3 · Buscar, reenviar y anular
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P2.3-01 | A | Buscar una reserva con una tarjeta activa y una anulada | Muestra la activa con los desayunos de hoy y de la estadía, su estado y sus envíos, y la anulada como historial | OK |
| P2.3-02 | A | Reenviar solo por WhatsApp una tarjeta activa | 1 fila nueva en `envios`, `WHATSAPP` y `REENVIO`, con el **mismo** código y token; no se crea tarjeta; auditoría | OK |
| P2.3-03 | A | Reenviar una tarjeta vencida, anulada o con anulación solicitada | Rechazado | OK |
| P2.3-04 | A | Corregir el contacto al reenviar | Se escribe en el ICG y en `contacto_cambios` | OK |
| P2.3-05 | A | Solicitar la anulación sin motivo o con motivo muy corto | Rechazado | OK |
| P2.3-06 | A | Solicitud con motivo y el administrador aprueba | `ANULACION_SOLICITADA` → `ANULADA`, con quién y cuándo; auditado | OK |
| P2.3-07 | A | Solicitud con motivo y el administrador rechaza | Vuelve a `ACTIVA`; auditado | OK |
| P2.3-08 | A | El administrador busca y reenvía una tarjeta | Permitido y auditado | OK |
| P2.3-09 | A | Cada búsqueda | Queda en auditoría con usuario y momento | OK |
| P2.3-10 | A | Anular una tarjeta con desayunos entregados | Pasa a `ANULADA`; los consumos se mantienen y siguen en los reportes; la página del huésped muestra "Anulada" | OK |
| P2.3-11 | A | La reserva pasa a `6` en el ICG con la tarjeta activa y desayunos entregados | En la siguiente vuelta de `tarjetas:revisar-icg`: `ANULADA` sin aprobación, motivo "Reserva cancelada en el ICG", usuario sistema; lo consumido se mantiene; auditoría y aviso | OK |
| P2.3-12 | A | La reserva pasa a `6` con la tarjeta en anulación solicitada | Queda `ANULADA` automáticamente | OK |
| P2.3-13 | A | Extensión de estadía en el ICG (salida nueva) | El proceso actualiza la vigencia, conserva lo consumido y reenvía por correo y WhatsApp con el mismo código | OK |
| P2.3-14 | A | Todas las habitaciones con check-out (`5`), hecho antes de abrir, durante el horario o después del cierre; y check-out parcial | Antes del cierre sigue `ACTIVA` y puede desayunar. Después del cierre pasa a `VENCIDA` ese mismo día. En el check-out parcial sigue activa | OK |
| P2.3-15 | A | Más tarjetas, envíos o solicitudes que una página | Se paginan en el servidor | OK |
| P2.3-16 | A | Buscar por código de tarjeta, en minúsculas o con espacios | Encuentra la reserva de esa tarjeta | OK |
| P2.3-17 | A | ICG sin conexión durante el proceso | No cambia nada; se intenta en la siguiente vuelta | OK |
| P2.3-18 | A | La reserva vuelve a "sin llegar" (`1`) | Solo avisa una vez; no anula | OK |
| P2.3-19 | A | Cajero, gerente o restaurante intentan buscar, reenviar, anular o aprobar | 403 | OK |
| P2.3-20 | M | Búsqueda, reenvío y solicitud en pantalla con la réplica | Flujo completo sin errores | OK (Jesús, 2026-12-15) |

## P2.4 · Lectura del QR y entrega
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P2.4-01 | A | Tarjeta activa, en horario, entregar 1 desayuno | `ACEPTADO`; 1 `consumo` con periodo del mes, restaurante del cajero, precio de la comida, costo vigente de ese restaurante, tasa y costo Bs; `consumidos` +1 | OK |
| P2.4-02 | A | Entregar 3 de una vez con 3 pendientes hoy | 3 consumos; quedan 0 hoy; la confirmación dice "Entregado: 3 × Desayuno · quedan 0 hoy" | OK |
| P2.4-03 | A | Pedir más de lo que le queda hoy, o con todo retirado | `AGOTADO` sin entregar nada; rechazo registrado | OK |
| P2.4-04 | A | Tarjeta vencida, o fecha fuera de su vigencia | `VENCIDO`; rechazo registrado | OK |
| P2.4-05 | A | Tarjeta anulada | `ANULADO`; rechazo registrado | OK |
| P2.4-06 | A | Código que no existe | `INEXISTENTE`; rechazo registrado | OK |
| P2.4-07 | A | Misma `operacion` enviada dos veces | Se entrega una sola vez | OK |
| P2.4-08 | A | Dos entregas concurrentes del último desayuno de hoy | Una `ACEPTADO` y otra `AGOTADO`; nunca más de lo que toca en el día | OK |
| P2.4-09 | A | La misma tarjeta en dos restaurantes del hotel | Ambos entregan dentro del total del día; cada consumo queda en su restaurante | OK |
| P2.4-10 | A | Respuestas y pantalla del cajero | Sin número de reserva, teléfono, correo ni montos; con el nombre del titular | OK |
| P2.4-11 | A | Lectura fuera del horario del desayuno | `FUERA_DE_HORARIO` con el horario del hotel; rechazo registrado | OK |
| P2.4-12 | A | Hoy no le toca: sin check-in, o check-out después del cierre | `SIN_DERECHO_HOY` con el motivo; rechazo registrado | OK |
| P2.4-13 | A | Tarjeta con anulación solicitada | `EN_ANULACION`; muestra lo disponible, no permite entregar y pide llamar a recepción; rechazo registrado | OK |
| P2.4-14 | A | El check-out se hizo en el ICG hace 5 minutos (antes del cierre) | El cajero ve el dato del ICG en línea y todavía puede entregar lo de hoy | OK |
| P2.4-15 | A | ICG sin conexión al leer | Usa la última lectura guardada y lo indica; la entrega funciona | OK |
| P2.4-16 | A | Tasa: con la del día en el ICG, sin la del día, y sin ninguna | Usa la del día (origen `ICG`); si falta, la última; sin ninguna, no entrega y queda en auditoría | OK |
| P2.4-17 | A | Costo Bs del consumo | Costo USD × tasa, redondeado a 2 decimales | OK |
| P2.4-18 | A | Leer por la dirección del QR (`/t/{token}`), por el código en minúsculas y con espacios | Encuentra la tarjeta en los tres casos | OK |
| P2.4-19 | A | Recepción, gerente o administrativo del restaurante entran a la pantalla del cajero | 403; un cajero sin restaurante asignado no entrega | OK |
| P2.4-20 | M | Lectura con cámara, con código escrito y con lector USB | Los tres funcionan | OK (Jesús, 2026-12-15) |
| P2.4-21 | M | Dos teléfonos leen la misma tarjeta con 1 desayuno pendiente | Solo uno entrega | OK (Jesús, 2026-12-15) |

## P2.5 · Contingencia sin sistema
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P2.5-01 | A | Cargar líneas válidas | Un consumo por desayuno, origen `CONTINGENCIA`, `PENDIENTE`, con la fecha y hora reales, el periodo y la tasa de esa fecha y el restaurante del administrativo; descuentan lo de ese día | OK |
| P2.5-02 | A | El administrador aprueba una línea | Pasa a `APROBADO`, con quién y cuándo; auditado | OK |
| P2.5-03 | A | Línea con más desayunos de los que le quedaban ese día (código usado dos veces) | `AGOTADO`; rechazo registrado con origen `CONTINGENCIA`; no descuenta | OK |
| P2.5-04 | A | El administrador rechaza una línea | Pasa a `RECHAZADO` y esos desayunos vuelven a quedar disponibles ese día | OK |
| P2.5-05 | A | Entrega del día del check-out cargada al día siguiente, con la tarjeta ya `VENCIDA` | Aceptada: la fecha está dentro de la vigencia | OK |
| P2.5-06 | A | Línea con más de 48 horas, o con fecha y hora futuras | `FUERA_DE_PLAZO`; rechazo registrado | OK |
| P2.5-07 | A | Línea de un periodo ya cerrado aprobada después | Entra en el periodo en curso; la fecha y la tasa siguen siendo las reales | OK |
| P2.5-08 | A | Descargar la planilla | PDF en blanco con hotel, restaurante, horario y las columnas; sin datos de huéspedes ni columna "comida" | OK |
| P2.5-09 | A | Línea con hora fuera del horario del desayuno | `FUERA_DE_HORARIO`; rechazo registrado | OK |
| P2.5-10 | A | Línea de una tarjeta anulada, o con anulación solicitada, en esa fecha y hora | `ANULADO` o `EN_ANULACION`. Si se anuló después de la entrega, se acepta | OK |
| P2.5-11 | A | Línea con fecha fuera de la vigencia, código inexistente o un día sin derecho (antes del check-in) | `VENCIDO`, `INEXISTENTE` o `SIN_DERECHO_HOY`; rechazo registrado | OK |
| P2.5-12 | A | Varias líneas en una carga, unas válidas y otras no | Cada línea se acepta o se rechaza por separado | OK |
| P2.5-13 | A | Un huésped que ya hizo check-out, con entrega de un día anterior de su estadía | Aceptada: ese día estaba en el hotel | OK |
| P2.5-14 | A | Otros roles intentan cargar o aprobar; un administrativo intenta ver otro restaurante | 403; solo ve y carga lo de su restaurante | OK |
| P2.5-15 | A | Listas de líneas cargadas, pendientes y rechazos | Se paginan en el servidor | OK |
| P2.5-16 | M | Imprimir la planilla, cargarla y aprobarla en pantalla | Flujo completo sin errores | OK (Jesús, 2026-12-15) |

**Aceptación Fase 2 (hotel):** P2.1-01 a 03, P2.1-06, P2.2-02 y 03, P2.3-02 y P2.4-01 a 08 demostrados en GHINN, y **una semana** de operación real sin entregas por encima de lo vendido (consulta de control: ninguna línea con `consumidos > cantidad` y total de consumos = suma de `consumidos`).

## P3.1 · Tasa de cambio
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P3.1-01 | A | Lectura de la tasa del ICG (`COTIZACIONES`) | Se guarda con su fecha y origen `ICG`; los consumos del día la usan (se prueba en P2.4-16) | OK |
| P3.1-02 | A | Intentar registrar una tasa a mano | No existe la opción ni la ruta: la tasa solo sale de `COTIZACIONES` del ICG | OK |
| P3.1-03 | A | Dos tasas para el mismo día | La segunda se rechaza o reemplaza según la regla, nunca duplica | OK |
| P3.1-04 | A | Consumo en un día sin tasa registrada | La entrega no se bloquea; el consumo usa la última tasa registrada y su `tasa_id` | OK |
| P3.1-05 | A | Costo Bs del consumo | Costo USD × tasa del día del consumo, redondeado a 2 decimales | OK |
| P3.1-06 | A | Última tasa con más de 3 días | El administrador ve la alerta; con 3 días o menos, no; los demás roles nunca. Se va sola cuando llega la tasa nueva | OK |
| P3.1-07 | A | Ninguna tasa en el ICG | La alerta dice que no se puede entregar; la pestaña Hotel dice que no hay tasa | OK |
| P3.1-08 | M | Ver la tasa en Admin → Hotel y la alerta con una tasa vieja en la réplica | Tasa y fecha correctas; alerta visible solo para el administrador | OK (Jesús, 2026-12-15) |

## P3.2 · Cierre de periodo y reportes
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P3.2-01 | A | Proceso de cierre el día 1 con consumos del mes anterior en 3 restaurantes | El periodo anterior pasa a `CERRADO`; 2 reportes por restaurante (6) + 3 del hotel en `cortes_reporte` con huella; una segunda vuelta no repite nada | OK |
| P3.2-02 | A | Suma de los reportes | Total de costo USD y Bs de los reportes = suma de `consumos` aprobados del periodo más ajustes, al centavo | OK |
| P3.2-17 | A | Cierre con entregas de contingencia pendientes | Quedan fuera del reporte del periodo | OK |
| P3.2-18 | A | Mes sin consumos | El periodo existe, se cierra y su reporte sale en cero | OK |
| P3.2-19 | A | Reporte de costos en pantalla con 3 páginas | Cada página termina con Total de la página y Total general del periodo; el total general es igual en todas las páginas y cuadra con la suma de `consumos` aprobados más ajustes | OK |
| P3.2-20 | A | Imprimir (PDF) el mismo reporte | Sale completo, sin paginar, con el total general al final, igual al de pantalla | OK |
| P3.2-03 | A | Detalle del reporte | Detalle del restaurante: una línea por entrega con fecha y hora, reserva sin nombre, desayunos, costo USD, tasa, costo Bs y quién escaneó. Conciliación completa: además precio de venta y diferencia en USD y Bs con la tasa del día. Cantidades: sin dinero | OK |
| P3.2-04 | A | Alterar un consumo de un periodo cerrado | Rechazado | OK |
| P3.2-05 | A | Verificar la huella de un reporte alterado a mano | La verificación detecta la alteración | OK |
| P3.2-06 | A | Administrativo descarga el reporte de otro restaurante | 403 | OK |
| P3.2-07 | A | Cualquier usuario, incluido el administrador, intenta cerrar un periodo | No existe la opción ni la ruta; solo lo cierra el proceso automático | OK |
| P3.2-08 | A | El proceso de cierre corre a mitad de mes | No cierra el periodo del mes en curso | OK |
| P3.2-10 | A | Consumo a las 23:59:59 del último día y cierre a las 12:00 de la medianoche | El consumo queda en el periodo de ese mes y entra en su reporte | OK |
| P3.2-11 | A | El servidor estuvo apagado el día 1 | Al arrancar, el proceso cierra el periodo atrasado y genera sus reportes | OK |
| P3.2-09 | M | Abrir los reportes descargados | PDF legibles y cuadrados con el tablero | OK (Jesús, 2026-12-15; el cuadre con el tablero se revisa en la 3.3) |
| P3.2-13 | A | Gerente registra un ajuste de cuadre de 18 USD para un restaurante | Cae en el periodo en curso como artículo "Ajuste AAAA-MM" con 18 USD y su equivalente en Bs con la tasa del día del registro; suma al total; el periodo cerrado y las tarjetas no cambian | OK |
| P3.2-14 | A | Ajuste negativo | Resta del total del restaurante en el periodo en curso | OK |
| P3.2-15 | A | Tarjeta vencida con saldo | El saldo aparece como "no consumido, a favor del hotel" y no suma al cobro del restaurante | OK |
| P3.2-16 | A | Cualquier rol distinto de `gerente_hotel` (incluido `admin_hotel`) intenta registrar un ajuste | 403 | OK |
| P3.2-12 | A | Cierre automático del periodo | Se envía un correo al `correo_gerente` del hotel con los reportes en PDF; ningún correo a los restaurantes | OK |

## P3.3 · Tableros
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P3.3-01 | A | Indicadores del hotel con datos sembrados conocidos | Total por periodo, por año, a pagar por restaurante y total en Bs coinciden con la consulta de control | OK |
| P3.3-06 | A | Filtro por reserva | Muestra solo lo entregado y lo no consumido de esa reserva | OK |
| P3.3-07 | M | Imprimir el tablero | Sale en PDF | OK (Jesús, 2026-12-15) |
| P3.3-08 | A | Auditoría, rechazos y tasas con más registros que una página | Se paginan en el servidor | OK |
| P3.3-09 | A | Cuadre y alertas | Entregados por restaurante, contingencias por aprobar, no consumidos del mes, tarjetas anuladas por el ICG y activas con reserva sin derecho | OK |
| P3.3-10 | A | Imprimir el tablero del hotel y del restaurante | PDF con las mismas cifras de la pantalla; el del restaurante sin precio ni nombres | OK |
| P3.3-11 | A | Proyección de comidas, por defecto | Tablero del restaurante: de hoy a 7 días; por día y comida, lo del régimen y los adicionales vigentes; sin número de reserva ni nombre | OK |
| P3.3-12 | A | Proyección: cambiar el rango | Se puede elegir el rango hasta 15 días desde hoy; un rango pasado, invertido, inválido o más lejano avisa y muestra el de por defecto | OK |
| P3.3-13 | A | Proyección paginada | Con más filas que una página, se pagina (`proyeccion=2`) y conserva el rango | OK |
| P3.3-14 | A | Quién ve la proyección | Solo el administrativo del restaurante; recepción y cajero reciben 403 | OK |
| P3.3-15 | M | Ver la proyección en pantalla (tableta y teléfono) | El rango se cambia con los dos campos de fecha y la tabla se lee sin scroll horizontal | |
| P3.3-16 | A | La proyección separa «En casa» (check-in hecho) de «Por llegar» (reserva futura), en régimen y en adicionales | Con una habitación sin ocupar, sus comidas salen en «Por llegar» y las demás en «En casa»; los totales no cambian | OK |
| P3.3-17 | A | El gerente del hotel ve la misma proyección en Proyección de comidas | La ven el gerente (y soporte); recepción, cajero y restaurante reciben 403; sin reservas ni nombres | OK |
| P3.3-02 | A | Tablero del restaurante | Solo cuenta consumos de su restaurante | OK |
| P3.3-03 | A | Cambiar el periodo en el selector | Las cifras cambian al periodo elegido (solo consulta; no afecta dónde caen los consumos) | OK |
| P3.3-04 | A | Recepcionista y cajero piden tableros | 403 | OK |
| P3.3-05 | M | El hotel revisa el tablero | Indicadores confirmados por el hotel | OK (Jesús, 2026-12-15); se confirma con el hotel en el piloto (3.4) |

## P4.1 · Base de la v0.1 (rama `v0.1`, docs/PROPUESTA-FASE-4.1.md)
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.1-01 | A | Crear un administrador financiero y entrar con él | Cae en Indicadores; para cualquier otra pantalla recibe 403 | OK |
| P4.1-02 | A | Recorrer pantallas, PDF y correos | Ningún monto en Bs, ninguna tasa ni alerta de tasa | OK |
| P4.1-03 | A | Entregar sin ninguna tasa registrada | La entrega funciona (se prueba en P2.4-16) | OK |
| P4.1-04 | A | Periodo de un lunes 00:00 y de un domingo 23:59, y en Caracas con el servidor en UTC | Caen en la semana ISO correcta (se prueba en P1.1-03 a 05) | OK |
| P4.1-05 | A | Migración con entregas mensuales existentes | Cada entrega y cada ajuste queda en la semana de su fecha; los totales no cambian; el mes de V0 queda como historia | OK |
| P4.1-06 | A | Indicadores con el selector de semanas | Cifras de la semana elegida y de las últimas 12 semanas, en USD | OK |
| P4.1-07 | A | Aviso semanal con 2 restaurantes y correos adicionales | Un correo con la semana anterior a gerente, financiero y adicionales, sin repetir; sin correos no sale y queda en auditoría; programado los lunes 07:00 solo en producción | OK |
| P4.1-08 | A | Correos adicionales con uno mal escrito | Rechazado con mensaje en español | OK |
| P4.1-09 | A | Guardar la configuración nueva | Se guarda normalizada y queda en la auditoría; la comida guarda su artículo del ICG | OK |
| P4.1-10 | A | Cierre automático y reportes mensuales | No existen (comando, tarea y rutas) | OK |
| P4.1-11 | M | Jesús recorre Admin → Hotel, Periodos e Indicadores con los roles admin, gerente, financiero y restaurante | Todo en USD y por semana, sin tasa | OK (Jesús, 2026-12-17) |
| P4.1-12 | M | `php artisan avisos:semanal` en local, con el desvío de correo activo | El aviso llega al buzón de pruebas (o al log), nunca a un correo real | OK (Jesús, 2026-12-17) |

**Pruebas de V0 que cambian con la v0.1:**
- **Reescritas:** P1.1-03 a 05 (semanas en vez de meses); P2.4-01, 02 y 16 (sin tasa ni Bs); P2.5-01 y 07 (semana de la entrega); P3.1-02 y 06 (sin tasa en pantalla ni alerta); P3.3-01 a 03, 06, 08 a 10 (semanas y solo USD).
- **Retiradas:** P2.4-17 y P3.1-05 (costo en Bs), P3.1-07 (alerta sin tasa) y todas las P3.2 (cierre mensual, reportes y ajustes del gerente). Los ajustes y los reportes vuelven en la 4.6, con el cierre de pago.

## P4.3 · Ticket por habitación (rama `v0.1`, docs/PROPUESTA-FASE-4.3.md)
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.3-01 | A | Check-in de una reserva de 2 habitaciones con DI | Nacen 2 tickets, uno por habitación, con códigos distintos; la base impide un segundo ticket activo de la misma habitación | OK |
| P4.3-02 | A | Habitación sin check-in, o S A sin adicionales | No hay ticket; al cargar un adicional, nace | OK |
| P4.3-03 | A | Relectura sin cambios en los desayunos | No crea otro ticket ni reenvía | OK |
| P4.3-04 | A | Adicional nuevo | Mismo código, reenvío con el aviso "Sus desayunos se actualizaron"; lo entregado se mantiene | OK |
| P4.3-05 | A | Anulación de la habitación o de la reserva en el ICG | El ticket se anula solo y queda en la auditoría | OK |
| P4.3-06 | A | Check-out y cierre del desayuno del día de salida | El ticket vence; lo no consumido queda registrado | OK |
| P4.3-07 | A | Ocupantes con contacto válido, inválido y sin contacto | Se envía a cada uno con contacto válido; si ninguno tiene, al contacto de la reserva; todo desviado fuera de producción | OK |
| P4.3-08 | A | Búsqueda por reserva y por habitación | Habitaciones, tickets y ocupantes con contacto enmascarado; las acciones solo sobre tickets de la búsqueda | OK |
| P4.3-09 | A | Corregir el contacto de un ocupante | Se escribe en el ICG (doble en pruebas); auditoría enmascarada; formato inválido o ocupante inexistente rechazados | OK |
| P4.3-10 | A | Reenviar, imprimir y solicitar anulación | Funcionan; el impreso de 80 mm no lleva nombres, contacto ni número de reserva; la pantalla de emitir ya no existe | OK |
| P4.3-11 | A | Cupo en caja: 2 personas DI y 1 adicional | Día del check-in: 1. Día siguiente: 3. Si ese día retira 2, al otro tiene 3 (el adicional sigue) | OK |
| P4.3-12 | A | Dos tickets de la misma reserva en caja | Cada uno retira solo lo de su habitación | OK |
| P4.3-13 | A | Página del huésped | Muestra los desayunos de su habitación, sin datos personales | OK |
| P4.3-14 | M | Jesús hace un check-in y un cargo adicional en el ICG de la réplica | Ve nacer y actualizarse el ticket, con el envío en el buzón de desvío | OK (Jesús, 2026-12-17) |

**Pruebas de V0 que cambian con la 4.3:**
- **Retiradas:** todas las P2.1 (Emitir tarjeta): recepción ya no emite (R19).
- **Reescritas para el ticket por habitación:**
  - P2.2-01: el envío nace de la relectura;
  - P2.3-01 a 04, 08 y 11 a 18: ocupantes, corrección del contacto del ocupante, relectura y `tarjetas:vencer` en vez de `tarjetas:revisar-icg`;
  - P2.4-05, 12, 14 y 15: la caja no consulta el ICG y el día del check-in no da desayuno del régimen;
  - P2.5: los casos usan un check-in un día antes;
  - P3.3 y P4.1: las entregas usan un check-in un día antes.

## P4.9 · Puesta a punto antes de QAS (rama `v0.1`, docs/PROPUESTA-FASE-4.9.md)

| ID | Tipo | Caso | Esperado | Estado |
|---|---|---|---|---|
| P4.9-01 | A | `composer audit` después de actualizar | Sin avisos (antes: 40 en 9 paquetes) | OK |
| P4.9-02 | A | Suite completa con los paquetes nuevos (Laravel 13.48.0) | Todas en verde | OK (258) |
| P4.9-03 | A | Pint y `npm run build` | Sin cambios de estilo; compila | OK |
| P4.9-04 | A | Portal local y réplica del ICG | `/login` responde 200; `icg:probar` con sus 13 procedimientos | OK |
| P4.9-05 | M | Prueba corta en pantalla de la 4.8 (pasos de §4 de la propuesta) | Tipos de comida, Hotel sin horarios, comida rechazada, caja por tipo, corrección en Indicadores | Sin resultado informado: Jesús pidió cerrar sin probar (2026-12-18); queda para QAS |

## P4.8 · Comidas por tipo y preparación para QAS (rama `v0.1`, docs/PROPUESTA-FASE-4.8.md)

Parte B (preparación para QAS) y Parte A (comidas por tipo con horario, corrección de consumos).

| ID | Tipo | Caso | Esperado | Estado |
|---|---|---|---|---|
| P4.8-01 | A | Paquete con archivo `VERSION` | El pie de acceso, del portal y de la caja dice "Desayunos GH · <etiqueta>" | OK |
| P4.8-02 | A | `VERSION` con texto raro (HTML) | No se muestra | OK |
| P4.8-02b | A | Sin `VERSION`, en desarrollo | Lee la carpeta `.git` sin ejecutar git: "<etiqueta> (desarrollo)" | OK |
| P4.8-03 | A | Error 2812 (falta el procedimiento) o 229 (falta el permiso) | Mensaje propio que dice cuál y qué script correr; un ICG caído sigue con su mensaje | OK |
| P4.8-04 | A | Buscador y guardado de Comidas sin `sp_gh_articulos` | "El ICG responde, pero falta instalar el procedimiento sp_gh_articulos…" | OK |
| P4.8-05 | A | Releer una reserva sin `sp_gh_noches` | El aviso dice qué procedimiento falta | OK |
| P4.8-06 | A | `APP_ENV=qas` | Los 5 procesos automáticos corren y los envíos siguen desviados | OK |
| P4.8-07 | M | `icg:probar` y Admin → Hotel → "Probar" contra la réplica | "El ICG responde y tiene sus 13 procedimientos" | OK (Claude, réplica local, 2026-12-18) |
| P4.8-08 | M | Pie en `https://ghdesayuno.local` (Apache) | "Desayunos GH · v0.1-fase-4.7 (desarrollo)" | OK (Claude, 2026-12-18) |
| P4.8-09 | A | Reserva de pensión completa (2 adultos, 2 noches) | Cena del día de la noche, desayuno y almuerzo del siguiente, una por persona; el día de salida solo desayuno | OK |
| P4.8-10 | A | Caja a las 13:00 | Solo el almuerzo en horario; la cena se rechaza "fuera de su horario"; no entrega más de lo que queda; cada tipo con su comida y su costo | OK |
| P4.8-11 | A | Fuera de todo horario y horarios cruzados | Mensaje con el horario de cada comida; con dos abiertas, el cajero elige cuántas de cada una | OK |
| P4.8-12 | A | Pantalla de la caja | Fila por comida; `cantidades` por tipo; tipo desconocido da 422 | OK |
| P4.8-13 | A | Corrección del restaurante | Anular (vuelve a quedar disponible) y cambiar a una comida que el ticket tenía ese día, con motivo y auditoría; el hotel la ve en Indicadores | OK |
| P4.8-14 | A | Límites de la corrección | Solo su restaurante, dentro de las 48 horas; el cajero no entra | OK |
| P4.8-15 | A | Admin → Tipos de comida | Horario por tipo; crear Merienda (letra y marca únicas, cierre después del inicio); un tipo sin marca solo con artículos de consumo; no se desactiva con comidas a la venta; Hotel sin horarios | OK |
| P4.8-16 | A | Contingencia y ticket manual de otra comida | Línea con su comida y su horario; ticket manual de cena se entrega en el horario de la cena y vence a su cierre | OK |
| P4.8-17 | A | Huésped y vencimiento | Página y correo por tipo con su horario; el ticket vence pasado el último cierre del día de salida | OK |
| P4.8-18 | M | Réplica: reinstalar `01` y `02` | `sp_gh_articulos` trae almuerzo y cena; 2660 "régimen con desayuno", 1 S A "régimen sin comidas" | OK (Claude, réplica local, 2026-12-18) |
| P4.8-20 | A | Admin → Tipos de comida: eliminar | Un tipo sin ningún registro (comidas de cualquier versión, derechos de desayuno o contingencias) se elimina y queda en la auditoría (`TIPOS_COMIDA_BAJA`); con algún registro, o el desayuno, no se elimina y se avisa | OK |
| P4.8-19 | M | Prueba en pantalla de Jesús (tipos de comida, caja por tipo, correcciones) | Ver `pruebas/fase-4.8/resultados.md` | Sin resultado informado: Jesús pidió cerrar sin probar (2026-12-18); queda para QAS |

## P4.7 · La comida sale del artículo del ICG (rama `v0.1`, docs/PROPUESTA-FASE-4.7.md)

| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.7-01 | A | Comida de cada desayuno | Régimen 2660 → Desayuno, consumo 2173 → Desayuno adicional; el ticket tiene una línea por comida | OK |
| P4.7-02 | A | Orden en la caja | Primero el régimen, después el adicional, cada uno con el costo de su comida | OK |
| P4.7-03 | A | Adicional de otro día | El adicional sin usar se gasta después del régimen del día | OK |
| P4.7-04 | A | Artículo sin comida | No da desayunos ni ticket; un régimen con desayuno sin comida avisa en el tablero | OK |
| P4.7-05 | A | Contingencia | Va a la comida de su artículo; al rechazarla se libera cada línea | OK |
| P4.7-06 | A | Buscador de artículos | Lista artículos del ICG (regímenes primero); con el ICG caído avisa; solo el administrador | OK |
| P4.7-07 | A | Artículo de la comida | Obligatorio, existente en el ICG y sin otra comida; guarda la descripción del ICG | OK |
| P4.7-08 | A | ICG caído | No se crea la comida ni se cambia el artículo; el nombre y el precio sí | OK |
| P4.7-09 | A | Admin → Hotel | Ya no tiene "Artículos de desayuno adicional" | OK |
| P4.7-10 | M | Instalar `sp_gh_articulos` en la réplica (`01_procedimientos.sql` y `02_firma.sql`) | El buscador de Comidas trae los artículos reales | OK (instalado por Claude y visto por Jesús, 2026-12-18) |
| P4.7-11 | M | Releer una reserva con régimen DI y un adicional | El ticket tiene las dos comidas; en la caja, primero el régimen; costos en Indicadores | Sin resultado informado: Jesús pidió cerrar el 2026-12-18 |

**Pruebas anteriores que cambian:**
- P1.1-01: el seeder deja dos desayunos, uno por artículo (2660 y 2173).
- P1.3: las comidas llevan artículo del ICG.
- P4.1-08 y P4.1-09: el hotel ya no tiene artículos de desayuno; la comida no repite un artículo.
- P4.2-06: el artículo 1712 cuenta cuando una comida lo tiene.

## P4.6 · Cierre financiero (rama `v0.1`, docs/PROPUESTA-FASE-4.6.md)
Sin prueba manual, por pedido de Jesús (solo 4.5 y 4.6).

| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.6-01 | A | El financiero cierra restaurante y días con la tasa acordada | Ve desayunos y USD por día y la referencia del ICG; el cierre liga las entregas, calcula los Bs y guarda el PDF con huella | OK |
| P4.6-02 | A | Correos del cierre | Al gerente y al financiero con el PDF y "Se inició el proceso de pago de este periodo"; al restaurante solo si se marca | OK |
| P4.6-03 | A | Lo que impide cerrar | Hoy, tasa en cero o no numérica, contingencias por aprobar, días ya pagados o sin nada que pagar | OK |
| P4.6-04 | A | Día pagado bloqueado | Rechaza la contingencia (DIA_PAGADO), el ajuste y la aprobación de una contingencia de ese día | OK |
| P4.6-05 | A | Reverso | Solo el gerente, con motivo; los días se reabren, va el correo de corrección y se puede cerrar de nuevo | OK |
| P4.6-06 | A | Ajuste del financiero | USD distinto de cero, no a días futuros ni pagados; correo al gerente; entra en el cierre | OK |
| P4.6-07 | A | Cierres del restaurante | Ve y descarga solo sus cierres vigentes; otro restaurante no | OK |
| P4.6-08 | A | Permisos | Solo el financiero cierra y ajusta; el gerente lista y revierte; el cajero no ve cierres | OK |
| P4.6-09 | A | Tablero | "A pagar por restaurante" separa Pagado USD y Pendiente USD | OK |
| P4.6-10 | A | Huella | Un PDF cambiado se marca en la lista | OK |

**Prueba de la 4.1 que cambia:** P4.1-10 ahora acepta las rutas de ajustes del financiero (R38) y sigue sin reportes ni ajustes del gerente.

## P4.5 · Restaurante (rama `v0.1`, docs/PROPUESTA-FASE-4.5.md)
Sin prueba manual, por pedido de Jesús (solo 4.5 y 4.6).

| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.5-01 | A | Buscar por número de habitación en la caja | Encuentra el ticket activo y entrega igual que con el QR | OK |
| P4.5-02 | A | Habitación sin ticket | "La habitación N no tiene ticket activo", registrado como INEXISTENTE | OK |
| P4.5-03 | A | Contingencia y ticket del ICG en la misma habitación | Sin ticket del ICG toma la contingencia; con los dos, el del ICG | OK |
| P4.5-04 | A | Reserva y ocupantes en la caja | Reserva, habitación y nombres (adulto o niño), sin teléfono, correo ni montos | OK |
| P4.5-05 | A | Carta blanca | Aviso VIP con el límite en USD si el campo configurado coincide | OK |
| P4.5-06 | A | Carta blanca con el ticket agotado | El aviso sale igual; la entrega no vuelve a consultar el ICG | OK |
| P4.5-07 | A | ICG caído | Se entrega igual, sin ocupantes ni carta blanca, con aviso | OK |
| P4.5-08 | A | Configuración de carta blanca | El límite arranca con LIMITE_CARTA; campos y límite configurables | OK |
| P4.5-09 | A | Pantalla del cajero | Acepta código o número de habitación y tiene el aviso VIP | OK |

**Prueba de V0 que cambia:** P2.4-10 ahora acepta la reserva en la lectura (R21) y sigue exigiendo que no haya contacto ni montos.

## P4.4 · Tickets manuales (rama `v0.1`, docs/PROPUESTA-FASE-4.4.md)
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.4-01 | A | Recepción crea cortesía y contingencia; gerente crea cortesía e interno | Cada uno solo los tipos que le tocan; los demás roles reciben 403 | OK |
| P4.4-02 | A | Datos obligatorios y validaciones | Sin beneficiario, vigencia pasada, cantidad 0, contingencia sin habitación u observación: rechazado con mensaje claro | OK |
| P4.4-03 | A | Beneficiario nuevo y reusado | Se crea una vez; en el segundo ticket se elige de la lista; contacto cifrado y enmascarado | OK |
| P4.4-04 | A | Entrega por correo, WhatsApp e impreso | Envíos con reintentos y desvío; impreso de 80 mm sin el nombre del beneficiario | OK |
| P4.4-05 | A | Cupo por día en caja | N cada día; lo no usado no pasa al otro día; antes de la vigencia "Hoy no le corresponde" | OK |
| P4.4-06 | A | Cupo total en caja | Lo usa en los días que quiera hasta agotarlo | OK |
| P4.4-07 | A | Vencimiento | Pasado el cierre del último día vence, con lo no consumido | OK |
| P4.4-08 | A | Contingencia con ICG en línea | No deja crearla si el ICG responde o si la habitación ya tiene su ticket | OK |
| P4.4-09 | A | El ICG vuelve: conciliación manual | Queda por conciliar con aviso; al conciliar, el cupo de la habitación ese día descuenta lo entregado con la contingencia. Si la habitación no tiene desayunos en el ICG, se avisa | OK |
| P4.4-10 | A | Conciliación automática al terminar el día | Nunca quedan dos tickets vivos para la habitación al día siguiente | OK |
| P4.4-11 | A | Tableros por tipo | Desayunos y USD por tipo cuadran con el total | OK |
| P4.4-12 | A | Buscar por beneficiario y anular | Se encuentra; la anulación la aprueba el gerente (no el administrador); el gerente también anula directo, con motivo | OK |
| P4.4-13 | A | Auditoría | Quién, fecha y hora en crear, enviar, imprimir, conciliar y anular, sin contacto en claro | OK |
| P4.4-14 | M | Jesús, en la réplica | Crea un ticket de cada tipo, lo entrega en caja y concilia una contingencia apagando y prendiendo el ICG | OK (Jesús, 2026-12-17) |

Además: la planilla de contingencia del restaurante acepta los códigos de tickets manuales con su cupo.

## P4.2 · ICG y desayunos por habitación (rama `v0.1`, docs/PROPUESTA-FASE-4.2.md)
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P4.2-01 | A | 3 noches DI, 2 adultos y 1 niño | Día del check-in 0; los 3 días siguientes, incluido el de salida, 3 cada uno | OK |
| P4.2-02 | A | Con 1 bebé, con la opción apagada y encendida | 3 y 4 por día | OK |
| P4.2-03 | A | Noches S A sin adicionales | Ningún desayuno | OK |
| P4.2-04 | A | S A con 2 adicionales cargados el día del check-in | 2 desayunos disponibles cada día, desde ese día hasta la salida | OK |
| P4.2-05 | A | DI con 1 adicional el día del check-in | El día del check-in 1; los días siguientes 3 del régimen más el adicional no usado | OK |
| P4.2-06 | A | Artículo fuera de la lista (1712), cargo antes de la entrada y cargo después de la salida | 1712 no cuenta hasta agregarlo en Admin → Hotel; se relaciona con la comida que tenga ese artículo; el cargo anterior vale desde la entrada; el posterior no vale | OK |
| P4.2-07 | A | Extensión, cambio de personas, anulación de una habitación y de toda la reserva | Al releer, los días cambian; lo anulado queda sin desayunos | OK |
| P4.2-08 | A | Revisión periódica | Primera vuelta: las vigentes; después, solo las modificadas; si una falla, queda pendiente y la marca no la pasa; comando a mano | OK |
| P4.2-09 | A | Dos relecturas de la misma reserva | Resultado idéntico; con el candado tomado, la segunda espera y no escribe | OK |
| P4.2-10 | A | Aviso inmediato por la cola | La reserva avisada se relee y sale de la cola; si el ICG no responde, queda pendiente; cola cada 10 s y revisión cada 2 min, solo en producción | OK |
| P4.2-11 | A | Pantalla de consulta | Busca por reserva y por habitación, lee o relee del ICG con auditoría, sin nombres ni contacto; avisos si no existe o el ICG no responde; otros roles reciben 403 | OK |
| P4.2-12 | M | Jesús compara 5 reservas reales de la réplica en la pantalla contra el ICG | Mismos días, personas y adicionales | OK (Jesús, 2026-12-17) |

**Comprobado en la réplica (2026-12-17, solo conteos):**
- Los procedimientos nuevos funcionan con la cuenta de la aplicación, y la lectura directa de la cola se rechaza.
- El disparador anota la reserva una sola vez, aunque se guarde dos veces, y la cola se vacía al leerla.
- La primera carga leyó 141 reservas en 11 s. El régimen calculado da 8 desayunos en 213 días, igual que `PAXDESAYUNO + PAXDESAYUNONEN` del ICG. Los adicionales `2173` dan 344 cargos con 486 unidades, también iguales.

## P3.4 · Despliegue piloto en GHINN
Antes de aprobar: pruebas funcionales por rol en `docs/manuales/PRUEBAS-FUNCIONALES.md`.

| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P3.4-01 | M | Instalación desde el paquete en el servidor de GHINN | Termina siguiendo el manual de instalación sin pasos no escritos | |
| P3.4-02 | M | Procedimientos contra el ICG real de GHINN | Mismas columnas y resultados correctos que en la réplica | |
| P3.4-03 | M | Desvío de envíos desactivado solo en producción | Mensaje de prueba llega a un contacto autorizado por el hotel | |
| P3.4-04 | M | HTTPS interno en equipos de recepción y restaurante | Cámara habilitada sin advertencias | |
| P3.4-05 | M | Capacitación por rol | Cada rol completa su flujo solo, con su manual | |
| P3.4-06 | M | Versión visible al pie del portal | Coincide con la etiqueta instalada | |
| P3.4-07 | M | Restaurar el último respaldo completo más los diferenciales en un servidor de prueba | La base queda igual a la de producción a la hora del último diferencial | |

## P3.5 · GH Guaparo Suites y GH Buenaventura
| ID | Tipo | Caso | Resultado esperado | Estado |
|---|---|---|---|---|
| P3.5-01 | M | P3.4-01 a 06 en cada hotel | Todos OK | |
| P3.5-02 | M | Tarjeta de un hotel leída en otro hotel | `INEXISTENTE` (bases separadas) | |
| P3.5-03 | M | Primer periodo cerrado en cada hotel | Reportes cuadrados | |

**Aceptación Fase 3 (hotel):** P3.1-01 y 02, P3.2-01 a 03, P3.3-01 a 03 demostrados, y los tres hoteles operando con el primer periodo cerrado y sus reportes.
