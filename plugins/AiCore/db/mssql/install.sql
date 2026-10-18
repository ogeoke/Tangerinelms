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

IF OBJECT_ID('aicore_unanswered', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_unanswered (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        plugin NVARCHAR(40) NOT NULL,
        course_id INT NOT NULL,
        question_key CHAR(40) NOT NULL,
        question NVARCHAR(300) NOT NULL,
        times INT NOT NULL DEFAULT 1,
        status NVARCHAR(12) NOT NULL DEFAULT 'open',
        draft_id INT NULL,
        first_seen DATETIME NOT NULL,
        last_seen DATETIME NOT NULL
    )
    CREATE INDEX aicore_unanswered_course ON aicore_unanswered (course_id, status, last_seen)
    CREATE INDEX aicore_unanswered_key ON aicore_unanswered (course_id, question_key)
END;

IF OBJECT_ID('aicore_tenant_limits', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_tenant_limits (
        tenant_id INT NOT NULL PRIMARY KEY,
        token_limit BIGINT NOT NULL,
        updated_at DATETIME DEFAULT GETDATE()
    )
END;

IF OBJECT_ID('aicore_limit_notices', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_limit_notices (
        tenant_id INT NOT NULL,
        month_key CHAR(7) NOT NULL,
        level INT NOT NULL,
        notified_at DATETIME DEFAULT GETDATE(),
        CONSTRAINT pk_aicore_limit_notices PRIMARY KEY (tenant_id, month_key, level)
    )
END;

IF OBJECT_ID('aicore_usage_month', 'U') IS NULL
    CREATE TABLE aicore_usage_month (
        tenant_id INT NOT NULL,
        month_key CHAR(7) NOT NULL,
        tokens BIGINT NOT NULL DEFAULT 0,
        CONSTRAINT aicore_usage_month_pk PRIMARY KEY (tenant_id, month_key)
    );

IF OBJECT_ID('aicore_user_day', 'U') IS NULL
    CREATE TABLE aicore_user_day (
        user_id INT NOT NULL,
        day_key CHAR(10) NOT NULL,
        tokens BIGINT NOT NULL DEFAULT 0,
        CONSTRAINT aicore_user_day_pk PRIMARY KEY (user_id, day_key)
    );
