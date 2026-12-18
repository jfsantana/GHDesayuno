# Paso a paso: instalación en QAS y en producción (GHINN)

Guía para instalar **Desayunos** **a mano**, en este orden:
1. Ensayo completo en el equipo local, con la réplica del ICG (Parte 1).
2. **QAS:** el servidor de pruebas del hotel, con su ICG, su SQL Server y Wampserver en el mismo equipo. Se siguen las Partes 2 a 10 con los cambios de la **Parte 0**.
3. **Producción:** las Partes 2 a 10 tal cual.

Actualizada el 2026-12-18 (Fase 4.8) para la v0.1: los tickets nacen solos desde el ICG, cada comida tiene su artículo del ICG y la tasa solo se escribe al cerrar un pago.

**Reglas que no cambian:**
- Ninguna clave va en este documento, en git ni en el chat: solo en el `.env` del servidor.
- En el equipo local **nunca** se pone `APP_ENV=production` ni se crea la tarea programada. Con la réplica (datos reales de huéspedes), `production` quitaría el desvío de envíos y saldrían correos y WhatsApp a huéspedes reales.
- La tasa solo aparece en el **cierre de pago**: el administrador financiero escribe la tasa acordada, con la cotización de `COTIZACIONES` del ICG como referencia.
- En la v0.1 **recepción no emite tickets**: nacen solos al leer el ICG (régimen con desayuno o consumo cargado) y solo si existe la comida con ese artículo del ICG.

Marca cada casilla al hacerla. Si un paso falla, no sigas: anota el error y revisamos.

---

## Parte 0 · QAS: qué cambia frente a producción

QAS se instala con las mismas Partes 2 a 10. Solo cambia esto:

| Tema | QAS | Producción |
|---|---|---|
| `APP_ENV` | **`qas`** | `production` |
| Procesos automáticos (tarea programada, Parte 8) | **Sí corren** (desde la 4.8) | Sí |
| Correos y WhatsApp | **Desviados**: fuera de `production` todo va a `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS`. Llenarlos con tu buzón y tu número. Vacíos, el correo queda en el log y el WhatsApp no sale | A los huéspedes; desvíos **vacíos** |
| Sembrado (`db:seed`) | Como producción: hotel, periodo y usuario de soporte, sin datos inventados. `ADMIN_PASSWORD` de 12 caracteres o más | Igual |
| ICG | El ICG de QAS, **en el mismo servidor**: `ICG_DB_HOST` es la instancia local (por ejemplo `localhost\<instancia>` o `(local)`). En los `sqlcmd`, `ICG_BASE` es el nombre de la base del ICG de QAS | El ICG del hotel |
| Objetos que piden autorización del cliente (`03`, `04` y el permiso de contacto de `02`) | Se instalan para probarlos, con el aviso al cliente | Con su autorización |
| Primera carga (`icg:sincronizar`) | Correrla con `MAIL_MAILER=array` para no llenar tu buzón con un correo por habitación. Después, probar el reenvío desde recepción | Ver Parte 5 |
| Nombre y certificado (Parte 7) | Un nombre propio, por ejemplo `desayunos-qas.<dominio del hotel>`, con su certificado | El nombre real |
| Respaldos (Parte 9) | Opcionales, pero conviene hacer ahí la **prueba de restauración** (P3.4-07) | Obligatorios |
| Versión al pie | `v0.1-fase-X.Y` instalada | Igual |

