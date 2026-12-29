/* Permanent Discord identities and the actual one-time reward. Never stores tokens. */
IF OBJECT_ID('dbo.ZendaWeb_VOTESHOP_POINTS', 'U') IS NULL
BEGIN
    RAISERROR('Install Vote Exchange points storage before Discord links.', 16, 1);
    RETURN;
END;

IF OBJECT_ID('dbo.ZendaWeb_DISCORD_LINKS', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_DISCORD_LINKS (
        user_id INT NOT NULL,
        username NVARCHAR(10) COLLATE Latin1_General_CI_AS NOT NULL,
        discord_id VARCHAR(20) NOT NULL,
        discord_username NVARCHAR(64) NOT NULL,
        display_name NVARCHAR(64) NOT NULL,
        avatar_url NVARCHAR(300) NOT NULL DEFAULT '',
        linked_at BIGINT NOT NULL,
        awarded_points INT NOT NULL,
        credit_reference VARCHAR(32) NULL,
        credit_name NVARCHAR(120) NULL,
        CONSTRAINT PK_ZendaWeb_DISCORD_LINKS PRIMARY KEY (user_id),
        CONSTRAINT UQ_ZendaWeb_DISCORD_LINKS_username UNIQUE (username),
        CONSTRAINT UQ_ZendaWeb_DISCORD_LINKS_discord UNIQUE (discord_id),
        CONSTRAINT CK_ZendaWeb_DISCORD_LINKS_account CHECK (user_id > 0),
        CONSTRAINT CK_ZendaWeb_DISCORD_LINKS_identity CHECK (LEN(discord_id) BETWEEN 17 AND 20 AND discord_id NOT LIKE '%[^0-9]%' AND LEFT(discord_id, 1) <> '0'),
        CONSTRAINT CK_ZendaWeb_DISCORD_LINKS_reward CHECK (awarded_points BETWEEN 1 AND 2100000000),
        CONSTRAINT CK_ZendaWeb_DISCORD_LINKS_timestamp CHECK (linked_at > 0)
    );
END;

/* Profile text/avatar may change; account identity, original reward and date cannot. */
IF OBJECT_ID('dbo.TR_WEBENGINE_DISCORD_LINKS_immutable', 'TR') IS NULL
    EXEC(N'CREATE TRIGGER dbo.TR_WEBENGINE_DISCORD_LINKS_immutable
    ON dbo.ZendaWeb_DISCORD_LINKS AFTER UPDATE, DELETE
    AS
    BEGIN
        SET NOCOUNT ON;
        IF EXISTS (
            SELECT 1 FROM deleted d LEFT JOIN inserted i ON i.user_id = d.user_id
            WHERE i.user_id IS NULL
               OR i.username COLLATE Latin1_General_BIN2 <> d.username COLLATE Latin1_General_BIN2
               OR i.discord_id <> d.discord_id
               OR i.linked_at <> d.linked_at
               OR i.awarded_points <> d.awarded_points
        )
        BEGIN
            RAISERROR(''Discord links are permanent and cannot be removed or reassigned.'', 16, 1);
            ROLLBACK TRANSACTION;
            RETURN;
        END;
    END;');
