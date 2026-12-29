-- ============================================================
-- WebEngine CMS - Support Tickets
-- ============================================================

IF NOT EXISTS (SELECT 1 FROM sys.tables WHERE name = 'ZendaWeb_SUPPORT_TICKETS')
BEGIN
	CREATE TABLE [dbo].[ZendaWeb_SUPPORT_TICKETS](
		[id] [int] IDENTITY(1,1) NOT NULL,
		[user_id] [int] NOT NULL,
		[username] [nvarchar](20) NULL,
		[category] [nvarchar](100) NULL,
		[subject] [nvarchar](200) NOT NULL,
		[message] [nvarchar](4000) NOT NULL,
		[status] [nvarchar](20) NOT NULL CONSTRAINT [DF_ZendaWeb_SUPPORT_TICKETS_status] DEFAULT ('open'),
		[created_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_SUPPORT_TICKETS_created] DEFAULT (GETDATE()),
		[updated_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_SUPPORT_TICKETS_updated] DEFAULT (GETDATE()),
	CONSTRAINT [PK_ZendaWeb_SUPPORT_TICKETS] PRIMARY KEY CLUSTERED ([id] ASC)
	);
	CREATE INDEX [IX_ZendaWeb_SUPPORT_TICKETS_user] ON [dbo].[ZendaWeb_SUPPORT_TICKETS] ([user_id]);
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.tables WHERE name = 'ZendaWeb_SUPPORT_TICKET_REPLIES')
BEGIN
	CREATE TABLE [dbo].[ZendaWeb_SUPPORT_TICKET_REPLIES](
		[id] [int] IDENTITY(1,1) NOT NULL,
		[ticket_id] [int] NOT NULL,
		[user_id] [int] NULL,
		[username] [nvarchar](20) NULL,
		[is_admin] [int] NOT NULL CONSTRAINT [DF_ZendaWeb_SUPPORT_TICKET_REPLIES_isadmin] DEFAULT ((0)),
		[message] [nvarchar](4000) NOT NULL,
		[created_at] [datetime] NOT NULL CONSTRAINT [DF_ZendaWeb_SUPPORT_TICKET_REPLIES_created] DEFAULT (GETDATE()),
	CONSTRAINT [PK_ZendaWeb_SUPPORT_TICKET_REPLIES] PRIMARY KEY CLUSTERED ([id] ASC)
	);
	CREATE INDEX [IX_ZendaWeb_SUPPORT_TICKET_REPLIES_ticket] ON [dbo].[ZendaWeb_SUPPORT_TICKET_REPLIES] ([ticket_id]);
END
GO