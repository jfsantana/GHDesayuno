# Estado del proyecto y siguiente paso

**Actualizado:** 2026-12-18, durante la Fase 4.8 (Parte B: preparación para QAS).

Este documento sirve para retomar el trabajo, con Claude o sin él, sin depender de la conversación anterior. Lectura recomendada para empezar, en este orden:
1. `CLAUDE.md`
2. este documento
3. `docs/V0.1-ALCANCE.md` (las reglas de la v0.1)
4. `docs/PLAN.md`
5. `docs/DECISIONES.md`

## 1. Dónde está cada cosa

| Rama | Qué tiene | Estado |
|---|---|---|
| `main` y `v0` | **V0**, el prototipo (Fases 0 a 3.3) que se presentó al hotel el 2026-12-16 | Cerrada, no se toca |
| `v0.1` | **v0.1**, la versión que se instala | En curso: Fase 4.8 |

Repositorio: https://github.com/jfsantana/GHDesayuno. Las etiquetas de la v0.1 son `v0.1-fase-X.Y`.

## 2. Qué está hecho en la v0.1

| Fase | Qué incluye | Etiqueta | Resultados |
|---|---|---|---|
| 4.1 | Base: solo USD, periodos semanales sin cierre, roles nuevos (gerente, administrador financiero) | `v0.1-fase-4.1` | `pruebas/fase-4.1/` |
| 4.2 | Desayunos por habitación desde el ICG: régimen (noche N → desayuno N+1) y adicionales (del cargo a la salida); revisión cada 2 min y aviso inmediato por cola | `v0.1-fase-4.2` | `pruebas/fase-4.2/` |
| 4.3 | El ticket nace solo al leer el ICG, uno por habitación; recepción ya no emite. Envío a los ocupantes, impreso de 80 mm, corrección del contacto | `v0.1-fase-4.3` | `pruebas/fase-4.3/` |
| 4.4 | Tickets manuales (cortesía, contingencia, personal interno), beneficiarios, conciliación y anulaciones con aprobación | `v0.1-fase-4.4` | `pruebas/fase-4.4/` |
| 4.5 | Restaurante: búsqueda por habitación, ocupantes y carta blanca (VIP) | `v0.1-fase-4.5` | `pruebas/fase-4.5/` |
| 4.6 | Cierre financiero: cierres de pago por restaurante y días con tasa acordada, PDF con huella, reverso del gerente, ajustes de cuadre | `v0.1-fase-4.6` | `pruebas/fase-4.6/` |
| 4.7 | El artículo del ICG va en cada comida (buscador del ICG); sin comida no hay ticket; primero el régimen y después el adicional | `v0.1-fase-4.7` | `pruebas/fase-4.7/` |
| 4.8 | Tipos de comida con horario (desayuno, almuerzo, cena y los que cree el hotel), caja por tipo, correcciones del restaurante; preparación para QAS | `v0.1-fase-4.8` | `pruebas/fase-4.8/` |

Las fases 4.5, 4.6 y 4.8 se cerraron **sin prueba manual**, por pedido de Jesús. Falta probarlas en pantalla (se puede hacer en QAS).

**Fase 4.8 (cerrada, `v0.1-fase-4.8`, `docs/PROPUESTA-FASE-4.8.md`):**
- **Parte B · preparación para QAS:** hecha, sin commit.
  - Versión al pie del portal.
  - Aviso del ICG cuando falta un procedimiento o su permiso.
  - Entorno `qas`: corren los procesos automáticos y los envíos van desviados.
  - Este documento y `MIGRACION-PRODUCCION.md` al día.
- **Parte A · comidas por tipo:** hecha. La fase se cerró sin prueba en pantalla, por pedido de Jesús: probar en QAS.
  - **Admin → Tipos de comida**, cada uno con su horario; se pueden crear otros (solo llegan por consumos). Admin → Hotel ya no tiene horarios.
  - Almuerzo y cena desde el régimen del ICG (ARTICULOSREGIMENES): la noche da la cena de ese día y el desayuno y el almuerzo del siguiente; el día de salida solo desayuno.
  - La caja muestra cada comida del ticket y entrega las que están en su horario; el cajero elige.
  - Correcciones del administrativo del restaurante (anular o cambiar de comida, 48 horas), visibles en los Indicadores del hotel.
  - Contingencia, ticket manual, ticket impreso, correo y página del huésped por tipo.
  - En el servidor del ICG hay que volver a correr `01_procedimientos.sql` y `02_firma.sql` (columnas ALMUERZO y CENA).

## 3. Cómo funciona hoy (v0.1)

1. **El ICG manda:** la aplicación lee las reservas cada 2 minutos y con el aviso inmediato.
   - Una habitación ocupada con régimen con desayuno (por ejemplo 2660 Desayuno Inc), o con un consumo de desayuno cargado (2173 DESAYUNO), tiene desayunos.
   - Solo si existe en **Admin → Comidas** una comida con ese artículo.
