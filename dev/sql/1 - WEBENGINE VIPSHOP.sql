/* Selected connection owns the database. No hardcoded database name. */
/* =====================================================================
   WEBENGINE VIP SHOP - Orders table
   Temporal VIP (Bronze/Silver/Gold) + Cryptocurrency-style coins shop:
     - WCoinC / WCoinP / GoblinPoint / Ruud  (CashShopData)
     - VIP ranks stored in MEMB_INFO (AccountLevel / AccountExpireDate)
   ===================================================================== */
IF OBJECT_ID(N'[dbo].[ZendaWeb_VIPSHOP_ORDERS]', N'U') IS NULL
BEGIN
CREATE TABLE [dbo].[ZendaWeb_VIPSHOP_ORDERS](
	[order_id] [int] IDENTITY(1,1) NOT NULL,
	[order_token] [varchar](64) NOT NULL,
	[user_id] [int] NOT NULL,
	[username] [varchar](20) NOT NULL,
	[product_code] [varchar](50) NOT NULL,
	[product_type] [varchar](10) NOT NULL,
	[product_name] [varchar](100) NOT NULL,
	[credits_type] [varchar](20) NULL,
	[credits_amount] [int] NULL,
	[vip_level] [tinyint] NULL,
	[vip_days] [int] NULL,
	[price] [decimal](10, 2) NOT NULL,
	[currency] [varchar](10) NOT NULL,
	[gateway] [varchar](20) NOT NULL,
	[gateway_txn_id] [varchar](100) NULL,
	[status] [varchar](20) NOT NULL CONSTRAINT [DF_VIPSHOP_STATUS] DEFAULT ('pending'),
	[delivered] [tinyint] NOT NULL CONSTRAINT [DF_VIPSHOP_DELIVERED] DEFAULT ((0)),
	[ip] [varchar](45) NULL,
	[created_at] [datetime] NOT NULL CONSTRAINT [DF_VIPSHOP_CREATED] DEFAULT (getdate()),
	[paid_at] [datetime] NULL,
	[updated_at] [datetime] NULL,
	CONSTRAINT [PK_ZendaWeb_VIPSHOP_ORDERS] PRIMARY KEY CLUSTERED ([order_id] ASC)
) ON [PRIMARY]
END
GO

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE object_id = OBJECT_ID(N'[dbo].[ZendaWeb_VIPSHOP_ORDERS]') AND name = N'IX_VIPSHOP_TOKEN')
CREATE UNIQUE NONCLUSTERED INDEX [IX_VIPSHOP_TOKEN] ON [dbo].[ZendaWeb_VIPSHOP_ORDERS] ([order_token] ASC)
GO

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE object_id = OBJECT_ID(N'[dbo].[ZendaWeb_VIPSHOP_ORDERS]') AND name = N'IX_VIPSHOP_USER')
CREATE NONCLUSTERED INDEX [IX_VIPSHOP_USER] ON [dbo].[ZendaWeb_VIPSHOP_ORDERS] ([user_id] ASC)
GO

/* Ruud support: add missing Ruud column to CashShopData (used by the Ruud pack) */
IF COL_LENGTH('dbo.CashShopData', 'Ruud') IS NULL
BEGIN
	ALTER TABLE [dbo].[CashShopData] ADD [Ruud] [int] NOT NULL CONSTRAINT [DF_CashShopData_Ruud] DEFAULT ((0))
END
GO
