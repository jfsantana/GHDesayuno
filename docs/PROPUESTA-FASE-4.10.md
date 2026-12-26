# Propuesta · Fase 4.10 · Asistente de instalación entre ambientes

- **Rama:** `v0.1`.
- **Fecha:** 2026-12-18.
- **Origen:** Jesús pidió un asistente que guíe la migración entre ambientes paso a paso. Debe pedir los datos y crear las bases y las cuentas con su clave. Además debe traer el código, crear la base, instalar los procedimientos del ICG, probar que todo quedó bien y dejar el `.env` del ambiente. Después propuso que sea **una página `/instalar`**.
- **Decisiones ya tomadas (2026-12-18):**
  1. Fase aparte de la 4.9.
  2. El asistente **escribe el `.env` del servidor**. Si ya hay uno, guarda antes una copia `.env.bak-<fecha>`.
  3. El código se **clona de GitHub** por etiqueta.
  4. La base MySQL se crea **en limpio**: migraciones y datos iniciales.
- **Estado:** aceptada por Jesús el 2026-12-18 ("Acepto, empieza"), con las recomendaciones de §6: diseño mixto; Node en el servidor; token de GitHub opcional (si el repositorio es privado), que no se guarda; la página genera las claves y las muestra una sola vez; cuenta SQL administradora; `03` y `04` con casilla desmarcada; solo instalaciones nuevas.

## 1. Cómo está hoy

- La instalación es una lista de casillas a mano: `docs/MIGRACION-PRODUCCION.md`, Partes 2 a 10.
- El código llega en un **zip armado en tu equipo** (Parte 2). Por eso hoy el servidor no necesita Git, Composer ni Node.
- Las claves se escriben a mano en la consola de MySQL, en el SQL Server y en el `.env`.

## 2. El límite de una página `/instalar`

**Lo que una página sí puede hacer:**
- revisar los requisitos;
- crear la base MySQL y sus cuentas;
- crear la base puente y la cuenta de lectura del ICG, y correr sus procedimientos;
- escribir el `.env`, migrar y probar.

**Lo que una página no puede hacer:**
- **Traer el código:** la página vive dentro del código, así que el código tiene que estar antes en el servidor.
- **Tareas de Windows que piden administrador:** la tarea programada, el certificado y el vhost de Apache, las extensiones de `php.ini` y el registro binario de MySQL. Apache corre con una cuenta sin esos permisos.

**Laravel no arranca sin `.env`:** le falta la clave `APP_KEY`. Por eso la página no puede ser una ruta de Laravel. Tiene que ser un **PHP aparte** (`public/instalar/index.php`), que Apache sirve como `/instalar` aunque no haya `.env`.

## 3. Propuesta · diseño mixto: arranque corto en consola y después la página

### 3.1 Paso 0 · `instalar.ps1` (consola, unos 3 minutos)
Lo corre el programador una sola vez en el servidor. Se puede copiar suelto al servidor, sin el resto del código.
1. **Revisa todos los requisitos** (pedido de Jesús, 2026-12-18) y muestra una tabla con ✔ o ✘, el valor encontrado y cómo corregirlo. **Si alguno falla, se detiene** sin clonar nada:
   - PHP 8.3 de 64 bits en la consola, con sus extensiones (`bcmath`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `sqlsrv`, `pdo_sqlsrv`), y las mismas extensiones declaradas en el `php.ini` de Apache;
   - `memory_limit` de 512M o más en el `php.ini` de Apache;
   - Microsoft ODBC Driver 18 for SQL Server;
   - Git, Composer, Node 20 o superior con npm, y `sqlcmd`;
   - los servicios de Apache (Wampserver) y MySQL corriendo, y la instancia del SQL Server del ICG respondiendo;
   - zona horaria de Windows `America/Caracas`;
   - que la carpeta de destino no exista o esté vacía.

   La página `/instalar` vuelve a revisar lo del PHP de Apache en su paso 1, porque ese es el que corre la aplicación.
