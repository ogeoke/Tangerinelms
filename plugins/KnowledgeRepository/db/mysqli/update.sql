-- Knowledge Repository 1.2.0: tenant ownership and Global Knowledge (see docs/MULTITENANCY.md).
-- PluginmanagerAdm imports this file when updating the plugin, and install.sql repeats it for tables
-- that already exist. Keep every statement idempotent because the same file runs on future updates.
-- Existing rows stay platform-owned (tenant_id NULL) and never become global (is_global 0);
-- Plugin::update() then assigns tenant ownership where it can be proven.

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_items' AND COLUMN_NAME = 'tenant_id') = 0, 'ALTER TABLE knowledge_items ADD tenant_id INT NULL', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_items' AND COLUMN_NAME = 'is_global') = 0, 'ALTER TABLE knowledge_items ADD is_global SMALLINT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_categories' AND COLUMN_NAME = 'tenant_id') = 0, 'ALTER TABLE knowledge_categories ADD tenant_id INT NULL', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_categories' AND COLUMN_NAME = 'is_global') = 0, 'ALTER TABLE knowledge_categories ADD is_global SMALLINT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_tags' AND COLUMN_NAME = 'tenant_id') = 0, 'ALTER TABLE knowledge_tags ADD tenant_id INT NULL', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_views' AND COLUMN_NAME = 'tenant_id') = 0, 'ALTER TABLE knowledge_views ADD tenant_id INT NULL', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_items' AND INDEX_NAME = 'kr_item_tenant') = 0, 'CREATE INDEX kr_item_tenant ON knowledge_items (tenant_id, status)', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_items' AND INDEX_NAME = 'kr_item_global') = 0, 'CREATE INDEX kr_item_global ON knowledge_items (is_global, status)', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_categories' AND INDEX_NAME = 'kr_cat_tenant') = 0, 'CREATE INDEX kr_cat_tenant ON knowledge_categories (tenant_id, is_global)', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_tags' AND INDEX_NAME = 'kr_tag_tenant') = 0, 'CREATE INDEX kr_tag_tenant ON knowledge_tags (tenant_id)', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;

SET @kr_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_views' AND INDEX_NAME = 'kr_view_tenant') = 0, 'CREATE INDEX kr_view_tenant ON knowledge_views (tenant_id, action, viewed_at)', 'SELECT 1');
PREPARE kr_stmt FROM @kr_sql;
EXECUTE kr_stmt;
DEALLOCATE PREPARE kr_stmt;
