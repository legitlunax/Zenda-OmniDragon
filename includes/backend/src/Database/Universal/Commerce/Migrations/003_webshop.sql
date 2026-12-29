-- Version 003: Enterprise Data-Driven Webshop & Multi-Vault Order Ledger
-- Provides hierarchical categories, customizable item catalog, multi-item packages, and immutable order audit logs.
-- No GameServer table is created or modified.

-- 1. Hierarchical Webshop Categories
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_categories', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_webshop_categories (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_webshop_categories PRIMARY KEY,
 parent_id INT NULL CONSTRAINT FK_ZendaWeb_webshop_cat_parent REFERENCES {{q}}.ZendaWeb_webshop_categories(id),
 slug VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_webshop_cat_slug UNIQUE,
 name NVARCHAR(100) NOT NULL,
 description NVARCHAR(255) NULL,
 icon VARCHAR(64) NULL,
 slot_type SMALLINT NULL,
 item_group TINYINT NULL,
 class_filter INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_class DEFAULT 0,
 tier TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_tier DEFAULT 1,
 sort_order INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_sort DEFAULT 0,
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_enabled DEFAULT 1,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_cat_updated DEFAULT SYSUTCDATETIME()
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_categories') AND name=N'IX_ZendaWeb_webshop_cat_tree')
CREATE INDEX IX_ZendaWeb_webshop_cat_tree ON {{q}}.ZendaWeb_webshop_categories(is_enabled, parent_id, sort_order, id);

-- 2. Webshop Catalog Items & Option Limits
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_items', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_webshop_items (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_webshop_items PRIMARY KEY,
 category_id INT NOT NULL CONSTRAINT FK_ZendaWeb_webshop_item_cat REFERENCES {{q}}.ZendaWeb_webshop_categories(id),
 sku VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_webshop_item_sku UNIQUE,
 title NVARCHAR(120) NULL,
 item_group TINYINT NOT NULL,
 item_index SMALLINT NOT NULL CONSTRAINT CK_ZendaWeb_webshop_item_idx CHECK(item_index >= 0),
 currency_code VARCHAR(20) NOT NULL,
 base_price BIGINT NOT NULL CONSTRAINT CK_ZendaWeb_webshop_item_price CHECK(base_price >= 0 AND base_price <= 2000000000),
 tier TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_tier DEFAULT 1,
 class_mask INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_class DEFAULT 0,
 min_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_minlvl DEFAULT 0,
 max_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_maxlvl DEFAULT 15,
 max_additional TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_maxadd DEFAULT 7,
 allow_skill BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_skill DEFAULT 1,
 allow_luck BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_luck DEFAULT 1,
 min_exc_options TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_minexc DEFAULT 0,
 max_exc_options TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_maxexc DEFAULT 6,
 allowed_exc_mask TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_excmask DEFAULT 63,
 allow_ancient BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_anc DEFAULT 0,
 allow_harmony BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_harm DEFAULT 0,
 allow_option380 BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_opt380 DEFAULT 0,
 max_sockets TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_socks DEFAULT 0,
 is_stackable BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_stack DEFAULT 0,
 default_durability TINYINT NULL,
 stack_sizes NVARCHAR(255) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_stacks DEFAULT '[1]' CONSTRAINT CK_ZendaWeb_webshop_item_stacks_json CHECK(ISJSON(stack_sizes)=1),
 pricing_rules NVARCHAR(MAX) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_pricing DEFAULT '{}' CONSTRAINT CK_ZendaWeb_webshop_item_pricing_json CHECK(ISJSON(pricing_rules)=1),
 stock_limit INT NULL CONSTRAINT CK_ZendaWeb_webshop_item_stock CHECK(stock_limit IS NULL OR stock_limit >= 0),
 sold_count INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_sold DEFAULT 0 CONSTRAINT CK_ZendaWeb_webshop_item_sold CHECK(sold_count >= 0),
 popularity INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_pop DEFAULT 0,
 is_featured BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_feat DEFAULT 0,
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_enabled DEFAULT 1,
 release_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_release DEFAULT SYSUTCDATETIME(),
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_item_updated DEFAULT SYSUTCDATETIME(),
 CONSTRAINT CK_ZendaWeb_webshop_item_levels CHECK(min_level <= max_level AND max_level <= 15 AND max_additional <= 7 AND min_exc_options <= max_exc_options AND max_exc_options <= 6 AND max_sockets <= 5)
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_items') AND name=N'IX_ZendaWeb_webshop_items_search')
CREATE INDEX IX_ZendaWeb_webshop_items_search ON {{q}}.ZendaWeb_webshop_items(is_enabled, category_id, currency_code, base_price, popularity DESC, release_at DESC);

