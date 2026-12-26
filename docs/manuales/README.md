# Manuales por rol · Desayunos GH (v0.1)

Un manual por persona del hotel o del restaurante. Cada uno explica solo lo que **ese rol ve y hace**. Sirven para la capacitación (P3.4-05).

| Rol en el sistema | Quién es | Manual |
|---|---|---|
| Recepcionista | Recepción del hotel | [01-recepcion.md](01-recepcion.md) |
| Cajero de restaurante | Quien entrega el desayuno en el restaurante | [02-cajero.md](02-cajero.md) |
| Administrativo de restaurante | Encargado administrativo del restaurante | [03-restaurante.md](03-restaurante.md) |
| Gerente del hotel | Gerente | [04-gerente.md](04-gerente.md) |
| Administrador financiero | Quien le paga a los restaurantes | [05-financiero.md](05-financiero.md) |
| Administrador del hotel | Configura el sistema y aprueba | [06-administrador.md](06-administrador.md) |

El usuario **Soporte** (`admin_all`) es del equipo técnico: entra a todo y no tiene manual propio.

## Lo que vale para todos

**Entrar**
- Usuario y contraseña que da el administrador del hotel. No hay "olvidé mi clave": la cambia el administrador.
- Las contraseñas nuevas tienen **al menos 10 caracteres, con letras y números**.
- No existe "mantener mi sesión abierta": al cerrar o dejar de usar el sistema un rato, hay que volver a entrar.
- **Con 5 claves erradas seguidas el usuario se bloquea 15 minutos.**
- Si no usas el sistema un rato, la sesión se cierra sola y hay que volver a entrar.
- Cada persona entra con **su** usuario: todo lo que hace queda en la Auditoría con su nombre.

**El menú**
- Quien tiene hasta 4 opciones ve una barra simple arriba (en el celular, abajo).
- Quien tiene más (administrador, gerente) ve un **menú lateral por grupos** (Inicio, Operación diaria, Configuración…). Se abre **un grupo a la vez**: al abrir otro, el anterior se cierra. El grupo de la pantalla donde estás siempre se ve abierto.
- El botón ☰ de arriba **oculta o muestra** el menú para ampliar la pantalla; el navegador recuerda tu elección. En el celular el menú está en la barra de abajo y en **Más**.
- Las opciones con trabajo pendiente (anulaciones, contingencias) muestran un número rojo.
- **Salir** está en el menú con tu nombre, arriba a la derecha. Al pie del menú lateral están los créditos y la versión.

**Cómo funciona el desayuno (en una página)**
1. **El ICG manda.** El sistema lee cada pocos minutos las reservas del ICG. Una habitación con check-in hecho y un régimen con desayuno (por ejemplo DI), o con un desayuno cargado como consumo, tiene desayunos.
2. **Cuántos:** uno por adulto o niño por noche (los bebés según lo que diga Administración → Hotel). El desayuno del régimen es para ese día y no se acumula. El **adicional** (consumo cargado en el ICG) vale desde el día del cargo hasta la salida.
3. **El ticket se crea solo** para cada habitación y se envía al huésped por correo (y WhatsApp cuando haya proveedor). Si la reserva cambia, el ticket se ajusta solo.
4. **Sin desayuno en el ICG, no hay ticket. De ninguna manera.** Si falta algo, se corrige en el ICG, no en este sistema.
5. **En el restaurante** el cajero lee el QR del ticket, o escribe su código o el número de habitación, y entrega. Primero se gasta lo del régimen y después el adicional.
6. **El hotel le paga al restaurante** lo entregado, al costo de cada comida, con cierres de pago por días.

**Tipos de ticket**

| Tipo | Lo crea | Para qué |
|---|---|---|
| Habitación | El sistema, desde el ICG | El huésped con desayuno |
| Cortesía | Recepción o gerente | Un desayuno regalado (observación obligatoria) |
| Contingencia | Recepción | Cuando el ICG no responde y la habitación aún no tiene su ticket |
| Personal interno | Gerente | Trabajadores del hotel (recepción no los ve) |

Todos se le pagan igual al restaurante; solo se separan en los indicadores.
