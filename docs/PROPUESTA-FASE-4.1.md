# Propuesta Fase 4.1 · Base de la v0.1

Reglas: `docs/V0.1-ALCANCE.md` §2.7 a §2.9 (R30, R32, R33) y la configuración nueva. Rama `v0.1`.

## 1. Administrador financiero (rol nuevo)
- **Rol:** `admin_financiero`, que en pantalla se llama **"Administrador financiero"**. Lo crea el administrador en Usuarios, como cualquier otro rol del hotel.
- **En esta fase su menú tiene solo Indicadores** (el mismo tablero del gerente, en USD). El cierre de pago, los ajustes y los reportes de cierre llegan en la 4.6.
- Para todo lo demás recibe 403, igual que los otros roles.

## 2. Solo USD
- **Se quitan** de todas las pantallas, PDF y correos:
  - los montos en Bs;
  - la columna de tasa;
  - la **alerta de tasa vieja**;
  - la tasa en Admin → Hotel.
- **La entrega ya no depende de la tasa.** Hoy, si no hay ninguna tasa, el cajero no puede entregar; eso desaparece. Los campos de tasa y costo en Bs de las entregas quedan **vacíos y sin uso**, guardados por historial.
- La lectura de la cotización del ICG se conserva sin mostrarse: en la 4.6 servirá de **referencia** para la tasa acordada del cierre.

## 3. Periodos semanales
- **Un periodo es una semana de lunes a domingo**, con código `AAAA-Snn` (semana ISO; por ejemplo `2026-S51` va del 14 al 20 de diciembre). Lo crea el sistema y nadie lo elige.
- **Son solo administrativos:** no tienen estado abierto o cerrado. Desaparecen el cierre automático (`periodos:cerrar`, la tarea de cada hora) y el correo de cierre mensual. El bloqueo por pago es **por restaurante y día** y llega en la 4.6.
- **Pantallas:**
  - **Admin → Periodos:** lista de semanas con desayunos y costo USD, solo consulta.
  - **Indicadores** del hotel y del restaurante: el selector pasa a semanas.
  - "Por año" pasa a "Últimas 12 semanas".
- **Reportes de cierre mensual de V0** (Admin, Gerente y Restaurante → Reportes): se **retiran** en esta fase, porque dependen del cierre automático. Vuelven en la 4.6 como reportes del cierre de pago. Entre la 4.1 y la 4.6, las cifras se ven en Indicadores, que también se imprime en PDF.
- **Datos de desarrollo:** no hace falta rehacer la base. Una migración crea las semanas y reubica cada entrega y cada ajuste existente en la semana de su fecha.

## 4. Correo semanal informativo
- **Cada lunes a las 07:00**, con la semana anterior: desayunos y costo USD por restaurante y el total. No cierra nada.
- **Destinatarios:**
  - el correo del gerente, que ya existe en Admin → Hotel;
  - un campo nuevo, **"Correo del administrador financiero"**;
  - un campo nuevo, **"Otros correos del aviso semanal"**: una cadena separada por comas, por ejemplo `dueno@gmail.com, programador@gmail.com`. Se valida que cada correo tenga formato válido.
- Solo corre en producción, como todos los procesos automáticos. En local se prueba a mano con `php artisan avisos:semanal`, con el desvío de correo activo.

## 5. Configuración nueva en Admin → Hotel
| Campo | Valor inicial | Uso |
|---|---|---|
| Artículos de desayuno adicional (códigos del ICG, separados por coma) | `2173` | R3, en la 4.2 |
| Los bebés desayunan | No | R1, en la 4.2 |
| Campos de carta blanca (campo = valor, separados por coma) | `CARGOCOMTC=T` | R22, en la 4.5 |
| Campo del límite de carta blanca | vacío | R22, en la 4.5 |
| Correo del administrador financiero | vacío | Aviso semanal y correos de cierre |
| Otros correos del aviso semanal | vacío | Aviso semanal |

Todo cambio queda en la auditoría.

## 6. Modelo preparado para otros artículos (R6)
La tabla de comidas ya tiene tipo (`DESAYUNO`, `ALMUERZO`, `CENA`, `OTRO`). Se agrega el **código del artículo en el ICG**, para relacionar cada comida con su artículo del ICG. La entrega ya guarda qué comida se entregó, así que no hace falta más.

## 7. Pruebas (P4.1)
| ID | Caso | Resultado esperado |
|---|---|---|
| P4.1-01 | Crear un usuario administrador financiero y entrar con él | Cae en Indicadores; para cualquier otra pantalla recibe 403 |
| P4.1-02 | Recorrer las pantallas, los PDF y los correos | Ningún monto en Bs, ninguna tasa ni alerta de tasa |
| P4.1-03 | Entregar sin ninguna tasa registrada | La entrega funciona |
| P4.1-04 | Periodo de un lunes 00:00 y de un domingo 23:59 | Caen en la semana correcta (ISO), en `America/Caracas` |
| P4.1-05 | Migración con entregas mensuales existentes | Cada entrega y cada ajuste queda en la semana de su fecha; los totales no cambian |
| P4.1-06 | Indicadores con el selector de semanas | Cifras de la semana elegida y de las últimas 12 semanas, en USD |
| P4.1-07 | Aviso semanal con 2 restaurantes y 3 correos adicionales | Un correo con la semana anterior a gerente, financiero y los 3 adicionales |
| P4.1-08 | Correos adicionales con uno mal escrito | Rechazado con mensaje en español |
| P4.1-09 | Guardar la configuración nueva | Se guarda y queda en la auditoría |
| P4.1-10 | El cierre automático y los reportes mensuales | No existen (comando, tarea y rutas) |

**Pruebas de V0 que cambian por las reglas nuevas** (se reescriben o se retiran, y queda anotado en PRUEBAS):
- P1.1-03 a P1.1-05: periodo mensual, pasa a semanal;
- P2.4-16, P2.4-17 y P3.1: tasa por entrega;
- P3.2: cierre mensual y reportes;
- partes de P3.3: Bs y "por año".

## 8. Preguntas
1. ¿Te parece bien **retirar los reportes mensuales** en esta fase y que vuelvan como reportes del cierre de pago en la 4.6?
2. ¿Agrego en Admin → Hotel el **correo del administrador financiero** como un campo aparte, como el del gerente? ¿O prefieres que el sistema use el correo de los usuarios con ese rol? Hoy los usuarios no tienen correo.
3. ¿El aviso semanal sale los **lunes a las 07:00**?