2. **El ticket nace solo**, uno por habitación, y se envía a los ocupantes. Si la reserva cambia, se ajusta.
3. **La caja** lee el QR, el código o la habitación. Primero gasta el régimen del día y después el adicional.
4. **El restaurante cobra** lo entregado al costo de cada comida. El financiero hace los cierres de pago con la **tasa acordada**. No hay tasa por entrega.
5. Los manuales por rol están en `docs/manuales/`.

## 4. Siguiente paso

1. Subir las fases 4.7 y 4.8 al remoto (cuando digas "súbelo").
2. **Instalar en QAS** con `docs/MIGRACION-PRODUCCION.md` (Parte 0 y Partes 2 a 10) y hacer el recorrido de aceptación de la Parte 0, incluida la prueba en pantalla de la 4.5 y la 4.6.
3. Producción en GHINN, capacitación con los manuales y, después, GH Guaparo Suites y GH Buenaventura.

**Pendientes fuera del código:**
- **WhatsApp:** falta elegir proveedor. Sin él, en producción solo sale el correo.
- **Autorización del cliente** para los objetos del ICG: `03_carta_blanca.sql`, `04_cola.sql` y el permiso de corregir el contacto de los ocupantes.
- **Clave de Gmail nueva** para la cuenta que envía: la actual se compartió en el chat.
- **Paquetes:** Composer avisa de vulnerabilidades en Laravel, Guzzle y Carbon. Hay que actualizarlos y volver a probar.
- **API con el ICG** (SPEC §9): sigue sin aprobar.
- **Reserva 44207 de la réplica:** quedó con el teléfono y el correo de Jesús. Jesús decidió no restaurarla.

## 5. Reglas de trabajo que siguen vigentes

**Cómo se trabaja:**
- En español.
- Una fase a la vez. Cada fase empieza con `docs/PROPUESTA-FASE-X.Y.md` y la aprobación de Jesús. Se pregunta toda duda: no se asume.
- Cuando Jesús solo pregunta, se responde sin editar nada.

**Cierre de una fase:**
- Las pruebas de la fase se guardan en `pruebas/fase-X.Y/`.
- Se hace commit y etiqueta `v0.1-fase-X.Y` solo con la fase al 100% y el "ciérrala" de Jesús.
- Se sube a GitHub solo con su "súbelo".

**Datos y secretos:**
- Nunca datos reales de huéspedes de `GESTION_RECREO` en el código, las pruebas, los documentos, las capturas o los commits: solo conteos o valores enmascarados.
- Las pruebas automáticas usan siempre `IcgFalso`, nunca el ICG real.
- Los secretos solo van en `.env` (y en `CLAUDE.local.md`, fuera de git): no se leen, no se muestran y no se suben. Antes de cada commit se revisa que ninguno esté en el cambio.
- Fuera de `production` todo correo y WhatsApp se desvía a las direcciones de prueba, también en `qas`.
- En el equipo local nunca se crea la tarea programada ni se pone `APP_ENV=production`.

**Antes de hacer ciertas cosas:**
- No ejecutar `migrate:fresh` ni `db:wipe` sin preguntar.
- No tocar el proyecto `purisima`.

**Pantallas:**
- Toda lista que pueda crecer se pagina en el servidor y conserva los filtros.

## 6. Cómo comprobar rápido que todo funciona

```powershell
cd C:\wamp64\www\GHDesayuno
```
```powershell
$env:XDEBUG_MODE='off'; C:\wamp64\bin\php\php8.3.14\php.exe artisan test
```
```powershell
C:\wamp64\bin\php\php8.3.14\php.exe artisan icg:probar
```

**Resultado esperado:**
- **`artisan test`:** todas en verde (al 2026-12-18, 249). Con Xdebug activo, PHP se cae; por eso `XDEBUG_MODE=off`.
- **`icg:probar`:** "ICG responde. Base: GH_DESAYUNO_ICG. Cuenta: gh_desayunos_lectura." y "El ICG responde y tiene sus 13 procedimientos." Si falta alguno, dice cuál y qué script correr.
- Si se cambian clases de Tailwind o el JavaScript, correr `npm run build`.

La aplicación se abre en `https://ghdesayuno.local` con el usuario `jsantana`; la clave está solo en tu `.env`. Al pie de cada pantalla sale la versión ("Desayunos GH · v0.1-fase-4.7 (desarrollo)").

## 7. Instalación

El paso a paso está en `docs/MIGRACION-PRODUCCION.md`:
- **Parte 0:** lo que cambia en QAS (`APP_ENV=qas`, envíos desviados, recorrido de aceptación).
- **Parte 1:** el ensayo en local.
- **Partes 2 a 12:** el paquete con su `VERSION`, el servidor, MySQL, los objetos del ICG, el `.env`, HTTPS, la tarea programada, los respaldos, la puesta en marcha, qué hacer si algo sale mal y cómo actualizar.
