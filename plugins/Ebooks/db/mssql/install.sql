-- Ebooks (SQL Server). Every table carries tenant_id (0 = the main site / a single-company installation).

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_category' AND xtype = 'U')
CREATE TABLE ebk_category (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    name NVARCHAR(150) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT GETDATE(),
    CONSTRAINT ebk_category_once UNIQUE (tenant_id, name)
);

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_book' AND xtype = 'U')
CREATE TABLE ebk_book (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    title NVARCHAR(255) NOT NULL,
    author NVARCHAR(255) NOT NULL DEFAULT '',
    description NVARCHAR(MAX) NULL,
    category_id BIGINT NULL,
    format VARCHAR(10) NOT NULL,
    file_key VARCHAR(80) NOT NULL,
    original_name NVARCHAR(255) NOT NULL DEFAULT '',
    size_bytes BIGINT NOT NULL DEFAULT 0,
    pages INT NULL,
    cover_key VARCHAR(80) NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    allow_download TINYINT NOT NULL DEFAULT 0,
    watermark TINYINT NOT NULL DEFAULT 1,
    due_date DATE NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT GETDATE(),
    updated_at DATETIME NULL DEFAULT GETDATE(),
    published_at DATETIME NULL
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'ebk_book_status' AND object_id = OBJECT_ID('ebk_book'))
CREATE INDEX ebk_book_status ON ebk_book (tenant_id, status);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'ebk_book_category' AND object_id = OBJECT_ID('ebk_book'))
CREATE INDEX ebk_book_category ON ebk_book (tenant_id, category_id);

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_progress' AND xtype = 'U')
CREATE TABLE ebk_progress (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    position INT NOT NULL DEFAULT 1,
    total INT NOT NULL DEFAULT 0,
    percent INT NOT NULL DEFAULT 0,
    started_at DATETIME NULL DEFAULT GETDATE(),
    last_read_at DATETIME NULL DEFAULT GETDATE(),
    finished_at DATETIME NULL,
    CONSTRAINT ebk_progress_once UNIQUE (tenant_id, book_id, user_id)
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'ebk_progress_user' AND object_id = OBJECT_ID('ebk_progress'))
CREATE INDEX ebk_progress_user ON ebk_progress (tenant_id, user_id);

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_favourite' AND xtype = 'U')
CREATE TABLE ebk_favourite (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME NULL DEFAULT GETDATE(),
    CONSTRAINT ebk_favourite_once UNIQUE (tenant_id, book_id, user_id)
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'ebk_favourite_user' AND object_id = OBJECT_ID('ebk_favourite'))
CREATE INDEX ebk_favourite_user ON ebk_favourite (tenant_id, user_id);

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_assignment' AND xtype = 'U')
CREATE TABLE ebk_assignment (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    target_idst INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT GETDATE(),
    CONSTRAINT ebk_assignment_once UNIQUE (tenant_id, book_id, target_idst)
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'ebk_assignment_target' AND object_id = OBJECT_ID('ebk_assignment'))
CREATE INDEX ebk_assignment_target ON ebk_assignment (tenant_id, target_idst);
