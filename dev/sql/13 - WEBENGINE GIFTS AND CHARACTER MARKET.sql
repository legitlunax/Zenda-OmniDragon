-- Run deliberately on MuOnline after backup / review. No constructor runs this script.
-- Uses new names to avoid overwriting any older gift-code plugin tables.
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_PADDING ON;
SET ANSI_WARNINGS ON;
SET CONCAT_NULL_YIELDS_NULL ON;
SET ARITHABORT ON;
SET NUMERIC_ROUNDABORT OFF;
IF OBJECT_ID('dbo.ZendaWeb_GIFT_CODES_V2','U') IS NULL
CREATE TABLE dbo.ZendaWeb_GIFT_CODES_V2 (
 id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
 code_hash char(64) NOT NULL UNIQUE,
 title nvarchar(80) NOT NULL,
 rewards nvarchar(max) NOT NULL,
 max_uses int NOT NULL CHECK(max_uses > 0),
 used_count int NOT NULL DEFAULT 0 CHECK(used_count >= 0),
 enabled bit NOT NULL DEFAULT 1,
 starts_at datetime2 NULL,
 expires_at datetime2 NULL,
 created_by varchar(10) NOT NULL,
 created_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME()
);
IF OBJECT_ID('dbo.ZendaWeb_GIFT_REDEMPTIONS_V2','U') IS NULL
CREATE TABLE dbo.ZendaWeb_GIFT_REDEMPTIONS_V2 (
 request_id char(48) NOT NULL PRIMARY KEY,
 code_id int NOT NULL REFERENCES dbo.ZendaWeb_GIFT_CODES_V2(id),
 account_id varchar(10) NOT NULL,
 character_name varchar(10) NULL,
 rewards nvarchar(max) NOT NULL,
 redeemed_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
 CONSTRAINT UQ_ZendaWeb_GIFT_ACCOUNT_V2 UNIQUE(code_id,account_id)
);
IF OBJECT_ID('dbo.ZendaWeb_CHARACTER_MARKET_V2','U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_CHARACTER_MARKET_V2 (
 id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
 request_id char(48) NOT NULL UNIQUE,
 character_name varchar(10) NOT NULL,
 character_index varchar(19) NULL,
 seller varchar(10) NOT NULL,
 buyer varchar(10) NULL,
 price int NOT NULL CHECK(price > 0),
 credit_reference varchar(32) NOT NULL,
 currency_title nvarchar(80) NOT NULL,
 commission_percent int NOT NULL CHECK(commission_percent BETWEEN 0 AND 100),
 seller_amount int NOT NULL CHECK(seller_amount >= 0),
 state varchar(12) NOT NULL DEFAULT 'listed' CHECK(state IN ('listed','cancelled','sold')),
 created_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
 completed_at datetime2 NULL,
 inventory_snapshot varchar(max) NULL,
 inventory_sha256 char(64) NULL,
 snapshot_metadata varchar(max) NULL
);
CREATE UNIQUE INDEX UX_ZendaWeb_MARKET_CHARACTER_V2 ON dbo.ZendaWeb_CHARACTER_MARKET_V2(character_name) WHERE state='listed';
CREATE INDEX IX_ZendaWeb_MARKET_STATE_V2 ON dbo.ZendaWeb_CHARACTER_MARKET_V2(state,id);
END;
IF COL_LENGTH('dbo.ZendaWeb_CHARACTER_MARKET_V2','inventory_snapshot') IS NULL
ALTER TABLE dbo.ZendaWeb_CHARACTER_MARKET_V2 ADD inventory_snapshot varchar(max) NULL;
IF COL_LENGTH('dbo.ZendaWeb_CHARACTER_MARKET_V2','inventory_sha256') IS NULL
ALTER TABLE dbo.ZendaWeb_CHARACTER_MARKET_V2 ADD inventory_sha256 char(64) NULL;
IF COL_LENGTH('dbo.ZendaWeb_CHARACTER_MARKET_V2','snapshot_metadata') IS NULL
ALTER TABLE dbo.ZendaWeb_CHARACTER_MARKET_V2 ADD snapshot_metadata varchar(max) NULL;
