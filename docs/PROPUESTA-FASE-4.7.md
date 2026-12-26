# Propuesta · Fase 4.7 · La comida sale del artículo del ICG

- **Rama:** `v0.1`.
- **Fecha:** 2026-12-18.
- **Origen:** revisión de Jesús de Admin → Hotel. El código del desayuno no debe estar en el hotel sino en cada comida, porque más adelante habrá almuerzos, cenas, etc.
- **Estado:** aceptada e implementada; cerrada el 2026-12-18 (etiqueta `v0.1-fase-4.7`). Flujo normal: propuesta, tu prueba, "ciérrala" y "súbelo".

## 1. Lo que pediste
- **Un solo código por comida.** Si el hotel usa dos artículos, se crean dos comidas.
- **La comida del ticket depende del artículo que se cargó en el ICG**, tanto en el régimen como en el consumo adicional.

## 2. Cómo está hoy
- **Admin → Hotel → "Artículos de desayuno adicional"** (`2173`): con esa lista se le piden al ICG los cargos adicionales.
- **Admin → Comidas → "Artículo del ICG":** existe, pero en desarrollo está vacío y no decide nada.
- **El régimen** (cada noche de la reserva): el ICG trae `CODREGIMEN`, que también es un artículo (`2660` = Desayuno Inc). Hoy solo se mira si ese régimen incluye desayuno (`ARTICULOSREGIMENES.DESAYUNO`); el artículo no se usa.
- **El ticket** siempre tiene una sola línea con la primera comida de tipo Desayuno, y todo se paga a ese costo.

## 3. Cómo quedaría
1. **Se quita el campo del hotel.** "Los bebés desayunan" se queda en el hotel.
2. **El artículo del ICG es obligatorio para crear una comida** y es único por hotel: dos comidas vigentes no pueden tener el mismo artículo.
   - **No se escribe a mano: se elige de los artículos del ICG** (ver §3.1).
3. **Adicionales:** se le piden al ICG los cargos de los artículos de todas las comidas activas. Cada cargo queda con la comida de su artículo.
4. **Régimen:** cada noche queda con la comida cuyo artículo es el `CODREGIMEN` de esa noche. Por ejemplo, 2660 → la comida "Desayuno incluido".
5. **El ticket** tiene una línea por comida (por ejemplo "Desayuno incluido" y "Desayuno adicional"), cada una con su cupo, su precio y su costo para el restaurante.
6. **Migración:**
   - a la comida Desayuno actual se le pone el artículo `2660` (régimen);
   - se crea la comida "Desayuno adicional" con `2173`, copiando el precio y el costo del Desayuno;
   - los tickets ya emitidos se rehacen en la próxima relectura del ICG.
7. **ICG:** el procedimiento `sp_gh_noches` devuelve además `cod_regimen` a Laravel (hoy lo trae pero no se usa). No hace falta cambiar procedimientos.

### 3.1 Buscador de artículos del ICG (pedido de Jesús)
- En Admin → Comidas → nueva o editar, el campo "Artículo del ICG" es un **buscador**: escribes parte del nombre o del código y aparecen los artículos del ICG.
- **Qué lista:**
  - los artículos de `ARTICULOS` (código y descripción; por ejemplo 2173 DESAYUNO);
  - los regímenes de `ARTICULOSREGIMENES`, marcados "Régimen" e indicando si incluyen desayuno (por ejemplo 2660 Desayuno Inc).
- **Al elegir uno**, se guardan el código y la descripción del ICG. Así la lista de comidas muestra a qué artículo corresponde cada una.
- **Al guardar**, el sistema vuelve a comprobar en el ICG que el artículo existe.
- **En el ICG** hace falta un procedimiento nuevo y firmado, `sp_gh_articulos(@buscar)`, de solo lectura, con permiso de `SELECT` sobre las columnas código y descripción de `ARTICULOS` y `ARTICULOSREGIMENES`. No lee datos de huéspedes.
  - Se instala en tu réplica local y, al pasar a producción, en el ICG del hotel (Parte 5 de MIGRACION-PRODUCCION).
- **Con el ICG caído** no se puede crear ni cambiar el artículo de una comida (ver duda 5). Lo demás de la comida (nombre, precio, costo) se edita igual.

## 4. Dudas
1. **Artículo sin comida** *(respondida por Jesús)*: no se puede crear una comida sin artículo del ICG. **Si la reserva no tiene registrado en el ICG un artículo que corresponda a una comida, no se entrega ticket de ninguna manera.**
   - Un régimen o un cargo cuyo artículo no es de ninguna comida no da desayunos.
   - Si por eso la habitación se queda sin desayunos, no nace ticket. Si ya tenía uno, ese ticket deja de entregar (la caja responde "Hoy no le corresponde desayuno"), igual que hoy cuando el ICG quita el desayuno. *(Corregido al implementar: hoy el ticket no se anula en ese caso, solo queda sin desayunos.)*
   - El régimen que incluye desayuno pero no tiene comida creada genera una alerta en el tablero del hotel, para que el administrador cree la comida. Esa alerta no entrega nada.
2. **Qué se gasta primero** *(respondida)*: primero el régimen y después el adicional.
3. **Otros tipos de comida (almuerzo, merienda, cena)** *(respondida: se deja para la fase de almuerzos y cenas, con la recomendación de abajo)*:
   - **Idea A:** cada tipo de comida tiene un horario, y la hora decide qué se entrega.
   - **Idea B:** la caja muestra lo disponible por tipo (desayunos 5, almuerzos 5, cenas 5) y el restaurante elige qué entrega.
   - **Recomendación de Claude:** combinar las dos, y dejarlo para la fase que agregue almuerzos y cenas.
     - El horario va en el **tipo de comida**, no en el artículo: todos los artículos de desayuno comparten el horario del desayuno, como hoy.
     - La caja muestra lo disponible por tipo, pero solo deja entregar el tipo que está en su horario. Así no se gasta una cena como desayuno.
     - Si dos horarios se cruzan, el cajero elige entre esos dos.
   - **En la 4.7** solo existe el desayuno con el horario actual del hotel. Lo que sí deja listo es que la comida de cada derecho venga de su artículo, y la caja ya sabe a qué tipo pertenece cada derecho.
4. **Precio y costo** *(respondida)*: el mismo, sea por régimen o por consumo directo. La migración copia el precio y el costo del Desayuno a "Desayuno adicional".
5. **ICG caído al crear una comida** *(aprobada)*:
   - no se crea la comida ni se cambia su artículo hasta que el ICG responda;
   - el nombre, el precio y el costo se editan igual.

## 5. Pruebas
- **Automáticas:**
  - la comida sale del artículo, en régimen y en adicionales;
  - un artículo sin comida no da desayunos ni ticket, y avisa en el tablero si es régimen con desayuno;
  - el buscador de artículos (con `IcgFalso`), la comprobación al guardar y el ICG caído;
  - una línea por comida en el ticket;
  - el orden de consumo de la duda 2;
  - el costo correcto en el consumo y en el cierre de pago;
  - el artículo es único por hotel;
  - Admin → Hotel ya no tiene el campo;
  - la migración.
- **Manuales:** tú, en tu equipo:
  - instalar `sp_gh_articulos` en la réplica;
  - crear las dos comidas eligiendo el artículo en el buscador;
  - releer una reserva con régimen DI y un adicional;
  - entregar en la caja y ver el costo en el tablero.
