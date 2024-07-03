USE [enterprise_old]
GO
-- Disable all constraints
EXEC sp_msforeachtable 'ALTER TABLE ? NOCHECK CONSTRAINT ALL';

-- Drop all tables
DECLARE @sql NVARCHAR(MAX) = N'';

SELECT @sql += 'DROP TABLE [' + SCHEMA_NAME(schema_id) + '].[' + name + '];' + CHAR(13)
FROM sys.tables;

EXEC sp_executesql @sql;

-- Enable all constraints
EXEC sp_msforeachtable 'ALTER TABLE ? WITH CHECK CHECK CONSTRAINT ALL';


--NEW SCRIPT 28/05/2024
INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
VALUES ('enable_2fa', 'on', 'enum', 3, 'two_factor_authentication', 9, 8, 1, 0, ''),
	   ('apply_2fa_to', 'admins', '2fa_apply_to', 6, 'two_factor_authentication', 9, 9, 1, 0, ''),
	   ('2fa_expiry_time', '600', 'int', 5, 'two_factor_authentication', 9, 10, 1, 0, '');

UPDATE core_setting SET pack = 'ldap_settings' where pack='email_settings' and regroup = '9';
UPDATE core_setting SET pack = 'ldap_settings' where pack='0' and param_name like 'ldap%' and regroup = '9';
UPDATE core_setting SET pack = 'sso' where pack='0' and param_name like 'sso%';


BEGIN TRANSACTION;

-- Create a table variable to store the IDs
DECLARE @TempIDs TABLE (id_text INT, text_key NVARCHAR(255));

-- Insert into core_lang_text and capture the inserted IDs and text_keys
INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
OUTPUT INSERTED.id_text, INSERTED.text_key INTO @TempIDs (id_text, text_key)
VALUES
    ('_ENABLE_2FA', 'configuration', '', 0, GETDATE(), GETDATE()),
    ('_APPLY_2FA_TO', 'configuration', '', 0, GETDATE(), GETDATE()),
    ('_2FA_EXPIRY_TIME', 'configuration', '', 0, GETDATE(), GETDATE());

-- Insert into core_lang_translation using the captured IDs
INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
SELECT
    id_text,
    'english',
    CASE
        WHEN text_key = '_ENABLE_2FA' THEN 'Enable 2FA'
        WHEN text_key = '_APPLY_2FA_TO' THEN 'Apply 2FA To'
        WHEN text_key = '_2FA_EXPIRY_TIME' THEN '2FA Expiry Time (seconds)'
    END,
    GETDATE(),
    GETDATE(),
    GETDATE()
FROM @TempIDs;

COMMIT;


--NEW SCRIPT 03-06-2024
UPDATE core_lang_translation SET translation_text='Consider first row as header?' WHERE id_text IN (select id_text from core_lang_text WHERE text_key like'%_IMPORT_HEADER');