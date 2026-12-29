-- Stock reference for the inspected MuOnline97k catalog (Modern_Spanish_CI_AS).
-- Native MEMB_INFO and other native table definitions remain unchanged.
-- Prefer the install panel: choose Kayito, test connections, then select Kayito website account identities.
-- The panel regenerates these eight batches for the selected native catalog and owns their transaction.
-- For a different database name, collation or schema, generate its exact plan with:
-- php install/kayito.php --plan --source YourNativeDatabase
-- This reference targets MuOnline97k explicitly; review before manual application.
-- If applying manually, apply all eight batches in one caller-owned transaction using a tool that supports GO.
-- Kayito WEBENGINE addon plan
-- Database: MuOnline97k; native table definitions remain unchanged.
-- Review before applying. This command did not execute this SQL.

-- webengine-addon-ownership
USE [MuOnline97k];
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF DB_ID(N'MuOnline97k') IS NULL THROW 51097,N'Native game database is unavailable.',1;
DECLARE @Expected TABLE (TableName nvarchar(128),ColumnName nvarchar(128),TypeName nvarchar(128),MaxLength int,Nullable bit,IdentityColumn bit,Computed bit);
INSERT INTO @Expected VALUES (N'AccountCharacter',N'Id',N'varchar',10,0,0,0),
(N'AccountCharacter',N'GameID1',N'varchar',10,1,0,0),
(N'AccountCharacter',N'GameID2',N'varchar',10,1,0,0),
(N'AccountCharacter',N'GameID3',N'varchar',10,1,0,0),
(N'AccountCharacter',N'GameID4',N'varchar',10,1,0,0),
(N'AccountCharacter',N'GameID5',N'varchar',10,1,0,0),
(N'AccountCharacter',N'GameIDC',N'varchar',10,1,0,0),
(N'Character',N'AccountID',N'varchar',10,0,0,0),
(N'Character',N'Name',N'varchar',10,0,0,0),
(N'Character',N'ResetCount',N'int',4,0,0,0),
(N'Character',N'GrandResetCount',N'int',4,0,0,0),
(N'Character',N'cLevel',N'int',4,0,0,0),
(N'Character',N'LevelUpPoint',N'int',4,1,0,0),
(N'Character',N'Class',N'tinyint',1,1,0,0),
(N'Character',N'Experience',N'int',4,1,0,0),
(N'Character',N'Strength',N'int',4,1,0,0),
(N'Character',N'Dexterity',N'int',4,1,0,0),
(N'Character',N'Vitality',N'int',4,1,0,0),
(N'Character',N'Energy',N'int',4,1,0,0),
(N'Character',N'Inventory',N'varbinary',760,1,0,0),
(N'Character',N'MagicList',N'varbinary',180,1,0,0),
(N'Character',N'Money',N'int',4,1,0,0),
(N'Character',N'Life',N'int',4,1,0,0),
(N'Character',N'MaxLife',N'int',4,1,0,0),
(N'Character',N'Mana',N'int',4,1,0,0),
(N'Character',N'MaxMana',N'int',4,1,0,0),
(N'Character',N'BP',N'int',4,1,0,0),
(N'Character',N'MaxBP',N'int',4,1,0,0),
(N'Character',N'MapNumber',N'tinyint',1,1,0,0),
(N'Character',N'MapPosX',N'tinyint',1,1,0,0),
(N'Character',N'MapPosY',N'tinyint',1,1,0,0),
(N'Character',N'MapDir',N'tinyint',1,1,0,0),
(N'Character',N'PkCount',N'int',4,1,0,0),
(N'Character',N'PkLevel',N'int',4,1,0,0),
(N'Character',N'PkTime',N'int',4,1,0,0),
(N'Character',N'CtlCode',N'tinyint',1,1,0,0),
(N'Character',N'Bloc_Expire',N'smalldatetime',4,1,0,0),
(N'Character',N'Quest',N'varbinary',50,1,0,0),
(N'Character',N'FruitPoint',N'int',4,1,0,0),
(N'Character',N'EffectList',N'varbinary',208,1,0,0),
(N'Character',N'FruitAddPoint',N'int',4,0,0,0),
(N'Character',N'FruitSubPoint',N'int',4,0,0,0),
(N'DefaultClassType',N'Class',N'tinyint',1,0,0,0),
(N'DefaultClassType',N'Level',N'int',4,1,0,0),
(N'DefaultClassType',N'LevelUpPoint',N'int',4,1,0,0),
(N'DefaultClassType',N'Strength',N'int',4,1,0,0),
(N'DefaultClassType',N'Dexterity',N'int',4,1,0,0),
(N'DefaultClassType',N'Vitality',N'int',4,1,0,0),
(N'DefaultClassType',N'Energy',N'int',4,1,0,0),
(N'DefaultClassType',N'Inventory',N'varbinary',760,1,0,0),
(N'DefaultClassType',N'MagicList',N'varbinary',180,1,0,0),
(N'DefaultClassType',N'Life',N'int',4,1,0,0),
(N'DefaultClassType',N'MaxLife',N'int',4,1,0,0),
(N'DefaultClassType',N'Mana',N'int',4,1,0,0),
(N'DefaultClassType',N'MaxMana',N'int',4,1,0,0),
(N'DefaultClassType',N'MapNumber',N'tinyint',1,1,0,0),
(N'DefaultClassType',N'MapPosX',N'tinyint',1,1,0,0),
(N'DefaultClassType',N'MapPosY',N'tinyint',1,1,0,0),
(N'DefaultClassType',N'Quest',N'varbinary',50,1,0,0),
(N'DefaultClassType',N'EffectList',N'varbinary',208,1,0,0),
(N'ExtWarehouse',N'AccountID',N'varchar',10,0,0,0),
(N'ExtWarehouse',N'Number',N'int',4,1,0,0),
(N'ExtWarehouse',N'Items',N'varbinary',1920,1,0,0),
(N'ExtWarehouse',N'Money',N'int',4,1,0,0),
(N'GameServerInfo',N'Number',N'int',4,0,0,0),
(N'GameServerInfo',N'ItemCount',N'int',4,0,0,0),
(N'GoldenArcherCoin',N'AccountID',N'varchar',10,0,0,0),
(N'GoldenArcherCoin',N'Renas',N'int',4,0,0,0),
(N'GoldenArcherCoin',N'Stones',N'int',4,0,0,0),
(N'GoldenArcherCoin',N'LuckyNumber',N'char',12,1,0,0),
(N'GoldenArcherLuckyNumbers',N'AccountID',N'varchar',10,0,0,0),
(N'GoldenArcherLuckyNumbers',N'LuckyNumber',N'char',12,1,0,0),
(N'Guild',N'Number',N'int',4,0,1,0),
(N'Guild',N'G_Name',N'varchar',8,0,0,0),
(N'Guild',N'G_Mark',N'varbinary',32,1,0,0),
(N'Guild',N'G_Score',N'int',4,0,0,0),
(N'Guild',N'G_Master',N'varchar',10,1,0,0),
(N'Guild',N'G_Notice',N'varchar',60,1,0,0),
(N'GuildMember',N'Name',N'varchar',10,0,0,0),
(N'GuildMember',N'G_Name',N'varchar',8,0,0,0),
(N'GuildMember',N'G_Status',N'tinyint',1,0,0,0),
(N'MEMB_INFO',N'memb___id',N'varchar',10,0,0,0),
(N'MEMB_INFO',N'memb__pwd',N'varchar',10,0,0,0),
(N'MEMB_INFO',N'memb_name',N'varchar',10,0,0,0),
(N'MEMB_INFO',N'mail_addr',N'varchar',50,1,0,0),
(N'MEMB_INFO',N'sno__numb',N'char',18,0,0,0),
(N'MEMB_INFO',N'AccountLevel',N'int',4,0,0,0),
(N'MEMB_INFO',N'AccountExpireDate',N'smalldatetime',4,0,0,0),
(N'MEMB_INFO',N'bloc_code',N'char',1,0,0,0),
(N'MEMB_INFO',N'Bloc_Expire',N'smalldatetime',4,0,0,0),
(N'MEMB_STAT',N'memb___id',N'varchar',10,0,0,0),
(N'MEMB_STAT',N'ConnectStat',N'tinyint',1,1,0,0),
(N'MEMB_STAT',N'ServerName',N'varchar',50,1,0,0),
(N'MEMB_STAT',N'IP',N'varchar',15,1,0,0),
(N'MEMB_STAT',N'ConnectTM',N'smalldatetime',4,1,0,0),
(N'MEMB_STAT',N'DisConnectTM',N'smalldatetime',4,1,0,0),
(N'MEMB_STAT',N'OnlineHours',N'int',4,1,0,0),
(N'OptionData',N'Name',N'varchar',10,0,0,0),
(N'OptionData',N'SkillKey',N'binary',10,1,0,0),
(N'OptionData',N'GameOption',N'tinyint',1,1,0,0),
(N'OptionData',N'Qkey',N'tinyint',1,1,0,0),
(N'OptionData',N'Wkey',N'tinyint',1,1,0,0),
(N'OptionData',N'Ekey',N'tinyint',1,1,0,0),
(N'OptionData',N'ChatWindow',N'tinyint',1,1,0,0),
(N'RankingBloodCastle',N'Name',N'varchar',10,0,0,0),
(N'RankingBloodCastle',N'Score',N'int',4,1,0,0),
(N'RankingDevilSquare',N'Name',N'varchar',10,0,0,0),
(N'RankingDevilSquare',N'Score',N'int',4,1,0,0),
(N'ResetInfo',N'Name',N'varchar',10,0,0,0),
(N'ResetInfo',N'ResetDay',N'int',4,0,0,0),
(N'ResetInfo',N'ResetDayDate',N'smalldatetime',4,1,0,0),
(N'ResetInfo',N'ResetWek',N'int',4,0,0,0),
(N'ResetInfo',N'ResetWekDate',N'smalldatetime',4,1,0,0),
(N'ResetInfo',N'ResetMon',N'int',4,0,0,0),
(N'ResetInfo',N'ResetMonDate',N'smalldatetime',4,1,0,0),
(N'ResetInfo',N'GrandResetDay',N'int',4,0,0,0),
(N'ResetInfo',N'GrandResetDayDate',N'smalldatetime',4,1,0,0),
(N'ResetInfo',N'GrandResetWek',N'int',4,0,0,0),
(N'ResetInfo',N'GrandResetWekDate',N'smalldatetime',4,1,0,0),
(N'ResetInfo',N'GrandResetMon',N'int',4,0,0,0),
(N'ResetInfo',N'GrandResetMonDate',N'smalldatetime',4,1,0,0),
(N'warehouse',N'AccountID',N'varchar',10,0,0,0),
(N'warehouse',N'Items',N'varbinary',1200,1,0,0),
(N'warehouse',N'Money',N'int',4,1,0,0),
(N'warehouse',N'pw',N'smallint',2,1,0,0);
IF EXISTS (SELECT 1 FROM @Expected e LEFT JOIN [MuOnline97k].sys.schemas s ON s.name=N'dbo' LEFT JOIN [MuOnline97k].sys.tables t ON t.schema_id=s.schema_id AND t.name=e.TableName LEFT JOIN [MuOnline97k].sys.columns c ON c.object_id=t.object_id AND c.name=e.ColumnName LEFT JOIN [MuOnline97k].sys.types ty ON ty.user_type_id=c.user_type_id WHERE c.object_id IS NULL OR ty.name<>e.TypeName OR c.max_length<>e.MaxLength OR c.is_nullable<>e.Nullable OR c.is_identity<>e.IdentityColumn OR c.is_computed<>e.Computed) THROW 51097,N'Native schema changed; regenerate and review the website plan.',1;
IF EXISTS (SELECT 1 FROM [MuOnline97k].sys.tables t JOIN [MuOnline97k].sys.schemas s ON s.schema_id=t.schema_id JOIN [MuOnline97k].sys.columns c ON c.object_id=t.object_id WHERE s.name=N'dbo' AND t.name NOT LIKE N'WEBENGINE[_]%' AND t.name NOT LIKE N'ZendaWeb[_]%' AND NOT EXISTS (SELECT 1 FROM @Expected e WHERE e.TableName=t.name AND e.ColumnName=c.name)) THROW 51097,N'Native schema has unreviewed columns or tables.',1;
DECLARE @AccountDefaults TABLE (ColumnName nvarchar(128),DefaultDefinition nvarchar(512),CollationName nvarchar(128)); INSERT INTO @AccountDefaults VALUES (N'memb___id',N'',N'Modern_Spanish_CI_AS'),(N'memb__pwd',N'',N'Modern_Spanish_CI_AS'),(N'memb_name',N'',N'Modern_Spanish_CI_AS'),(N'mail_addr',N'',N'Modern_Spanish_CI_AS'),(N'sno__numb',N'',N'Modern_Spanish_CI_AS'),(N'AccountLevel',N'((0))',N''),(N'AccountExpireDate',N'(getdate())',N''),(N'bloc_code',N'',N'Modern_Spanish_CI_AS'),(N'Bloc_Expire',N'(getdate())',N'');
IF EXISTS (SELECT 1 FROM @AccountDefaults e JOIN [MuOnline97k].sys.schemas s ON s.name=N'dbo' JOIN [MuOnline97k].sys.tables t ON t.schema_id=s.schema_id AND t.name=N'MEMB_INFO' JOIN [MuOnline97k].sys.columns c ON c.object_id=t.object_id AND c.name=e.ColumnName LEFT JOIN [MuOnline97k].sys.default_constraints d ON d.object_id=c.default_object_id WHERE ISNULL(d.definition,N'')<>e.DefaultDefinition OR ISNULL(c.collation_name,N'')<>e.CollationName) THROW 51097,N'Native account defaults or collation changed; regenerate the plan.',1;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL
BEGIN
CREATE TABLE dbo.[ZendaWeb_KAYITO_SETTINGS] ([id] tinyint NOT NULL CONSTRAINT [PK_ZendaWeb_KAYITO_SETTINGS] PRIMARY KEY CHECK ([id]=1),[OwnerTag] varchar(32) NOT NULL,[Format] int NOT NULL,[source_database] nvarchar(128) NOT NULL,[SchemaHash] char(64) NOT NULL);
INSERT INTO dbo.[ZendaWeb_KAYITO_SETTINGS] ([id],[OwnerTag],[Format],[source_database],[SchemaHash]) VALUES (1,N'webengine-kayito-v1',1,N'MuOnline97k',N'04d538f3a567a4618275a61176c4dbd6029dd1ac61cc40720e28e3d21d1f458c');
END;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
GO

