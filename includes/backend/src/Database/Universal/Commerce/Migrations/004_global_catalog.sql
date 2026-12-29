-- Version 004: Global Item Catalog, Packages and Channel Listings
-- One canonical definition of every sellable item and package. Channels
-- (webshop, VIP store, community rewards, gift codes, lottery) no longer own
-- item definitions; they reference this catalog and set only a price.
-- No GameServer table is created or modified.

-- 1. Global products: the canonical sellable item, with no price and no channel.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_products (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_core_products PRIMARY KEY,
 sku VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_core_products_sku UNIQUE,
 title NVARCHAR(120) NOT NULL,
 description NVARCHAR(500) NULL,
 item_group TINYINT NOT NULL CONSTRAINT CK_ZendaWeb_core_products_group CHECK(item_group >= 0 AND item_group <= 31),
 item_index SMALLINT NOT NULL CONSTRAINT CK_ZendaWeb_core_products_index CHECK(item_index >= 0),
 item_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_level DEFAULT 0,
 item_additional TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_add DEFAULT 0,
 item_skill BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_skill DEFAULT 0,
 item_luck BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_luck DEFAULT 0,
 item_excellent TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_exc DEFAULT 0,
 item_ancient TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_ancient DEFAULT 0,
 item_harmony TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_harmony DEFAULT 0,
 item_option380 BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_opt380 DEFAULT 0,
 item_sockets NVARCHAR(100) NOT NULL CONSTRAINT DF_ZendaWeb_core_products_sockets DEFAULT '',
 item_durability TINYINT NULL,
 class_mask INT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_class DEFAULT 0,
 min_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_minlvl DEFAULT 0,
 max_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_maxlvl DEFAULT 255,
 is_stackable BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_stack DEFAULT 0,
 image_key VARCHAR(190) NULL,
 allow_skill BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_allskill DEFAULT 0,
 allow_luck BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_allluck DEFAULT 0,
 allow_ancient BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_allancient DEFAULT 0,
 allow_harmony BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_allharmony DEFAULT 0,
 allow_option380 BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_allopt380 DEFAULT 0,
 max_sockets TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_maxsock DEFAULT 0,
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_enabled DEFAULT 1,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_products_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_products_updated DEFAULT SYSUTCDATETIME()
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name=N'IX_ZendaWeb_core_products_item')
CREATE INDEX IX_ZendaWeb_core_products_item ON {{q}}.ZendaWeb_core_products(item_group, item_index);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name=N'IX_ZendaWeb_core_products_enabled')
CREATE INDEX IX_ZendaWeb_core_products_enabled ON {{q}}.ZendaWeb_core_products(is_enabled, item_group, item_index);

-- 2. Global packages: a bundle of products and raw items.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_packages', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_packages (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_core_packages PRIMARY KEY,
 code VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_core_packages_code UNIQUE,
 name NVARCHAR(120) NOT NULL,
 description NVARCHAR(500) NULL,
 image_key VARCHAR(190) NULL,
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_packages_enabled DEFAULT 1,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_packages_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_packages_updated DEFAULT SYSUTCDATETIME()
);

-- 3. Package members. A member either points at a global product, in which
-- case it inherits that product's definition, or it carries a raw item.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_package_items', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_package_items (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_core_package_items PRIMARY KEY,
 package_id INT NOT NULL CONSTRAINT FK_ZendaWeb_core_pkgitem_pkg REFERENCES {{q}}.ZendaWeb_core_packages(id),
 product_id INT NULL CONSTRAINT FK_ZendaWeb_core_pkgitem_product REFERENCES {{q}}.ZendaWeb_core_products(id),
 item_group TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_group DEFAULT 0,
 item_index SMALLINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_index DEFAULT 0,
 item_level TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_level DEFAULT 0,
 item_additional TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_add DEFAULT 0,
 item_skill BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_skill DEFAULT 0,
 item_luck BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_luck DEFAULT 0,
 item_excellent TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_exc DEFAULT 0,
 item_ancient TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_ancient DEFAULT 0,
 item_harmony TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_harmony DEFAULT 0,
 item_option380 BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_opt380 DEFAULT 0,
 item_sockets NVARCHAR(100) NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_sockets DEFAULT '',
 item_durability TINYINT NULL,
 quantity INT NOT NULL CONSTRAINT CK_ZendaWeb_core_pkgitem_qty CHECK(quantity > 0 AND quantity <= 1000) CONSTRAINT DF_ZendaWeb_core_pkgitem_qty DEFAULT 1,
 sort_order INT NOT NULL CONSTRAINT DF_ZendaWeb_core_pkgitem_sort DEFAULT 0
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_core_package_items') AND name=N'IX_ZendaWeb_core_pkgitem_package')
CREATE INDEX IX_ZendaWeb_core_pkgitem_package ON {{q}}.ZendaWeb_core_package_items(package_id, sort_order, id);
-- 4. Channel listings: who sells what, for how much. A listing never owns an
-- item definition; it points at a global product or package and sets a price.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_listings', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_listings (
 id INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_core_listings PRIMARY KEY,
 channel VARCHAR(30) NOT NULL CONSTRAINT CK_ZendaWeb_core_listings_channel CHECK(channel IN ('webshop','vipstore','rewards','gifts','lottery')),
 target_kind VARCHAR(16) NOT NULL CONSTRAINT CK_ZendaWeb_core_listings_kind CHECK(target_kind IN ('product','package')),
 target_id INT NOT NULL,
 currency_code VARCHAR(20) NOT NULL,
 price BIGINT NOT NULL CONSTRAINT CK_ZendaWeb_core_listings_price CHECK(price >= 0 AND price <= 2000000000),
 label NVARCHAR(120) NULL,
 description NVARCHAR(500) NULL,
 min_tier TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_tier DEFAULT 0,
 class_mask INT NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_class DEFAULT 0,
 stock_limit INT NULL,
 sold_count INT NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_sold DEFAULT 0,
 sort_order INT NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_sort DEFAULT 0,
 release_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_release DEFAULT SYSUTCDATETIME(),
 is_enabled BIT NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_enabled DEFAULT 1,
 created_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_created DEFAULT SYSUTCDATETIME(),
 updated_at DATETIME2 NOT NULL CONSTRAINT DF_ZendaWeb_core_listings_updated DEFAULT SYSUTCDATETIME(),
 CONSTRAINT UQ_ZendaWeb_core_listings_target UNIQUE(channel, target_kind, target_id)
);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_core_listings') AND name=N'IX_ZendaWeb_core_listings_channel')
CREATE INDEX IX_ZendaWeb_core_listings_channel ON {{q}}.ZendaWeb_core_listings(channel, is_enabled, sort_order, id);

