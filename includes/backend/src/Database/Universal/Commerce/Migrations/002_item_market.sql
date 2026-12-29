-- Version 002: Player Item Market
-- Provides isolated marketplace listing records referencing Core escrow locks and currencies.
-- No GameServer table is created or modified.

IF OBJECT_ID(N'{{schema}}.ZendaWeb_market_listings', N'U') IS NULL
CREATE TABLE {{q}}.ZendaWeb_market_listings (
 id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_market_listings PRIMARY KEY,
 listing_uuid VARCHAR(64) NOT NULL CONSTRAINT UQ_ZendaWeb_market_uuid UNIQUE,
 seller_account VARCHAR(10) NOT NULL,
 seller_character VARCHAR(10) NULL,
 item_lock_id BIGINT NULL CONSTRAINT FK_ZendaWeb_market_lock REFERENCES {{q}}.ZendaWeb_item_locks(id) ON DELETE SET NULL,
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

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_market_listings') AND name=N'IX_ZendaWeb_market_browse')
CREATE INDEX IX_ZendaWeb_market_browse ON {{q}}.ZendaWeb_market_listings(status, expires_at, item_group, item_level, price, id DESC);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_market_listings') AND name=N'IX_ZendaWeb_market_seller')
CREATE INDEX IX_ZendaWeb_market_seller ON {{q}}.ZendaWeb_market_listings(seller_account, status, created_at DESC);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_market_listings') AND name=N'IX_ZendaWeb_market_buyer')
CREATE INDEX IX_ZendaWeb_market_buyer ON {{q}}.ZendaWeb_market_listings(buyer_account, status, sold_at DESC);

IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'{{schema}}.ZendaWeb_market_listings') AND name=N'IX_ZendaWeb_market_lock')
CREATE INDEX IX_ZendaWeb_market_lock ON {{q}}.ZendaWeb_market_listings(item_lock_id);
