IF OBJECT_ID('arn_nudge', 'U') IS NULL
CREATE TABLE arn_nudge (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    user_id INT NOT NULL,
    course_id INT NOT NULL,
    level NVARCHAR(10) NOT NULL,
    due_date DATE NOT NULL,
    days_left INT NOT NULL,
    status NVARCHAR(10) NOT NULL DEFAULT 'suggested',
    subject NVARCHAR(255) NOT NULL,
    message NVARCHAR(MAX) NOT NULL,
    acted_by INT NOT NULL DEFAULT 0,
    acted_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT arn_once UNIQUE (user_id, course_id)
);
