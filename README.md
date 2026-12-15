# Control de Desayunos y Comidas · GH Hoteles

Sistema web para que **las comidas que cobra cada restaurante cuadren con las que emitió el hotel**. Es un sistema de **control, no de cobro**: no registra pagos del huésped ni pagos a los restaurantes.

Recepción vende comidas (desayuno, almuerzo, cena u otro) contra una **reserva validada en el ICG** y el huésped recibe una **tarjeta digital con código QR** por correo y WhatsApp. Los restaurantes del hotel leen el QR y marcan lo que entregan. Al cierre de cada mes el sistema genera los cortes de cada restaurante en USD y en bolívares.

- **Cliente:** GH Hoteles. Tres instalaciones independientes: GH Guaparo Inn (piloto), GH Guaparo Suites y GH Buenaventura. Mismo código, una base y una configuración por hotel.
- **Origen:** adaptación del sistema de tickets QR para eventos `purisima`.

## Cómo funciona

1. **Recepción** elige las comidas, escribe número de reserva, check-in y check-out, y el sistema valida la reserva en el ICG (estado 3 confirmada o 5 ocupada). Una sola tarjeta activa por reserva; las ventas adicionales se suman a ella.
2. **El huésped** recibe el QR y un código de 6 caracteres por correo y WhatsApp. El QR es al portador y vale del día de check-in al de check-out, ambos incluidos.
3. **El cajero del restaurante** lee el QR (cámara, código escrito o lector USB) y entrega una unidad a la vez. Cada entrega guarda el restaurante, el costo de ese restaurante y la tasa del BCV del día.
4. **Cierre automático:** el último día de cada mes a las 12:00 de la medianoche se cierra el periodo `AAAA-MM`, se generan los reportes en PDF y se envían al gerente del hotel.

Si la reserva se cancela en el ICG (estado 6), la tarjeta se anula sola. Si el sistema se cae, los restaurantes usan la planilla de contingencia y la cargan en 48 horas.

## Roles

| Rol | Qué hace |
|---|---|
| Administrador del hotel | Configuración, comidas con precio y costo, restaurantes, usuarios, tasa manual, aprobación de anulaciones y contingencias |
| Gerente del hotel | Ajustes de cuadre, tablero del hotel y reportes |
| Recepcionista | Vender, asignar, buscar y reenviar tarjetas, solicitar anulaciones |
| Cajero de restaurante | Leer el QR y entregar |
| Administrativo de restaurante | Tablero y reportes de su restaurante, carga de contingencias |

Los usuarios de restaurante nunca ven juntos el número de reserva y el nombre del huésped, ni sus contactos, ni el precio de venta.

## Tecnología

- Laravel 13 con PHP 8.3.14 (WampServer), MySQL 9, Blade, Tailwind CSS 4, Alpine.js, `html5-qrcode`.
- ICG (Front Hotel) en SQL Server: solo lectura por vistas y un procedimiento en una base puente (`GH_DESAYUNO_ICG`).
- Colas y tareas programadas de Laravel desde el Programador de tareas de Windows.

## Instalación de desarrollo

```bash
composer install
npm install
cp .env.example .env        # completar las variables (nunca subir .env)
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan icg:probar      # comprueba la conexión con el ICG
php artisan test
```

En desarrollo, todo correo y WhatsApp se desvía a destinos de prueba (`MAIL_DESVIO_PRUEBAS`, `WHATSAPP_DESVIO_PRUEBAS`). El sitio local corre en `https://ghdesayuno.local`.

## Documentación

| Archivo | Contenido |
|---|---|
| `CLAUDE.md` | Reglas de negocio, roles, esquema de datos y reglas técnicas |
| `docs/SPEC.md` | Pantallas y comportamiento por rol |
| `docs/PLAN.md` | Fases de desarrollo y regla de cierre |
| `docs/PRUEBAS.md` | Casos de prueba de cada fase |
| `docs/ICG.md` | Contrato de integración con el ICG |
| `docs/DECISIONES.md` | Decisiones tomadas y su motivo |
| `pruebas/` | Resultados de las pruebas con las que se cerró cada fase |

## Estado

| Fase | Contenido | Estado |
|---|---|---|
| 0 | Entorno | Cerrada (`fase-0`) |
| 1 | Modelo de datos, acceso y roles, administración del hotel, conexión con el ICG | Desarrollo cerrado (`fase-1.1` a `fase-1.4`); falta la aceptación del hotel |
| 2 | Vender y asignar, envíos, buscar y anular, lectura y entrega | Pendiente |
| 3 | Tasa, cierre y reportes, tableros, despliegue en los tres hoteles | Pendiente |
