-- ============================================================
-- WebEngine CMS - VoteShop (Vote Exchange)
-- Tables for the vote-click ledger, points balances and reward redemptions.
-- Run against the WebEngine (WEBENGINE_*) schema.
-- ============================================================

IF NOT EXISTS (SELECT 1 FROM sys.tables WHERE name = 'ZendaWeb_VOTESHOP_VOTE_LOG')
BEGIN
	CREATE TABLE [dbo].[ZendaWeb_VOTESHOP_VOTE_LOG](
		[id] [int] IDENTITY(1,1) NOT NULL,
		[user_id] [int] NOT NULL,
		[username] [nvarchar](10) NULL,
		[vote_site] [int] NOT NULL,
		[points] [int] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_VOTE_LOG_points] DEFAULT ((0)),
		[credit_reference] [varchar](32) NULL,
		[credit_name] [nvarchar](120) NULL,
		[ip] [nvarchar](45) NULL,
		[created_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_VOTE_LOG_created] DEFAULT (GETDATE()),
	CONSTRAINT [PK_ZendaWeb_VOTESHOP_VOTE_LOG] PRIMARY KEY CLUSTERED ([id] ASC)
	);
	CREATE INDEX [IX_ZendaWeb_VOTESHOP_VOTE_LOG_user_site] ON [dbo].[ZendaWeb_VOTESHOP_VOTE_LOG] ([user_id], [vote_site]);
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.tables WHERE name = 'ZendaWeb_VOTESHOP_POINTS')
BEGIN
	CREATE TABLE [dbo].[ZendaWeb_VOTESHOP_POINTS](
		[user_id] [int] NOT NULL,
		[username] [nvarchar](10) NULL,
		[points] [int] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_POINTS_points] DEFAULT ((0)),
		[created_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_POINTS_created] DEFAULT (GETDATE()),
		[updated_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_POINTS_updated] DEFAULT (GETDATE()),
	CONSTRAINT [PK_ZendaWeb_VOTESHOP_POINTS] PRIMARY KEY CLUSTERED ([user_id] ASC)
	);
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.tables WHERE name = 'ZendaWeb_VOTESHOP_REDEMPTIONS')
BEGIN
	CREATE TABLE [dbo].[ZendaWeb_VOTESHOP_REDEMPTIONS](
		[id] [int] IDENTITY(1,1) NOT NULL,
		[user_id] [int] NOT NULL,
		[username] [nvarchar](10) NULL,
		[reward_code] [nvarchar](50) NOT NULL,
		[reward_type] [nvarchar](10) NOT NULL,
		[reward_name] [nvarchar](50) NULL,
		[vip_level] [int] NULL,
		[vip_days] [int] NULL,
		[credits_type] [nvarchar](20) NULL,
		[credits_amount] [int] NULL,
		[points_spent] [int] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_REDEMPTIONS_spent] DEFAULT ((0)),
		[credit_reference] [varchar](32) NULL,
		[credit_name] [nvarchar](120) NULL,
		[delivered] [int] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_REDEMPTIONS_delivered] DEFAULT ((0)),
		[created_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_VOTESHOP_REDEMPTIONS_created] DEFAULT (GETDATE()),
	CONSTRAINT [PK_ZendaWeb_VOTESHOP_REDEMPTIONS] PRIMARY KEY CLUSTERED ([id] ASC)
	);
	CREATE INDEX [IX_ZendaWeb_VOTESHOP_REDEMPTIONS_user] ON [dbo].[ZendaWeb_VOTESHOP_REDEMPTIONS] ([user_id]);
END
GO
