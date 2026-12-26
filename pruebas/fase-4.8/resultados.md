# Fase 4.8 · Resultados

- **Fecha:** 2026-12-18. Rama `v0.1`.
- **Propuesta:** `docs/PROPUESTA-FASE-4.8.md`, aceptada por Jesús ("Acepto tus recomendaciones, empieza por la Parte B").
- **Estado:** cerrada el 2026-12-18 sin prueba en pantalla, por pedido de Jesús ("Ciérrala sin probar"). La prueba en pantalla (P4.8-19) queda para QAS.

## Parte B · Preparación para QAS

| Qué | Dónde |
|---|---|
| Versión al pie ("Desayunos GH · <etiqueta>"): del archivo `VERSION` del paquete o, en desarrollo, de la carpeta `.git` sin ejecutar git | `app/Support/Version.php`, `resources/views/components/venecode/pie.blade.php`, `.gitignore` |
| Aviso del ICG incompleto (SQL Server 2812 y 229): dice qué procedimiento falta y qué script correr | `app/Support/Icg/IcgIncompleto.php`, `IcgNoDisponible::por()`, Comidas, Desayunos por habitación, Sincronizador |
| "Probar" (Admin → Hotel) e `icg:probar` revisan los 13 procedimientos | `Conexiones::diagnosticoIcg()`, `IcgSqlServer::PROCEDIMIENTOS` |
| Entorno `qas`: corren los 5 procesos automáticos; los envíos siguen desviados; el sembrado es como el de producción | `routes/console.php`, `DatabaseSeeder` |
| Documentos | `docs/ESTADO-Y-SIGUIENTE-PASO.md` (reescrito para la v0.1), `docs/MIGRACION-PRODUCCION.md` (Parte 0 de QAS, `VERSION` en el paquete, sin restos de la V0), `.env.example` sin `ICG_REGIMEN_DESAYUNO` |

## Parte A · Comidas por tipo con horario

| Qué | Dónde |
|---|---|
| Tipos de comida con su horario (cambio pedido por Jesús: no en el Hotel); se pueden crear; marca del régimen del ICG; auditados | migración `2026_12_27_000001_comidas_por_tipo`, `TipoComida`, `Admin\TipoComidaController`, `TipoComidaRequest`, `resources/views/admin/tipos-comida/` |
| Admin → Hotel sin horarios | `HotelRequest`, `admin/hotel/formulario` |
| Comidas por tipo: un régimen en una comida de cada tipo que incluye; un consumo en una sola comida; solo tipos activos | `ComidaRequest`, `Producto` |
| ICG: `sp_gh_noches` y `sp_gh_articulos` traen almuerzo y cena; la firma da permiso a esas columnas | `database/icg/01_procedimientos.sql`, `02_firma.sql`, `NocheIcg`, `ArticuloIcg`, `IcgSqlServer`, `IcgFalso` |
| Derechos por tipo: cena de la noche, desayuno y almuerzo del día siguiente, sin almuerzo el día de salida | `CalculoDerechos` |
| Cupo, estado del día y entrega por tipo y horario; la caja elige por tipo | `CupoHabitacion`, `EstadoDelDia`, `ComidasDeEntrega`, `Entrega`, `Lectura`, `EscanerController`, `caja/escaner`, `resources/js/cajero.js` |
| Correcciones del restaurante (anular o cambiar, 48 horas, motivo, auditoría) y su bloque en Indicadores | `Entregas\Correcciones`, `Restaurante\CorreccionController`, `restaurante/correcciones`, `Tablero::correcciones()`, `tableros/hotel` |
| Contingencia con comida y su horario; planilla con letra; ticket manual con comida; vencimientos por cierre | `Contingencias`, `ContingenciaController`, `pdf/planilla-contingencia`, `TicketsManuales`, `TicketsHabitacion` |
| Huésped: correo, página "Mi ticket de comidas" e impreso de 80 mm por tipo | `MensajeTarjeta`, `correos/tarjeta*`, `tarjeta/consulta`, `tarjetas/imprimir`, `ReservaHabitacion::dias()` |
| Manuales y documentos | `docs/manuales/01`, `02`, `03`, `04`, `06`, `PRUEBAS-FUNCIONALES`, `PROPUESTA-FASE-4.8`, `ESTADO-Y-SIGUIENTE-PASO`, `MIGRACION-PRODUCCION`, `PRUEBAS` |

## Pruebas

- **Suite completa:** 258 de 258, 2064 aserciones (`phpunit.txt`, `phpunit-junit.xml`). Nuevas: `tests/Feature/Fase4_8/PreparacionQasTest.php` (7) y `ComidasPorTipoTest.php` (9).
- **Pruebas adaptadas en la Parte A:** `Fase1_4/HorarioDesayunoTest` (el horario ahora está en Tipos de comida), `Fase1_3/AdministracionHotelTest`, `Fase2_5/ContingenciaTest` (columna Comida) y `Fase4_7/ComidaPorArticuloTest` (mensajes por tipo).
- **Pruebas adaptadas:** `Fase4_1/BaseV01Test` y `Fase4_2/DesayunosPorHabitacionTest`, que ahora esperan los entornos `['production', 'qas']`.
- **Pint:** sin cambios pendientes (`pint.txt`).
- **Contra la réplica local:** `icg:probar` dice "El ICG responde y tiene sus 13 procedimientos". Un procedimiento inexistente da `IcgIncompleto` con su mensaje.
- **Apache (`https://ghdesayuno.local/login`):** el pie dice "Desayunos GH · v0.1-fase-4.7 (desarrollo)". La primera versión, con `git describe`, daba "sin versión" bajo Apache; por eso se lee la carpeta `.git`.

## Prueba en pantalla (sin hacer: se cerró sin probar; hacerla en QAS)

1. Admin → **Tipos de comida**: cambiar el horario del desayuno; activar el almuerzo; crear un tipo de prueba.
2. Admin → **Hotel**: ya no tiene horarios; enlaza a Tipos de comida.
3. Admin → **Comidas**: crear una comida de almuerzo con un régimen que no lo incluye (debe rechazarla).
4. **Caja**: leer un ticket dentro y fuera de horario; ver una fila por comida.
5. Restaurante → **Correcciones**: anular una entrega y cambiar otra de comida; verlas en Indicadores.
