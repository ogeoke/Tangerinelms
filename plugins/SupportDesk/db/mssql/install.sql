-- Install
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_tickets')
BEGIN
    CREATE TABLE core_tickets (
        id INT IDENTITY(1,1) PRIMARY KEY,
        ticket_id VARCHAR(50) NOT NULL UNIQUE,
        user_id INT NOT NULL,
        requested_by INT NULL,
        category_id INT NOT NULL,
        subject VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        priority VARCHAR(10) NOT NULL CHECK (priority IN ('Low', 'Medium', 'High', 'Urgent')),
        status VARCHAR(20) NOT NULL CHECK (status IN ('Open', 'In Progress', 'Waiting for Customer', 'Resolved', 'Closed')),
        reported_on DATE NULL,
        due_date DATE NULL,
        resolution_summary NVARCHAR(MAX) NULL,
        last_reply DATETIME NULL,
        last_updated_by INT NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_categories')
BEGIN
    CREATE TABLE core_ticket_categories (
        id INT IDENTITY(1,1) PRIMARY KEY,
        category_name VARCHAR(100) NOT NULL UNIQUE,
        sla INT NULL,
        priority VARCHAR(100) NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END

-- Create core_ticket_responses table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_responses')
BEGIN
    CREATE TABLE core_ticket_responses (
        id INT IDENTITY(1,1) PRIMARY KEY,
        ticket_id VARCHAR(50) NOT NULL,
        user_id INT NOT NULL,
        user_type VARCHAR(10) NOT NULL CHECK (user_type IN ('User', 'Agent')),
        is_internal BIT DEFAULT 0,
        response TEXT NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END

-- Create core_ticket_attachments table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_attachments')
BEGIN
    CREATE TABLE core_ticket_attachments (
        id INT IDENTITY(1,1) PRIMARY KEY,
        ticket_id VARCHAR(50) NOT NULL,
        response_id INT DEFAULT NULL,
        file_name VARCHAR(255) NOT NULL,
        uploaded_at DATETIME DEFAULT GETDATE()
    )
END

-- Create core_ticket_audit_logs table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_audit_logs')
BEGIN
    CREATE TABLE core_ticket_audit_logs (
        id INT IDENTITY(1,1) PRIMARY KEY,
        ticket_id VARCHAR(50) NOT NULL,
        user_id INT NOT NULL,
        user_role NVARCHAR(20) NULL,
        action NVARCHAR(60) NOT NULL,
        old_value NVARCHAR(MAX) NULL,
        new_value NVARCHAR(MAX) NULL,
        description NVARCHAR(MAX) NULL,
        ip_address VARCHAR(45) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )

    CREATE INDEX idx_audit_ticket ON core_ticket_audit_logs (ticket_id);
END
