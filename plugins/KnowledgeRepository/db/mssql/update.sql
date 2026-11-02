-- Knowledge Repository 1.2.0: tenant ownership and Global Knowledge (see docs/MULTITENANCY.md).
-- PluginmanagerAdm imports this file when updating the plugin, and install.sql repeats it for tables
-- that already exist. Keep every statement idempotent because the same file runs on future updates.
-- Existing rows stay platform-owned (tenant_id NULL) and never become global (is_global 0);
-- Plugin::update() then assigns tenant ownership where it can be proven.

IF COL_LENGTH('knowledge_items', 'tenant_id') IS NULL
    ALTER TABLE knowledge_items ADD tenant_id INT NULL;

IF COL_LENGTH('knowledge_items', 'is_global') IS NULL
    ALTER TABLE knowledge_items ADD is_global SMALLINT NOT NULL CONSTRAINT df_kr_items_is_global DEFAULT 0;

IF COL_LENGTH('knowledge_categories', 'tenant_id') IS NULL
    ALTER TABLE knowledge_categories ADD tenant_id INT NULL;

IF COL_LENGTH('knowledge_categories', 'is_global') IS NULL
    ALTER TABLE knowledge_categories ADD is_global SMALLINT NOT NULL CONSTRAINT df_kr_categories_is_global DEFAULT 0;

IF COL_LENGTH('knowledge_tags', 'tenant_id') IS NULL
    ALTER TABLE knowledge_tags ADD tenant_id INT NULL;

IF COL_LENGTH('knowledge_views', 'tenant_id') IS NULL
    ALTER TABLE knowledge_views ADD tenant_id INT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kr_item_tenant' AND object_id = OBJECT_ID('knowledge_items'))
    CREATE INDEX kr_item_tenant ON knowledge_items (tenant_id, status);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kr_item_global' AND object_id = OBJECT_ID('knowledge_items'))
    CREATE INDEX kr_item_global ON knowledge_items (is_global, status);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kr_cat_tenant' AND object_id = OBJECT_ID('knowledge_categories'))
    CREATE INDEX kr_cat_tenant ON knowledge_categories (tenant_id, is_global);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kr_tag_tenant' AND object_id = OBJECT_ID('knowledge_tags'))
    CREATE INDEX kr_tag_tenant ON knowledge_tags (tenant_id);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kr_view_tenant' AND object_id = OBJECT_ID('knowledge_views'))
    CREATE INDEX kr_view_tenant ON knowledge_views (tenant_id, action, viewed_at);
