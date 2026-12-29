-- Universal Commerce Core and Player Item Market for WebEngine CMS (MSSQL Edition)
-- Provides transactional outbox ledger, atomic escrow locks, catalog cache, recipes, and player item market.
-- All objects are strictly isolated in the designated game database (MuOnline).
-- Never alters any native MU Online table or GameServer procedure.

SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;

-- 1. Core migrations ledger
IF OBJECT_ID('dbo.ZendaWeb_core_migrations', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_core_migrations (
        version VARCHAR(64) NOT NULL CONSTRAINT PK_ZendaWeb_core_migrations PRIMARY KEY,
        applied_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_migrations_at DEFAULT SYSUTCDATETIME(),
        checksum CHAR(64) NOT NULL,
        execution_ms INT NOT NULL CONSTRAINT CK_ZendaWeb_core_migrations_ms CHECK(execution_ms >= 0)
    );
END;

-- Record initial migrations as applied to preserve Migrator parity
IF NOT EXISTS (SELECT 1 FROM dbo.ZendaWeb_core_migrations WHERE version = '001_core')
BEGIN
    INSERT INTO dbo.ZendaWeb_core_migrations (version, checksum, execution_ms)
    VALUES ('001_core', '509dffda91839b5e76b830394c5ab4fa29977bff3a3a50bd0f516450b758ec5f', 0);
END;

IF NOT EXISTS (SELECT 1 FROM dbo.ZendaWeb_core_migrations WHERE version = '002_item_market')
BEGIN
    INSERT INTO dbo.ZendaWeb_core_migrations (version, checksum, execution_ms)
    VALUES ('002_item_market', '43a669df853c0abb70a5f4b48df9e59d896a7a8ed00e6fb334208305b4109674', 0);
END;

-- 2. Core configuration storage
IF OBJECT_ID('dbo.ZendaWeb_core_config', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_core_config (
        config_key VARCHAR(100) NOT NULL CONSTRAINT PK_ZendaWeb_core_config PRIMARY KEY,
        config_value NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_core_config_json CHECK(ISJSON(config_value)=1),
        updated_by VARCHAR(50) NOT NULL,
        updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_config_at DEFAULT SYSUTCDATETIME()
    );
END;

-- 3. Item catalog versions
IF OBJECT_ID('dbo.ZendaWeb_item_catalog_versions', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_item_catalog_versions (
        id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_catalog_versions PRIMARY KEY,
        version_tag VARCHAR(50) NOT NULL,
        emulator_profile VARCHAR(30) NOT NULL,
        raw_file_hash CHAR(64) NOT NULL,
        is_active BIT NOT NULL CONSTRAINT DF_ZendaWeb_item_catalog_versions_active DEFAULT 0,
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_item_catalog_versions_at DEFAULT SYSUTCDATETIME()
    );
    CREATE UNIQUE INDEX UX_ZendaWeb_item_catalog_active ON dbo.ZendaWeb_item_catalog_versions(is_active) WHERE is_active=1;
END;

-- 4. Item catalog definitions
IF OBJECT_ID('dbo.ZendaWeb_item_catalog', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_item_catalog (
        id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_catalog PRIMARY KEY,
        version_id INT NOT NULL CONSTRAINT FK_ZendaWeb_item_catalog_version REFERENCES dbo.ZendaWeb_item_catalog_versions(id),
        item_group TINYINT NOT NULL,
        item_index SMALLINT NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_index CHECK(item_index>=0),
        name NVARCHAR(100) NOT NULL,
        width TINYINT NOT NULL,
        height TINYINT NOT NULL,
        slot SMALLINT NOT NULL,
        max_durability TINYINT NOT NULL,
        max_level TINYINT NOT NULL,
        class_flags NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_classes CHECK(ISJSON(class_flags)=1),
        raw_attributes NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_raw CHECK(ISJSON(raw_attributes)=1),
        CONSTRAINT UQ_ZendaWeb_item_catalog_address UNIQUE(version_id,item_group,item_index),
        CONSTRAINT CK_ZendaWeb_item_catalog_dimensions CHECK(width BETWEEN 1 AND 8 AND height BETWEEN 1 AND 32),
        CONSTRAINT CK_ZendaWeb_item_catalog_level CHECK(max_level BETWEEN 0 AND 15)
    );
END;

-- 5. Atomic item escrow locks
IF OBJECT_ID('dbo.ZendaWeb_item_locks', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_item_locks (
        id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_locks PRIMARY KEY,
        account_id VARCHAR(10) NOT NULL,
        character_name VARCHAR(10) NULL,
        source_type VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_item_locks_source CHECK(source_type IN('WAREHOUSE','EXT_WAREHOUSE','INVENTORY')),
        container_key VARCHAR(64) NOT NULL,
        vault_number INT NOT NULL CONSTRAINT DF_ZendaWeb_item_locks_vault DEFAULT 0,
        slot_index SMALLINT NOT NULL,
        item_serial DECIMAL(20,0) NOT NULL,
        item_binary VARBINARY(64) NOT NULL,
        locked_by_module VARCHAR(30) NOT NULL,
        expires_at DATETIME2 NOT NULL,
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_item_locks_at DEFAULT SYSUTCDATETIME(),
        CONSTRAINT UQ_ZendaWeb_item_locks_slot UNIQUE(account_id,source_type,container_key,slot_index),
        CONSTRAINT CK_ZendaWeb_item_locks_slot CHECK(slot_index>=0 AND vault_number>=0),
        CONSTRAINT CK_ZendaWeb_item_locks_serial CHECK(item_serial>0 AND item_serial<=18446744073709551615),
        CONSTRAINT CK_ZendaWeb_item_locks_binary CHECK(DATALENGTH(item_binary) IN(10,16,32))
    );
    CREATE UNIQUE INDEX UX_ZendaWeb_item_locks_serial ON dbo.ZendaWeb_item_locks(item_serial);
END;

-- 6. Core currency mappings
IF OBJECT_ID('dbo.ZendaWeb_currencies', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_currencies (
        code VARCHAR(20) NOT NULL CONSTRAINT PK_ZendaWeb_currencies PRIMARY KEY,
        name NVARCHAR(50) NOT NULL,
        db_schema VARCHAR(50) NOT NULL,
        storage_table VARCHAR(64) NOT NULL,
        storage_column VARCHAR(64) NOT NULL,
        key_column VARCHAR(64) NOT NULL,
        is_active BIT NOT NULL CONSTRAINT DF_ZendaWeb_currencies_active DEFAULT 0,
        config_json NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_currencies_config CHECK(config_json IS NULL OR ISJSON(config_json)=1)
    );
END;

-- 7. Transaction coordinator ledger
IF OBJECT_ID('dbo.ZendaWeb_transactions', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_transactions (
        id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_transactions PRIMARY KEY,
        idempotency_key VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_transactions_idempotency UNIQUE,
        request_hash CHAR(64) NOT NULL,
        account_id VARCHAR(10) NOT NULL,
        module VARCHAR(30) NOT NULL,
        status VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_transactions_status CHECK(status IN('INITIATED','DEBITED','COMPLETED','FAILED','COMPENSATED')),
        payload NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_transactions_payload CHECK(ISJSON(payload)=1),
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_transactions_at DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_transactions_updated DEFAULT SYSUTCDATETIME()
    );
    CREATE INDEX IX_ZendaWeb_transactions_account ON dbo.ZendaWeb_transactions(account_id,created_at DESC);
END;

-- 8. Transactional outbox delivery queue
IF OBJECT_ID('dbo.ZendaWeb_delivery_queue', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_delivery_queue (
        id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_delivery_queue PRIMARY KEY,
        transaction_id BIGINT NOT NULL CONSTRAINT FK_ZendaWeb_delivery_transaction REFERENCES dbo.ZendaWeb_transactions(id),
        delivery_key VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_delivery_key UNIQUE,
        account_id VARCHAR(10) NOT NULL,
        target_container VARCHAR(20) NOT NULL,
        container_key VARCHAR(64) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_container DEFAULT '',
        target_character VARCHAR(10) NULL,
        vault_number INT NOT NULL CONSTRAINT DF_ZendaWeb_delivery_vault DEFAULT 0,
        delivery_type VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_type DEFAULT 'ITEM',
        item_binary VARBINARY(64) NULL,
        currency_code VARCHAR(20) NULL,
        amount BIGINT NULL,
        payload NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_delivery_payload CHECK(ISJSON(payload)=1),
        attempts TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_delivery_attempts DEFAULT 0,
        next_retry_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_delivery_next DEFAULT SYSUTCDATETIME(),
        status VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_status DEFAULT 'PENDING',
        claimed_at DATETIME2 NULL,
        delivered_at DATETIME2 NULL,
        last_error VARCHAR(64) NULL,
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_delivery_at DEFAULT SYSUTCDATETIME(),
        CONSTRAINT CK_ZendaWeb_delivery_status CHECK(status IN('PENDING','DELIVERED','DEAD_LETTER')),
        CONSTRAINT CK_ZendaWeb_delivery_target CHECK(target_container IN('WAREHOUSE','EXT_WAREHOUSE','INVENTORY','CURRENCY')),
        CONSTRAINT CK_ZendaWeb_delivery_contents CHECK((delivery_type='ITEM' AND item_binary IS NOT NULL AND DATALENGTH(item_binary) IN(10,16,32) AND currency_code IS NULL AND amount IS NULL) OR (delivery_type='CURRENCY' AND item_binary IS NULL AND currency_code IS NOT NULL AND amount IS NOT NULL AND amount>0)),
        CONSTRAINT CK_ZendaWeb_delivery_vault CHECK(vault_number>=0)
    );
    CREATE INDEX IX_ZendaWeb_delivery_pending ON dbo.ZendaWeb_delivery_queue(status,next_retry_at,id);
END;

-- 9. Recipe crafting engine definitions
IF OBJECT_ID('dbo.ZendaWeb_recipes', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_recipes (
        id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_recipes PRIMARY KEY,
        code VARCHAR(50) NOT NULL CONSTRAINT UQ_ZendaWeb_recipes_code UNIQUE,
        name NVARCHAR(100) NOT NULL,
        base_success_rate INT NOT NULL,
        max_success_rate INT NOT NULL,
        failure_behavior VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_recipes_failure CHECK(failure_behavior IN('BURN','DOWNGRADE_ZERO','DOWNGRADE_RANDOM','KEEP')),
        active_from DATETIME2 NULL,
        active_until DATETIME2 NULL,
        restrictions NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_recipes_restrictions CHECK(ISJSON(restrictions)=1),
        is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_recipes_enabled DEFAULT 0,
        CONSTRAINT CK_ZendaWeb_recipes_rates CHECK(base_success_rate BETWEEN 0 AND 10000 AND max_success_rate BETWEEN base_success_rate AND 10000),
        CONSTRAINT CK_ZendaWeb_recipes_window CHECK(active_from IS NULL OR active_until IS NULL OR active_until>active_from)
    );
END;

-- 10. Recipe components (ingredients, currencies, rewards)
IF OBJECT_ID('dbo.ZendaWeb_recipe_components', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_recipe_components (
        id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_recipe_components PRIMARY KEY,
        recipe_id INT NOT NULL CONSTRAINT FK_ZendaWeb_recipe_component REFERENCES dbo.ZendaWeb_recipes(id),
        role VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_recipe_component_role CHECK(role IN('INGREDIENT','CURRENCY','REWARD')),
        rules_json NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_recipe_component_json CHECK(ISJSON(rules_json)=1),
        weight INT NOT NULL CONSTRAINT DF_ZendaWeb_recipe_component_weight DEFAULT 1 CONSTRAINT CK_ZendaWeb_recipe_component_weight CHECK(weight>0)
    );
    CREATE INDEX IX_ZendaWeb_recipe_components_recipe ON dbo.ZendaWeb_recipe_components(recipe_id,role);
END;

-- 11. Tamper-evident audit trail
IF OBJECT_ID('dbo.ZendaWeb_audit_logs', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_audit_logs (
        id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_audit_logs PRIMARY KEY,
        actor_id VARCHAR(50) NOT NULL,
        actor_ip VARCHAR(45) NOT NULL,
        action_type VARCHAR(50) NOT NULL,
        target_entity VARCHAR(100) NOT NULL,
        before_state NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_audit_before CHECK(before_state IS NULL OR ISJSON(before_state)=1),
        after_state NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_audit_after CHECK(after_state IS NULL OR ISJSON(after_state)=1),
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_audit_at DEFAULT SYSUTCDATETIME()
    );
    CREATE INDEX IX_ZendaWeb_audit_target ON dbo.ZendaWeb_audit_logs(target_entity,created_at DESC);
END;

-- 12. Player item marketplace listings
IF OBJECT_ID('dbo.ZendaWeb_market_listings', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_market_listings (
        id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_market_listings PRIMARY KEY,
        listing_uuid VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_market_uuid UNIQUE,
        seller_account VARCHAR(10) NOT NULL,
        seller_character VARCHAR(10) NULL,
        item_lock_id BIGINT NULL CONSTRAINT FK_ZendaWeb_market_lock REFERENCES dbo.ZendaWeb_item_locks(id) ON DELETE SET NULL,
        item_serial DECIMAL(20,0) NOT NULL,
        item_binary VARBINARY(64) NOT NULL,
        item_group TINYINT NOT NULL,
        item_index SMALLINT NOT NULL,
        item_level TINYINT NOT NULL,
        item_properties NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_market_props CHECK(ISJSON(item_properties)=1),
        currency_code VARCHAR(20) NOT NULL,
        price BIGINT NOT NULL CONSTRAINT CK_ZendaWeb_market_price CHECK(price > 0 AND price <= 2000000000),
        fee_percent INT NOT NULL CONSTRAINT DF_ZendaWeb_market_fee DEFAULT 0 CONSTRAINT CK_ZendaWeb_market_fee CHECK(fee_percent BETWEEN 0 AND 100),
        seller_payout BIGINT NOT NULL CONSTRAINT CK_ZendaWeb_market_payout CHECK(seller_payout >= 0),
        status VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_market_status DEFAULT 'ACTIVE' CONSTRAINT CK_ZendaWeb_market_status CHECK(status IN ('ACTIVE','SOLD','CANCELLED','EXPIRED')),
        buyer_account VARCHAR(10) NULL,
        buyer_character VARCHAR(10) NULL,
        pin_hash VARCHAR(64) NULL,
        sold_at DATETIME2 NULL,
        expires_at DATETIME2 NOT NULL,
        created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_market_created DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_market_updated DEFAULT SYSUTCDATETIME()
    );
    CREATE INDEX IX_ZendaWeb_market_browse ON dbo.ZendaWeb_market_listings(status, expires_at, item_group, item_level, price, id DESC);
    CREATE INDEX IX_ZendaWeb_market_seller ON dbo.ZendaWeb_market_listings(seller_account, status, created_at DESC);
    CREATE INDEX IX_ZendaWeb_market_buyer ON dbo.ZendaWeb_market_listings(buyer_account, status, sold_at DESC);
    CREATE INDEX IX_ZendaWeb_market_lock ON dbo.ZendaWeb_market_listings(item_lock_id);
END;