-- website-account-identities
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNT_IDS') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNT_IDS',N'U') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNT_IDS',N'U') IS NULL
CREATE TABLE dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] ([MemberID] int IDENTITY(1,1) NOT NULL CONSTRAINT [PK_ZendaWeb_KAYITO_ACCOUNT_IDS] PRIMARY KEY,[AccountID] varchar(10) COLLATE Modern_Spanish_CI_AS NOT NULL CONSTRAINT [UQ_ZendaWeb_KAYITO_ACCOUNT_IDS] UNIQUE);
DECLARE @IdentityObject int=OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNT_IDS',N'U');
IF (SELECT COUNT(*) FROM sys.columns WHERE object_id=@IdentityObject)<>2 OR NOT EXISTS(SELECT 1 FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=@IdentityObject AND c.name=N'MemberID' AND t.name=N'int' AND c.is_identity=1 AND c.is_nullable=0 AND c.is_computed=0) OR NOT EXISTS(SELECT 1 FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=@IdentityObject AND c.name=N'AccountID' AND t.name=N'varchar' AND c.max_length=10 AND c.is_nullable=0 AND c.is_identity=0 AND c.is_computed=0 AND c.collation_name=N'Modern_Spanish_CI_AS') THROW 51097,N'Website identity storage differs from the reviewed layout.',1;
IF NOT EXISTS(SELECT 1 FROM sys.indexes i JOIN sys.index_columns k ON k.object_id=i.object_id AND k.index_id=i.index_id AND k.key_ordinal=1 JOIN sys.columns c ON c.object_id=k.object_id AND c.column_id=k.column_id WHERE i.object_id=@IdentityObject AND i.is_primary_key=1 AND i.is_disabled=0 AND c.name=N'MemberID' AND (SELECT COUNT(*) FROM sys.index_columns x WHERE x.object_id=i.object_id AND x.index_id=i.index_id AND x.key_ordinal>0)=1) OR NOT EXISTS(SELECT 1 FROM sys.indexes i JOIN sys.index_columns k ON k.object_id=i.object_id AND k.index_id=i.index_id AND k.key_ordinal=1 JOIN sys.columns c ON c.object_id=k.object_id AND c.column_id=k.column_id WHERE i.object_id=@IdentityObject AND i.is_unique=1 AND i.is_disabled=0 AND i.ignore_dup_key=0 AND i.filter_definition IS NULL AND c.name=N'AccountID' AND (SELECT COUNT(*) FROM sys.index_columns x WHERE x.object_id=i.object_id AND x.index_id=i.index_id AND x.key_ordinal>0)=1) THROW 51097,N'Website identity keys differ from the reviewed layout.',1;
GO

