
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga')
BEGIN
    CREATE TABLE learning_tiga (
        id INT IDENTITY(1,1) PRIMARY KEY,
        title VARCHAR(255) NULL,
        description TEXT NULL,
        start_date_time DATETIME NULL,
        end_date_time DATETIME NULL,
        created_by INT,
        status TINYINT DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
        FOREIGN KEY (created_by) REFERENCES core_user (idst)
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_comments')
BEGIN
  CREATE TABLE learning_tiga_comments (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_idst INT,  -- Nullable
      tiga_id INT,  -- Nullable
      comment VARCHAR(255) NULL,
      status TINYINT DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT GETDATE(),
      updated_at DATETIME NOT NULL DEFAULT GETDATE(),

      FOREIGN KEY (user_idst) REFERENCES core_user (idst),
      FOREIGN KEY (tiga_id) REFERENCES learning_tiga (id)
  )
END;

-- Setting Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_settings')
BEGIN
  CREATE TABLE learning_tiga_settings (
      id INT PRIMARY KEY IDENTITY,
      tab_name NVARCHAR(255),
      field_name NVARCHAR(255),
      field_value NVARCHAR(255) NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Points Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_points')
BEGIN
  CREATE TABLE learning_tiga_points (
      id INT PRIMARY KEY IDENTITY,
      user_idst INT FOREIGN KEY REFERENCES core_user(idst),
      login_points INT NULL DEFAULT 0,
      login_counts INT NULL DEFAULT 0,
      course_points INT NULL DEFAULT 0,
      course_counts INT NULL DEFAULT 0,
      last_course_id INT NULL DEFAULT 0,
      certificate_points INT NULL DEFAULT 0,
      certificate_counts INT NULL DEFAULT 0,
      last_certificate_id INT NULL DEFAULT 0,
      test_points INT NULL DEFAULT 0,
      test_counts INT NULL DEFAULT 0,
      last_test_id INT NULL DEFAULT 0,
      discussion_points INT NULL DEFAULT 0,
      discussion_counts INT NULL DEFAULT 0,
      last_discussion_id INT NULL DEFAULT 0,
      competence_points INT NULL DEFAULT 0,
      competence_counts INT NULL DEFAULT 0,
      last_competence_id INT NULL DEFAULT 0,
      year_received INT NULL DEFAULT 0,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Badges Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_badges')
BEGIN
  CREATE TABLE learning_tiga_badges (
      id INT PRIMARY KEY IDENTITY,
      title NVARCHAR(255) NOT NULL,
      description NVARCHAR(MAX),
      type NVARCHAR(255) NOT NULL,
      threshold INT NULL DEFAULT 0,
      default_filename NVARCHAR(MAX),
      filename NVARCHAR(MAX) NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- User Badges Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_userbadges')
BEGIN
  CREATE TABLE learning_tiga_userbadges (
      id INT PRIMARY KEY IDENTITY,
      user_idst INT FOREIGN KEY REFERENCES core_user(idst),
      badge_id INT FOREIGN KEY REFERENCES learning_tiga_badges(id),
      year_received INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;


-- Levels Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_levels')
BEGIN
  CREATE TABLE learning_tiga_levels (
      id INT PRIMARY KEY IDENTITY,
      user_idst INT FOREIGN KEY REFERENCES core_user(idst),
      user_level INT NULL DEFAULT 0,
      prev_points INT NULL  DEFAULT 0,
      prev_badgecount INT NULL  DEFAULT 0,
      prev_coursecount INT NULL  DEFAULT 0,
      year_received INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Leaderboard Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_leaderboard')
BEGIN
  CREATE TABLE learning_tiga_leaderboard (
      id INT PRIMARY KEY IDENTITY,
      user_idst INT FOREIGN KEY REFERENCES core_user(idst),
      total_points INT NULL,
      total_badges INT NULL,
      current_level INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_notification')
BEGIN
    CREATE TABLE learning_tiga_notification (
        id INT PRIMARY KEY IDENTITY,
        title NVARCHAR(255),
        event NVARCHAR(255),
        course_filter NVARCHAR(MAX),
        recipient_type NVARCHAR(50),
        recipients NVARCHAR(MAX),
        body NVARCHAR(MAX),
        allow_comment BIT DEFAULT 0,
        status BIT DEFAULT 0,
        start_date DATE NULL,
        end_date DATE NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END;