-- 3. Webshop Multi-Item Packages & Bundles
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_packages', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_webshop_packages (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_webshop_packages PRIMARY KEY,
 category_id INT NULL CONSTRAINT FK_ZendaWeb_webshop_pkg_cat REFERENCES {{q}}.ZendaWeb_webshop_categories(id),
 code VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_webshop_pkg_code UNIQUE,
 name NVARCHAR(120) NOT NULL,
 description NVARCHAR(500) NULL,
 currency_code VARCHAR(20) NOT NULL,
 pricing_mode VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_mode DEFAULT 'FIXED' CONSTRAINT CK_ZendaWeb_webshop_pkg_mode CHECK(pricing_mode IN('FIXED','DYNAMIC_SUM')),
 fixed_price BIGINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_price DEFAULT 0 CONSTRAINT CK_ZendaWeb_webshop_pkg_price CHECK(fixed_price >= 0 AND fixed_price <= 2000000000),
 discount_percent INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_disc DEFAULT 0 CONSTRAINT CK_ZendaWeb_webshop_pkg_disc CHECK(discount_percent BETWEEN 0 AND 95),
 class_mask INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_class DEFAULT 0,
 tier TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_tier DEFAULT 1,
 stock_limit INT NULL CONSTRAINT CK_ZendaWeb_webshop_pkg_stock CHECK(stock_limit IS NULL OR stock_limit >= 0),
 sold_count INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_sold DEFAULT 0 CONSTRAINT CK_ZendaWeb_webshop_pkg_sold CHECK(sold_count >= 0),
 popularity INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_pop DEFAULT 0,
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_enabled DEFAULT 1,
 release_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_release DEFAULT SYSUTCDATETIME(),
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_updated DEFAULT SYSUTCDATETIME()
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_packages') AND name=N'IX_ZendaWeb_webshop_pkg_browse')
CREATE INDEX IX_ZendaWeb_webshop_pkg_browse ON {{q}}.ZendaWeb_webshop_packages(is_enabled, category_id, currency_code, popularity DESC, id DESC);

-- 4. Webshop Package Component Items
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_package_items', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_webshop_package_items (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_webshop_package_items PRIMARY KEY,
 package_id INT NOT NULL CONSTRAINT FK_ZendaWeb_webshop_pkg_item_pkg REFERENCES {{q}}.ZendaWeb_webshop_packages(id) ON DELETE CASCADE,
 webshop_item_id INT NULL CONSTRAINT FK_ZendaWeb_webshop_pkg_item_ref REFERENCES {{q}}.ZendaWeb_webshop_items(id),
 item_group TINYINT NOT NULL,
 item_index SMALLINT NOT NULL CONSTRAINT CK_ZendaWeb_webshop_pkg_item_idx CHECK(item_index >= 0),
 item_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_lvl DEFAULT 0,
 item_additional TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_add DEFAULT 0,
 item_skill BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_skill DEFAULT 0,
 item_luck BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_luck DEFAULT 0,
 item_excellent TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_exc DEFAULT 0,
 item_ancient TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_anc DEFAULT 0,
 item_harmony TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_harm DEFAULT 0,
 item_option380 BIT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_380 DEFAULT 0,
 item_sockets NVARCHAR(100) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_socks DEFAULT '[255,255,255,255,255]' CONSTRAINT CK_ZendaWeb_webshop_pkg_item_socks_json CHECK(ISJSON(item_sockets)=1),
 item_durability TINYINT NULL,
 component_price BIGINT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_price DEFAULT 0 CONSTRAINT CK_ZendaWeb_webshop_pkg_item_price CHECK(component_price >= 0),
 sort_order INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_pkg_item_sort DEFAULT 0
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_package_items') AND name=N'IX_ZendaWeb_webshop_pkg_items_pkg')
CREATE INDEX IX_ZendaWeb_webshop_pkg_items_pkg ON {{q}}.ZendaWeb_webshop_package_items(package_id, sort_order, id);

-- 5. Immutable Webshop Orders Audit Log
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_orders_log', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_webshop_orders_log (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_webshop_orders_log PRIMARY KEY,
 order_uuid VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_webshop_order_uuid UNIQUE,
 idempotency_key VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_webshop_order_idemp UNIQUE,
 transaction_id BIGINT NULL CONSTRAINT FK_ZendaWeb_webshop_order_tx REFERENCES {{q}}.ZendaWeb_transactions(id),
 account_id VARCHAR(10) NOT NULL,
 character_name VARCHAR(10) NULL,
 realm_id INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_order_realm DEFAULT 1,
 vault_id INT NOT NULL CONSTRAINT DF_ZendaWeb_webshop_order_vault DEFAULT 0,
 order_type VARCHAR(20) NOT NULL CONSTRAINT CK_ZendaWeb_webshop_order_type CHECK(order_type IN('SINGLE','CUSTOM','PACKAGE')),
 reference_id INT NULL,
 currency_code VARCHAR(20) NOT NULL,
 total_price BIGINT NOT NULL CONSTRAINT CK_ZendaWeb_webshop_order_price CHECK(total_price >= 0),
 items_delivered NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_webshop_order_items CHECK(ISJSON(items_delivered)=1),
 serials_generated NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_webshop_order_serials CHECK(ISJSON(serials_generated)=1),
 hex_dumps NVARCHAR(MAX) NOT NULL CONSTRAINT CK_ZendaWeb_webshop_order_hex CHECK(ISJSON(hex_dumps)=1),
 status VARCHAR(20) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_order_status DEFAULT 'COMPLETED' CONSTRAINT CK_ZendaWeb_webshop_order_status CHECK(status IN('COMPLETED','FAILED','COMPENSATED')),
 actor_ip VARCHAR(45) NOT NULL CONSTRAINT DF_ZendaWeb_webshop_order_ip DEFAULT '127.0.0.1',
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_webshop_order_created DEFAULT SYSUTCDATETIME()
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_orders_log') AND name=N'IX_ZendaWeb_webshop_orders_account')
CREATE INDEX IX_ZendaWeb_webshop_orders_account ON {{q}}.ZendaWeb_webshop_orders_log(account_id, created_at DESC, id DESC);