2. Pide la **URL del repositorio** y la **etiqueta** (por ejemplo `v0.1-fase-4.10`). Si el repositorio es privado, pide un token de solo lectura, que **no se guarda**.
3. Clona esa etiqueta en `C:\wamp64\www\GHDesayuno`. Si la carpeta ya tiene un `.env`, se detiene: no pisa una instalación.
4. `composer install --no-dev`, `npm ci` y `npm run build`, y escribe el archivo `VERSION` con la etiqueta.
5. Genera un **código de instalación de un solo uso**, lo muestra y le dice al programador que abra `https://<servidor>/instalar`.

### 3.2 La página `/instalar` (asistente de 8 pasos)
Cada paso muestra qué va a hacer, pide sus datos y no deja seguir si algo falla. Al lado de cada paso se ve su casilla: hecho, falla con su motivo o pendiente.

1. **Entrada:** pide el código de un solo uso. Después revisa los requisitos:
   - versión de PHP y extensiones (`sqlsrv`, `pdo_sqlsrv`, `gd`, `intl` y las demás de la Parte 3);
   - el driver ODBC 18, `memory_limit` y la zona horaria `America/Caracas`;
   - escritura en `storage` y `bootstrap\cache`;
   - `sqlcmd`, `public\build` y `VERSION`.
2. **Ambiente:**
   - QAS o producción (`APP_ENV`), `APP_URL` y la cuenta de correo que envía;
   - en QAS, los desvíos de correo y WhatsApp; en producción, vacíos;
   - el usuario de soporte y su clave de 12 caracteres o más.
3. **MySQL:**
   - pide el servidor y la cuenta `root` con su clave, que **solo se usa en este paso y no se guarda**;
   - crea la base `ghdesayuno` y las dos cuentas, `ghdesayuno_dueno` y `ghdesayuno_app`, con claves largas generadas (ver §6, duda 4).
4. **ICG:**
   - pide la instancia, la base del ICG (por ejemplo `GESTION_RECREO`) y la base puente;
   - pide una cuenta administradora del SQL Server, que tampoco se guarda;
   - crea la base puente y la cuenta `gh_desayunos_lectura`, y corre `01_procedimientos.sql` y `02_firma.sql`;
   - con la casilla «tengo la autorización del cliente», desmarcada por defecto, corre también `03_carta_blanca.sql` y `04_cola.sql`, y vuelve a correr `02`;
   - pide `ICG_ID_HOTEL`, `ICG_SERIE` y `ICG_MONEDA_DOLAR`. Con eso ya puede mostrar las 3 últimas cotizaciones de la moneda elegida, para confirmar que es la correcta.
5. **`.env`:**
   - si ya hay uno, primero guarda la copia `.env.bak-<fecha>`;
   - después escribe el `.env` del servidor y genera `APP_KEY`;
   - las claves no se muestran en pantalla.
6. **Base de la aplicación:**
   - migra y siembra con la cuenta dueña;
   - da los permisos de `ghdesayuno_app`: a `auditoria`, solo leer y agregar;
   - hace `storage:link` y `optimize`;
   - borra `ADMIN_PASSWORD` del `.env`.
7. **Pruebas:**
   - `icg:probar`, que debe encontrar sus 13 procedimientos;
   - la cuenta de lectura no puede leer el ICG directo;
   - la cuenta de la aplicación no puede borrar la auditoría;
   - un correo de prueba (en QAS llega desviado a tu buzón);
   - la portada responde con la versión al pie;
   - todo se muestra como una lista de casillas en verde o en rojo.
8. **Lo que queda a mano:**
   - muestra listos para copiar los comandos que necesitan administrador: la tarea programada (`schtasks`), el vhost y el certificado, el registro binario y los respaldos;
   - avisa de la primera carga (`icg:sincronizar`), que en producción envía los tickets a los huéspedes;
   - al terminar, **se bloquea**: crea `storage\instalado.lock`, borra el código y `/instalar` responde 404. Deja un informe de la instalación sin claves en `storage\logs\instalacion-<fecha>.md`.