**Recorrido de aceptación en QAS** (con los manuales de `docs/manuales`):
1. **Admin → Hotel:** "Probar" dice "El ICG responde y tiene sus 13 procedimientos".
2. **Admin → Tipos de comida:** revisar el horario de cada uno y activar el almuerzo y la cena solo si el hotel los da. **Admin → Comidas:** el buscador trae los artículos del ICG de QAS; crear una comida por cada régimen y tipo que incluye (desayuno, almuerzo, cena) y una por cada consumo.
3. `php artisan icg:sincronizar` y, en Indicadores, ninguna alerta de "régimen sin comida".
4. **Recepción:** buscar el ticket de una habitación en casa, reenviarlo (llega a tu buzón), imprimirlo y crear un ticket de cortesía.
5. **Caja (en tablet o teléfono, con cámara):** entregar con el QR; sale una fila por comida y solo se entregan las que están en su horario; primero se gasta el régimen y después el adicional.
6. **Restaurante:** tablero, una planilla de contingencia cargada (el administrador la aprueba) y una **corrección** de una entrega, visible en Indicadores → Correcciones de la semana.
7. **Financiero:** un cierre de pago con tasa acordada, el PDF y el correo (desviado); el gerente lo revierte.
8. **Gerente:** Indicadores y su PDF, y el aviso semanal (`php artisan avisos:semanal`, desviado).
9. Dejar la tarea programada un día y revisar `storage\logs`.

---

## Parte 1 · Ensayo en el equipo local con la réplica

Objetivo: comprobar que la versión que se va a instalar funciona contra la réplica `GESTION_RECREO`, con la configuración más parecida posible a producción, pero con los envíos desviados.

### 1.1 Réplica y base puente al día
- [ ] Restaurar en la instancia local el respaldo más reciente del ICG de GHINN en `GESTION_RECREO` (si el actual tiene días).
- [ ] Volver a crear los procedimientos y la firma en la base puente. Desde la carpeta del proyecto, en PowerShell:
  ```
  sqlcmd -S <instancia local> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\01_procedimientos.sql
  sqlcmd -S <instancia local> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\02_firma.sql
  sqlcmd -S <instancia local> -E -v ICG_BASE=GESTION_RECREO -i database\icg\03_carta_blanca.sql
  ```
  ```
  sqlcmd -S <instancia local> -E -v ICG_BASE=GESTION_RECREO -i database\icg\04_cola.sql
  sqlcmd -S <instancia local> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\02_firma.sql
  ```
  Al restaurar la réplica se pierde todo lo que se creó dentro de `GESTION_RECREO`:
  - el certificado y los usuarios, que `02_firma.sql` vuelve a crear;
  - el campo `LIMITE_CARTA`, que vuelve a crear `03_carta_blanca.sql`;
  - la cola y el disparador, que vuelve a crear `04_cola.sql`. Después de `04` hay que volver a correr `02`, que le da a la firma el acceso a la cola.
- [ ] Primera carga de los desayunos por habitación: `php artisan icg:sincronizar`.
- [ ] Comprobar la conexión, los procedimientos y una reserva:
  ```
  php artisan icg:probar
  php artisan icg:reserva <número de una reserva en casa>
  ```
  `icg:probar` revisa que estén los 13 procedimientos. Si falta alguno, o su permiso, dice cuál y qué script correr.

### 1.2 Configuración de ensayo
- [ ] En **Admin → Comidas**, cada régimen con desayuno y cada consumo de desayuno del ICG tienen su comida (Fase 4.7). `ICG_REGIMEN_DESAYUNO` ya no se usa: si está en el `.env`, se puede borrar.
- [ ] `APP_ENV=local`, `APP_DEBUG=false` (para ver las páginas de error como las verá el hotel).
- [ ] `MAIL_DESVIO_PRUEBAS` y `WHATSAPP_DESVIO_PRUEBAS` **llenos** con tu buzón y tu número.
- [ ] `php artisan optimize:clear`

### 1.3 Paquetes y pruebas
- [ ] `composer audit` **sin avisos** antes de armar el paquete. Si aparece alguno, actualizar dentro de las versiones permitidas (sin saltos de versión mayor), volver a correr las pruebas y repetir el audit (en la Fase 4.9 se hizo así y quedó sin avisos):
  ```
  composer update --with-all-dependencies
  composer audit
  ```
- [ ] Correr todas las pruebas (deben pasar todas):
  ```
  $env:XDEBUG_MODE='off'; php artisan test
  ```
- [ ] `npm run build`

