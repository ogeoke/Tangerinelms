IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_request')
BEGIN
  CREATE TABLE learning_course_request (
    id INT IDENTITY(1,1) PRIMARY KEY,
    course_name VARCHAR(255) NOT NULL,
    hours_training VARCHAR(25) NOT NULL,
    durations VARCHAR(255) NOT NULL,
    price_tag DECIMAL(11,0) NOT NULL DEFAULT 0,
    num_of_users INT,
    total DECIMAL(11,0),
    course_id VARCHAR(255) NOT NULL,
    request_status int NOT NULL DEFAULT 0,
    [timestamp] DATETIME2 NOT NULL DEFAULT GETDATE(),
    users_name VARCHAR(250),
  )
END;

-- PluginmanagerAdm imports this file when updating the plugin (1.1: free course library and orders).
-- Keep every statement idempotent because the same file runs on future updates.

-- Zercom side: the free courses that are offered to the client sites
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'marketplace_library_course')
BEGIN
    CREATE TABLE marketplace_library_course (
        id INT IDENTITY(1,1) PRIMARY KEY,
        title NVARCHAR(255) NOT NULL,
        summary NVARCHAR(500) NULL,
        description NVARCHAR(MAX) NULL,
        category NVARCHAR(100) NULL,
        hours DECIMAL(6,1) NOT NULL DEFAULT 0,
        language VARCHAR(20) NULL,
        image_file VARCHAR(255) NULL,
        package_file VARCHAR(255) NOT NULL,
        package_size BIGINT NOT NULL DEFAULT 0,
        package_sha256 CHAR(64) NOT NULL,
        version INT NOT NULL DEFAULT 1,
        terms NVARCHAR(500) NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        created_by INT NULL,
        created_at DATETIME2 NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME2 NULL,
        published_at DATETIME2 NULL
    )
END;

-- Zercom side: the client sites allowed to read the library (the key itself is never stored, only its hash)
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'marketplace_library_site')
BEGIN
    CREATE TABLE marketplace_library_site (
        id INT IDENTITY(1,1) PRIMARY KEY,
        name NVARCHAR(150) NOT NULL,
        key_hash CHAR(64) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'active',
        created_by INT NULL,
        created_at DATETIME2 NOT NULL DEFAULT GETDATE(),
        last_seen_at DATETIME2 NULL
    )
END;

-- Zercom side: which site took which course (one row for each download)
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'marketplace_library_download')
BEGIN
    CREATE TABLE marketplace_library_download (
        id INT IDENTITY(1,1) PRIMARY KEY,
        site_id INT NOT NULL,
        course_id INT NOT NULL,
        version INT NOT NULL DEFAULT 1,
        downloaded_at DATETIME2 NOT NULL DEFAULT GETDATE()
    )
END;

-- Client side: what the administrator asked for (a free course of the library, or a partner course) and how far it is
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'marketplace_order')
BEGIN
    CREATE TABLE marketplace_order (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        source VARCHAR(10) NOT NULL DEFAULT 'free',
        remote_id VARCHAR(64) NOT NULL,
        remote_version INT NULL,
        title NVARCHAR(255) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'requested',
        num_users INT NULL,
        price DECIMAL(11,2) NULL,
        local_course_id INT NULL,
        requested_by INT NULL,
        requested_at DATETIME2 NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME2 NULL,
        failure NVARCHAR(255) NULL
    )
END;