-- webengine-account-view
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS',N'V') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
EXEC(N'CREATE OR ALTER VIEW dbo.[ZendaWeb_KAYITO_ACCOUNTS] AS SELECT n.[memb___id],n.[memb__pwd],n.[memb_name],n.[mail_addr],n.[sno__numb],n.[AccountLevel],n.[AccountExpireDate],n.[bloc_code],n.[Bloc_Expire],w.[MemberID] AS [memb_guid] FROM [MuOnline97k].[dbo].[MEMB_INFO] n LEFT JOIN dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] w ON w.[AccountID]=n.[memb___id];');
GO

-- ensure-account-identity
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT',N'P') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
EXEC(N'CREATE OR ALTER PROCEDURE dbo.[ZendaWeb_KAYITO_ENSURE_ACCOUNT] @AccountID varchar(10)
AS
BEGIN
SET NOCOUNT ON;
DECLARE @OwnTransaction bit=0,@Canonical varchar(10),@MemberID int;
IF @@TRANCOUNT=0 BEGIN BEGIN TRANSACTION; SET @OwnTransaction=1; END;
BEGIN TRY
DECLARE @Accounts TABLE (AccountID varchar(10));
INSERT INTO @Accounts SELECT TOP 2 [memb___id] FROM [MuOnline97k].[dbo].[MEMB_INFO] WITH (UPDLOCK,HOLDLOCK) WHERE [memb___id]=@AccountID;
IF (SELECT COUNT(*) FROM @Accounts)<>1 THROW 51097,N''Native account is missing or ambiguous.'',1;
SELECT @Canonical=AccountID FROM @Accounts;
IF NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] WITH (UPDLOCK,HOLDLOCK) WHERE [AccountID]=@Canonical) INSERT INTO dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] ([AccountID]) VALUES (@Canonical);
SELECT @MemberID=[MemberID] FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] WHERE [AccountID]=@Canonical;
IF @OwnTransaction=1 COMMIT TRANSACTION;
SELECT @MemberID AS [memb_guid];
END TRY
BEGIN CATCH
IF @OwnTransaction=1 AND XACT_STATE()<>0 ROLLBACK TRANSACTION;
THROW;
END CATCH;
END;');
GO