### 1.4 Instalación de ensayo en limpio
Se instala una segunda copia, desde el paquete, en una base vacía, para probar el manual tal como se hará en el hotel.
- [ ] Armar el paquete (Parte 2) y descomprimirlo en `C:\wamp64\www\GHDesayuno-ensayo`.
- [ ] Crear la base `ghdesayuno_ensayo` y seguir las Partes 4 y 6 con ella, **con `APP_ENV=local`** y los desvíos llenos.
  - En `local` el sembrado crea además restaurantes y usuarios de prueba: es lo esperado en el ensayo.
- [ ] Abrir el ensayo con `php artisan serve --port=8081` (sin vhost) y entrar con el usuario de soporte.
- [ ] Recorrido mínimo: Admin → Hotel → "Probar"; Admin → Comidas con su artículo del ICG; `icg:sincronizar`; buscar el ticket de una habitación en recepción (al corregir un contacto, **sin marcar "Guardar en el ICG"**); entregar en la caja; ver Indicadores.
- [ ] Correr a mano, una vez, los procesos que en producción son automáticos, y revisar que no den error:
  ```
  php artisan envios:procesar
  php artisan tarjetas:vencer
  php artisan icg:cola
  php artisan avisos:semanal
  ```
- [ ] Al terminar: borrar `C:\wamp64\www\GHDesayuno-ensayo` y la base `ghdesayuno_ensayo`, y devolver el `.env` local a como estaba.

Si todo esto pasa, la versión está lista. Ponle su etiqueta (por ejemplo `v0.1-fase-4.8` o `v1.0.0`) y súbela.

---

## Parte 2 · Armar el paquete de instalación (en el equipo local)

El servidor no necesita Git, Composer ni Node: el paquete lleva todo.
- [ ] Partir de la etiqueta exacta que se va a instalar, en una carpeta temporal:
  ```
  git archive --format=zip --output=C:\temp\ghdesayuno-src.zip <etiqueta>
  ```
  `git archive` solo incluye lo que está en git: nunca lleva el `.env` ni `storage`.
- [ ] Descomprimirlo en `C:\temp\ghdesayuno-<etiqueta>` y, dentro de esa carpeta:
  ```
  composer install --no-dev --optimize-autoloader
  npm ci
  npm run build
  ```
- [ ] Escribir la versión que se verá al pie del portal (el servidor no tiene git):
  ```
  Set-Content -Path VERSION -Value '<etiqueta>' -Encoding ascii -NoNewline
  ```
- [ ] Borrar del paquete lo que no va al servidor: `node_modules`, `tests`, `pruebas`, `.env.example` puede quedar.
- [ ] Comprimir la carpeta como `ghdesayuno-<etiqueta>.zip` y copiarla al servidor.
- [ ] Revisar que el zip **no** tenga `.env`, `CLAUDE.local.md` ni nada de `storage/logs`.

---

## Parte 3 · Preparar el servidor del hotel

- [ ] **Wampserver** con PHP **8.3** (64 bits) y MySQL **8.4 o superior** (en local: PHP 8.3.14 y MySQL 9.1).
- [ ] Extensiones de PHP activas en el PHP **de Apache y de la consola**: `bcmath`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `sqlsrv`, `pdo_sqlsrv`.
  - `sqlsrv` y `pdo_sqlsrv`: las DLL de Microsoft para PHP 8.3 TS x64, en `ext\` y declaradas en los dos `php.ini`.
  - **Microsoft ODBC Driver 18 for SQL Server** instalado en el servidor.
  - Comprobar con `php -m` en la consola.
- [ ] `memory_limit` de al menos `512M` en el `php.ini` de Apache (los PDF de reportes).
- [ ] El servidor llega al SQL Server del ICG (puerto 1433 o el que use la instancia).
- [ ] Hora y zona horaria de Windows correctas (`America/Caracas`): los periodos y el horario del desayuno dependen de eso.
- [ ] Git **no** hace falta en el servidor: la versión sale del archivo `VERSION` del paquete.

---

## Parte 4 · Base de datos MySQL

### 4.1 Base y cuentas
Se usan **dos cuentas**: una dueña, solo para instalar y migrar, y otra para la aplicación, que no puede cambiar ni borrar la auditoría (CLAUDE.md, regla 12).

En MySQL (consola de Wamp como `root`), con claves largas generadas para este servidor:
```sql
CREATE DATABASE ghdesayuno CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'ghdesayuno_dueno'@'localhost' IDENTIFIED BY '<clave larga 1>';
GRANT ALL PRIVILEGES ON ghdesayuno.* TO 'ghdesayuno_dueno'@'localhost';

