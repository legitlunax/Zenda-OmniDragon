-- Run in the database containing ZendaWeb_VOTESHOP_POINTS.
-- Creates or upgrades the social claim history; balances and previous claims are preserved.
IF OBJECT_ID('dbo.ZendaWeb_VOTESHOP_POINTS', 'U') IS NULL
    THROW 50001, 'Install Vote Exchange before social sharing rewards.', 1;

IF OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_SOCIAL_SHARES (
        id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        user_id INT NOT NULL,
        username NVARCHAR(10) NOT NULL,
        campaign_id VARCHAR(64) NOT NULL,
        platform VARCHAR(16) NOT NULL,
        points INT NOT NULL,
        credit_reference VARCHAR(32) NULL,
        credit_name NVARCHAR(120) NULL,
        claimed_at BIGINT NOT NULL,
        CONSTRAINT CK_ZendaWeb_SOCIAL_SHARES_points CHECK (points >= 1 AND points <= 2100000000),
        CONSTRAINT CK_ZendaWeb_SOCIAL_SHARES_platform CHECK (platform IN ('facebook','x','instagram','whatsapp','tiktok','telegram','reddit'))
    );
    CREATE INDEX IX_ZendaWeb_SOCIAL_SHARES_account_platform ON dbo.ZendaWeb_SOCIAL_SHARES (user_id, platform, claimed_at DESC);
END;

-- The original schema had an automatically named column CHECK (points = 2).
-- Remove only that exact rule, including SQL Server's surrounding formatting.
-- Other constraints, claim timestamps and previously awarded amounts remain intact.
DECLARE @legacyConstraint SYSNAME;
DECLARE @dropLegacyCheck NVARCHAR(512);
DECLARE legacySocialPointChecks CURSOR LOCAL FAST_FORWARD FOR
    SELECT checks.name
    FROM sys.check_constraints AS checks
    WHERE checks.parent_object_id = OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U')
      AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
          checks.definition, '[', ''), ']', ''), '(', ''), ')', ''), ' ', ''),
          CHAR(9), ''), CHAR(10), ''), CHAR(13), '')) = 'points=2';
OPEN legacySocialPointChecks;
FETCH NEXT FROM legacySocialPointChecks INTO @legacyConstraint;
WHILE @@FETCH_STATUS = 0
BEGIN
    SET @dropLegacyCheck = N'ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES DROP CONSTRAINT ' + QUOTENAME(@legacyConstraint);
    EXEC (@dropLegacyCheck);
    FETCH NEXT FROM legacySocialPointChecks INTO @legacyConstraint;
END;
CLOSE legacySocialPointChecks;
DEALLOCATE legacySocialPointChecks;

IF NOT EXISTS (
    SELECT 1 FROM sys.check_constraints
    WHERE parent_object_id = OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U')
      AND name = 'CK_ZendaWeb_SOCIAL_SHARES_points'
)
    ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES WITH CHECK
        ADD CONSTRAINT CK_ZendaWeb_SOCIAL_SHARES_points CHECK (points >= 1 AND points <= 2100000000);

-- Expand only the original six-platform allowlist. Keep retired platforms valid
-- in historical rows; PHP rejects new claims for retired sharing destinations.
DECLARE @platformConstraint SYSNAME;
DECLARE @dropPlatformCheck NVARCHAR(512);
DECLARE legacySocialPlatformChecks CURSOR LOCAL FAST_FORWARD FOR
    SELECT checks.name
    FROM sys.check_constraints AS checks
    CROSS APPLY (SELECT LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
        checks.definition, '[', ''), ']', ''), '(', ''), ')', ''), ' ', ''),
        CHAR(9), ''), CHAR(10), ''), CHAR(13), '')) AS normalized) AS syntax
    CROSS APPLY (SELECT REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
        syntax.normalized, '''facebook''', ''), '''x''', ''), '''instagram''', ''),
        '''whatsapp''', ''), '''tiktok''', ''), '''telegram''', '') AS remainder) AS values_removed
    WHERE checks.parent_object_id = OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U')
      AND CHARINDEX('''reddit''', syntax.normalized) = 0
      AND CHARINDEX('''facebook''', syntax.normalized) > 0
      AND CHARINDEX('''x''', syntax.normalized) > 0
      AND CHARINDEX('''instagram''', syntax.normalized) > 0
      AND CHARINDEX('''whatsapp''', syntax.normalized) > 0
      AND CHARINDEX('''tiktok''', syntax.normalized) > 0
      AND CHARINDEX('''telegram''', syntax.normalized) > 0
      AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(values_removed.remainder,
          'platform', ''), 'in', ''), 'or', ''), '=', ''), ',', '') = '';
OPEN legacySocialPlatformChecks;
FETCH NEXT FROM legacySocialPlatformChecks INTO @platformConstraint;
WHILE @@FETCH_STATUS = 0
BEGIN
    SET @dropPlatformCheck = N'ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES DROP CONSTRAINT ' + QUOTENAME(@platformConstraint);
    EXEC (@dropPlatformCheck);
    FETCH NEXT FROM legacySocialPlatformChecks INTO @platformConstraint;
END;
CLOSE legacySocialPlatformChecks;
DEALLOCATE legacySocialPlatformChecks;

IF NOT EXISTS (
    SELECT 1 FROM sys.check_constraints
    WHERE parent_object_id = OBJECT_ID('dbo.ZendaWeb_SOCIAL_SHARES', 'U')
      AND name = 'CK_ZendaWeb_SOCIAL_SHARES_platform'
)
    ALTER TABLE dbo.ZendaWeb_SOCIAL_SHARES WITH CHECK ADD CONSTRAINT CK_ZendaWeb_SOCIAL_SHARES_platform
        CHECK (platform IN ('facebook','x','instagram','whatsapp','tiktok','telegram','reddit'));