### 3.3 Seguridad
- La página solo funciona **si no existe** `storage\instalado.lock` y **con el código de un solo uso**. Sin los dos, responde 404 y no dice nada más.
- Las claves de `root` y del administrador del SQL Server no se guardan en ningún lado, y no se escriben en la línea de comandos. A `sqlcmd` le llegan por la variable `SQLCMDPASSWORD`, que solo existe mientras corre ese comando.
- Las claves de las cuentas de la aplicación solo quedan en el `.env` del servidor.
- Nada de esto se sube a git: el `.gitignore` ya excluye el `.env`, y se le agregan el código y el bloqueo.
- **Pruebas automáticas** (con `IcgFalso` y una base MySQL de prueba):
  - el bloqueo y el código;
  - que el `.env` escrito sea correcto, con su copia previa;
  - que la página no siga si un paso falla;
  - que ninguna clave aparezca en el informe ni en el log.

### 3.4 Documentos
- `MIGRACION-PRODUCCION.md`:
  - la Parte 2 (el zip) pasa a ser el respaldo «sin internet»;
  - la Parte 3 suma Git, Composer y Node;
  - las Partes 4 a 6 y 10 dicen «lo hace `/instalar`» y dejan la versión manual como respaldo.
- Un manual corto: `docs/manuales/07-instalacion.md`.

## 4. Qué no cambia
- Las reglas, las pantallas y el ICG siguen igual. La página solo hace, en orden y con pruebas, lo que hoy dice la guía.
- En el equipo local no se crea la tarea programada ni se usa `APP_ENV=production`, y la página no lo hace.

## 5. Cambios previstos
- `instalar.ps1` en la raíz del proyecto.
- `public/instalar/index.php` y sus clases en `app/Support/Instalacion/`.
- `.gitignore`.
- Pruebas en `tests/Feature/Fase4_10/`.
- Documentos: `MIGRACION-PRODUCCION.md`, `docs/manuales/07-instalacion.md`, `ESTADO-Y-SIGUIENTE-PASO.md`, `PLAN.md`, `PRUEBAS.md`.
- Prueba completa de mi lado: una instalación nueva en una carpeta y una base aparte de tu equipo, con la réplica del ICG y otra base puente de prueba. No se toca `ghdesayuno` ni `GH_DESAYUNO_ICG`.

## 6. Dudas (respóndelas antes de empezar)

1. **Diseño:** ¿mixto (arranque en consola y después la página `/instalar`) o solo el script de PowerShell, que hace todo en consola? (Recomendado: mixto. La página es más clara y muestra cada paso; la consola solo trae el código.)
2. **Node en el servidor:** clonar trae el código, pero no los archivos compilados (`public\build`, que no está en git). ¿Instalamos Node en el servidor para compilar ahí, o subo los archivos compilados como un archivo de la etiqueta en GitHub y el arranque los baja? (Recomendado: Node en el servidor, igual que en tu equipo.)
3. **Repositorio:** ¿es privado? Si lo es, el arranque pide un token de solo lectura de GitHub, que no se guarda.
4. **Claves de las cuentas** (`ghdesayuno_dueno`, `ghdesayuno_app` y `gh_desayunos_lectura`): ¿las genera la página (largas y al azar; se muestran **una sola vez** para que las guardes en tu gestor de claves) o las escribe el instalador? (Recomendado: que las genere.)
5. **Administrador del SQL Server:** ¿la página usa una cuenta SQL que escribes ahí (por ejemplo `sa`), o la autenticación de Windows de la cuenta de Apache? (Recomendado: la cuenta SQL. La cuenta de Apache casi nunca es administradora del SQL Server.)
6. **`03` y `04` (carta blanca y cola):** ¿los ofrece la página con la casilla de autorización desmarcada por defecto? (Recomendado: sí.)
7. **Actualizar una versión ya instalada** (Parte 12): ¿lo hace también el asistente o, por ahora, solo instalaciones nuevas? (Recomendado: solo nuevas en esta fase; actualizar sigue con la guía.)
