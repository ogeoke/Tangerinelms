-- Install
CREATE TABLE IF NOT EXISTS core_content_approvals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    idCourse INT,
    idOrg INT,
    userid INT,
    admin_ids VARCHAR(255),
    approval_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    comment TEXT,
    reviewed_by INT,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

ALTER TABLE learning_organization ADD COLUMN isApproved INT DEFAULT 0;

UPDATE learning_organization SET isApproved = 1 WHERE isApproved IS NULL OR isApproved = 0;