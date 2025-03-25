-- Activate

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_pollquiz_users')
BEGIN
    CREATE TABLE learning_tiga_pollquiz_users (
        id INT IDENTITY(1,1) PRIMARY KEY,
        item_id INT NOT NULL,
        item_type VARCHAR(10) NULL,
        user_ids NVARCHAR(MAX) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;