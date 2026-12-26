# Manual del Administrador del hotel

Menú lateral, por grupos (se abre un grupo a la vez):
- **Inicio:** Panel, Indicadores.
- **Operación diaria:** Tickets, Anulaciones, Contingencia, Desayunos por habitación.
- **Configuración:** Hotel, Restaurantes, Tipos de comida, Comidas, Usuarios, Periodos.
- **Control:** Auditoría.

Anulaciones y Contingencia muestran un número rojo cuando hay algo por decidir.

El **Panel** muestra la semana, los restaurantes activos, las comidas a la venta y los usuarios activos, y avisa si falta el correo del gerente.

## 1. Puesta en marcha (en este orden)

1. **Hotel:** datos y configuración (§2).
2. **Restaurantes** con su correo.
3. **Tipos de comida**: revisar el horario de cada uno y activar los que el hotel da (§4).
4. **Comidas**, cada una con su tipo y su artículo del ICG (§5). **Sin esto no sale ningún ticket.**
5. **Costos** de cada restaurante.
6. **Usuarios** (§6).
7. Revisar en **Indicadores** que no haya alerta de "régimen sin comida".

## 2. Hotel

- **Identidad:** nombre, ciudad, logo (JPG, PNG o WEBP de hasta 2 MB; cuadrado se ve mejor).
- **Envío de la tarjeta al huésped:**
  - remitente y su correo;
  - número de WhatsApp y nombre de la plantilla aprobada por el proveedor;
  - mensaje al huésped.
- **Avisos por correo:**
  - **Correo de alertas:** recibe las alertas del sistema.
  - **Correo del gerente:** recibe el aviso semanal (sin él, no sale).
  - **Correo del administrador financiero.**
  - **Otros correos del aviso semanal**, separados por comas. El aviso sale los lunes a las 07:00.
- **Los bebés desayunan:** si está apagado, solo cuentan adultos y niños.
- **Carta blanca:**
  - **Campos de carta blanca:** el campo libre del ICG y el valor que la marca (por ejemplo `CARGOCOMTC=T`).
  - **Campo del límite de carta blanca:** opcional.
- **Conexiones:** **Probar** comprueba la conexión con el ICG. Las claves están en el servidor y nunca se muestran.

## 3. Periodos

Semanas de lunes a domingo. Solo agrupan las entregas para consultarlas: **no se cierran**. El pago se hace con los cierres de pago del financiero.

## 4. Tipos de comida

Cada tipo tiene su **horario** (el mismo todos los días): la caja solo entrega ese tipo entre la hora de inicio y la de cierre, ambas incluidas. Si dos horarios se cruzan, la caja muestra las dos comidas y el cajero le pregunta al huésped.

Vienen tres: **Desayuno** (activo), **Almuerzo** y **Cena** (inactivos hasta que el hotel los dé).
- **Nombre**, **en singular** y **en plural** (para los mensajes: "1 almuerzo", "3 cenas") y si el nombre es **femenino** ("de la cena").
- **Letra** de la planilla de contingencia (D, A, C…), una distinta por tipo.
- **Orden en el día:** el orden en que salen en la caja, el ticket y la planilla.
- **Activo:** inactivo, no se venden ni se entregan comidas de ese tipo. No se desactiva mientras tenga comidas a la venta.
- **¿Viene del régimen del ICG?** El régimen solo marca desayuno, almuerzo y cena (ya tienen su tipo). Un tipo nuevo, por ejemplo **Merienda**, no viene del régimen: solo llega cuando se carga en la reserva un artículo de consumo de una comida de ese tipo.
- El código y la marca del régimen no se cambian.
- **Eliminar:** un tipo se puede eliminar solo si **no tiene ningún registro** (ni comidas a la venta, ni derechos de huéspedes, ni contingencias). **Desayuno nunca se elimina.** Si ya se usó, se desactiva.