CREATE USER 'ghdesayuno_app'@'localhost' IDENTIFIED BY '<clave larga 2>';
```
Los permisos de `ghdesayuno_app` se dan **después de migrar** (paso 6.4), porque MySQL los da por tabla.

### 4.2 Registro binario (para los respaldos diarios)
En el `my.ini` de MySQL, sección `[mysqld]`:
```
log_bin = C:/wamp64/bin/mysql/<versión>/data/binlog
binlog_expire_logs_seconds = 1209600
server_id = 1
```
Reiniciar MySQL y comprobar con `SHOW VARIABLES LIKE 'log_bin';` → `ON`.

---

## Parte 5 · Objetos en el ICG de producción

Aprobado por el cliente el 2026-12-15 (tarea 7 de §6). Lo corre alguien con permiso de administrador en el SQL Server del ICG.

- [ ] Base puente y login de la aplicación (una sola vez):
  ```sql
  CREATE DATABASE GH_DESAYUNO_ICG;
  CREATE LOGIN gh_desayunos_lectura WITH PASSWORD = '<clave larga 3>', CHECK_POLICY = ON, DEFAULT_DATABASE = GH_DESAYUNO_ICG;
  USE GH_DESAYUNO_ICG;
  CREATE USER gh_desayunos_lectura FOR LOGIN gh_desayunos_lectura;
  ```
- [ ] Procedimientos y firma (desde la carpeta del paquete, que trae `database\icg`). Son 13, entre ellos `sp_gh_articulos`, el del buscador de Comidas (Fase 4.7). **Cada vez que se corre `01`, hay que volver a correr `02`**: sin la firma, la aplicación no puede ejecutarlos.
  ```
  sqlcmd -S <instancia ICG> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\01_procedimientos.sql
  sqlcmd -S <instancia ICG> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\02_firma.sql
  ```
- [ ] Campo personalizado del límite de carta blanca (**con la autorización del cliente**: agrega una columna a `RESERVACAMPOSLIBRES` del ICG):
  ```
  sqlcmd -S <instancia ICG> -E -v ICG_BASE=GESTION_RECREO -i database\icg\03_carta_blanca.sql
  ```
  Después, crear una reserva de prueba en el ICG y comprobar que la ficha muestra "Limite carta blanca (USD)" con 200. Para deshacerlo: `database\icg\98_retirar_carta_blanca.sql`.
- [ ] Aviso inmediato: cola y disparador (**con la autorización del cliente**, porque agrega una tabla y un disparador sobre `HRESERVASCAB` en el ICG). Después, volver a correr `02_firma.sql`:
  ```
  sqlcmd -S <instancia ICG> -E -v ICG_BASE=GESTION_RECREO -i database\icg\04_cola.sql
  sqlcmd -S <instancia ICG> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i database\icg\02_firma.sql
  ```
  - Comprobación: guardar cualquier cambio en una reserva de prueba del ICG y ver que en 10 segundos aparece releída en Admin → Desayunos por habitación.
  - Para deshacerlo: `database\icg\97_retirar_cola.sql`. La revisión periódica sigue funcionando sin la cola.
- [ ] Corrección del contacto de los ocupantes (Fase 4.3, **con la autorización del cliente**): `02_firma.sql` da `UPDATE` solo en `TELEFONO` y `EMAIL` de `HOCUPANTESRESERVA`. Se prueba en el ICG con el usuario local de Jesús; él asigna el usuario de producción.
- [ ] Primera carga de los desayunos por habitación: `php artisan icg:sincronizar`. En la réplica tardó 76 s con 141 reservas, porque desde la 4.3 también crea los tickets.
  - **Atención:** en producción, esa primera carga **crea un ticket por cada habitación en casa con desayunos y se lo envía a sus ocupantes**. En la réplica fueron 30 tickets.
  - Correrla solo cuando el hotel esté listo para que los huéspedes los reciban. Si se quiere cargar sin enviar, correrla con `MAIL_MAILER=array` y sin `WHATSAPP_API_URL` en el entorno de esa consola, y reenviar después desde recepción.
- [ ] La tarea programada (`schedule:run` cada minuto) ya corre la revisión cada 2 minutos y la cola cada 10 segundos.
- [ ] Comprobar el código del dólar en `COTIZACIONES` (en GHINN es `2`) y que tenga la tasa de hoy:
  ```sql
  SELECT TOP 3 FECHA, CODMONEDA, COTIZACION FROM GESTION_RECREO.dbo.COTIZACIONES ORDER BY FECHA DESC;
  ```
- [ ] Comprobar que la cuenta de la aplicación **no** puede leer el ICG directo: conectado como `gh_desayunos_lectura`, `SELECT TOP 1 * FROM GESTION_RECREO.dbo.HRESERVAS` debe dar error de permisos.
- Para deshacer todo: `database\icg\99_retirar.sql`.

---

## Parte 6 · Instalar la aplicación

### 6.1 Archivos
- [ ] Descomprimir el paquete en `C:\wamp64\www\GHDesayuno`.
- [ ] Copiar `.env.example` a `.env` y llenarlo (siguiente punto). El `.env` solo lo puede leer la cuenta de Windows que corre Apache y los administradores.

### 6.2 `.env` de producción
| Variable | Valor |
|---|---|
| `APP_ENV` | `production` (en QAS, `qas`: ver Parte 0) |
| `APP_DEBUG` | `false` |
| `APP_URL` | la dirección real, con `https://` (tarea 8). El QR y el botón del correo usan `APP_URL/t/{token}` |
| `APP_TIMEZONE` | `America/Caracas` |
| `LOG_LEVEL` | `warning` |
| `DB_DATABASE` | `ghdesayuno` |
| `DB_USERNAME` / `DB_PASSWORD` | `ghdesayuno_app` y su clave |
| `SESSION_SECURE_COOKIE` | `true` |
| `MAIL_*` | cuenta que envía, con una **clave de aplicación nueva** (tarea 3) |
| `MAIL_DESVIO_PRUEBAS` / `WHATSAPP_DESVIO_PRUEBAS` | **vacíos** en producción (tarea 4); en QAS, tu buzón y tu número |
| `ADMIN_USUARIO` / `ADMIN_PASSWORD` | usuario de soporte y una clave de **12 caracteres o más**, distinta a la de desarrollo. Se borra del `.env` después del paso 6.3 |
| `ICG_DB_HOST`, `ICG_DB_PORT` | servidor e instancia del ICG |
| `ICG_DB_DATABASE` / `ICG_DB_USERNAME` / `ICG_DB_PASSWORD` | `GH_DESAYUNO_ICG`, `gh_desayunos_lectura` y su clave |
| `ICG_DB_ENCRYPT` / `ICG_DB_TRUST_SERVER_CERTIFICATE` | `yes`; `true` solo si el SQL Server usa un certificado propio |
| `ICG_ID_HOTEL` / `ICG_SERIE` | `1` y `AFAA` en GHINN |
| `ICG_MONEDA_DOLAR` | `2` en GHINN |
| `WHATSAPP_API_URL` / `WHATSAPP_TOKEN` | del proveedor, cuando esté definido (tarea 5) |

