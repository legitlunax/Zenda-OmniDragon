-- Commerce Core owns these tables only. Never alter a native MU table.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_migrations', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_migrations (
 version VARCHAR(64) NOT NULL CONSTRAINT PK_ZendaWeb_core_migrations PRIMARY KEY,
 applied_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_migrations_at DEFAULT SYSUTCDATETIME(),
 checksum CHAR(64) NOT NULL, execution_ms INT NOT NULL CONSTRAINT CK_ZendaWeb_core_migrations_ms CHECK(execution_ms >= 0)
);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_config', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_config (
 config_key VARCHAR(100) NOT NULL CONSTRAINT PK_ZendaWeb_core_config PRIMARY KEY,
 config_value NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_core_config_json CHECK(ISJSON(config_value)=1),
 updated_by VARCHAR(50) NOT NULL, updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_config_at DEFAULT SYSUTCDATETIME()
);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_item_catalog_versions', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_item_catalog_versions (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_catalog_versions PRIMARY KEY,
 version_tag VARCHAR(50) NOT NULL, emulator_profile VARCHAR(30) NOT NULL, raw_file_hash CHAR(64) NOT NULL,
 is_active BIT NOT NULL CONSTRAINT DF_ZendaWeb_item_catalog_versions_active DEFAULT 0,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_item_catalog_versions_at DEFAULT SYSUTCDATETIME()
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_item_catalog_versions') AND name=N'UX_ZendaWeb_item_catalog_active')
CREATE UNIQUE INDEX UX_ZendaWeb_item_catalog_active ON {{q}}.ZendaWeb_item_catalog_versions(is_active) WHERE is_active=1;
IF OBJECT_ID(N'{{schema}}.ZendaWeb_item_catalog', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_item_catalog (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_catalog PRIMARY KEY,
 version_id INT NOT NULL CONSTRAINT FK_ZendaWeb_item_catalog_version REFERENCES {{q}}.ZendaWeb_item_catalog_versions(id),
 item_group TINYINT NOT NULL, item_index SMALLINT NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_index CHECK(item_index>=0),
 name NVARCHAR(100) NOT NULL, width TINYINT NOT NULL, height TINYINT NOT NULL,
 slot SMALLINT NOT NULL, max_durability TINYINT NOT NULL, max_level TINYINT NOT NULL,
 class_flags NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_classes CHECK(ISJSON(class_flags)=1),
 raw_attributes NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_item_catalog_raw CHECK(ISJSON(raw_attributes)=1),
 CONSTRAINT UQ_ZendaWeb_item_catalog_address UNIQUE(version_id,item_group,item_index),
 CONSTRAINT CK_ZendaWeb_item_catalog_dimensions CHECK(width BETWEEN 1 AND 8 AND height BETWEEN 1 AND 32),
 CONSTRAINT CK_ZendaWeb_item_catalog_level CHECK(max_level BETWEEN 0 AND 15)
);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_item_locks', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_item_locks (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_item_locks PRIMARY KEY,
 account_id VARCHAR(10) NOT NULL, character_name VARCHAR(10) NULL,
 source_type VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_item_locks_source CHECK(source_type IN('WAREHOUSE','EXT_WAREHOUSE','INVENTORY')),
 container_key VARCHAR(64) NOT NULL, vault_number INT NOT NULL CONSTRAINT DF_ZendaWeb_item_locks_vault DEFAULT 0,
 slot_index SMALLINT NOT NULL, item_serial DECIMAL(20,0) NOT NULL,
 item_binary VARBINARY(64) NOT NULL, locked_by_module VARCHAR(30) NOT NULL, expires_at DATETIME2 NOT NULL,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_item_locks_at DEFAULT SYSUTCDATETIME(),
 CONSTRAINT UQ_ZendaWeb_item_locks_slot UNIQUE(account_id,source_type,container_key,slot_index),
 CONSTRAINT CK_ZendaWeb_item_locks_slot CHECK(slot_index>=0 AND vault_number>=0),
 CONSTRAINT CK_ZendaWeb_item_locks_serial CHECK(item_serial>0 AND item_serial<=18446744073709551615),
 CONSTRAINT CK_ZendaWeb_item_locks_binary CHECK(DATALENGTH(item_binary) IN(10,16,32))
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_item_locks') AND name=N'UX_ZendaWeb_item_locks_serial')
CREATE UNIQUE INDEX UX_ZendaWeb_item_locks_serial ON {{q}}.ZendaWeb_item_locks(item_serial);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_currencies', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_currencies (
 code VARCHAR(20) NOT NULL CONSTRAINT PK_ZendaWeb_currencies PRIMARY KEY, name NVARCHAR(50) NOT NULL,
 db_schema VARCHAR(50) NOT NULL, storage_table VARCHAR(64) NOT NULL, storage_column VARCHAR(64) NOT NULL, key_column VARCHAR(64) NOT NULL,
 is_active BIT NOT NULL CONSTRAINT DF_ZendaWeb_currencies_active DEFAULT 0,
 config_json NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_currencies_config CHECK(config_json IS NULL OR ISJSON(config_json)=1)
);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_transactions', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_transactions (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_transactions PRIMARY KEY,
 idempotency_key VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_transactions_idempotency UNIQUE,
 request_hash CHAR(64) NOT NULL, account_id VARCHAR(10) NOT NULL, module VARCHAR(30) NOT NULL,
 status VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_transactions_status CHECK(status IN('INITIATED','DEBITED','COMPLETED','FAILED','COMPENSATED')),
 payload NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_transactions_payload CHECK(ISJSON(payload)=1),
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_transactions_at DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_transactions_updated DEFAULT SYSUTCDATETIME()
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_transactions') AND name=N'IX_ZendaWeb_transactions_account')
CREATE INDEX IX_ZendaWeb_transactions_account ON {{q}}.ZendaWeb_transactions(account_id,created_at DESC);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_delivery_queue', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_delivery_queue (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_delivery_queue PRIMARY KEY,
 transaction_id BIGINT NOT NULL CONSTRAINT FK_ZendaWeb_delivery_transaction REFERENCES {{q}}.ZendaWeb_transactions(id),
 delivery_key VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_delivery_key UNIQUE,
 account_id VARCHAR(10) NOT NULL, target_container VARCHAR(20) NOT NULL,
 container_key VARCHAR(64) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_container DEFAULT '',
 target_character VARCHAR(10) NULL, vault_number INT NOT NULL CONSTRAINT DF_ZendaWeb_delivery_vault DEFAULT 0,
 delivery_type VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_type DEFAULT 'ITEM',
 item_binary VARBINARY(64) NULL, currency_code VARCHAR(20) NULL, amount BIGINT NULL,
 payload NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_delivery_payload CHECK(ISJSON(payload)=1),
 attempts TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_delivery_attempts DEFAULT 0,
 next_retry_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_delivery_next DEFAULT SYSUTCDATETIME(),
 status VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_delivery_status DEFAULT 'PENDING',
 claimed_at DATETIME2 NULL, delivered_at DATETIME2 NULL, last_error VARCHAR(64) NULL,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_delivery_at DEFAULT SYSUTCDATETIME(),
 CONSTRAINT CK_ZendaWeb_delivery_status CHECK(status IN('PENDING','DELIVERED','DEAD_LETTER')),
 CONSTRAINT CK_ZendaWeb_delivery_target CHECK(target_container IN('WAREHOUSE','EXT_WAREHOUSE','INVENTORY','CURRENCY')),
 CONSTRAINT CK_ZendaWeb_delivery_contents CHECK((delivery_type='ITEM' AND item_binary IS NOT NULL AND DATALENGTH(item_binary) IN(10,16,32) AND currency_code IS NULL AND amount IS NULL) OR (delivery_type='CURRENCY' AND item_binary IS NULL AND currency_code IS NOT NULL AND amount IS NOT NULL AND amount>0)),
 CONSTRAINT CK_ZendaWeb_delivery_vault CHECK(vault_number>=0)
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_delivery_queue') AND name=N'IX_ZendaWeb_delivery_pending')
CREATE INDEX IX_ZendaWeb_delivery_pending ON {{q}}.ZendaWeb_delivery_queue(status,next_retry_at,id);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_recipes', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_recipes (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_recipes PRIMARY KEY,
 code VARCHAR(50) NOT NULL CONSTRAINT UQ_ZendaWeb_recipes_code UNIQUE, name NVARCHAR(100) NOT NULL,
 base_success_rate INT NOT NULL, max_success_rate INT NOT NULL,
 failure_behavior VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_recipes_failure CHECK(failure_behavior IN('BURN','DOWNGRADE_ZERO','DOWNGRADE_RANDOM','KEEP')),
 active_from DATETIME2 NULL, active_until DATETIME2 NULL,
 restrictions NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_recipes_restrictions CHECK(ISJSON(restrictions)=1),
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_recipes_enabled DEFAULT 0,
 CONSTRAINT CK_ZendaWeb_recipes_rates CHECK(base_success_rate BETWEEN 0 AND 10000 AND max_success_rate BETWEEN base_success_rate AND 10000),
 CONSTRAINT CK_ZendaWeb_recipes_window CHECK(active_from IS NULL OR active_until IS NULL OR active_until>active_from)
);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_recipe_components', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_recipe_components (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_recipe_components PRIMARY KEY,
 recipe_id INT NOT NULL CONSTRAINT FK_ZendaWeb_recipe_component REFERENCES {{q}}.ZendaWeb_recipes(id),
 role VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_recipe_component_role CHECK(role IN('INGREDIENT','CURRENCY','REWARD')),
 rules_json NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_recipe_component_json CHECK(ISJSON(rules_json)=1),
 weight INT NOT NULL CONSTRAINT DF_ZendaWeb_recipe_component_weight DEFAULT 1 CONSTRAINT CK_ZendaWeb_recipe_component_weight CHECK(weight>0)
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_recipe_components') AND name=N'IX_ZendaWeb_recipe_components_recipe')
CREATE INDEX IX_ZendaWeb_recipe_components_recipe ON {{q}}.ZendaWeb_recipe_components(recipe_id,role);
IF OBJECT_ID(N'{{schema}}.ZendaWeb_audit_logs', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_audit_logs (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_audit_logs PRIMARY KEY,
 actor_id VARCHAR(50) NOT NULL, actor_ip VARCHAR(45) NOT NULL, action_type VARCHAR(50) NOT NULL, target_entity VARCHAR(100) NOT NULL,
 before_state NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_audit_before CHECK(before_state IS NULL OR ISJSON(before_state)=1),
 after_state NVARCHAR(MAX) NULL CONSTRAINT CK_ZendaWeb_audit_after CHECK(after_state IS NULL OR ISJSON(after_state)=1),
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_audit_at DEFAULT SYSUTCDATETIME()
);
IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_audit_logs') AND name=N'IX_ZendaWeb_audit_target')
CREATE INDEX IX_ZendaWeb_audit_target ON {{q}}.ZendaWeb_audit_logs(target_entity,created_at DESC);
