-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
IF COL_LENGTH('core_tickets', 'reported_on') IS NULL
    ALTER TABLE core_tickets ADD reported_on DATE NULL;
