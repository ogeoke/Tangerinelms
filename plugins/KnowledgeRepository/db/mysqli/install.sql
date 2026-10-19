CREATE TABLE IF NOT EXISTS knowledge_categories (id INT AUTO_INCREMENT PRIMARY KEY, parent_id INT DEFAULT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(191) NOT NULL, description TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, UNIQUE KEY kr_cat_slug (slug), KEY kr_cat_parent (parent_id), KEY kr_cat_status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_items (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(191) NOT NULL, type VARCHAR(20) NOT NULL DEFAULT 'general', summary TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', category_id INT DEFAULT NULL, is_featured TINYINT(1) NOT NULL DEFAULT 0, created_by INT DEFAULT NULL, updated_by INT DEFAULT NULL, published_at DATETIME DEFAULT NULL, expiry_date DATE DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, UNIQUE KEY kr_item_slug (slug), KEY kr_item_type (type), KEY kr_item_status (status), KEY kr_item_category (category_id), KEY kr_item_published (published_at), KEY kr_item_featured (is_featured)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_contents (id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, content_type VARCHAR(20) NOT NULL DEFAULT 'html', title VARCHAR(255) DEFAULT NULL, description TEXT NULL, source_type VARCHAR(20) DEFAULT NULL, content LONGTEXT NULL, sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, KEY kr_cont_item (knowledge_item_id), KEY kr_cont_type (content_type)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_faq_items (id INT AUTO_INCREMENT PRIMARY KEY, content_id INT NOT NULL, question TEXT NOT NULL, answer LONGTEXT NOT NULL, sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, KEY kr_faq_content_id (content_id), KEY kr_faq_sort_order (content_id, sort_order)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_tags (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, UNIQUE KEY kr_tag_slug (slug), KEY kr_tag_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_item_tag (knowledge_item_id INT NOT NULL, tag_id INT NOT NULL, PRIMARY KEY (knowledge_item_id, tag_id), KEY kr_it_tag (tag_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_item_relations (id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, related_item_id INT NOT NULL, relation_type VARCHAR(20) NOT NULL DEFAULT 'related', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY kr_rel_pair (knowledge_item_id, related_item_id), KEY kr_rel_related (related_item_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_attachments (id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT DEFAULT NULL, original_filename VARCHAR(255) NOT NULL, stored_filename VARCHAR(255) NOT NULL, mime_type VARCHAR(127) DEFAULT '', file_size BIGINT NOT NULL DEFAULT 0, storage_path VARCHAR(255) NOT NULL DEFAULT '', download_count INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, KEY kr_att_item (knowledge_item_id), KEY kr_att_content (content_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS knowledge_views (id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, user_id INT DEFAULT NULL, platform VARCHAR(10) NOT NULL DEFAULT 'web', action VARCHAR(20) NOT NULL DEFAULT 'view', viewed_at DATETIME DEFAULT CURRENT_TIMESTAMP, KEY kr_view_item (knowledge_item_id), KEY kr_view_user (user_id), KEY kr_view_action (action)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
