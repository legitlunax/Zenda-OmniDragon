-- Website-owned evidence and claims on the configured MuOnline database.
-- No emulator tables, procedures, triggers, registrations, ownership or gameplay are modified.
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
IF OBJECT_ID('dbo.ZendaWeb_CASTLE_SIEGE_CYCLES','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_CASTLE_SIEGE_CYCLES (
        id int IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_CS_CYCLES PRIMARY KEY,
        cycle_key varchar(128) NOT NULL,
        map_group int NOT NULL CONSTRAINT CK_ZendaWeb_CS_CYCLE_GROUP CHECK(map_group BETWEEN 0 AND 32767),
        cycle_start char(10) NOT NULL, cycle_end char(10) NOT NULL,
        state varchar(24) NOT NULL CONSTRAINT CK_ZendaWeb_CS_CYCLE_STATE CHECK(state IN ('observing','prepared','frozen','ending','verified','unverified','conflict')),
        winner_guild_id int NULL, winner_guild_name varchar(8) NULL, verified_at bigint NULL,
        -- JSON is ASCII with Unicode escapes, avoiding legacy ODBC wide-data conversion.
        payload varchar(max) NOT NULL CONSTRAINT CK_ZendaWeb_CS_CYCLE_PAYLOAD CHECK(DATALENGTH(payload)<=2097152),
        CONSTRAINT UQ_ZendaWeb_CS_CYCLE_KEY UNIQUE(cycle_key),
        CONSTRAINT UQ_ZendaWeb_CS_CYCLE_NATIVE UNIQUE(map_group,cycle_start,cycle_end),
        CONSTRAINT CK_ZendaWeb_CS_CYCLE_DATES CHECK(cycle_end>cycle_start),
        CONSTRAINT CK_ZendaWeb_CS_VERIFIED_RESULT CHECK(state<>'verified' OR (winner_guild_id IS NOT NULL AND winner_guild_id>0 AND winner_guild_name IS NOT NULL AND verified_at IS NOT NULL AND verified_at>0))
    );
    CREATE INDEX IX_ZendaWeb_CS_CYCLE_HISTORY ON dbo.ZendaWeb_CASTLE_SIEGE_CYCLES(cycle_start,id);
    CREATE INDEX IX_ZendaWeb_CS_CYCLE_WINNER ON dbo.ZendaWeb_CASTLE_SIEGE_CYCLES(map_group,state,winner_guild_id);
END;
IF OBJECT_ID('dbo.ZendaWeb_CASTLE_SIEGE_AWARDS','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_CASTLE_SIEGE_AWARDS (
        id int IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_CS_AWARDS PRIMARY KEY,
        cycle_id int NOT NULL REFERENCES dbo.ZendaWeb_CASTLE_SIEGE_CYCLES(id),
        -- Stable MEMB_INFO.memb_guid snapshot; no foreign key to a game-owned table.
        user_id int NOT NULL CONSTRAINT CK_ZendaWeb_CS_AWARD_USER CHECK(user_id>0),
        username varchar(10) NOT NULL,
        role varchar(12) NOT NULL CONSTRAINT CK_ZendaWeb_CS_AWARD_ROLE CHECK(role IN ('master','member')),
        rewards varchar(max) NOT NULL CONSTRAINT CK_ZendaWeb_CS_AWARD_REWARDS CHECK(DATALENGTH(rewards)<=2097152),
        event_label varchar(2048) NOT NULL, guild_name varchar(8) NOT NULL,
        status varchar(12) NOT NULL CONSTRAINT CK_ZendaWeb_CS_AWARD_STATUS CHECK(status IN ('available','claimed','revoked')),
        expires_at bigint NOT NULL CONSTRAINT CK_ZendaWeb_CS_AWARD_EXPIRY CHECK(expires_at>0), claimed_at bigint NULL,
        CONSTRAINT UQ_ZendaWeb_CS_AWARD_ACCOUNT UNIQUE(cycle_id,user_id),
        CONSTRAINT CK_ZendaWeb_CS_AWARD_CLAIM CHECK((status='claimed' AND claimed_at IS NOT NULL AND claimed_at>0) OR (status<>'claimed' AND claimed_at IS NULL))
    );
    CREATE INDEX IX_ZendaWeb_CS_AWARD_USER ON dbo.ZendaWeb_CASTLE_SIEGE_AWARDS(user_id,status,id);
END;
IF OBJECT_ID('dbo.ZendaWeb_CASTLE_SIEGE_REGISTRATIONS','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_CASTLE_SIEGE_REGISTRATIONS (
        id int IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_CS_REGISTRATIONS PRIMARY KEY,
        cycle_key varchar(128) NOT NULL, guild_id int NOT NULL,
        user_id int NOT NULL CONSTRAINT CK_ZendaWeb_CS_REG_USER CHECK(user_id>0),
        map_group int NOT NULL CONSTRAINT CK_ZendaWeb_CS_REG_GROUP CHECK(map_group BETWEEN 0 AND 32767),
        status varchar(12) NOT NULL CONSTRAINT CK_ZendaWeb_CS_REG_STATUS CHECK(status IN ('pending','approved','rejected','cancelled')),
        payload varchar(max) NOT NULL CONSTRAINT CK_ZendaWeb_CS_REG_PAYLOAD CHECK(DATALENGTH(payload)<=2097152),
        CONSTRAINT CK_ZendaWeb_CS_REG_GUILD CHECK(guild_id>0),
        CONSTRAINT UQ_ZendaWeb_CS_REG_GUILD UNIQUE(cycle_key,guild_id)
    );
    CREATE INDEX IX_ZendaWeb_CS_REG_GROUP ON dbo.ZendaWeb_CASTLE_SIEGE_REGISTRATIONS(map_group,id);
END;
IF OBJECT_ID('dbo.ZendaWeb_CASTLE_SIEGE_AUDIT','U') IS NULL
BEGIN
    CREATE TABLE dbo.ZendaWeb_CASTLE_SIEGE_AUDIT (
        id bigint IDENTITY(1,1) NOT NULL CONSTRAINT PK_ZendaWeb_CS_AUDIT PRIMARY KEY,
        actor varchar(64) NOT NULL, action varchar(48) NOT NULL,
        context varchar(max) NOT NULL CONSTRAINT CK_ZendaWeb_CS_AUDIT_CONTEXT CHECK(DATALENGTH(context)<=16384),
        created_at bigint NOT NULL
    );
    CREATE INDEX IX_ZendaWeb_CS_AUDIT_CREATED ON dbo.ZendaWeb_CASTLE_SIEGE_AUDIT(created_at,id);
END;
