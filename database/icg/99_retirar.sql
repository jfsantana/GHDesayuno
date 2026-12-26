/*
 * Deshace 01 y 02: borra procedimientos, firmas, certificados y el usuario del certificado.
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i 99_retirar.sql
 */
SET NOCOUNT ON;
USE [$(PUENTE)];
DROP PROCEDURE IF EXISTS dbo.sp_gh_reserva, dbo.sp_gh_contacto, dbo.sp_gh_estados, dbo.sp_gh_actualizar_contacto, dbo.sp_gh_tasa,
    dbo.sp_gh_noches, dbo.sp_gh_adicionales, dbo.sp_gh_ocupantes, dbo.sp_gh_campos_libres, dbo.sp_gh_modificadas, dbo.sp_gh_cola_tomar, dbo.sp_gh_actualizar_ocupante, dbo.sp_gh_articulos;
IF EXISTS (SELECT 1 FROM sys.certificates WHERE name = N'gh_desayunos_firma') DROP CERTIFICATE gh_desayunos_firma;
GO
USE [$(ICG_BASE)];
IF USER_ID(N'gh_desayunos_firma') IS NOT NULL DROP USER gh_desayunos_firma;
IF USER_ID(N'gh_desayunos_lectura') IS NOT NULL DROP USER gh_desayunos_lectura;
IF EXISTS (SELECT 1 FROM sys.certificates WHERE name = N'gh_desayunos_firma') DROP CERTIFICATE gh_desayunos_firma;
GO
PRINT N'Puerta al ICG retirada.';
GO
