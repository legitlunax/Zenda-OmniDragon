-- Version 005: Global product constraints
-- The global product definition gains the excellent options constraint the
-- WebShop catalogue already carries: how many excellent options a buyer
-- must and may choose, and which ones.
--
-- The level constraint keeps the WebShop meaning as well. It is the item
-- upgrade level, and the highest item level the item format carries is +15,
-- so the old 255 placeholder was never a level. The column default follows
-- it, so a row written outside the application carries a real level.
--
-- Nothing is rewritten. An existing product keeps every value it holds, and
-- the next save brings a level that is not an item level into range. No
-- GameServer table is created or modified.

IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name = N'min_exc_options')
    ALTER TABLE {{q}}.ZendaWeb_core_products ADD min_exc_options TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_minexc DEFAULT 0;

IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name = N'max_exc_options')
    ALTER TABLE {{q}}.ZendaWeb_core_products ADD max_exc_options TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_maxexc DEFAULT 6;

IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name = N'allowed_exc_mask')
    ALTER TABLE {{q}}.ZendaWeb_core_products ADD allowed_exc_mask TINYINT NOT NULL CONSTRAINT DF_ZendaWeb_core_products_excmask DEFAULT 63;

-- The same rule the WebShop catalogue already enforces on the same columns.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE parent_object_id = OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name = N'CK_ZendaWeb_core_products_exc')
    -- Compile after the ADD COLUMN statements above have executed.
    EXEC sys.sp_executesql N'ALTER TABLE {{q}}.ZendaWeb_core_products WITH CHECK ADD CONSTRAINT CK_ZendaWeb_core_products_exc
        CHECK(min_exc_options <= max_exc_options AND max_exc_options <= 6 AND allowed_exc_mask <= 63);';

-- The level default follows the level the item format carries.
IF OBJECT_ID(N'{{schema}}.ZendaWeb_core_products', N'U') IS NOT NULL
   AND EXISTS (SELECT 1 FROM sys.default_constraints WHERE parent_object_id = OBJECT_ID(N'{{schema}}.ZendaWeb_core_products') AND name = N'DF_ZendaWeb_core_products_maxlvl')
BEGIN
    ALTER TABLE {{q}}.ZendaWeb_core_products DROP CONSTRAINT DF_ZendaWeb_core_products_maxlvl;
    ALTER TABLE {{q}}.ZendaWeb_core_products ALTER COLUMN max_level TINYINT NOT NULL;
    ALTER TABLE {{q}}.ZendaWeb_core_products ADD CONSTRAINT DF_ZendaWeb_core_products_maxlvl DEFAULT 15 FOR max_level;
END
