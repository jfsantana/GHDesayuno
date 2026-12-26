/*
 * Campo personalizado del ICG para el límite de carta blanca (V0.1 R22, Jesús 2026-12-17).
 * Agrega a RESERVACAMPOSLIBRES la columna LIMITE_CARTA (número, en USD), con 200 como valor fijo,
 * y la registra en CAMPOSLIBRESCONFIG (tabla 14) para que el ICG la muestre en la ficha de la reserva.
 * Las reservas que ya existen también quedan con 200. Se puede correr más de una vez.
 *
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO -i 03_carta_blanca.sql
 *
 * En producción necesita la autorización del cliente: modifica una tabla del ICG.
 * Para deshacerlo: 98_retirar_carta_blanca.sql.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;
USE [$(ICG_BASE)];
GO
BEGIN TRANSACTION;

IF COL_LENGTH(N'dbo.RESERVACAMPOSLIBRES', N'LIMITE_CARTA') IS NULL
    ALTER TABLE dbo.RESERVACAMPOSLIBRES
        ADD LIMITE_CARTA float NULL CONSTRAINT DF_RESERVACAMPOSLIBRES_LIMITE_CARTA DEFAULT (200) WITH VALUES;

IF NOT EXISTS (SELECT 1 FROM dbo.CAMPOSLIBRESCONFIG WHERE TABLA = 14 AND CAMPO = N'LIMITE_CARTA')
    INSERT INTO dbo.CAMPOSLIBRESCONFIG (TABLA, CAMPO, ETIQUETA, POSICION, TIPO, TAMANY, TIPOVALOR, VALORDEFECTO, OBLIGATORIO, AVISAR_VACIO)
    SELECT 14, N'LIMITE_CARTA', N'Limite carta blanca (USD)', ISNULL(MAX(POSICION), 0) + 1, 1, 0, 1, N'200', 0, 0
    FROM dbo.CAMPOSLIBRESCONFIG WHERE TABLA = 14;

COMMIT;
GO
PRINT N'Campo LIMITE_CARTA listo (valor fijo 200 USD).';
GO
