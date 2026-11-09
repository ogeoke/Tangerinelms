IF OBJECT_ID('knowledge_chat_chunks', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_chunks (
        id INT IDENTITY(1,1) PRIMARY KEY,
        knowledge_item_id INT NOT NULL,
        content_id INT NULL,
        faq_item_id INT NULL,
        attachment_id INT NULL,
        chunk_type NVARCHAR(32) NOT NULL,
        title NVARCHAR(255) NOT NULL,
        content NVARCHAR(MAX) NOT NULL,
        content_hash CHAR(64) NOT NULL,
        metadata_json NVARCHAR(MAX) NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME NULL
    )
    CREATE INDEX kchat_chunk_item ON knowledge_chat_chunks (knowledge_item_id)
    CREATE INDEX kchat_chunk_content ON knowledge_chat_chunks (content_id)
    CREATE INDEX kchat_chunk_faq ON knowledge_chat_chunks (faq_item_id)
    CREATE INDEX kchat_chunk_attachment ON knowledge_chat_chunks (attachment_id)
    CREATE INDEX kchat_chunk_type ON knowledge_chat_chunks (chunk_type)
    CREATE INDEX kchat_chunk_hash ON knowledge_chat_chunks (content_hash)
END;

IF OBJECT_ID('knowledge_chat_conversations', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_conversations (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        title NVARCHAR(255) NOT NULL,
        title_is_custom SMALLINT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX kchat_conv_user ON knowledge_chat_conversations (user_id)
    CREATE INDEX kchat_conv_updated ON knowledge_chat_conversations (updated_at)
    CREATE INDEX kchat_conv_user_archive ON knowledge_chat_conversations (user_id, archived_at)
END;

IF OBJECT_ID('knowledge_chat_messages', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_messages (
        id INT IDENTITY(1,1) PRIMARY KEY,
        conversation_id INT NOT NULL,
        role NVARCHAR(16) NOT NULL,
        message NVARCHAR(MAX) NOT NULL,
        sources_json NVARCHAR(MAX) NULL,
        token_usage INT NULL,
        status NVARCHAR(24) NOT NULL DEFAULT 'answered',
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX kchat_msg_conv ON knowledge_chat_messages (conversation_id)
    CREATE INDEX kchat_msg_role ON knowledge_chat_messages (role)
    CREATE INDEX kchat_msg_status ON knowledge_chat_messages (status)
END;

IF OBJECT_ID('knowledge_chat_feedback', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_feedback (
        id INT IDENTITY(1,1) PRIMARY KEY,
        message_id INT NOT NULL,
        user_id INT NOT NULL,
        rating SMALLINT NOT NULL,
        comment NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX kchat_feedback_once ON knowledge_chat_feedback (message_id, user_id)
    CREATE INDEX kchat_feedback_rating ON knowledge_chat_feedback (rating)
END;

IF OBJECT_ID('knowledge_chat_rate_limits', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_rate_limits (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        window_started_at DATETIME NOT NULL,
        request_count INT NOT NULL DEFAULT 0
    )
    CREATE UNIQUE INDEX kchat_rate_user ON knowledge_chat_rate_limits (user_id)
END;

IF OBJECT_ID('knowledge_chat_events', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_events (
        id INT IDENTITY(1,1) PRIMARY KEY,
        event_type NVARCHAR(32) NOT NULL,
        user_id INT NULL,
        conversation_id INT NULL,
        details_json NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX kchat_event_type ON knowledge_chat_events (event_type)
    CREATE INDEX kchat_event_created ON knowledge_chat_events (created_at)
END;

IF OBJECT_ID('knowledge_chat_unanswered', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_unanswered (
        id INT IDENTITY(1,1) PRIMARY KEY,
        normalized_question NVARCHAR(191) NOT NULL,
        sample_question NVARCHAR(500) NOT NULL,
        occurrence_count INT NOT NULL DEFAULT 1,
        last_confidence_level NVARCHAR(16) NOT NULL,
        best_match_item_id INT NULL,
        best_match_score DECIMAL(10,2) NULL,
        first_seen_at DATETIME NOT NULL,
        last_seen_at DATETIME NOT NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'open',
        resolved_knowledge_item_id INT NULL,
        resolved_at DATETIME NULL,
        resolved_by INT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    )
    CREATE UNIQUE INDEX kchat_unanswered_question ON knowledge_chat_unanswered (normalized_question)
    CREATE INDEX kchat_unanswered_priority ON knowledge_chat_unanswered (status, occurrence_count, last_seen_at)
    CREATE INDEX kchat_unanswered_resolution ON knowledge_chat_unanswered (resolved_knowledge_item_id)
END;


-- ---- the AI engine (usage count, limits, embeddings, unanswered questions): formerly the AI Core plugin ----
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


IF COL_LENGTH('knowledge_chat_conversations', 'course_id') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD course_id INT NULL, tenant_id INT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_conv_course' AND object_id = OBJECT_ID('knowledge_chat_conversations'))
    CREATE INDEX kchat_conv_course ON knowledge_chat_conversations (user_id, course_id, archived_at);

-- ---- help inside a course: the course content index (formerly the Course Assistant plugin) ----
IF OBJECT_ID('knowledge_course_index', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_course_index (
        course_id INT NOT NULL PRIMARY KEY,
        tenant_id INT NULL,
        signature CHAR(40) NOT NULL,
        summary_json NVARCHAR(MAX) NULL,
        indexed_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_index_tenant ON knowledge_course_index (tenant_id)
END;

IF OBJECT_ID('knowledge_course_chunks', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_course_chunks (
        id INT IDENTITY(1,1) PRIMARY KEY,
        course_id INT NOT NULL,
        tenant_id INT NULL,
        source_id INT NOT NULL,
        source_title NVARCHAR(255) NOT NULL,
        source_type NVARCHAR(32) NOT NULL,
        title NVARCHAR(255) NOT NULL,
        content NVARCHAR(MAX) NOT NULL,
        content_hash CHAR(64) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX cassist_chunk_once ON knowledge_course_chunks (course_id, source_id, sort_order)
    CREATE INDEX cassist_chunk_hash ON knowledge_course_chunks (content_hash)
    CREATE INDEX cassist_chunk_tenant ON knowledge_course_chunks (tenant_id)
END;

IF OBJECT_ID('knowledge_course_events', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_course_events (
        id INT IDENTITY(1,1) PRIMARY KEY,
        event_type NVARCHAR(32) NOT NULL,
        user_id INT NOT NULL,
        details_json NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_event_type ON knowledge_course_events (event_type, created_at)
END;

-- token top-ups: the bundles the platform sells, what clients asked for and paid, and the bought tokens that carry over until used (tenant 0 is the platform)
IF OBJECT_ID('aicore_token_tiers', 'U') IS NULL
    CREATE TABLE aicore_token_tiers (
        id INT IDENTITY(1,1) PRIMARY KEY,
        name NVARCHAR(80) NOT NULL,
        tokens BIGINT NOT NULL,
        price DECIMAL(14,2) NOT NULL,
        currency CHAR(3) NOT NULL DEFAULT 'NGN',
        active TINYINT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    );

IF OBJECT_ID('aicore_topups', 'U') IS NULL
BEGIN
    CREATE TABLE aicore_topups (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL,
        tier_id INT NULL,
        tier_name NVARCHAR(80) NOT NULL,
        tokens BIGINT NOT NULL,
        price DECIMAL(14,2) NOT NULL,
        currency CHAR(3) NOT NULL,
        method VARCHAR(12) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        reference VARCHAR(40) NOT NULL,
        provider_ref VARCHAR(100) NULL,
        po_number NVARCHAR(80) NULL,
        note NVARCHAR(500) NULL,
        requested_by INT NULL,
        requested_at DATETIME DEFAULT GETDATE(),
        paid_at DATETIME NULL,
        decided_by INT NULL,
        decided_at DATETIME NULL,
        CONSTRAINT aicore_topups_ref UNIQUE (reference)
    );
    CREATE INDEX aicore_topups_tenant ON aicore_topups (tenant_id, status);
END;

IF OBJECT_ID('aicore_token_credit', 'U') IS NULL
    CREATE TABLE aicore_token_credit (
        tenant_id INT NOT NULL PRIMARY KEY,
        balance BIGINT NOT NULL DEFAULT 0,
        purchased BIGINT NOT NULL DEFAULT 0,
        updated_at DATETIME DEFAULT GETDATE()
    );
