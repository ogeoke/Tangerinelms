CREATE TABLE IF NOT EXISTS learning_course_request (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_name VARCHAR(255) NOT NULL,
    hours_training VARCHAR(25) NOT NULL,
    durations VARCHAR(255) NOT NULL,
    price_tag DECIMAL(11,0) NOT NULL DEFAULT 0,
    num_of_users INT,
    total DECIMAL(11,0),
    course_id VARCHAR(255) NOT NULL,
    request_status INT NOT NULL DEFAULT 0,
    timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    users_name VARCHAR(250)
);

-- PluginmanagerAdm imports this file when updating the plugin (1.1: free course library and orders).
-- Keep every statement idempotent because the same file runs on future updates.

-- Zercom side: the free courses that are offered to the client sites
CREATE TABLE IF NOT EXISTS marketplace_library_course (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    summary VARCHAR(500) NULL,
    description TEXT NULL,
    category VARCHAR(100) NULL,
    hours DECIMAL(6,1) NOT NULL DEFAULT 0,
    language VARCHAR(20) NULL,
    image_file VARCHAR(255) NULL,
    package_file VARCHAR(255) NOT NULL,
    package_size BIGINT NOT NULL DEFAULT 0,
    package_sha256 CHAR(64) NOT NULL,
    version INT NOT NULL DEFAULT 1,
    terms VARCHAR(500) NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    published_at DATETIME NULL,
    KEY marketplace_library_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zercom side: the client sites allowed to read the library (the key itself is never stored, only its hash)
CREATE TABLE IF NOT EXISTS marketplace_library_site (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    key_hash CHAR(64) NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'active',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zercom side: which site took which course (one row for each download)
CREATE TABLE IF NOT EXISTS marketplace_library_download (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    course_id INT NOT NULL,
    version INT NOT NULL DEFAULT 1,
    downloaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY marketplace_download_course (course_id),
    KEY marketplace_download_site (site_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Client side: what the administrator asked for (a free course of the library, or a partner course) and how far it is
CREATE TABLE IF NOT EXISTS marketplace_order (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'free',
    remote_id VARCHAR(64) NOT NULL,
    remote_version INT NULL,
    title VARCHAR(255) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'requested',
    num_users INT NULL,
    price DECIMAL(11,2) NULL,
    local_course_id INT NULL,
    requested_by INT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    failure VARCHAR(255) NULL,
    KEY marketplace_order_remote (source, remote_id),
    KEY marketplace_order_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