-- account-insert-trigger
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_INSERT') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_INSERT',N'TR') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
EXEC(N'CREATE OR ALTER TRIGGER dbo.[ZendaWeb_KAYITO_ACCOUNTS_INSERT] ON dbo.[ZendaWeb_KAYITO_ACCOUNTS] INSTEAD OF INSERT AS
BEGIN
SET NOCOUNT ON;
IF NOT EXISTS(SELECT 1 FROM inserted) RETURN;
IF EXISTS (SELECT [memb___id] FROM inserted GROUP BY [memb___id] HAVING COUNT(*)<>1) THROW 51097,N''Duplicate account names are not accepted.'',1;
IF EXISTS(SELECT 1 FROM inserted WHERE [memb_guid] IS NOT NULL) THROW 51097,N''Website account identity cannot be supplied.'',1;
IF EXISTS(SELECT 1 FROM inserted i JOIN [MuOnline97k].[dbo].[MEMB_INFO] n WITH (UPDLOCK,HOLDLOCK) ON n.[memb___id]=i.[memb___id]) THROW 51097,N''Native account already exists.'',1;
INSERT INTO [MuOnline97k].[dbo].[MEMB_INFO] ([memb___id],[memb__pwd],[memb_name],[mail_addr],[sno__numb],[AccountLevel],[AccountExpireDate],[bloc_code],[Bloc_Expire]) SELECT i.[memb___id],i.[memb__pwd],i.[memb_name],i.[mail_addr],i.[sno__numb],COALESCE(i.[AccountLevel],((0))),COALESCE(i.[AccountExpireDate],(getdate())),i.[bloc_code],COALESCE(i.[Bloc_Expire],(getdate())) FROM inserted i;
INSERT INTO dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] ([AccountID]) SELECT n.[memb___id] FROM [MuOnline97k].[dbo].[MEMB_INFO] n WITH (UPDLOCK,HOLDLOCK) JOIN inserted i ON i.[memb___id]=n.[memb___id] WHERE NOT EXISTS(SELECT 1 FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] w WITH (UPDLOCK,HOLDLOCK) WHERE w.[AccountID]=n.[memb___id]);
END;');
GO

