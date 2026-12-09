-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
-- update() fills this table, and a plugin that was already active never runs activate.sql again
IF OBJECT_ID('core_tickets_support_emails', 'U') IS NULL
    CREATE TABLE core_tickets_support_emails (
        id INT IDENTITY(1,1) PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    );
IF COL_LENGTH('core_tickets', 'reported_on') IS NULL
    ALTER TABLE core_tickets ADD reported_on DATE NULL;
