/*
 * Deshace 04_cola.sql: quita el disparador y la cola del ICG. La revisión periódica sigue funcionando.
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO -i 97_retirar_cola.sql
 */
SET NOCOUNT ON;
USE [$(ICG_BASE)];
GO
DROP TRIGGER IF EXISTS dbo.GH_DESAYUNOS_AVISO;
DROP TABLE IF EXISTS dbo.GH_DESAYUNOS_COLA;
GO
PRINT N'Cola y disparador del aviso inmediato retirados.';
GO
