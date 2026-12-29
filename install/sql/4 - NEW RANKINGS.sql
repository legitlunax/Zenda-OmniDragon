-- WebEngine NewRankings Module - Table Creation
-- Run this on your Me_MuOnline database

IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='ZendaWeb_NEWRANKINGS' AND xtype='U')
BEGIN
	CREATE TABLE ZendaWeb_NEWRANKINGS (
		id INT IDENTITY(1,1) PRIMARY KEY,
		title VARCHAR(100) NOT NULL,
		slug VARCHAR(50) NOT NULL UNIQUE,
		query_type VARCHAR(20) NOT NULL DEFAULT 'table',
		query_select VARCHAR(500) NOT NULL,
		query_from VARCHAR(200) NOT NULL,
		query_join VARCHAR(500) NULL,
		query_where VARCHAR(500) NULL,
		query_orderby VARCHAR(200) NOT NULL,
		results_limit INT NOT NULL DEFAULT 25,
		cache_ttl INT NOT NULL DEFAULT 300,
		display_template VARCHAR(50) NOT NULL DEFAULT 'simple_list',
		columns_definition TEXT NULL,
		is_active INT NOT NULL DEFAULT 1,
		sort_order INT NOT NULL DEFAULT 0,
		created_at DATETIME DEFAULT GETDATE(),
		updated_at DATETIME DEFAULT GETDATE()
	);
	
END;