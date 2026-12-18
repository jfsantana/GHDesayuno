# Resultados · Fase 4.3 · Ticket por habitación

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.3.md`, aceptada por Jesús el 2026-12-17, con las 4 respuestas de §8.
- **Fecha:** 2026-12-17.
- **Estado:** cerrada el 2026-12-17 ("Probé todo, ciérrala"), etiqueta `v0.1-fase-4.3`.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 199 de 199, 1476 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.3-01 a 13 | 13 pruebas en `tests/Feature/Fase4_3/TicketPorHabitacionTest.php` | ídem |
| Pruebas de V0 | Retiradas las 18 de P2.1 (Emitir tarjeta); adaptadas P2.2, P2.3, P2.4, P2.5, P3.3 y P4.1 (detalle en `docs/PRUEBAS.md`) | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración `2026_12_22_000001_ticket_por_habitacion` | Aplicada en la base de desarrollo, rehecha con `migrate:fresh --seed` (autorizado). Se revirtió y se volvió a aplicar 3 veces sin errores | — |

## En la réplica del ICG (solo conteos, sin datos de huéspedes)
- `01_procedimientos.sql` y `02_firma.sql` corridos de nuevo: `sp_gh_actualizar_ocupante` firmado, con `UPDATE` solo en `TELEFONO` y `EMAIL` de `HOCUPANTESRESERVA`.
- Con la cuenta de la aplicación:
  - escribir en un ocupante su mismo teléfono funciona y no cambia nada;
  - un ocupante inexistente se rechaza (error 50002).
- Primera carga (`php artisan icg:sincronizar`, con el correo en memoria y sin WhatsApp, para no llenar el buzón de desvío):
  - 141 reservas en 76 s, sin fallas;
  - 31 habitaciones en casa: nacieron 30 tickets. La otra no tiene desayunos (S A sin adicionales);
  - 57 envíos: 23 por correo y 34 por WhatsApp, estos pendientes porque no hay número de desvío.
- Una segunda vuelta releyó 1 reserva en 2 s: no creó tickets ni reenvió.
- `php artisan tarjetas:vencer`: 0 vencidos, correcto porque ninguna habitación con ticket tiene check-out.

## Qué se hizo
- **ICG:** `sp_gh_actualizar_ocupante` en `01_procedimientos.sql`, con firma y permiso en `02_firma.sql`; se retira con `99_retirar.sql`.
- **Base de datos:**
  - `tarjetas` tiene ahora `linea`, `habitacion` y `huella_derechos`;
  - el origen nuevo es `ICG`;
  - un solo ticket activo por reserva y habitación (`habitacion_activa`, único);
  - `envios.nombre_destino` guarda el saludo y se borra al enviar.
- **Ticket automático (`TicketsHabitacion`):** corre después de cada relectura.
  - Crea el ticket cuando una habitación Ocupada tiene desayunos.
  - Reenvía el mismo código si cambia la huella de sus desayunos.
  - Lo anula si la habitación o la reserva se anula en el ICG.
  - Avisa una vez si la habitación vuelve a "sin llegar".
- **Vencimiento:** `tarjetas:vencer`, cada 15 minutos en producción, vence tras el check-out y el cierre del día de salida, con lo no consumido. Reemplaza a `tarjetas:revisar-icg`.
- **Envío:**
  - a cada ocupante con correo o teléfono válido, por los dos canales y con su nombre en el saludo;
  - si ninguno tiene, al contacto de la reserva;
  - el reenvío por cambio dice "Sus desayunos se actualizaron" y muestra los adicionales.
- **Cupo (`CupoHabitacion`):**
  - cada día da el régimen de ese día más los adicionales que le queden;
  - lo entregado descuenta primero el régimen, y el régimen no usado no se acumula;
  - la caja, las contingencias y la página del huésped ya no consultan el ICG.
- **Recepción:** Buscar ticket por habitación, reserva o código, con:
  - ocupantes con contacto enmascarado;
  - corrección del teléfono y del correo en el ICG;
  - reenvío a todos o a un ocupante;
  - impreso de 80 mm sin nombres;
  - solicitud de anulación.

  La pantalla Emitir tarjeta y "Guardar en ICG" se retiraron; recepción entra directo a Buscar ticket.
- **Página del huésped:** habitación, adicionales disponibles y desayunos por día, sin datos personales.

## Manual (P4.3-14): OK (Jesús, 2026-12-17)
1. En el ICG de la réplica, hacer el check-in de una reserva con DI, poniéndole a un ocupante tu propio correo.
2. Correr `php artisan icg:sincronizar <número>`: nace el ticket y el correo llega al buzón de desvío.
3. Cargar un adicional `2173` en esa habitación y volver a correr el comando: llega "Sus desayunos se actualizaron" con el mismo código.
4. En recepción → Buscar ticket por habitación, revisar los ocupantes, corregir un correo, reenviar e imprimir en 80 mm.