-- account-update-trigger
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_UPDATE') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_UPDATE',N'TR') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
EXEC(N'CREATE OR ALTER TRIGGER dbo.[ZendaWeb_KAYITO_ACCOUNTS_UPDATE] ON dbo.[ZendaWeb_KAYITO_ACCOUNTS] INSTEAD OF UPDATE AS
BEGIN
SET NOCOUNT ON;
IF NOT EXISTS(SELECT 1 FROM inserted) RETURN;
IF UPDATE([memb___id]) OR UPDATE([memb_guid]) THROW 51097,N''Account username and website identity are immutable.'',1;
IF EXISTS (SELECT [memb___id] FROM inserted GROUP BY [memb___id] HAVING COUNT(*)<>1) THROW 51097,N''Duplicate account names are not accepted.'',1;
IF EXISTS(SELECT 1 FROM inserted i WHERE (SELECT COUNT(*) FROM [MuOnline97k].[dbo].[MEMB_INFO] n WITH (UPDLOCK,HOLDLOCK) WHERE n.[memb___id]=i.[memb___id])<>1) THROW 51097,N''Native account is missing or ambiguous.'',1;
IF UPDATE([memb__pwd]) UPDATE n SET [memb__pwd]=i.[memb__pwd] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([memb_name]) UPDATE n SET [memb_name]=i.[memb_name] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([mail_addr]) UPDATE n SET [mail_addr]=i.[mail_addr] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([sno__numb]) UPDATE n SET [sno__numb]=i.[sno__numb] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([AccountLevel]) UPDATE n SET [AccountLevel]=i.[AccountLevel] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([AccountExpireDate]) UPDATE n SET [AccountExpireDate]=i.[AccountExpireDate] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([bloc_code]) UPDATE n SET [bloc_code]=i.[bloc_code] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
IF UPDATE([Bloc_Expire]) UPDATE n SET [Bloc_Expire]=i.[Bloc_Expire] FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN inserted i ON i.[memb___id]=n.[memb___id];
END;');
GO

-- account-delete-trigger
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_DELETE') IS NOT NULL AND OBJECT_ID(N'dbo.ZendaWeb_KAYITO_ACCOUNTS_DELETE',N'TR') IS NULL THROW 51097,N'An unexpected website object occupies a planned name.',1;
EXEC(N'CREATE OR ALTER TRIGGER dbo.[ZendaWeb_KAYITO_ACCOUNTS_DELETE] ON dbo.[ZendaWeb_KAYITO_ACCOUNTS] INSTEAD OF DELETE AS
BEGIN
SET NOCOUNT ON;
IF NOT EXISTS(SELECT 1 FROM deleted) RETURN;
IF EXISTS(SELECT 1 FROM deleted d WHERE (SELECT COUNT(*) FROM [MuOnline97k].[dbo].[MEMB_INFO] n WITH (UPDLOCK,HOLDLOCK) WHERE n.[memb___id]=d.[memb___id])<>1) THROW 51097,N''Native account is missing or ambiguous.'',1;
DELETE n FROM [MuOnline97k].[dbo].[MEMB_INFO] n JOIN deleted d ON d.[memb___id]=n.[memb___id];
DELETE w FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] w JOIN deleted d ON d.[memb___id]=w.[AccountID];
END;');
GO

-- complete-schema-marker
USE [MuOnline97k];
IF OBJECT_ID(N'dbo.ZendaWeb_KAYITO_SETTINGS',N'U') IS NULL THROW 51097,N'Website database is not owned by this Kayito setup.',1;
IF (SELECT COUNT(*) FROM dbo.[ZendaWeb_KAYITO_SETTINGS])<>1 OR NOT EXISTS (SELECT 1 FROM dbo.[ZendaWeb_KAYITO_SETTINGS] WHERE [id]=1 AND [OwnerTag]=N'webengine-kayito-v1' AND [Format]=1 AND [source_database]=N'MuOnline97k') THROW 51097,N'Website database ownership or native source does not match.',1;
SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;
UPDATE dbo.[ZendaWeb_KAYITO_SETTINGS] SET [SchemaHash]=N'04d538f3a567a4618275a61176c4dbd6029dd1ac61cc40720e28e3d21d1f458c' WHERE [id]=1;
GO