-- 5. Adopt the existing Webshop catalog so nothing is lost in the move. The
-- webshop becomes a channel of the global catalog instead of owning it, and its
-- existing price becomes the webshop listing price.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_items', N'U') IS NOT NULL
   AND NOT EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_products)
BEGIN
    INSERT INTO {{q}}.ZendaWeb_core_products
        (sku, title, item_group, item_index, item_level, item_additional, item_skill, item_luck,
         item_excellent, item_ancient, item_harmony, item_option380, item_sockets, item_durability,
         class_mask, min_level, max_level, is_stackable, allow_skill, allow_luck, allow_ancient,
         allow_harmony, allow_option380, max_sockets, is_enabled, created_at, updated_at)
    SELECT
        sku, COALESCE(title, sku), item_group, item_index, 0, 0, 0, 0,
        0, 0, 0, 0, '', NULL,
        class_mask, min_level, max_level, is_stackable, allow_skill, allow_luck, allow_ancient,
        allow_harmony, allow_option380, max_sockets, is_enabled, created_at, updated_at
    FROM {{q}}.ZendaWeb_webshop_items;
END;

IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_packages', N'U') IS NOT NULL
   AND NOT EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_packages)
BEGIN
    INSERT INTO {{q}}.ZendaWeb_core_packages (code, name, description, is_enabled, created_at, updated_at)
    SELECT code, name, description, is_enabled, created_at, updated_at
    FROM {{q}}.ZendaWeb_webshop_packages;
END;

IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_package_items', N'U') IS NOT NULL
   AND EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_packages)
   AND NOT EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_package_items)
BEGIN
    INSERT INTO {{q}}.ZendaWeb_core_package_items
        (package_id, product_id, item_group, item_index, item_level, item_additional, item_skill,
         item_luck, item_excellent, item_ancient, item_harmony, item_option380, item_sockets,
         item_durability, quantity, sort_order)
    SELECT
        core_pkg.id,
        (SELECT p.id FROM {{q}}.ZendaWeb_core_products p
          WHERE p.item_group = pi.item_group AND p.item_index = pi.item_index),
        pi.item_group, pi.item_index, pi.item_level, pi.item_additional, pi.item_skill,
        pi.item_luck, pi.item_excellent, pi.item_ancient, pi.item_harmony, pi.item_option380,
        pi.item_sockets, pi.item_durability, 1, pi.sort_order
    FROM {{q}}.ZendaWeb_webshop_package_items pi
    INNER JOIN {{q}}.ZendaWeb_webshop_packages wp ON wp.id = pi.package_id
    INNER JOIN {{q}}.ZendaWeb_core_packages core_pkg ON core_pkg.code = wp.code;
END;

IF OBJECT_ID(N'{{schema}}.ZendaWeb_webshop_items', N'U') IS NOT NULL
   AND EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_products)
   AND NOT EXISTS(SELECT 1 FROM {{q}}.ZendaWeb_core_listings)
BEGIN
    INSERT INTO {{q}}.ZendaWeb_core_listings
        (channel, target_kind, target_id, currency_code, price, label, description, min_tier,
         class_mask, stock_limit, sold_count, sort_order, release_at, is_enabled, created_at, updated_at)
    SELECT
        'webshop', 'product', p.id, wi.currency_code, wi.base_price, p.title, NULL, wi.tier,
        wi.class_mask, wi.stock_limit, wi.sold_count, wi.popularity, wi.release_at, wi.is_enabled,
        wi.created_at, wi.updated_at
    FROM {{q}}.ZendaWeb_webshop_items wi
    INNER JOIN {{q}}.ZendaWeb_core_products p ON p.sku = wi.sku;
END;