# Resultados · Fase 4.4 · Tickets manuales

- **Rama:** `v0.1`. **Propuesta:** `docs/PROPUESTA-FASE-4.4.md`, aceptada por Jesús el 2026-12-17, con las 5 decisiones de §12.
- **Fecha:** 2026-12-17.
- **Estado:** cerrada el 2026-12-17 ("Probé todo, ciérrala"), etiqueta `v0.1-fase-4.4`.

## Automáticas
| Prueba | Resultado | Evidencia |
|---|---|---|
| Suite completa | 214 de 214, 1653 aserciones | `phpunit.txt`, `phpunit-junit.xml` |
| Pruebas nuevas P4.4-01 a 13 | 15 pruebas en `tests/Feature/Fase4_4/TicketsManualesTest.php` (más el aviso "La habitación no tiene desayunos en el ICG" y la planilla del restaurante) | ídem |
| Pruebas de fases anteriores | Sin cambios: las 199 siguen pasando | ídem |
| Estilo (pint) | Sin cambios pendientes | `pint.txt` |
| Migración `2026_12_23_000001_tickets_manuales` | Aplicada en la base de desarrollo; revertida y vuelta a aplicar 3 veces sin errores | — |

## Qué se hizo
- **Base de datos:**
  - tabla `beneficiarios`: nombre, tipo (trabajador o externo), documento, correo y teléfono cifrados, activo. No se borran.
  - en `tarjetas`: `tipo` (habitación, cortesía, contingencia, personal interno), beneficiario, cantidad por día o total, observación, número de reserva declarado y los datos de la conciliación;
  - el origen nuevo es `MANUAL` y el estado nuevo `CONCILIADA`;
  - un ticket manual no tiene reserva.
- **Crear (`TicketsManuales`):**
  - recepción crea cortesía y contingencia; el gerente, cortesía y personal interno;
  - personal interno solo para trabajadores, lo demás para externos;
  - el beneficiario se elige de la lista o se crea en el momento;
  - se entrega por correo, WhatsApp o impreso, como se elija. El contacto escrito puede quedar en la ficha.
- **Contingencia:**
  - solo con el ICG caído y si la habitación no tiene su ticket activo;
  - cuando el ICG trae el ticket de esa habitación, la contingencia queda "por conciliar". Desde ahí las dos comparten lo entregado;
  - recepción la concilia en Buscar ticket; si no, el sistema lo hace al terminar el día;
  - si el ICG muestra la habitación ocupada sin desayunos, se avisa "La habitación no tiene desayunos en el ICG".
- **Caja y planilla del restaurante:**
  - muestran el tipo y el beneficiario;
  - por día no se acumula; total se usa cualquier día;
  - antes de la vigencia: "Hoy no le corresponde";
  - la contingencia conciliada se rechaza con "use el ticket de la habitación".
- **Vencimiento:** `tarjetas:vencer` vence los manuales pasado el cierre de su último día, con lo no consumido.
- **Recepción:**
  - menú "Tickets manuales" y "Beneficiarios";
  - Buscar ticket también por beneficiario, con aviso y botón "Conciliar";
  - reenviar al beneficiario, imprimir y pedir la anulación.
- **Gerente:**
  - "Tickets manuales" con filtros, impresión y anulación directa con motivo;
  - "Beneficiarios";
  - "Anulaciones", donde aprueba o rechaza las de tickets manuales. Las de habitación siguen con el administrador.
- **Impreso de 80 mm:** tipo, código, QR, vigencia y cantidad, sin el nombre del beneficiario.
- **Correo y página del huésped:** "N en total, para usar cualquier día de la vigencia" cuando corresponde.
- **Tableros:**
  - "Por tipo de ticket" en el del hotel (desayunos, costo y precio en USD) y en el del restaurante (desayunos y costo);
  - alerta de contingencias por conciliar.

## Manual (P4.4-14): OK (Jesús, 2026-12-17)
Mientras se trabaje con la copia de producción, deja el correo y el WhatsApp en desvío.

1. **Cortesía (recepción):** Tickets manuales → Nuevo ticket. Crea una cortesía para un beneficiario nuevo, con tu correo, "En total: 2" y entrega por correo e impreso. Revisa el correo en el buzón de desvío y el impreso sin nombre.
2. **Personal interno (gerente):** crea uno "Por día: 1" para un trabajador nuevo, impreso.
3. **Caja:** entrega los dos con el escáner. Se ven el tipo y el beneficiario, y el cupo correcto.
4. **Contingencia:**
   1. Elige una reserva de la réplica que aún no tenga el check-in hecho.
   2. Detén el servicio de SQL Server de la réplica.
   3. En recepción, crea una contingencia para esa habitación y entrégala en caja.
   4. Arranca de nuevo el servicio y haz el check-in de esa reserva en el ICG.
   5. Corre `php artisan icg:sincronizar <número>`. En Buscar ticket sale "Contingencias por conciliar", y el ticket de la habitación ya descuenta lo entregado. Pulsa "Conciliar".
5. **Anulación:** en recepción pide la anulación de la cortesía; como gerente, apruébala en Anulaciones.
6. **Indicadores:** revisa la tabla "Por tipo de ticket".
