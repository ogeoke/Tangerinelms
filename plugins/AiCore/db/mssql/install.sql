IF OBJECT_ID('aicore_embeddings', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_embeddings (
        content_hash CHAR(64) NOT NULL,
        model NVARCHAR(64) NOT NULL,
        dimensions INT NOT NULL,
        vector_data NVARCHAR(MAX) NOT NULL,
        created_at DATETIME DEFAULT GETDATE(),
        CONSTRAINT pk_aicore_embeddings PRIMARY KEY (content_hash, model, dimensions)
    )
END;

IF OBJECT_ID('aicore_rate_limits', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_rate_limits (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        scope NVARCHAR(40) NOT NULL,
        window_started_at DATETIME NOT NULL,
        request_count INT NOT NULL DEFAULT 0,
        CONSTRAINT aicore_rate_user_scope UNIQUE (user_id, scope)
    )
END;

IF OBJECT_ID('aicore_usage', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_usage (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        plugin NVARCHAR(40) NOT NULL,
        kind NVARCHAR(16) NOT NULL,
        tokens INT NOT NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX aicore_usage_month ON aicore_usage (tenant_id, created_at)
END;
