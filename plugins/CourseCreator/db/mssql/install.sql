IF OBJECT_ID('coursecreator_drafts', 'U') IS NULL
BEGIN
    CREATE TABLE coursecreator_drafts (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        course_id INT NOT NULL,
        kind NVARCHAR(16) NOT NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'draft',
        created_by INT NOT NULL,
        content_json NVARCHAR(MAX) NOT NULL,
        sources_json NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME NULL
    )
    CREATE INDEX ccreator_draft_course ON coursecreator_drafts (course_id, created_at)
    CREATE INDEX ccreator_draft_tenant ON coursecreator_drafts (tenant_id)
END;
