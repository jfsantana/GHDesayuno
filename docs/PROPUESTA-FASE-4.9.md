# Propuesta · Fase 4.9 · Puesta a punto antes de QAS

- **Rama:** `v0.1`.
- **Fecha:** 2026-12-18.
- **Origen:** Jesús preguntó qué le falta al sistema antes de pasar a QAS. Se acordó una fase corta con tres puntos: paquetes con vulnerabilidades, documento de estado al día y una prueba corta en pantalla de la 4.8 en local ("Prepara la 4.9").
- **Estado:** aceptada por Jesús el 2026-12-18 ("Acepto, empieza"), con las recomendaciones de §5: actualizar sin saltos de versión mayor; prueba en pantalla en local antes de cerrar; `npm audit` se deja anotado. Cerrada el 2026-12-18 sin prueba en pantalla, por pedido de Jesús ("Ciérrala sin probar").

## 1. Cómo está hoy

**Paquetes (`composer audit`, 2026-12-18):** 40 avisos de seguridad en 9 paquetes.

| Paquete | Avisos | Gravedad |
|---|---|---|
| `symfony/http-foundation` | 8 | 3 altos, 4 medios, 1 bajo |
| `symfony/mime` | 5 | 3 altos, 1 medio, 1 bajo |
| `symfony/http-kernel` | 6 | 1 alto, 5 medios |
| `guzzlehttp/guzzle` | 3 | 1 alto, 2 bajos |
| `laravel/framework` (13.44.1) | 10 | medios |
| `symfony/routing` | 3 | 2 medios, 1 bajo |
| `nesbot/carbon` | 2 | medios |
| `symfony/mailer` | 2 | 1 medio, 1 bajo |
| `symfony/error-handler` | 1 | medio |

- Laravel 13.48.0 ya está publicado. Todo se resuelve dentro de las versiones que permite `composer.json` (`laravel/framework ^13.17`, PHP fijado en 8.3.14): no hace falta cambiar de versión mayor.
- `npm audit` no responde desde este equipo (el registro de npm rechaza la conexión). Los paquetes de JavaScript solo se usan para compilar en `npm run build`; no van al servidor.

**Documento de estado (`docs/ESTADO-Y-SIGUIENTE-PASO.md`):** quedó con datos viejos.
- Dice que la Parte B de la 4.8 está "sin commit" y que falta subir la 4.7 y la 4.8 (ya están subidas).
- Habla de 249 pruebas (hoy son 258).
- El ejemplo de la versión al pie dice 4.7.
- El §3 "Cómo funciona hoy" explica solo el desayuno.

**Prueba en pantalla:** la 4.8 cambió la caja, el Hotel, las comidas, la contingencia y el ticket del huésped, y se cerró sin verse en pantalla.

## 2. Propuesta · Parte A · Paquetes

1. `composer update` dentro de las versiones permitidas, con todas sus dependencias. Sin saltos de versión mayor: `chillerlan/php-qrcode` sigue en la 5 (la 6 es mayor y cambia el QR).
2. `composer audit` sin avisos. Si queda alguno sin arreglo publicado, se anota con su motivo.
3. Suite completa (258), Pint y `npm run build`.
4. Revisión rápida, de mi lado, de que la portada, la caja y los PDF siguen funcionando: `artisan test` cubre las pantallas, y el PDF de la planilla y del cierre lo generan las pruebas.
5. `composer.lock` al día en el commit, para que QAS instale exactamente esas versiones.

## 3. Propuesta · Parte B · Documentos

1. `ESTADO-Y-SIGUIENTE-PASO.md`: 4.8 cerrada y subida, 4.9, 258 pruebas (o las que haya), versión al pie de ejemplo, §3 con comidas por tipo, siguiente paso = instalar QAS.
2. `MIGRACION-PRODUCCION.md`: agregar en la Parte 0 el paso "`composer audit` sin avisos" antes de instalar, y revisar que el ejemplo de la versión al pie sea el nuevo.
3. `PRUEBAS.md` y `pruebas/fase-4.9/` con los resultados.

## 4. Propuesta · Parte C · Tu prueba en pantalla (unos 15 minutos, en local)

En `https://ghdesayuno.local`:

1. **Admin → Tipos de comida:** cambiar el horario del desayuno; activar el almuerzo con un horario que incluya la hora actual.
2. **Admin → Hotel:** ya no tiene horarios; tiene el enlace a Tipos de comida.
3. **Admin → Comidas:** intentar crear una comida de almuerzo con el artículo 2660 (Desayuno Inc). Debe rechazarla, porque ese régimen no incluye el almuerzo.
4. **Caja:** leer un ticket activo. Debe salir una fila por comida, solo con las que están en su horario. Entregar una.
5. **Restaurante → Correcciones:** anular esa entrega con un motivo. Debe salir en **Indicadores → Correcciones de la semana**.
6. Al terminar, volver a dejar el almuerzo inactivo, si el hotel no lo da.

Si algo falla, lo corrijo dentro de esta misma fase.

## 5. Dudas (respóndelas antes de empezar)

1. **Paquetes:** ¿actualizo todo dentro de las versiones actuales, sin saltos de versión mayor? (Recomendado: sí.)
2. **Prueba en pantalla:** ¿la haces en local antes de cerrar la 4.9, o la dejamos para QAS? (Recomendado: en local, para no instalar algo que falle.)
3. **`npm audit`:** no responde desde tu equipo. ¿Lo dejamos así, porque los paquetes de JavaScript no van al servidor, o lo intento desde otra red? (Recomendado: dejarlo así y anotarlo.)

## 6. Cambios previstos

- `composer.lock` (y `composer.json` solo si hace falta subir el mínimo de Laravel).
- `docs/ESTADO-Y-SIGUIENTE-PASO.md`, `docs/MIGRACION-PRODUCCION.md`, `docs/PRUEBAS.md`, `docs/PLAN.md`.
- `pruebas/fase-4.9/` (audit antes y después, phpunit, pint, resultados).
- Ningún cambio de pantallas ni de reglas, salvo que tu prueba encuentre una falla.
