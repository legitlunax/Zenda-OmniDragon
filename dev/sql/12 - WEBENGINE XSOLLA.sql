/*
 * Run in the configured MuOnline database that owns ZendaWeb_VIPSHOP_ORDERS.
 * No database is selected here. Repeatable, additive, and transactional.
 * For a configured WE_PREFIX, use install-xsolla.php to adapt tables/constraints.
 * No payment credentials, checkout tokens, or raw webhook bodies are stored.
 */
SET XACT_ABORT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_PADDING ON;
SET ANSI_WARNINGS ON;
SET CONCAT_NULL_YIELDS_NULL ON;
SET ARITHABORT ON;
SET NUMERIC_ROUNDABORT OFF;

BEGIN TRY
    BEGIN TRANSACTION;

    IF OBJECT_ID(N'dbo.ZendaWeb_VIPSHOP_ORDERS', N'U') IS NULL
        THROW 51000, 'Install the VIP Store orders schema before the Xsolla schema.', 1;

    IF NOT EXISTS (
        SELECT 1 FROM sys.indexes
        WHERE object_id = OBJECT_ID(N'dbo.ZendaWeb_VIPSHOP_ORDERS')
          AND name = N'IX_VIPSHOP_TOKEN' AND is_unique = 1
    )
        THROW 51001, 'The VIP Store order_token unique index is required.', 1;

    IF OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS', N'U') IS NULL
    BEGIN
        CREATE TABLE dbo.ZendaWeb_XSOLLA_ORDERS (
            order_token varchar(64) NOT NULL,
            project_id int NOT NULL,
            sandbox bit NOT NULL,
            webhook_model varchar(10) NOT NULL,
            sku varchar(128) NOT NULL,
            reward_hash char(64) NOT NULL,
            provider_order_id varchar(64) NULL,
            transaction_id varchar(64) NULL,
            checkout_state varchar(20) NOT NULL CONSTRAINT DF_XSOLLA_CHECKOUT DEFAULT ('new'),
            payment_seen bit NOT NULL CONSTRAINT DF_XSOLLA_PAYMENT_SEEN DEFAULT (0),
            items_seen bit NOT NULL CONSTRAINT DF_XSOLLA_ITEMS_SEEN DEFAULT (0),
            fulfilled bit NOT NULL CONSTRAINT DF_XSOLLA_FULFILLED DEFAULT (0),
            canceled bit NOT NULL CONSTRAINT DF_XSOLLA_CANCELED DEFAULT (0),
            review_reason varchar(40) NULL,
            last_request_id varchar(32) NULL,
            created_at datetime2(3) NOT NULL CONSTRAINT DF_XSOLLA_CREATED DEFAULT (SYSUTCDATETIME()),
            updated_at datetime2(3) NOT NULL CONSTRAINT DF_XSOLLA_UPDATED DEFAULT (SYSUTCDATETIME()),
            CONSTRAINT PK_ZendaWeb_XSOLLA_ORDERS PRIMARY KEY (order_token),
            CONSTRAINT FK_XSOLLA_VIPSHOP_ORDER FOREIGN KEY (order_token)
                REFERENCES dbo.ZendaWeb_VIPSHOP_ORDERS (order_token),
            CONSTRAINT CK_XSOLLA_PROJECT CHECK (project_id > 0),
            CONSTRAINT CK_XSOLLA_WEBHOOK_MODEL CHECK (webhook_model IN ('combined', 'separate')),
            CONSTRAINT CK_XSOLLA_SKU CHECK (LEN(sku) > 0),
            CONSTRAINT CK_XSOLLA_REWARD_HASH CHECK (
                LEN(reward_hash) = 64 AND reward_hash COLLATE Latin1_General_BIN2 NOT LIKE '%[^0-9a-f]%'
            ),
            CONSTRAINT CK_XSOLLA_CHECKOUT_STATE CHECK (checkout_state IN ('new', 'creating', 'ready', 'failed', 'uncertain')),
            /* Fulfillment remains permanent after a later cancellation/refund. */
            CONSTRAINT CK_XSOLLA_FULFILLMENT CHECK (
                fulfilled = 0 OR (payment_seen = 1 AND items_seen = 1)
            )
        );
    END;

    /* BEGIN SANDBOX FULFILLMENT UPGRADE */
    /* Change only the known sandbox prohibition; keep both evidence requirements. */
    IF OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS', N'U') IS NULL
        THROW 51002, 'Install the Xsolla orders schema before its sandbox upgrade.', 1;

    DECLARE @xsollaCheckName sysname, @xsollaCheckDefinition nvarchar(max);
    DECLARE @xsollaCheckDisabled bit, @xsollaCheckUntrusted bit, @xsollaCheckReplication bit, @xsollaCheckColumn int;
    IF (SELECT COUNT(*) FROM sys.check_constraints
        WHERE parent_object_id = OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS')
          AND RIGHT(name, LEN(N'CK_XSOLLA_FULFILLMENT')) = N'CK_XSOLLA_FULFILLMENT') <> 1
        THROW 51003, 'The expected Xsolla fulfillment check is missing or ambiguous.', 1;

    SELECT @xsollaCheckName = name, @xsollaCheckDefinition = definition,
           @xsollaCheckDisabled = is_disabled, @xsollaCheckUntrusted = is_not_trusted,
           @xsollaCheckReplication = is_not_for_replication, @xsollaCheckColumn = parent_column_id
    FROM sys.check_constraints
    WHERE parent_object_id = OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS')
      AND RIGHT(name, LEN(N'CK_XSOLLA_FULFILLMENT')) = N'CK_XSOLLA_FULFILLMENT';
    IF @xsollaCheckDisabled <> 0 OR @xsollaCheckUntrusted <> 0 OR @xsollaCheckReplication <> 0 OR @xsollaCheckColumn <> 0
        THROW 51004, 'Review the altered Xsolla fulfillment check before upgrading it.', 1;

    /* Keep Boolean grouping: a differently grouped custom check must not be relaxed. */
    SET @xsollaCheckDefinition = LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
        @xsollaCheckDefinition, N' ', N''), N'[', N''), N']', N''), NCHAR(9), N''), NCHAR(10), N''), NCHAR(13), N''));
    SET @xsollaCheckDefinition = REPLACE(REPLACE(@xsollaCheckDefinition, N'(0)', N'0'), N'(1)', N'1');
    IF @xsollaCheckDefinition IN (
        N'fulfilled=0or(payment_seen=1anditems_seen=1andsandbox=0)',
        N'(fulfilled=0or(payment_seen=1anditems_seen=1andsandbox=0))',
        N'fulfilled=0orpayment_seen=1anditems_seen=1andsandbox=0',
        N'(fulfilled=0orpayment_seen=1anditems_seen=1andsandbox=0)'
    )
    BEGIN
        DECLARE @xsollaCheckSql nvarchar(max);
        SET @xsollaCheckSql = N'ALTER TABLE dbo.ZendaWeb_XSOLLA_ORDERS DROP CONSTRAINT ' + QUOTENAME(@xsollaCheckName) + N';';
        EXEC sys.sp_executesql @xsollaCheckSql;
        SET @xsollaCheckSql = N'ALTER TABLE dbo.ZendaWeb_XSOLLA_ORDERS WITH CHECK ADD CONSTRAINT ' + QUOTENAME(@xsollaCheckName)
            + N' CHECK (fulfilled = 0 OR (payment_seen = 1 AND items_seen = 1));';
        EXEC sys.sp_executesql @xsollaCheckSql;
    END
    ELSE IF @xsollaCheckDefinition NOT IN (
        N'fulfilled=0or(payment_seen=1anditems_seen=1)',
        N'(fulfilled=0or(payment_seen=1anditems_seen=1))',
        N'fulfilled=0orpayment_seen=1anditems_seen=1',
        N'(fulfilled=0orpayment_seen=1anditems_seen=1)'
    )
        THROW 51005, 'Review the custom Xsolla fulfillment predicate before upgrading it.', 1;
    /* END SANDBOX FULFILLMENT UPGRADE */

    IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS') AND name = N'UX_XSOLLA_PROVIDER_ORDER')
        CREATE UNIQUE INDEX UX_XSOLLA_PROVIDER_ORDER
            ON dbo.ZendaWeb_XSOLLA_ORDERS (project_id, sandbox, provider_order_id)
            WHERE provider_order_id IS NOT NULL;

    IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_ORDERS') AND name = N'UX_XSOLLA_TRANSACTION')
        CREATE UNIQUE INDEX UX_XSOLLA_TRANSACTION
            ON dbo.ZendaWeb_XSOLLA_ORDERS (project_id, sandbox, transaction_id)
            WHERE transaction_id IS NOT NULL;

    IF OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_EVENTS', N'U') IS NULL
    BEGIN
        CREATE TABLE dbo.ZendaWeb_XSOLLA_EVENTS (
            event_id bigint IDENTITY(1,1) NOT NULL,
            body_hash char(64) NOT NULL,
            event_type varchar(32) NOT NULL,
            order_token varchar(64) NULL,
            transaction_id varchar(64) NULL,
            request_id varchar(32) NOT NULL,
            outcome varchar(40) NOT NULL,
            created_at datetime2(3) NOT NULL CONSTRAINT DF_XSOLLA_EVENT_CREATED DEFAULT (SYSUTCDATETIME()),
            CONSTRAINT PK_ZendaWeb_XSOLLA_EVENTS PRIMARY KEY (event_id),
            CONSTRAINT UQ_XSOLLA_EVENT_BODY_HASH UNIQUE (body_hash),
            CONSTRAINT FK_XSOLLA_EVENT_ORDER FOREIGN KEY (order_token)
                REFERENCES dbo.ZendaWeb_XSOLLA_ORDERS (order_token),
            CONSTRAINT CK_XSOLLA_EVENT_BODY_HASH CHECK (
                LEN(body_hash) = 64 AND body_hash COLLATE Latin1_General_BIN2 NOT LIKE '%[^0-9a-f]%'
            )
        );
    END;

    IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(N'dbo.ZendaWeb_XSOLLA_EVENTS') AND name = N'IX_XSOLLA_EVENTS_ORDER')
        CREATE INDEX IX_XSOLLA_EVENTS_ORDER ON dbo.ZendaWeb_XSOLLA_EVENTS (order_token, event_id DESC);

    COMMIT TRANSACTION;
END TRY
BEGIN CATCH
    IF XACT_STATE() <> 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;
