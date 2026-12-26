/*
 * Firma los procedimientos con un certificado y da a ese certificado, dentro de la base del ICG,
 * solo lo que necesitan: leer columnas de reservas, ocupantes y cotizaciones, y cambiar TELEFONO y EMAIL.
 * La cuenta de la aplicación tiene usuario en la base del ICG, pero sin ningún permiso (ver paso 3).
 *
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG LECTURA=gh_desayunos_lectura -i 02_firma.sql
 *
 * LECTURA es el login de la aplicación (ICG_DB_USERNAME; desde la Fase 4.10 se pasa como variable).
 *
 * Se puede correr cuantas veces haga falta: rehace certificado, firmas y permisos.
 * La clave privada se genera al azar y se borra al terminar: nadie la conoce ni hay que guardarla.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;
USE [$(PUENTE)];
GO

DECLARE @cert_cifrado VARBINARY(MAX);
DECLARE @sql NVARCHAR(MAX);
DECLARE @clave NVARCHAR(128) = CONVERT(NVARCHAR(36), NEWID()) + N'Aa1!' + CONVERT(NVARCHAR(36), NEWID());
DECLARE @proc SYSNAME;
DECLARE @procs TABLE (nombre SYSNAME);
INSERT @procs VALUES (N'sp_gh_reserva'), (N'sp_gh_contacto'), (N'sp_gh_estados'), (N'sp_gh_actualizar_contacto'), (N'sp_gh_tasa'),
    (N'sp_gh_noches'), (N'sp_gh_adicionales'), (N'sp_gh_ocupantes'), (N'sp_gh_campos_libres'), (N'sp_gh_modificadas'), (N'sp_gh_cola_tomar'),
    (N'sp_gh_actualizar_ocupante'), (N'sp_gh_articulos');

-- 1. Retira firmas y certificado anteriores en la base puente.
DECLARE c CURSOR LOCAL FAST_FORWARD FOR SELECT nombre FROM @procs;
OPEN c; FETCH NEXT FROM c INTO @proc;
WHILE @@FETCH_STATUS = 0
BEGIN
    IF EXISTS (SELECT 1 FROM sys.crypt_properties cp JOIN sys.certificates ce ON ce.thumbprint = cp.thumbprint
               WHERE cp.major_id = OBJECT_ID(N'dbo.' + @proc) AND ce.name = N'gh_desayunos_firma')
    BEGIN
        SET @sql = N'DROP SIGNATURE FROM dbo.' + QUOTENAME(@proc) + N' BY CERTIFICATE gh_desayunos_firma;';
        EXEC (@sql);
    END;
    FETCH NEXT FROM c INTO @proc;
END;
CLOSE c; DEALLOCATE c;

IF EXISTS (SELECT 1 FROM sys.certificates WHERE name = N'gh_desayunos_firma')
    DROP CERTIFICATE gh_desayunos_firma;

-- 2. Certificado nuevo y firma de cada procedimiento.
SET @sql = N'CREATE CERTIFICATE gh_desayunos_firma ENCRYPTION BY PASSWORD = ' + QUOTENAME(@clave, '''')
         + N' WITH SUBJECT = N''Control de Desayunos: acceso firmado al ICG'', EXPIRY_DATE = ''20991231'';';
EXEC (@sql);

DECLARE c CURSOR LOCAL FAST_FORWARD FOR SELECT nombre FROM @procs;
OPEN c; FETCH NEXT FROM c INTO @proc;
WHILE @@FETCH_STATUS = 0
BEGIN
    SET @sql = N'ADD SIGNATURE TO dbo.' + QUOTENAME(@proc) + N' BY CERTIFICATE gh_desayunos_firma WITH PASSWORD = ' + QUOTENAME(@clave, '''') + N';';
    EXEC (@sql);
    FETCH NEXT FROM c INTO @proc;
END;
CLOSE c; DEALLOCATE c;

-- Sin clave privada ya no se puede firmar nada más con este certificado.
ALTER CERTIFICATE gh_desayunos_firma REMOVE PRIVATE KEY;

SET @cert_cifrado = CERTENCODED(CERT_ID(N'gh_desayunos_firma'));

-- 3. En la base del ICG: el mismo certificado (solo la parte pública) y un usuario ligado a él, sin login.
SET @sql = N'
USE [$(ICG_BASE)];
IF USER_ID(N''gh_desayunos_firma'') IS NOT NULL DROP USER gh_desayunos_firma;
IF EXISTS (SELECT 1 FROM sys.certificates WHERE name = N''gh_desayunos_firma'') DROP CERTIFICATE gh_desayunos_firma;
CREATE CERTIFICATE gh_desayunos_firma FROM BINARY = ' + CONVERT(NVARCHAR(MAX), @cert_cifrado, 1) + N';
CREATE USER gh_desayunos_firma FROM CERTIFICATE gh_desayunos_firma;
GRANT SELECT ON dbo.HRESERVASCAB (IDHOTEL, SERIE, IDRESERVA, FECHAENTRADA, FECHASALIDA, ESTADORESERVA, OCUPANTE, TELEFONO, EMAIL, MODIFICADO) TO gh_desayunos_firma;
GRANT UPDATE ON dbo.HRESERVASCAB (TELEFONO, EMAIL) TO gh_desayunos_firma;
GRANT SELECT ON dbo.HOCUPANTESRESERVA (IDHOTEL, SERIE, IDRESERVA, IDLINEA, ORDEN, NOMPERSONA, ADULTO, TELEFONO, EMAIL) TO gh_desayunos_firma;
-- V0.1 Fase 4.3 (R16): recepción corrige el contacto del ocupante.
GRANT UPDATE ON dbo.HOCUPANTESRESERVA (TELEFONO, EMAIL) TO gh_desayunos_firma;
GRANT SELECT ON dbo.HRESERVAS (IDHOTEL, SERIE, IDRESERVA, IDLINEA, ESTADO, HABITACION, REGIMEN, PAX, PAXNEN, FECHAENTRADA, FECHASALIDA, HORAENTRADA, HORASALIDA) TO gh_desayunos_firma;
GRANT SELECT ON dbo.COTIZACIONES (FECHA, CODMONEDA, COTIZACION) TO gh_desayunos_firma;
-- V0.1 Fase 4.2: noches, cargos de desayuno, régimen y campos personalizados de la reserva.
GRANT SELECT ON dbo.HRESERVASLIN (IDHOTEL, SERIE, IDRESERVA, IDLINEA, DESDE, CODREGIMEN, REGIMEN, PAX, PAXNEN, PAXBEBE, FECHAANULACION) TO gh_desayunos_firma;
GRANT SELECT ON dbo.HRESERVASCARGOS (IDHOTEL, SERIE, IDRESERVA, IDLINEA, IDLIN, DESDE, TIPOARTICULO, CODARTICULO, DESCRIPCION, UNIDADES) TO gh_desayunos_firma;
-- V0.1 Fase 4.8: también almuerzo y cena del régimen.
GRANT SELECT ON dbo.ARTICULOSREGIMENES (CODARTICULO, DESAYUNO, ALMUERZO, CENA) TO gh_desayunos_firma;
-- V0.1 Fase 4.7: el artículo de cada comida se elige de los del ICG (solo código y descripción).
GRANT SELECT ON dbo.ARTICULOS (CODARTICULO, DESCRIPCION) TO gh_desayunos_firma;
GRANT SELECT ON dbo.RESERVACAMPOSLIBRES TO gh_desayunos_firma;
-- La cola del aviso inmediato (04_cola.sql), si ya está instalada.
IF OBJECT_ID(N''dbo.GH_DESAYUNOS_COLA'', N''U'') IS NOT NULL GRANT SELECT, DELETE ON dbo.GH_DESAYUNOS_COLA TO gh_desayunos_firma;
-- El disparador del ICG que actualiza MODIFICADO corre fuera de la firma y exige que la cuenta
-- tenga entrada a la base. Usuario SIN ningún permiso: sus consultas directas se rechazan.
-- (Sin DENY: un DENY también anularía los permisos del certificado.)
IF USER_ID(N''$(LECTURA)'') IS NULL CREATE USER [$(LECTURA)] FOR LOGIN [$(LECTURA)];';
EXEC (@sql);
GO

-- 4. La cuenta de la aplicación solo ejecuta los procedimientos.
USE [$(PUENTE)];
GRANT EXECUTE ON dbo.sp_gh_reserva TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_contacto TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_estados TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_actualizar_contacto TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_tasa TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_noches TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_adicionales TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_ocupantes TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_campos_libres TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_modificadas TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_cola_tomar TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_actualizar_ocupante TO [$(LECTURA)];
GRANT EXECUTE ON dbo.sp_gh_articulos TO [$(LECTURA)];
GO

PRINT N'Procedimientos firmados y permisos aplicados.';
GO
