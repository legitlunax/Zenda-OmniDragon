/* Run in the same MuOnline database as ZendaWeb_VIPSHOP_ORDERS. Safe to rerun. */
IF OBJECT_ID(N'dbo.ZendaWeb_VIPSHOP_ORDERS', N'U') IS NULL
    THROW 50000, 'Install the base VIPShop orders table first.', 1;
GO
IF COL_LENGTH('dbo.ZendaWeb_VIPSHOP_ORDERS', 'tebex_binding') IS NULL
    ALTER TABLE dbo.ZendaWeb_VIPSHOP_ORDERS ADD tebex_binding varchar(1000) NULL;
GO
IF COL_LENGTH('dbo.ZendaWeb_VIPSHOP_ORDERS', 'tebex_basket') IS NULL
    ALTER TABLE dbo.ZendaWeb_VIPSHOP_ORDERS ADD tebex_basket varchar(100) NULL;
GO
IF COL_LENGTH('dbo.ZendaWeb_VIPSHOP_ORDERS', 'tebex_checkout_url') IS NULL
    ALTER TABLE dbo.ZendaWeb_VIPSHOP_ORDERS ADD tebex_checkout_url varchar(1000) NULL;
GO
