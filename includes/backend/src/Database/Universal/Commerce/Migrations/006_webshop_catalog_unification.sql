-- Schema only. Legacy adoption is a separate, explicit, reviewed operation.
-- No game tables, existing definitions, listings or order history are changed.
IF COL_LENGTH(N'{{schema}}.ZendaWeb_core_products', 'max_additional') IS NULL
ALTER TABLE {{q}}.ZendaWeb_core_products ADD max_additional TINYINT NOT NULL
 CONSTRAINT DF_core_product_maxadd DEFAULT 7 CONSTRAINT CK_core_product_maxadd CHECK(max_additional <= 7);
IF COL_LENGTH(N'{{schema}}.ZendaWeb_core_products', 'stack_sizes') IS NULL
ALTER TABLE {{q}}.ZendaWeb_core_products ADD stack_sizes NVARCHAR(255) NOT NULL
 CONSTRAINT DF_core_product_stacks DEFAULT '[1]' CONSTRAINT CK_core_product_stacks CHECK(ISJSON(stack_sizes)=1);
IF COL_LENGTH(N'{{schema}}.ZendaWeb_core_listings', 'category_id') IS NULL
ALTER TABLE {{q}}.ZendaWeb_core_listings ADD category_id INT NULL
 CONSTRAINT FK_core_listing_category REFERENCES {{q}}.ZendaWeb_webshop_categories(id);
IF COL_LENGTH(N'{{schema}}.ZendaWeb_core_listings', 'pricing_rules') IS NULL
ALTER TABLE {{q}}.ZendaWeb_core_listings ADD pricing_rules NVARCHAR(MAX) NOT NULL
 CONSTRAINT DF_core_listing_pricing DEFAULT '{}' CONSTRAINT CK_core_listing_pricing CHECK(ISJSON(pricing_rules)=1);
IF COL_LENGTH(N'{{schema}}.ZendaWeb_core_listings', 'is_featured') IS NULL
ALTER TABLE {{q}}.ZendaWeb_core_listings ADD is_featured BIT NOT NULL CONSTRAINT DF_core_listing_featured DEFAULT 0;
IF COL_LENGTH(N'{{schema}}.ZendaWeb_webshop_orders_log', 'catalog_listing_id') IS NULL
ALTER TABLE {{q}}.ZendaWeb_webshop_orders_log ADD catalog_listing_id INT NULL;
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_legacy_webshop_map', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_core_legacy_webshop_map (
 target_kind VARCHAR(16) NOT NULL CHECK(target_kind IN ('product','package')),
 legacy_id INT NOT NULL,
 target_id INT NOT NULL,
 listing_id INT NOT NULL REFERENCES {{q}}.ZendaWeb_core_listings(id),
 source_hash CHAR(64) NOT NULL,
 created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
 PRIMARY KEY(target_kind, legacy_id),
 UNIQUE(listing_id)
);