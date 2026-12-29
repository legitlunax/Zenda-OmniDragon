-- Additive installation on the configured MuOnline database. No player balances are changed.
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
IF OBJECT_ID('dbo.ZendaWeb_LOTTERIES','U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_LOTTERIES (
 id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
 creation_key char(48) NOT NULL UNIQUE,
 -- Text uses JSON string encoding (ASCII Unicode escapes), decoded by the lottery repository.
 -- This avoids installed ODBC code-page conversion and wide long-data buffer corruption.
 title varchar(1024) NOT NULL, description varchar(max) NOT NULL, admin_message varchar(max) NOT NULL,
 vip_levels varchar(2000) NOT NULL, min_level int NOT NULL CHECK(min_level>=0),
 min_resets int NOT NULL CHECK(min_resets>=0), min_grand_resets int NOT NULL CHECK(min_grand_resets>=0),
 max_participants int NOT NULL CHECK(max_participants BETWEEN 0 AND 100000),
 end_mode varchar(12) NOT NULL CHECK(end_mode IN ('automatic','manual')),
 duration_seconds int NOT NULL CHECK(duration_seconds>=0), ends_at bigint NULL,
 claim_seconds int NOT NULL CHECK(claim_seconds>=0), prizes varchar(max) NOT NULL,
 state varchar(12) NOT NULL CHECK(state IN ('open','ended','deleted')), enabled bit NOT NULL,
 created_at bigint NOT NULL, created_by varchar(10) NOT NULL, ended_at bigint NULL, deleted_at bigint NULL
);
CREATE INDEX IX_ZendaWeb_LOTTERY_DUE ON dbo.ZendaWeb_LOTTERIES(state,end_mode,ends_at);
END;
IF OBJECT_ID('dbo.ZendaWeb_LOTTERY_ENTRIES','U') IS NULL
CREATE TABLE dbo.ZendaWeb_LOTTERY_ENTRIES (
 lottery_id int NOT NULL REFERENCES dbo.ZendaWeb_LOTTERIES(id), account_id varchar(10) NOT NULL,
 character_name varchar(10) NULL, joined_at bigint NOT NULL,
 PRIMARY KEY(lottery_id,account_id)
);
IF OBJECT_ID('dbo.ZendaWeb_LOTTERY_AWARDS','U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_LOTTERY_AWARDS (
 id int IDENTITY(1,1) NOT NULL PRIMARY KEY, lottery_id int NOT NULL,
 account_id varchar(10) NOT NULL, place int NOT NULL CHECK(place>0), prize_label varchar(1024) NOT NULL,
 rewards varchar(max) NOT NULL, admin_message varchar(max) NOT NULL,
 created_at bigint NOT NULL, expires_at bigint NULL, claimed_at bigint NULL, character_name varchar(10) NULL,
 FOREIGN KEY(lottery_id,account_id) REFERENCES dbo.ZendaWeb_LOTTERY_ENTRIES(lottery_id,account_id),
 UNIQUE(lottery_id,account_id), UNIQUE(lottery_id,place)
);
CREATE INDEX IX_ZendaWeb_LOTTERY_ACCOUNT ON dbo.ZendaWeb_LOTTERY_AWARDS(account_id,claimed_at,id);
END;
IF OBJECT_ID('dbo.ZendaWeb_LOTTERY_AUDIT','U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_LOTTERY_AUDIT (
 id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY, lottery_id int NOT NULL REFERENCES dbo.ZendaWeb_LOTTERIES(id),
 actor varchar(10) NOT NULL, event varchar(32) NOT NULL, details varchar(2000) NOT NULL, created_at bigint NOT NULL
);
CREATE INDEX IX_ZendaWeb_LOTTERY_AUDIT ON dbo.ZendaWeb_LOTTERY_AUDIT(lottery_id,id);
END;
