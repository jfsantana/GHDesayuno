# Propuesta Fase 4.2 · ICG y desayunos por habitación

- **Reglas:** `docs/V0.1-ALCANCE.md` R1 a R6 y S1 a S4.
- **Base técnica:** `docs/REPORTE-ICG-DESAYUNOS.md`.
- **Rama:** `v0.1`.
- **Qué entrega:** la tabla de **desayunos por habitación y día**, calculada desde el ICG y al día de forma automática.
- **Qué no entrega todavía:**
  - el ticket por habitación y el envío, que llegan en la 4.3;
  - la entrega en el restaurante, que llega en la 4.5.
  - Mientras tanto, la emisión y la entrega siguen como en V0.

## 1. Qué se lee del ICG (procedimientos firmados nuevos, solo lectura)
| Procedimiento | Devuelve |
|---|---|
| `sp_gh_reserva(@reserva)` (ya existía) | Cada habitación de la reserva (`HRESERVAS`): línea, número de habitación, estado, entrada, salida y horas reales de check-in y check-out |
| `sp_gh_noches(@reserva)` | Cada noche de cada habitación (`HRESERVASLIN`, sin anuladas): fecha, régimen, si el régimen incluye desayuno (`ARTICULOSREGIMENES.DESAYUNO`), adultos, niños y bebés |
| `sp_gh_adicionales(@reserva, @articulos)` | Los cargos de la habitación (`HRESERVASCARGOS`, tipo `A`) con un artículo de la lista: fecha, artículo, descripción y unidades |
| `sp_gh_ocupantes(@reserva)` | Los ocupantes de cada habitación (`HOCUPANTESRESERVA`): orden, nombre (`NOMPERSONA`), adulto, teléfono y correo. Se usa en la 4.3; en esta fase solo se crea y se prueba |
| `sp_gh_campos_libres(@reserva)` | Los campos personalizados de la reserva (`RESERVACAMPOSLIBRES`), incluido `LIMITE_CARTA`. Se usa en la 4.5 |
| `sp_gh_modificadas(@desde)` | Las reservas con `HRESERVASCAB.MODIFICADO` posterior a `@desde`, para la revisión periódica |

## 2. Cálculo de los desayunos (R1 a R4)
- **Régimen:** cada noche con régimen que incluye desayuno da desayunos para la **mañana siguiente**.
  - Cuántos: adultos más niños; los bebés solo si está activo "Los bebés desayunan".
  - **Valen solo ese día:** lo que no se usa ese día no pasa al siguiente.
  - Como hay una fila por noche, sale solo que el día del check-in no hay desayuno de régimen y el día de salida sí.
- **Adicionales:** cada cargo de un artículo de la lista da sus **unidades** como desayunos.
  - Valen **desde el día del cargo hasta el día de salida** y no se pierden.
  - **Cargo con fecha anterior a la entrada:** vale desde la entrada. Hay 10 casos así en la réplica.
  - **Cargo con fecha posterior a la salida:** no da desayunos.
- **Se ignoran:** las habitaciones anuladas (estado 6) y las noches con fecha de anulación.
- **Dónde se guarda:** en la tabla nueva `derechos`, una fila por habitación, día y origen (régimen o adicional), con el artículo, la cantidad, desde qué día vale y hasta qué día vale.
  - Así queda preparada para otros artículos (R6): el artículo del ICG se relaciona con la comida que tenga ese código en Comidas.
  - Cada vez que se relee la reserva, sus derechos se recalculan completos. Lo ya entregado no se toca, porque las entregas son otra tabla.

## 3. Cómo se entera el sistema de los cambios
- **Revisión periódica (siempre activa):** cada 2 minutos pide al ICG las reservas modificadas desde la última revisión y las relee.
  - **La primera vez** carga todas las reservas con salida de hoy en adelante.
  - **Si una relectura falla:** la reserva vuelve a la lista y se reintenta en la vuelta siguiente.
