/* Idempotent, additive migration. Does not change native MU tables or data.
   Website guild recruitment, chat and audit tables.
   Native dbo.Guild and dbo.GuildMember requirements are verified by SetupSchema against the game connection. */
SET XACT_ABORT ON;
IF (OBJECT_ID('dbo.Guild', 'U') IS NOT NULL OR OBJECT_ID('dbo.Guild', 'V') IS NOT NULL)
   AND (OBJECT_ID('dbo.GuildMember', 'U') IS NOT NULL OR OBJECT_ID('dbo.GuildMember', 'V') IS NOT NULL)
BEGIN
    PRINT 'Native dbo.Guild and dbo.GuildMember verified.';
END;
IF OBJECT_ID('dbo.ZendaWeb_GUILD_SETTINGS','U') IS NULL
CREATE TABLE dbo.ZendaWeb_GUILD_SETTINGS (
    GuildId int NOT NULL PRIMARY KEY,
    GuildName varchar(8) NOT NULL,
    MasterName varchar(10) NOT NULL,
    Admission varchar(10) NOT NULL DEFAULT 'open' CHECK (Admission IN ('open','approval','invite')),
    Description nvarchar(1000) NOT NULL DEFAULT N'',
    Bulletin nvarchar(2000) NOT NULL DEFAULT N'',
    UpdatedAt datetime2 NOT NULL DEFAULT SYSUTCDATETIME()
);
IF OBJECT_ID('dbo.ZendaWeb_GUILD_REQUESTS','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_GUILD_REQUESTS (
        Id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY,
        GuildId int NOT NULL,
        GuildName varchar(8) NOT NULL,
        MasterName varchar(10) NOT NULL,
        CharacterName varchar(10) NOT NULL,
        AccountId varchar(10) NOT NULL,
        Kind varchar(10) NOT NULL CHECK (Kind IN ('request','invite')),
        State varchar(10) NOT NULL DEFAULT 'pending' CHECK (State IN ('pending','accepted','rejected','cancelled','expired')),
        Note nvarchar(600) NOT NULL DEFAULT N'',
        CreatedAt datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
        ExpiresAt datetime2 NOT NULL,
        ResolvedAt datetime2 NULL
    );
    CREATE UNIQUE INDEX UX_ZendaWeb_GUILD_PENDING ON dbo.ZendaWeb_GUILD_REQUESTS(GuildId,CharacterName,Kind) WHERE State='pending';
    CREATE INDEX IX_ZendaWeb_GUILD_INBOX ON dbo.ZendaWeb_GUILD_REQUESTS(AccountId,CharacterName,State);
END;
IF OBJECT_ID('dbo.ZendaWeb_GUILD_CHAT','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_GUILD_CHAT (
        Id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY,
        GuildId int NOT NULL,
        CharacterName varchar(10) NOT NULL,
        AccountId varchar(10) NOT NULL,
        Body nvarchar(1000) NOT NULL,
        CreatedAt datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
        DeletedAt datetime2 NULL
    );
    CREATE INDEX IX_ZendaWeb_GUILD_CHAT ON dbo.ZendaWeb_GUILD_CHAT(GuildId,Id DESC);
    CREATE INDEX IX_ZendaWeb_GUILD_CHAT_RATE ON dbo.ZendaWeb_GUILD_CHAT(AccountId,CreatedAt DESC);
END;
IF OBJECT_ID('dbo.ZendaWeb_GUILD_AUDIT','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_GUILD_AUDIT (
        Id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY,
        GuildId int NOT NULL,
        Actor varchar(10) NOT NULL,
        Action varchar(30) NOT NULL,
        Target varchar(10) NOT NULL DEFAULT '',
        CreatedAt datetime2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
    CREATE INDEX IX_ZendaWeb_GUILD_AUDIT ON dbo.ZendaWeb_GUILD_AUDIT(GuildId,Id DESC);
END;