### 6.3 Clave, migración y datos iniciales
Las migraciones se corren con la cuenta **dueña**, poniéndola solo para esta ventana de PowerShell (las variables de la sesión mandan sobre el `.env` y no quedan guardadas):
```
cd C:\wamp64\www\GHDesayuno
php artisan key:generate --force
$env:DB_USERNAME='ghdesayuno_dueno'; $env:DB_PASSWORD=Read-Host 'Clave de ghdesayuno_dueno'
php artisan migrate --force
php artisan db:seed --force
Remove-Item Env:DB_USERNAME, Env:DB_PASSWORD
php artisan storage:link
```
- `db:seed` en `production` y en `qas` crea solo el hotel GHINN, el periodo actual y el usuario de soporte. No crea restaurantes, comidas ni usuarios de prueba.
- [ ] Borrar `ADMIN_PASSWORD` del `.env`.

### 6.4 Permisos de la cuenta de la aplicación
En MySQL como `root`. Esta consulta arma los `GRANT` de todas las tablas, y a `auditoria` solo le da leer y agregar:
```sql
SELECT CONCAT('GRANT ', IF(table_name = 'auditoria', 'SELECT, INSERT', 'SELECT, INSERT, UPDATE, DELETE'),
              ' ON ghdesayuno.`', table_name, '` TO ''ghdesayuno_app''@''localhost'';')
FROM information_schema.tables WHERE table_schema = 'ghdesayuno';
```
- [ ] Copiar el resultado y ejecutarlo.
- [ ] **Repetir este paso después de cada actualización que agregue tablas.**

