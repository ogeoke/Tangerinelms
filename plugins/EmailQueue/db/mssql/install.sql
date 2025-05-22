-- Install
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_email_queue')
BEGIN
    CREATE TABLE core_email_queue (
        id INT IDENTITY(1,1) PRIMARY KEY,
        recipient NVARCHAR(255) NOT NULL,
        sender NVARCHAR(255) NULL,
        subject NVARCHAR(255) NOT NULL,
        body NVARCHAR(MAX) NOT NULL,
        attachments NVARCHAR(MAX) NULL,
        params NVARCHAR(MAX) NULL,
        status NVARCHAR(20) NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        max_attempts INT NOT NULL DEFAULT 3,
        last_error NVARCHAR(MAX) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

CREATE INDEX idx_email_queue_status ON core_email_queue (status);
CREATE INDEX idx_email_queue_recipient ON core_email_queue (recipient);
