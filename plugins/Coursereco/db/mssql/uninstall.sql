-- Uninstall
IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_recommendations')
BEGIN
    DROP TABLE  learning_course_recommendations
END;