### 6.5 Cachés de producción
```
php artisan optimize
php artisan view:cache
```
- [ ] La cuenta de Windows que corre Apache debe poder escribir en `storage\` y `bootstrap\cache\`.

---

## Parte 7 · Apache y HTTPS

La cámara de los puestos de recepción y restaurante solo funciona con HTTPS válido.
- [ ] Nombre interno (por ejemplo `desayunos.ghinn.local`) en el DNS del hotel, apuntando al servidor.
- [ ] Certificado para ese nombre:
  - si el hotel tiene una CA interna, que la emita;
  - si no, crear una CA propia del hotel (como la de desarrollo, DECISIONES §3) e **instalarla como raíz de confianza en cada equipo, tablet y teléfono** que use la app.
- [ ] Vhost como `ghdesayuno-vhost.conf` de desarrollo: `ServerName` con el nombre real, `DocumentRoot` a `C:\wamp64\www\GHDesayuno\public`, el puerto 80 redirige a 443, `SSLProtocol -all +TLSv1.2 +TLSv1.3`.
- [ ] Reiniciar Apache y abrir `APP_URL` desde un equipo de recepción y uno del restaurante: candado sin advertencias y la cámara pide permiso (P3.4-04).

---

## Parte 8 · Tarea programada (producción y QAS; nunca en el equipo local)

Tarea 2 de §6. Corre `schedule:run` cada minuto. Con `APP_ENV=production` o `qas` hace lo siguiente:
- procesa los envíos, cada minuto;
- vence los tickets de las habitaciones que hicieron check-out, cada 15 minutos (`tarjetas:vencer`, desde la 4.3); desde la 4.4 también vence los manuales y concilia las contingencias pendientes;
- relee los desayunos por habitación, cada 2 minutos, y con eso crea, reenvía o anula los tickets;
- lee la cola del aviso inmediato, cada 10 segundos (`schedule:run` se queda activo ese minuto para hacerlo);
- manda el aviso semanal, los lunes a las 07:00.

En PowerShell como administrador, con la ruta real del `php.exe` de la consola:
```
schtasks /Create /TN "GHDesayuno schedule" /SC MINUTE /MO 1 /RU SYSTEM /TR "C:\wamp64\bin\php\php8.3.14\php.exe C:\wamp64\www\GHDesayuno\artisan schedule:run"
```
- [ ] A los 2 minutos: `php artisan schedule:list` muestra los cinco procesos y `storage\logs` no tiene errores (P2.2-07).

---

## Parte 9 · Respaldos

Completo **semanal** y diferencial **diario** (PLAN 3.4). Se guardan **fuera del disco del servidor** (otro disco o carpeta de red).

- **Completo (domingo de madrugada):** con la cuenta de respaldos (`ghdesayuno_respaldo`, con `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT, RELOAD, REPLICATION CLIENT`):
  ```
  mysqldump --single-transaction --flush-logs --source-data=2 --routines --triggers ghdesayuno > <destino>\ghdesayuno-completo-<fecha>.sql
  ```
  `--flush-logs` abre un registro binario nuevo: desde ahí empiezan los diarios.
- **Diario:** `FLUSH BINARY LOGS;` y copiar al destino los archivos `binlog.*` cerrados desde el último completo.
- **Archivos:** copiar también `storage\app` (PDF de los cierres de pago, con su huella, y el logo) y el `.env` a un lugar seguro con acceso restringido.
- [ ] Programar las dos tareas en el Programador de tareas de Windows.
- [ ] **Prueba de restauración (P3.4-07)** en otro equipo: cargar el completo y aplicar los binlog con `mysqlbinlog ... | mysql`. Comparar conteos de `consumos`, `tarjetas` y `auditoria` con producción a la hora del último diario.

---

## Parte 10 · Puesta en marcha y comprobaciones

Con el usuario de soporte:
- [ ] **Admin → Hotel:** correos del gerente y del administrador financiero, y otros correos del aviso semanal (sin ninguno, el aviso de los lunes no sale); logo, plantilla de WhatsApp; bebés y campos de carta blanca. **"Probar"** debe decir "El ICG responde y tiene sus 13 procedimientos".
- [ ] **Tipos de comida** (Fase 4.8): el horario de cada uno. Activar el almuerzo y la cena solo si el hotel los da.
- [ ] **Restaurantes** (con el correo al que llegan sus cierres de pago), **comidas** y **costos** reales.
  - Cada comida lleva su **tipo** y su **artículo del ICG**, elegido en el buscador (Fase 4.7): una para el régimen con desayuno (en el piloto, 2660 Desayuno Inc) y una para cada consumo de desayuno (2173 DESAYUNO). Un régimen con almuerzo o cena lleva además una comida de cada uno de esos tipos.
  - En una base nueva no hay comidas: **sin ellas no nace ningún ticket**.
- [ ] **Usuarios** de cada rol: recepción, cajeros y administrativo de cada restaurante (con su restaurante), gerente, administrador financiero y administrador del hotel.
- [ ] Primera carga (Parte 5) y, en Indicadores, ninguna alerta de "régimen sin comida".
- [ ] `php artisan icg:probar` y `php artisan icg:reserva <número>` responden (P3.4-02).
- [ ] Reenviar desde recepción el ticket de una habitación a un **contacto autorizado por el hotel** y comprobar que el correo y el WhatsApp llegan (P3.4-03).
- [ ] Entregar en el puesto del restaurante con la cámara y ver la entrega en Indicadores.
- [ ] La versión al pie del portal ("Desayunos GH · <etiqueta>") coincide con la etiqueta instalada (P3.4-06).
- [ ] Capacitación por rol con su manual (P3.4-05) y revisión de los indicadores con el hotel (P3.3-05).

---

## Parte 11 · Si algo sale mal

- **Antes de abrir al hotel:** se puede borrar la base `ghdesayuno` y la carpeta, y empezar de nuevo desde la Parte 4. El ICG solo tiene los objetos de la Parte 5, que se quitan con `99_retirar.sql`.
- **Con el hotel ya operando:**
  ```
  php artisan down
  ```
  Restaurar el último respaldo (Parte 9), volver a poner la versión anterior del paquete y `php artisan up`. Mientras tanto, los restaurantes usan la **contingencia** (lista manual que luego se carga y aprueba).

## Parte 12 · Actualizar a una versión nueva

1. Ensayar en local (Parte 1) y armar el paquete (Parte 2).
2. Respaldo completo manual.
3. `php artisan down`.
4. Reemplazar los archivos **sin tocar** `.env` ni `storage\`.
5. Migrar con la cuenta dueña (paso 6.3, solo `migrate --force`), repetir 6.4 y 6.5.
6. `php artisan up` y revisar la versión al pie y `storage\logs`.
