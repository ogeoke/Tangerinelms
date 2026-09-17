SET @tangerinelive_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='learning_tangerinelive_meeting' AND COLUMN_NAME='tenant_id')=0, 'ALTER TABLE learning_tangerinelive_meeting ADD tenant_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE tangerinelive_stmt FROM @tangerinelive_sql;
EXECUTE tangerinelive_stmt;
DEALLOCATE PREPARE tangerinelive_stmt;
SET @tangerinelive_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='learning_tangerinelive_meeting' AND INDEX_NAME='idx_tangerinelive_meeting_tenant')=0, 'CREATE INDEX idx_tangerinelive_meeting_tenant ON learning_tangerinelive_meeting (tenant_id)', 'SELECT 1');
PREPARE tangerinelive_stmt FROM @tangerinelive_sql;
EXECUTE tangerinelive_stmt;
DEALLOCATE PREPARE tangerinelive_stmt;