- **Aviso inmediato:** un disparador en el ICG anota en una cola cada reserva que cambia, y el sistema lee la cola cada 10 segundos (sección 6).
- **Sin choques (S3):**
  - cada relectura toma un candado de la reserva en **nuestra** base;
  - si dos avisos llegan juntos, el segundo espera y encuentra todo al día;
  - el ICG solo se lee, así que no hay bloqueos en el ICG.
- **Comando a mano:** `php artisan icg:sincronizar {reserva?}`. Sin número, corre una vuelta de la revisión periódica. Como todo lo automático, en local se corre a mano.

## 4. Pantalla de consulta (para probar y controlar)
**Admin → Desayunos por habitación:**
- Busca por número de reserva o por número de habitación. Con la habitación, muestra las reservas activas que la tienen.
- Por cada habitación muestra:
  - las noches, con su régimen y personas;
  - los adicionales, con su fecha y unidades;
  - la tabla de días resultante: desayunos de régimen, adicionales vigentes y total.
- Muestra cuándo se leyó la reserva por última vez, con un botón **"Releer del ICG"**.
- Solo consulta, sin nombres ni datos de contacto. Sirve para comparar con lo que muestra el ICG.

## 5. Pruebas (P4.2)
| ID | Caso | Resultado esperado |
|---|---|---|
| P4.2-01 | 3 noches DI, 2 adultos y 1 niño | Día del check-in 0; los 3 días siguientes, incluido el de salida, 3 cada uno |
| P4.2-02 | Con 1 bebé, con la opción apagada y encendida | 3 y 4 por día |
| P4.2-03 | Noches S A sin adicionales | Ningún desayuno |
| P4.2-04 | S A con 2 adicionales cargados el día del check-in | 2 desayunos vigentes desde ese día hasta la salida |
| P4.2-05 | DI con 1 adicional el día del check-in | El día del check-in 1; los días siguientes 3 del régimen más el adicional no usado |
| P4.2-06 | Artículo que no está en la lista (1712) | No cuenta; al agregarlo en Admin → Hotel y releer, cuenta |
| P4.2-07 | Extensión, cambio de pax y anulación de una habitación en el ICG | Al releer, los días cambian; la habitación anulada queda sin desayunos |
| P4.2-08 | Revisión periódica | Solo relee las reservas modificadas desde la vuelta anterior; si una falla, se reintenta |
| P4.2-09 | Dos relecturas de la misma reserva a la vez | Se procesan una detrás de otra; el resultado queda igual que con una sola |
| P4.2-10 | Aviso inmediato por la cola | La reserva anotada por el disparador se relee y sale de la cola; si el ICG no responde, queda pendiente; cola cada 10 segundos y revisión cada 2 minutos, solo en producción |
| P4.2-11 | Pantalla de consulta | Busca por reserva y por habitación, muestra los días y relee; otros roles reciben 403 |
| P4.2-12 | Manual, con la réplica | Jesús compara 5 reservas reales en la pantalla contra el ICG |

## 6. Decisiones (Jesús, 2026-12-17)
1. **Aviso inmediato: opción (a), la cola.** Al programarla hubo un ajuste:
   - **La cola quedó en la base del ICG** (`GH_DESAYUNOS_COLA`, con `04_cola.sql`), no en la puente.
   - El disparador corre con la cuenta de quien guarda en el ICG. Para escribir en otra base, esa cuenta necesitaría permisos ahí, y si le faltaran, **el guardado del ICG fallaría**.
   - En la misma base y con el mismo dueño no hacen falta permisos. Tampoco hay llamada a la red.
2. **Pantalla de consulta:** sin respuesta, quedó solo para el administrador. Darle acceso al gerente es un cambio pequeño.
3. **Habitaciones de la reserva:** se leen con el `sp_gh_reserva` que ya existía, en lugar de crear `sp_gh_habitaciones`.
