IF OBJECT_ID('knowledge_categories', 'U') IS NULL BEGIN CREATE TABLE knowledge_categories (id INT IDENTITY(1,1) PRIMARY KEY, parent_id INT NULL, name NVARCHAR(255) NOT NULL, slug NVARCHAR(191) NOT NULL, description NVARCHAR(MAX) NULL, status NVARCHAR(20) NOT NULL DEFAULT 'active', sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_items', 'U') IS NULL BEGIN CREATE TABLE knowledge_items (id INT IDENTITY(1,1) PRIMARY KEY, title NVARCHAR(255) NOT NULL, slug NVARCHAR(191) NOT NULL, type NVARCHAR(20) NOT NULL DEFAULT 'general', summary NVARCHAR(MAX) NULL, status NVARCHAR(20) NOT NULL DEFAULT 'draft', category_id INT NULL, is_featured BIT NOT NULL DEFAULT 0, created_by INT NULL, updated_by INT NULL, published_at DATETIME NULL, expiry_date DATE NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_contents', 'U') IS NULL BEGIN CREATE TABLE knowledge_contents (id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, content_type NVARCHAR(20) NOT NULL DEFAULT 'html', title NVARCHAR(255) NULL, description NVARCHAR(MAX) NULL, source_type NVARCHAR(20) NULL, content NVARCHAR(MAX) NULL, sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_faq_items', 'U') IS NULL BEGIN CREATE TABLE knowledge_faq_items (id INT IDENTITY(1,1) PRIMARY KEY, content_id INT NOT NULL, question NVARCHAR(MAX) NOT NULL, answer NVARCHAR(MAX) NOT NULL, sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_tags', 'U') IS NULL BEGIN CREATE TABLE knowledge_tags (id INT IDENTITY(1,1) PRIMARY KEY, name NVARCHAR(100) NOT NULL, slug NVARCHAR(100) NOT NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_item_tag', 'U') IS NULL BEGIN CREATE TABLE knowledge_item_tag (knowledge_item_id INT NOT NULL, tag_id INT NOT NULL, PRIMARY KEY (knowledge_item_id, tag_id)) END;
IF OBJECT_ID('knowledge_item_relations', 'U') IS NULL BEGIN CREATE TABLE knowledge_item_relations (id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, related_item_id INT NOT NULL, relation_type NVARCHAR(20) NOT NULL DEFAULT 'related', created_at DATETIME DEFAULT GETDATE()) END;
IF OBJECT_ID('knowledge_attachments', 'U') IS NULL BEGIN CREATE TABLE knowledge_attachments (id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT NULL, original_filename NVARCHAR(255) NOT NULL, stored_filename NVARCHAR(255) NOT NULL, mime_type NVARCHAR(127) DEFAULT '', file_size BIGINT NOT NULL DEFAULT 0, storage_path NVARCHAR(255) NOT NULL DEFAULT '', download_count INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL) END;
IF OBJECT_ID('knowledge_views', 'U') IS NULL BEGIN CREATE TABLE knowledge_views (id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, user_id INT NULL, platform NVARCHAR(10) NOT NULL DEFAULT 'web', action NVARCHAR(20) NOT NULL DEFAULT 'view', viewed_at DATETIME DEFAULT GETDATE()) END;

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
