-- Install
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_content_approvals')
BEGIN
    CREATE TABLE core_content_approvals (
        id INT IDENTITY(1,1) PRIMARY KEY,
        idCourse INT,
        idOrg INT,
        userid INT,
        admin_ids NVARCHAR(255),
        approval_status NVARCHAR(10) DEFAULT 'pending' CHECK (approval_status IN ('pending', 'approved', 'rejected')),
        comment NVARCHAR(MAX),
        reviewed_by INT,
        reviewed_at DATETIME2 NULL,
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;

ALTER TABLE learning_organization ADD isApproved INT;

ALTER TABLE learning_organization ADD CONSTRAINT DF_isApproved DEFAULT 0 FOR isApproved;

UPDATE learning_organization SET isApproved = 1 WHERE isApproved IS NULL OR isApproved = 0;

