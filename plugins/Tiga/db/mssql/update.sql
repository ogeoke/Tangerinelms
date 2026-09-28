IF COL_LENGTH('dbo.learning_tiga_poll', 'tenant_id') IS NULL
BEGIN
    ALTER TABLE dbo.learning_tiga_poll
    ADD tenant_id INT NULL;
END

IF COL_LENGTH('dbo.learning_tiga_quiz', 'tenant_id') IS NULL
BEGIN
    ALTER TABLE dbo.learning_tiga_quiz
    ADD tenant_id INT NULL;
END


IF COL_LENGTH('dbo.learning_tiga_badges', 'tenant_id') IS NULL
BEGIN
    ALTER TABLE dbo.learning_tiga_badges
    ADD tenant_id INT NULL;
END