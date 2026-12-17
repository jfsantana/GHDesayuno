/*
 * Aviso inmediato de cambios (V0.1 S2, Jesús 2026-12-17: opción "cola").
 * Crea en la base del ICG la tabla GH_DESAYUNOS_COLA y un disparador sobre HRESERVASCAB que anota ahí
 * cada reserva cuyo MODIFICADO cambia. El sistema la vacía cada 10 segundos (sp_gh_cola_tomar).
 *
 * Por qué la cola vive en la base del ICG y no en la puente: el disparador corre con la cuenta de quien
 * guarda en el ICG. Escribiendo en una tabla de la misma base y del mismo dueño (dbo) no necesita ningún
 * permiso, así que nunca puede fallar por permisos ni frenar un guardado del ICG. No llama a la red.
 *
 *   sqlcmd -S <instancia> -E -v ICG_BASE=GESTION_RECREO -i 04_cola.sql
 *
 * Se puede correr más de una vez. En producción necesita la autorización del cliente (modifica el ICG).
 * Para deshacerlo: 97_retirar_cola.sql.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;
USE [$(ICG_BASE)];
GO

IF OBJECT_ID(N'dbo.GH_DESAYUNOS_COLA', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.GH_DESAYUNOS_COLA (
        ID BIGINT IDENTITY(1, 1) NOT NULL CONSTRAINT PK_GH_DESAYUNOS_COLA PRIMARY KEY,
        IDHOTEL INT NOT NULL,
        SERIE NVARCHAR(4) NOT NULL,
        IDRESERVA INT NOT NULL,
        CREADO DATETIME NOT NULL CONSTRAINT DF_GH_DESAYUNOS_COLA_CREADO DEFAULT (GETDATE())
    );
    CREATE INDEX IX_GH_DESAYUNOS_COLA_RESERVA ON dbo.GH_DESAYUNOS_COLA (IDHOTEL, SERIE, IDRESERVA);
END;
GO

/*
 * Solo cuando cambia MODIFICADO: el ICG lo actualiza (con sus propios disparadores) ante cualquier cambio
 * de la reserva, sus habitaciones, noches, cargos u ocupantes. Una reserva que ya está en la cola no se repite.
 * COLLATE DATABASE_DEFAULT: la columna SERIE del ICG puede tener otra intercalación que la base.
 */
CREATE OR ALTER TRIGGER dbo.GH_DESAYUNOS_AVISO ON dbo.HRESERVASCAB
AFTER INSERT, UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    IF NOT UPDATE(MODIFICADO)
        RETURN;

    INSERT INTO dbo.GH_DESAYUNOS_COLA (IDHOTEL, SERIE, IDRESERVA)
    SELECT DISTINCT i.IDHOTEL, i.SERIE COLLATE DATABASE_DEFAULT, i.IDRESERVA
    FROM inserted i
    WHERE NOT EXISTS (SELECT 1 FROM dbo.GH_DESAYUNOS_COLA q
                      WHERE q.IDHOTEL = i.IDHOTEL AND q.SERIE = i.SERIE COLLATE DATABASE_DEFAULT AND q.IDRESERVA = i.IDRESERVA);
END;
GO

-- Si la firma de 02_firma.sql ya está instalada, le da acceso a la cola (02 también lo hace si se corre después).
IF USER_ID(N'gh_desayunos_firma') IS NOT NULL
    GRANT SELECT, DELETE ON dbo.GH_DESAYUNOS_COLA TO gh_desayunos_firma;
GO

PRINT N'Cola y disparador del aviso inmediato instalados.';
GO
