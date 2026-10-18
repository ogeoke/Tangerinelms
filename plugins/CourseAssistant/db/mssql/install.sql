IF OBJECT_ID('courseassistant_index', 'U') IS NULL
BEGIN
    CREATE TABLE courseassistant_index (
        course_id INT NOT NULL PRIMARY KEY,
        tenant_id INT NULL,
        signature CHAR(40) NOT NULL,
        summary_json NVARCHAR(MAX) NULL,
        indexed_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_index_tenant ON courseassistant_index (tenant_id)
END;

IF OBJECT_ID('courseassistant_chunks', 'U') IS NULL
BEGIN
    CREATE TABLE courseassistant_chunks (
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
    CREATE UNIQUE INDEX cassist_chunk_once ON courseassistant_chunks (course_id, source_id, sort_order)
    CREATE INDEX cassist_chunk_hash ON courseassistant_chunks (content_hash)
    CREATE INDEX cassist_chunk_tenant ON courseassistant_chunks (tenant_id)
END;

IF OBJECT_ID('courseassistant_events', 'U') IS NULL
BEGIN
    CREATE TABLE courseassistant_events (
        id INT IDENTITY(1,1) PRIMARY KEY,
        event_type NVARCHAR(32) NOT NULL,
        user_id INT NOT NULL,
        details_json NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_event_type ON courseassistant_events (event_type, created_at)
END;

IF OBJECT_ID('courseassistant_memory', 'U') IS NULL
BEGIN
    CREATE TABLE courseassistant_memory (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        course_id INT NOT NULL,
        tenant_id INT NULL,
        thread_id INT NOT NULL DEFAULT 0,
        role NVARCHAR(10) NOT NULL,
        content NVARCHAR(2000) NOT NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_memory_learner ON courseassistant_memory (user_id, course_id, id)
    CREATE INDEX cassist_memory_thread ON courseassistant_memory (thread_id, id)
    CREATE INDEX cassist_memory_age ON courseassistant_memory (created_at)
END;

IF OBJECT_ID('courseassistant_threads', 'U') IS NULL
BEGIN
    CREATE TABLE courseassistant_threads (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        course_id INT NOT NULL,
        tenant_id INT NULL,
        title NVARCHAR(80) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX cassist_thread_learner ON courseassistant_threads (user_id, course_id, updated_at)
    CREATE INDEX cassist_thread_age ON courseassistant_threads (updated_at)
END;
