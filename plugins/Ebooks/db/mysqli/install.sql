-- Ebooks. Every table carries tenant_id (0 = the main site / a single-company installation).

-- the categories the administrators sort the books in
CREATE TABLE IF NOT EXISTS ebk_category (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    name VARCHAR(150) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ebk_category_once (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the books: the file is kept under a random name in the files folder of the LMS (never by the name it came with), served only by the plugin after the checks
CREATE TABLE IF NOT EXISTS ebk_book (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT NULL,
    category_id BIGINT NULL,
    format VARCHAR(10) NOT NULL,
    file_key VARCHAR(80) NOT NULL,
    original_name VARCHAR(255) NOT NULL DEFAULT '',
    size_bytes BIGINT NOT NULL DEFAULT 0,
    pages INT NULL,
    cover_key VARCHAR(80) NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    allow_download TINYINT NOT NULL DEFAULT 0,
    watermark TINYINT NOT NULL DEFAULT 1,
    due_date DATE NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ebk_book_status (tenant_id, status),
    KEY ebk_book_category (tenant_id, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- where each person is in each book: position is the page (PDF) or the chapter (EPUB), 1-based, and percent is 0 to 100
CREATE TABLE IF NOT EXISTS ebk_progress (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    position INT NOT NULL DEFAULT 1,
    total INT NOT NULL DEFAULT 0,
    percent INT NOT NULL DEFAULT 0,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_read_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ebk_progress_once (tenant_id, book_id, user_id),
    KEY ebk_progress_user (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ebk_favourite (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ebk_favourite_once (tenant_id, book_id, user_id),
    KEY ebk_favourite_user (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- required reading: what was chosen for a book with the people selector (the idst of a user, a group, an organization chart node, a company role or a level).
-- Who it is assigned to is worked out when it is needed, so a person who joins a chosen department or group gets the book at once.
CREATE TABLE IF NOT EXISTS ebk_assignment (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    book_id BIGINT NOT NULL,
    target_idst INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ebk_assignment_once (tenant_id, book_id, target_idst),
    KEY ebk_assignment_target (tenant_id, target_idst)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
