<?php
declare(strict_types=1);

namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/**
 * Manages the BattlePass relational schema:
 *  - WEBENGINE_BATTLEPASS_ACCOUNTS (Season account XP, level, and Elite Pass status)
 *  - WEBENGINE_BATTLEPASS_TIERS    (Claimed Free & Elite tier rewards with idempotency keys)
 *  - WEBENGINE_BATTLEPASS_LOGS     (Immutable sacrifice, unlock, and claim audit ledger)
 */
final class BattlePassSchema
{
    public const TABLE_ACCOUNTS = 'WEBENGINE_BATTLEPASS_ACCOUNTS';
    public const TABLE_TIERS = 'WEBENGINE_BATTLEPASS_TIERS';
    public const TABLE_LOGS = 'WEBENGINE_BATTLEPASS_LOGS';

    public static function ensureReady(SqlConnectionInterface $db, string $schema = 'dbo'): void
    {
        Sql::identifier($schema);
        $exists = $db->fetchOne(
            "SELECT OBJECT_ID(:obj, 'U') AS object_id",
            ['obj' => $schema . '.' . self::TABLE_ACCOUNTS]
        );
        if (!empty($exists['object_id'])) {
            return;
        }
        $q = '[' . $schema . ']';
        $ddl = self::ddl($schema, $q);
        $db->execute($ddl);
    }

    public static function ddl(string $schema = 'dbo', string $q = '[dbo]'): string
    {
        return <<<SQL
IF OBJECT_ID(N'{$schema}.WEBENGINE_BATTLEPASS_ACCOUNTS', N'U') IS NULL
CREATE TABLE {$q}.WEBENGINE_BATTLEPASS_ACCOUNTS (
    id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_WEBENGINE_BP_ACCOUNTS PRIMARY KEY,
    season_id INT NOT NULL,
    account_id VARCHAR(20) NOT NULL,
    bp_xp BIGINT NOT NULL CONSTRAINT DF_WEBENGINE_BP_ACC_XP DEFAULT 0 CONSTRAINT CK_WEBENGINE_BP_ACC_XP CHECK(bp_xp >= 0),
    elite_unlocked BIT NOT NULL CONSTRAINT DF_WEBENGINE_BP_ACC_ELITE DEFAULT 0,
    elite_unlocked_at DATETIME2 NULL,
    elite_unlock_mode VARCHAR(32) NULL,
    elite_price_paid BIGINT NOT NULL CONSTRAINT DF_WEBENGINE_BP_ACC_PAID DEFAULT 0,
    elite_currency_code VARCHAR(32) NULL,
    created_at DATETIME2 NOT NULL CONSTRAINT DF_WEBENGINE_BP_ACC_CREATED DEFAULT SYSUTCDATETIME(),
    updated_at DATETIME2 NOT NULL CONSTRAINT DF_WEBENGINE_BP_ACC_UPDATED DEFAULT SYSUTCDATETIME(),
    CONSTRAINT UQ_WEBENGINE_BP_SEASON_ACC UNIQUE (season_id, account_id)
);

IF OBJECT_ID(N'{$schema}.WEBENGINE_BATTLEPASS_TIERS', N'U') IS NULL
CREATE TABLE {$q}.WEBENGINE_BATTLEPASS_TIERS (
    id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_WEBENGINE_BP_TIERS PRIMARY KEY,
    season_id INT NOT NULL,
    account_id VARCHAR(20) NOT NULL,
    tier INT NOT NULL CONSTRAINT CK_WEBENGINE_BP_TIER_LVL CHECK(tier >= 1 AND tier <= 100),
    track VARCHAR(16) NOT NULL CONSTRAINT CK_WEBENGINE_BP_TIER_TRACK CHECK(track IN ('free', 'elite')),
    reward_type VARCHAR(16) NOT NULL CONSTRAINT CK_WEBENGINE_BP_TIER_RTYPE CHECK(reward_type IN ('item', 'coins', 'zen')),
    reward_title NVARCHAR(150) NOT NULL,
    delivered_vault_id INT NULL,
    delivered_serials NVARCHAR(MAX) NULL,
    idempotency_key VARCHAR(64) NOT NULL CONSTRAINT UQ_WEBENGINE_BP_TIER_IDEM UNIQUE,
    claimed_at DATETIME2 NOT NULL CONSTRAINT DF_WEBENGINE_BP_TIER_CLAIMED DEFAULT SYSUTCDATETIME(),
    CONSTRAINT UQ_WEBENGINE_BP_CLAIM_SLOT UNIQUE (season_id, account_id, tier, track)
);

IF OBJECT_ID(N'{$schema}.WEBENGINE_BATTLEPASS_LOGS', N'U') IS NULL
CREATE TABLE {$q}.WEBENGINE_BATTLEPASS_LOGS (
    id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_WEBENGINE_BP_LOGS PRIMARY KEY,
    season_id INT NOT NULL,
    account_id VARCHAR(20) NOT NULL,
    character_name VARCHAR(20) NULL,
    action_type VARCHAR(32) NOT NULL,
    source_key VARCHAR(32) NULL,
    resource_label NVARCHAR(120) NOT NULL,
    units_sacrificed BIGINT NOT NULL CONSTRAINT DF_WEBENGINE_BP_LOG_UNITS DEFAULT 0,
    bpxp_delta INT NOT NULL CONSTRAINT DF_WEBENGINE_BP_LOG_DELTA DEFAULT 0,
    bpxp_after BIGINT NOT NULL CONSTRAINT DF_WEBENGINE_BP_LOG_AFTER DEFAULT 0,
    level_after INT NOT NULL CONSTRAINT DF_WEBENGINE_BP_LOG_LVL DEFAULT 1,
    idempotency_key VARCHAR(64) NOT NULL CONSTRAINT UQ_WEBENGINE_BP_LOG_IDEM UNIQUE,
    actor_ip VARCHAR(45) NULL,
    created_at DATETIME2 NOT NULL CONSTRAINT DF_WEBENGINE_BP_LOG_CREATED DEFAULT SYSUTCDATETIME()
);
SQL;
    }
}

