-- PluginmanagerAdm imports this file when updating the plugin (1.1: the recommender column had a misspelled name on MySQL).
-- Keep every statement idempotent because the same file runs on future updates.

-- install.sql made the column "recommeder_id", while the plugin's code (and the SQL Server install) say "recommender_id": on MySQL a recommendation could not be saved.
SET @coursereco_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'learning_course_recommendations'
       AND COLUMN_NAME = 'recommeder_id') > 0
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'learning_course_recommendations'
       AND COLUMN_NAME = 'recommender_id') = 0,
    'ALTER TABLE learning_course_recommendations CHANGE COLUMN recommeder_id recommender_id INT NOT NULL',
    'SELECT 1'
);
PREPARE coursereco_stmt FROM @coursereco_sql;
EXECUTE coursereco_stmt;
DEALLOCATE PREPARE coursereco_stmt;
