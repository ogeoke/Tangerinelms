SET @column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'learning_tiga_poll'
      AND column_name = 'tenant_id'
);

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE learning_tiga_poll ADD tenant_id INT NULL',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'learning_tiga_quiz'
      AND column_name = 'tenant_id'
);

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE learning_tiga_quiz ADD tenant_id INT NULL',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'learning_tiga_badges'
      AND column_name = 'tenant_id'
);

SET @sql = IF(
    @column_exists = 0,
    'ALTER TABLE learning_tiga_badges ADD tenant_id INT NULL',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;