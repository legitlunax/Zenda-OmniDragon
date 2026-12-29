-- Additive installation on the configured database.
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;

IF OBJECT_ID('dbo.ZendaWeb_BATTLEPASS_ACCOUNTS', 'U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_BATTLEPASS_ACCOUNTS (
    id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
    season_id int NOT NULL,
    account_id varchar(20) NOT NULL,
    bp_xp bigint NOT NULL DEFAULT 0 CHECK(bp_xp >= 0),
    elite_unlocked bit NOT NULL DEFAULT 0,
    elite_unlocked_at datetime2 NULL,
    elite_unlock_mode varchar(32) NULL,
    elite_price_paid bigint NOT NULL DEFAULT 0,
    elite_currency_code varchar(32) NULL,
    created_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
    updated_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT UQ_WEBENGINE_BP_SEASON_ACC UNIQUE (season_id, account_id)
);
END;

IF OBJECT_ID('dbo.ZendaWeb_BATTLEPASS_TIERS', 'U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_BATTLEPASS_TIERS (
    id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
    season_id int NOT NULL,
    account_id varchar(20) NOT NULL,
    tier int NOT NULL CHECK(tier >= 1 AND tier <= 100),
    track varchar(16) NOT NULL CHECK(track IN ('free', 'elite')),
    reward_type varchar(16) NOT NULL CHECK(reward_type IN ('item', 'coins', 'zen')),
    reward_title nvarchar(150) NOT NULL,
    delivered_vault_id int NULL,
    delivered_serials nvarchar(max) NULL,
    idempotency_key varchar(64) NOT NULL UNIQUE,
    claimed_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT UQ_WEBENGINE_BP_CLAIM_SLOT UNIQUE (season_id, account_id, tier, track)
);
END;

IF OBJECT_ID('dbo.ZendaWeb_BATTLEPASS_LOGS', 'U') IS NULL
BEGIN
CREATE TABLE dbo.ZendaWeb_BATTLEPASS_LOGS (
    id int IDENTITY(1,1) NOT NULL PRIMARY KEY,
    season_id int NOT NULL,
    account_id varchar(20) NOT NULL,
    character_name varchar(20) NULL,
    action_type varchar(32) NOT NULL,
    source_key varchar(32) NULL,
    resource_label nvarchar(120) NOT NULL,
    units_sacrificed bigint NOT NULL DEFAULT 0,
    bpxp_delta int NOT NULL DEFAULT 0,
    bpxp_after bigint NOT NULL DEFAULT 0,
    level_after int NOT NULL DEFAULT 1,
    idempotency_key varchar(64) NOT NULL UNIQUE,
    actor_ip varchar(45) NULL,
    created_at datetime2 NOT NULL DEFAULT SYSUTCDATETIME()
);
END;