Qué le toca a cada habitación del régimen, por noche: la **cena** de esa noche y el **desayuno** y el **almuerzo** del día siguiente, una por persona; el día de salida solo da desayuno. Lo que el huésped quiera de más tiene que estar cargado en el ICG como consumo.

## 5. Restaurantes y comidas

**Restaurante:** nombre, empresa (razón social), RIF y correo (ahí le llegan sus cierres de pago). Si lo desactivas, su personal ya no entra ni entrega.

**Costos** (desde cada restaurante): lo que se le paga por cada comida. Vacío usa el costo base de la comida.

**Comida:**
- **Código interno:** no se cambia después (por ejemplo `DES-AME`).
- **Nombre.**
- **Artículo del ICG (obligatorio):** escribe parte del nombre o el código (por ejemplo `desay`) y elige de la lista que trae el ICG. Debajo se confirma: "En el ICG: 2660 · Desayuno Inc (régimen con desayuno)".
  - Una comida para el **régimen** con desayuno (en GHINN, 2660 Desayuno Inc).
  - Otra para cada artículo de **consumo** (por ejemplo 2173 DESAYUNO).
  - Un **régimen** va en una comida de cada tipo que incluye (por ejemplo, una pensión completa en Desayuno PC, Almuerzo PC y Cena PC). Si el régimen no incluye ese tipo en el ICG, no se deja.
  - Un artículo de **consumo** va en una sola comida. Si el hotel usa dos artículos, se crean dos comidas.
- **Tipo** (de Tipos de comida, solo los activos), **precio de venta** (referencia; lo que paga el huésped) y **costo base** (lo que se le paga al restaurante).
- **A la venta:** si la desactivas, deja de dar desayunos.

Reglas:
- Cambiar el precio o el costo crea una **versión nueva**. Lo ya entregado conserva el valor anterior.
- **Con el ICG caído** no se puede crear una comida ni cambiar su artículo. Lo demás sí se edita.
- Si un régimen o un consumo del ICG **no tiene su comida** (de ese tipo), esas habitaciones **no reciben esa comida** y aparece la alerta en Indicadores. Si el tipo está inactivo, el hotel no da esa comida y no hay alerta.

## 6. Usuarios

Nombre, usuario para entrar (sin espacios), correo opcional, **rol** y, para cajero y administrativo de restaurante, su **restaurante**.
- La contraseña nueva debe tener **al menos 10 caracteres, con letras y números**. Al editar, vacía conserva la actual.
- **Puede iniciar sesión:** apagado, el usuario no entra.
- Los usuarios no se borran: se desactivan.
- No puedes cambiar tu propio rol ni desactivarte.

## 7. Desayunos por habitación

Lo que el sistema calculó desde el ICG. Busca por reserva o habitación.
- **Del régimen**, **Adicionales disponibles** y **Total** por día.
- Las **noches** (régimen, adultos, niños, bebés) y los **adicionales** (artículo, unidades y desde/hasta cuándo valen), tal como los leyó del ICG.
- **Leer del ICG** / **Releer del ICG:** trae de nuevo la reserva al momento, sin esperar la revisión automática.
- "Pendiente de releer" indica que el ICG no respondió: se reintenta solo.

## 8. Tickets y Anulaciones

- **Tickets:** la misma búsqueda de recepción (ver [01-recepcion.md](01-recepcion.md)).
- **Anulaciones:** solicitudes de anulación de **tickets de habitación**, con **Aprobar** o **Rechazar**. También se listan los anulados porque la reserva se canceló en el ICG.

## 9. Contingencia

Las entregas de contingencia que cargaron los restaurantes, **por aprobar**:
- **Aprobar:** se paga.
- **Rechazar:** no se paga.

Lo pendiente no entra en el cierre de pago: el financiero no puede cerrar días con contingencias por aprobar.

## 10. Auditoría

Solo consulta: quién hizo qué y cuándo (accesos, usuarios, tickets, entregas, aprobaciones, cierres…). Nadie puede cambiar ni borrar estos registros.
