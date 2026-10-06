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

-- Seed existing default badges for each tenant
SET @sql = IF(
    @column_exists = 0,
    'INSERT INTO learning_tiga_badges
        (title, description, type, threshold, default_filename, filename, tenant_id)
     SELECT
        b.title,
        b.description,
        b.type,
        b.threshold,
        b.default_filename,
        NULL,
        d.orgId
     FROM learning_tiga_badges b
     CROSS JOIN (
        SELECT DISTINCT orgId
        FROM core_domain_configs
        WHERE orgId IS NOT NULL
          AND orgId <> 0
     ) d
     WHERE b.tenant_id IS NULL
       AND NOT EXISTS (
          SELECT 1
          FROM learning_tiga_badges existing
          WHERE existing.tenant_id = d.orgId
            AND existing.type = b.type
            AND existing.threshold = b.threshold
       )
     ORDER BY d.orgId ASC, b.id ASC',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;