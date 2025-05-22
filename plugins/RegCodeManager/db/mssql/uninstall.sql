-- Uninstall
IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_registration_codes')
BEGIN
    DROP TABLE core_registration_codes
END;
