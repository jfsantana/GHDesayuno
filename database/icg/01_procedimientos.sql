/*
 * Control de Desayunos · Puerta controlada hacia el ICG (docs/ICG.md).
 * Se ejecuta en la base puente. Variables de sqlcmd:
 *   ICG_BASE   base del ICG (desarrollo: GESTION_RECREO)
 *   PUENTE     base puente   (GH_DESAYUNO_ICG)
 * Ejemplo:
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO PUENTE=GH_DESAYUNO_ICG -i 01_procedimientos.sql
 * Después hay que correr 02_firma.sql: modificar un procedimiento borra su firma.
 */
SET NOCOUNT ON;
USE [$(PUENTE)];
GO

/* Reserva por número (IDRESERVA). Estado de la cabecera (ESTADORESERVA). */
CREATE OR ALTER PROCEDURE dbo.sp_gh_reserva
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT r.IDRESERVA AS num_reserva,
           CAST(r.FECHAENTRADA AS DATE) AS check_in,
           CAST(r.FECHASALIDA AS DATE) AS check_out,
           r.ESTADORESERVA AS estado,
           r.OCUPANTE AS titular
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB r
    WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie AND r.IDRESERVA = @idreserva;
END;
GO

/*
 * Contacto de la reserva: el de la cabecera y, como respaldo, el del ocupante principal
 * (el primero, por línea y orden, que tenga ese dato). Laravel elige el primero válido.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_contacto
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT r.IDRESERVA AS num_reserva,
           r.OCUPANTE AS titular,
           r.TELEFONO AS telefono_reserva,
           r.EMAIL AS correo_reserva,
           (SELECT TOP 1 o.TELEFONO FROM [$(ICG_BASE)].dbo.HOCUPANTESRESERVA o
             WHERE o.IDHOTEL = r.IDHOTEL AND o.SERIE = r.SERIE AND o.IDRESERVA = r.IDRESERVA
               AND LTRIM(RTRIM(ISNULL(o.TELEFONO, N''))) <> N''
             ORDER BY o.IDLINEA, o.ORDEN) AS telefono_ocupante,
           (SELECT TOP 1 o.EMAIL FROM [$(ICG_BASE)].dbo.HOCUPANTESRESERVA o
             WHERE o.IDHOTEL = r.IDHOTEL AND o.SERIE = r.SERIE AND o.IDRESERVA = r.IDRESERVA
               AND LTRIM(RTRIM(ISNULL(o.EMAIL, N''))) <> N''
             ORDER BY o.IDLINEA, o.ORDEN) AS correo_ocupante
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB r
    WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie AND r.IDRESERVA = @idreserva;
END;
GO

/* Estado actual de varias reservas (lista separada por comas). Lo usa el proceso de cada 15 minutos. */
CREATE OR ALTER PROCEDURE dbo.sp_gh_estados
    @idhotel INT, @serie NVARCHAR(4), @reservas NVARCHAR(MAX)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT r.IDRESERVA AS num_reserva,
           CAST(r.FECHAENTRADA AS DATE) AS check_in,
           CAST(r.FECHASALIDA AS DATE) AS check_out,
           r.ESTADORESERVA AS estado
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB r
    JOIN (SELECT DISTINCT TRY_CAST(value AS INT) AS id FROM STRING_SPLIT(@reservas, N',')) l ON l.id = r.IDRESERVA
    WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie;
END;
GO

/*
 * Corrige teléfono y correo de la reserva (cabecera). Un parámetro nulo no cambia el campo.
 * Devuelve los valores anteriores. El disparador del ICG actualiza MODIFICADO por su cuenta.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_actualizar_contacto
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT,
    @telefono NVARCHAR(15) = NULL, @correo NVARCHAR(255) = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @antes TABLE (telefono_antes NVARCHAR(15), correo_antes NVARCHAR(255));

    BEGIN TRANSACTION;

    UPDATE r
       SET TELEFONO = ISNULL(@telefono, r.TELEFONO),
           EMAIL = ISNULL(@correo, r.EMAIL)
    OUTPUT deleted.TELEFONO, deleted.EMAIL INTO @antes
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB r
    WHERE r.IDHOTEL = @idhotel AND r.SERIE = @serie AND r.IDRESERVA = @idreserva;

    IF @@ROWCOUNT <> 1
    BEGIN
        ROLLBACK TRANSACTION;
        THROW 50001, N'La reserva no existe en el ICG.', 1;
    END;

    COMMIT TRANSACTION;

    SELECT telefono_antes, correo_antes FROM @antes;
END;
GO
