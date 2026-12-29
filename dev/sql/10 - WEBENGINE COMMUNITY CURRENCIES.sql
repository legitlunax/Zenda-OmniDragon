/* Preserve historical amounts/cooldowns while recording each new reward's wallet. */
IF OBJECT_ID('dbo.ZendaWeb_VOTESHOP_VOTE_LOG', 'U') IS NOT NULL
BEGIN
    IF COL_LENGTH('dbo.ZendaWeb_VOTESHOP_VOTE_LOG', 'credit_reference') IS NULL
        ALTER TABLE dbo.ZendaWeb_VOTESHOP_VOTE_LOG ADD credit_reference VARCHAR(32) NULL;
    IF COL_LENGTH('dbo.ZendaWeb_VOTESHOP_VOTE_LOG', 'credit_name') IS NULL
        ALTER TABLE dbo.ZendaWeb_VOTESHOP_VOTE_LOG ADD credit_name NVARCHAR(120) NULL;
END;
IF OBJECT_ID('dbo.ZendaWeb_VOTESHOP_REDEMPTIONS', 'U') IS NOT NULL
BEGIN
    IF COL_LENGTH('dbo.ZendaWeb_VOTESHOP_REDEMPTIONS', 'credit_reference') IS NULL
        ALTER TABLE dbo.ZendaWeb_VOTESHOP_REDEMPTIONS ADD credit_reference VARCHAR(32) NULL;
    IF COL_LENGTH('dbo.ZendaWeb_VOTESHOP_REDEMPTIONS', 'credit_name') IS NULL
        ALTER TABLE dbo.ZendaWeb_VOTESHOP_REDEMPTIONS ADD credit_name NVARCHAR(120) NULL;
END;
IF OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U') IS NOT NULL
BEGIN
    IF COL_LENGTH('dbo.ZendaWeb_SOCIAL_SHARES', 'credit_reference') IS NULL
        ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES ADD credit_reference VARCHAR(32) NULL;
    IF COL_LENGTH('dbo.ZendaWeb_SOCIAL_SHARES', 'credit_name') IS NULL
        ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES ADD credit_name NVARCHAR(120) NULL;
END;
IF OBJECT_ID('dbo.ZendaWeb_DISCORD_LINKS', 'U') IS NOT NULL
BEGIN
    IF COL_LENGTH('dbo.ZendaWeb_DISCORD_LINKS', 'credit_reference') IS NULL
        ALTER TABLE dbo.ZendaWeb_DISCORD_LINKS ADD credit_reference VARCHAR(32) NULL;
    IF COL_LENGTH('dbo.ZendaWeb_DISCORD_LINKS', 'credit_name') IS NULL
        ALTER TABLE dbo.ZendaWeb_DISCORD_LINKS ADD credit_name NVARCHAR(120) NULL;
END;
