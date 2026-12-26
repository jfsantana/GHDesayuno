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

/*
 * ---------------------------------------------------------------------------------------------
 * V0.1 Fase 4.2: desayunos por habitación (docs/PROPUESTA-FASE-4.2.md).
 * Las habitaciones de la reserva se leen con sp_gh_reserva.
 * ---------------------------------------------------------------------------------------------
 */

/*
 * Noches de cada habitación (HRESERVASLIN), sin las anuladas. Una fila por habitación y día;
 * el ICG también trae la fila del día de salida, que Laravel descarta.
 * con_desayuno, con_almuerzo, con_cena: lo que incluye el régimen de ese día (ARTICULOSREGIMENES), Fase 4.8.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_noches
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT n.IDLINEA AS linea,
           CAST(n.DESDE AS DATE) AS fecha,
           n.CODREGIMEN AS cod_regimen,
           n.REGIMEN AS regimen,
           CAST(ISNULL(ar.DESAYUNO, 0) AS BIT) AS con_desayuno,
           CAST(ISNULL(ar.ALMUERZO, 0) AS BIT) AS con_almuerzo,
           CAST(ISNULL(ar.CENA, 0) AS BIT) AS con_cena,
           ISNULL(n.PAX, 0) AS adultos,
           ISNULL(n.PAXNEN, 0) AS ninos,
           ISNULL(n.PAXBEBE, 0) AS bebes
    FROM [$(ICG_BASE)].dbo.HRESERVASLIN n
    LEFT JOIN [$(ICG_BASE)].dbo.ARTICULOSREGIMENES ar ON ar.CODARTICULO = n.CODREGIMEN
    WHERE n.IDHOTEL = @idhotel AND n.SERIE = @serie AND n.IDRESERVA = @idreserva
      AND n.FECHAANULACION IS NULL
    ORDER BY n.IDLINEA, n.DESDE;
END;
GO

/*
 * Cargos de desayuno adicional de cada habitación (HRESERVASCARGOS, tipo A).
 * @articulos: códigos de artículo separados por comas (Admin → Hotel; por defecto 2173).
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_adicionales
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT, @articulos NVARCHAR(400)
AS
BEGIN
    SET NOCOUNT ON;

    SELECT g.IDLINEA AS linea,
           CAST(g.DESDE AS DATE) AS fecha,
           g.CODARTICULO AS articulo,
           g.DESCRIPCION AS descripcion,
           g.UNIDADES AS unidades
    FROM [$(ICG_BASE)].dbo.HRESERVASCARGOS g
    JOIN (SELECT DISTINCT TRY_CAST(LTRIM(RTRIM(value)) AS INT) AS codigo FROM STRING_SPLIT(@articulos, N',')) a
      ON a.codigo = g.CODARTICULO
    WHERE g.IDHOTEL = @idhotel AND g.SERIE = @serie AND g.IDRESERVA = @idreserva
      AND g.TIPOARTICULO = N'A'
    ORDER BY g.IDLINEA, g.DESDE, g.IDLIN;
END;
GO

/* Ocupantes de cada habitación (HOCUPANTESRESERVA). Se usan en la 4.3 (ticket por persona). */
CREATE OR ALTER PROCEDURE dbo.sp_gh_ocupantes
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT o.IDLINEA AS linea,
           o.ORDEN AS orden,
           o.NOMPERSONA AS nombre,
           CAST(ISNULL(o.ADULTO, 1) AS BIT) AS adulto,
           o.TELEFONO AS telefono,
           o.EMAIL AS correo
    FROM [$(ICG_BASE)].dbo.HOCUPANTESRESERVA o
    WHERE o.IDHOTEL = @idhotel AND o.SERIE = @serie AND o.IDRESERVA = @idreserva
    ORDER BY o.IDLINEA, o.ORDEN;
END;
GO

/* Campos personalizados de la reserva (RESERVACAMPOSLIBRES), todos. Laravel usa los configurados en Admin → Hotel. */
CREATE OR ALTER PROCEDURE dbo.sp_gh_campos_libres
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT
AS
BEGIN
    SET NOCOUNT ON;

    SELECT c.*
    FROM [$(ICG_BASE)].dbo.RESERVACAMPOSLIBRES c
    WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie AND c.IDRESERVA = @idreserva;
END;
GO

