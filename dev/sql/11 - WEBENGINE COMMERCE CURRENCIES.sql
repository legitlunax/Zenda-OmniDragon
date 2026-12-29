/* Configured email owners must fit the transaction log without losing identity. */
IF OBJECT_ID('dbo.ZendaWeb_CREDITS_LOGS', 'U') IS NOT NULL
BEGIN
    DECLARE @logType VARCHAR(20), @logLength INT, @logNullable VARCHAR(10);
    SELECT @logType=t.name, @logLength=c.max_length,
           @logNullable=CASE WHEN c.is_nullable=1 THEN ' NULL' ELSE ' NOT NULL' END
    FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id
    WHERE c.object_id=OBJECT_ID('dbo.ZendaWeb_CREDITS_LOGS')
      AND c.name='log_identifier';
    IF (@logType='varchar' AND @logLength<>-1 AND @logLength<320)
       OR (@logType='nvarchar' AND @logLength<>-1 AND @logLength<640)
        EXEC('ALTER TABLE dbo.ZendaWeb_CREDITS_LOGS ALTER COLUMN log_identifier '+@logType+'(320)'+@logNullable);
END;
