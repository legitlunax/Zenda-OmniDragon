IF OBJECT_ID('dbo.ZendaWeb_CHARACTER_ACTIONS','U') IS NULL
CREATE TABLE dbo.ZendaWeb_CHARACTER_ACTIONS (
 RequestID varchar(48) NOT NULL PRIMARY KEY,
 AccountID varchar(10) NOT NULL,
 CharacterName varchar(10) NOT NULL,
 Action varchar(20) NOT NULL,
 NewName varchar(10) NOT NULL,
 CreatedAt datetime NOT NULL DEFAULT GETDATE()
);