/*
 * Reservas para la revisión periódica, siempre con salida desde @salida_desde.
 * @desde NULL: todas las que no están anuladas (primera carga). Con valor: las modificadas desde esa hora
 * (>=: la última ya leída vuelve a venir; releerla no cambia nada).
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_modificadas
    @idhotel INT, @serie NVARCHAR(4), @desde DATETIME = NULL, @salida_desde DATE
AS
BEGIN
    SET NOCOUNT ON;

    SELECT c.IDRESERVA AS num_reserva, c.MODIFICADO AS modificado
    FROM [$(ICG_BASE)].dbo.HRESERVASCAB c
    WHERE c.IDHOTEL = @idhotel AND c.SERIE = @serie
      AND c.FECHASALIDA >= @salida_desde
      AND ((@desde IS NULL AND c.ESTADORESERVA <> 6) OR c.MODIFICADO >= @desde)
    ORDER BY c.MODIFICADO;
END;
GO

/*
 * Toma (y borra) hasta @max reservas de la cola que llena el disparador de 04_cola.sql.
 * Si la cola todavía no existe, no devuelve nada.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_cola_tomar
    @idhotel INT, @serie NVARCHAR(4), @max INT = 200
AS
BEGIN
    SET NOCOUNT ON;

    IF OBJECT_ID(N'[$(ICG_BASE)].dbo.GH_DESAYUNOS_COLA', N'U') IS NULL
    BEGIN
        SELECT CAST(NULL AS INT) AS num_reserva WHERE 1 = 0;
        RETURN;
    END;

    DECLARE @tomadas TABLE (num_reserva INT);

    DELETE TOP (@max) q
    OUTPUT deleted.IDRESERVA INTO @tomadas
    FROM [$(ICG_BASE)].dbo.GH_DESAYUNOS_COLA q
    WHERE q.IDHOTEL = @idhotel AND q.SERIE = @serie;

    SELECT DISTINCT num_reserva FROM @tomadas;
END;
GO

/*
 * V0.1 Fase 4.3 (R16): corrige teléfono y correo de un ocupante (HOCUPANTESRESERVA). Un parámetro nulo
 * no cambia el campo. Devuelve los valores anteriores. Error 50002 si el ocupante no existe.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_actualizar_ocupante
    @idhotel INT, @serie NVARCHAR(4), @idreserva INT, @idlinea INT, @orden INT,
    @telefono NVARCHAR(15) = NULL, @correo NVARCHAR(255) = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @antes TABLE (telefono_antes NVARCHAR(255), correo_antes NVARCHAR(255));

    BEGIN TRANSACTION;

    UPDATE o
       SET TELEFONO = ISNULL(@telefono, o.TELEFONO),
           EMAIL = ISNULL(@correo, o.EMAIL)
    OUTPUT deleted.TELEFONO, deleted.EMAIL INTO @antes
    FROM [$(ICG_BASE)].dbo.HOCUPANTESRESERVA o
    WHERE o.IDHOTEL = @idhotel AND o.SERIE = @serie AND o.IDRESERVA = @idreserva AND o.IDLINEA = @idlinea AND o.ORDEN = @orden;

    IF @@ROWCOUNT <> 1
    BEGIN
        ROLLBACK TRANSACTION;
        THROW 50002, N'El ocupante no existe en el ICG.', 1;
    END;

    COMMIT TRANSACTION;

    SELECT telefono_antes, correo_antes FROM @antes;
END;
GO

/*
 * Artículos del ICG para elegir el de cada comida (V0.1 Fase 4.7). Solo código y descripción:
 * no lee datos de huéspedes. Los regímenes (ARTICULOSREGIMENES) vienen marcados, con las comidas que incluyen (4.8).
 * @codigo: un artículo exacto (para comprobarlo al guardar); si es NULL, busca @buscar en código o descripción.
 */
CREATE OR ALTER PROCEDURE dbo.sp_gh_articulos
    @buscar NVARCHAR(60), @codigo INT
AS
BEGIN
    SET NOCOUNT ON;

    DECLARE @patron NVARCHAR(70) = N'%' + REPLACE(REPLACE(REPLACE(LTRIM(RTRIM(ISNULL(@buscar, N''))), N'[', N'[[]'), N'%', N'[%]'), N'_', N'[_]') + N'%';

    SELECT TOP (30)
           a.CODARTICULO AS codigo,
           a.DESCRIPCION AS descripcion,
           CAST(CASE WHEN r.CODARTICULO IS NULL THEN 0 ELSE 1 END AS BIT) AS es_regimen,
           CAST(ISNULL(r.DESAYUNO, 0) AS BIT) AS con_desayuno,
           CAST(ISNULL(r.ALMUERZO, 0) AS BIT) AS con_almuerzo,
           CAST(ISNULL(r.CENA, 0) AS BIT) AS con_cena
    FROM [$(ICG_BASE)].dbo.ARTICULOS a
    LEFT JOIN [$(ICG_BASE)].dbo.ARTICULOSREGIMENES r ON r.CODARTICULO = a.CODARTICULO
    WHERE (@codigo IS NOT NULL AND a.CODARTICULO = @codigo)
       -- Sin distinguir mayúsculas ni acentos: la base del ICG sí los distingue ("desayuno" no encontraba "DESAYUNO").
       OR (@codigo IS NULL AND (CAST(a.CODARTICULO AS NVARCHAR(20)) LIKE @patron
           OR a.DESCRIPCION COLLATE Latin1_General_CI_AI LIKE @patron COLLATE Latin1_General_CI_AI))
    ORDER BY CASE WHEN r.CODARTICULO IS NULL THEN 1 ELSE 0 END, a.DESCRIPCION, a.CODARTICULO;
END;
GO
