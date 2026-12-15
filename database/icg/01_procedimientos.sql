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

/*
 * Reserva por número (IDRESERVA): una fila por habitación (HRESERVAS), con la cabecera repetida.
 * La regla del desayuno la aplica Laravel (ReservaIcg, DECISIONES §2.15).
 * checkin_en: hora real del check-in; solo tiene sentido en líneas Ocupada (3) o Check out (5).
 * checkout_en: hora real del check-out; solo en líneas Check out (5).
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_reserva
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT c.IDRESERVA AS num_reserva,
           CAST(c.FECHAENTRADA AS DATE) AS check_in,
           CAST(c.FECHASALIDA AS DATE) AS check_out,
           c.ESTADORESERVA AS estado,
           c.OCUPANTE AS titular,
           l.IDLINEA AS linea,
           l.ESTADO AS estado_linea,
           l.HABITACION AS habitacion,
           l.REGIMEN AS regimen,
           l.PAX AS pax,
           l.PAXNEN AS ninos,
           CAST(l.FECHAENTRADA AS DATE) AS entrada,
           CAST(l.FECHASALIDA AS DATE) AS salida,
           CASE WHEN l.ESTADO IN (3, 5) THEN l.HORAENTRADA END AS checkin_en,
           CASE WHEN l.ESTADO = 5 THEN l.HORASALIDA END AS checkout_en
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB c
    LEFT JOIN [$(ICG_BASE)].dbo.HRESERVAS l
           ON l.IDHOTEL = c.IDHOTEL AND l.SERIE = c.SERIE AND l.IDRESERVA = c.IDRESERVA
    WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie AND c.IDRESERVA = @idreserva
    ORDER BY l.IDLINEA;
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

/* Estado actual de varias reservas (lista separada por comas), con sus habitaciones. Lo usa el proceso de cada 15 minutos. */
CREATE OR ALTER PROCEDURE dbo.sp_gh_estados
    @idhotel INT, @serie NVARCHAR(4), @reservas NVARCHAR(MAX)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT c.IDRESERVA AS num_reserva,
           CAST(c.FECHAENTRADA AS DATE) AS check_in,
           CAST(c.FECHASALIDA AS DATE) AS check_out,
           c.ESTADORESERVA AS estado,
           l.IDLINEA AS linea,
           l.ESTADO AS estado_linea,
           l.HABITACION AS habitacion,
           l.REGIMEN AS regimen,
           l.PAX AS pax,
           l.PAXNEN AS ninos,
           CAST(l.FECHAENTRADA AS DATE) AS entrada,
           CAST(l.FECHASALIDA AS DATE) AS salida,
           CASE WHEN l.ESTADO IN (3, 5) THEN l.HORAENTRADA END AS checkin_en,
           CASE WHEN l.ESTADO = 5 THEN l.HORASALIDA END AS checkout_en
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB c
    JOIN (SELECT DISTINCT TRY_CAST(value AS INT) AS id FROM STRING_SPLIT(@reservas, N',')) r ON r.id = c.IDRESERVA
    LEFT JOIN [$(ICG_BASE)].dbo.HRESERVAS l
           ON l.IDHOTEL = c.IDHOTEL AND l.SERIE = c.SERIE AND l.IDRESERVA = c.IDRESERVA
    WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie
    ORDER BY c.IDRESERVA, l.IDLINEA;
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

/*
 * Tasa del dólar en Bs (COTIZACIONES): la del día pedido o, si todavía no está cargada, la última
 * anterior. Solo lectura. @moneda es el CODMONEDA del dólar (2 en GHINN; DECISIONES §2.20).
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_tasa
    @moneda INT, @fecha DATE
AS
BEGIN
    SET NOCOUNT ON;

    SELECT TOP 1 CAST(t.FECHA AS DATE) AS fecha, CAST(t.COTIZACION AS DECIMAL(18, 8)) AS tasa
    FROM [$(ICG_BASE)].dbo.COTIZACIONES t
    WHERE t.CODMONEDA = @moneda AND t.FECHA < DATEADD(DAY, 1, CAST(@fecha AS DATETIME)) AND t.COTIZACION > 0
    ORDER BY t.FECHA DESC;
END;
GO
