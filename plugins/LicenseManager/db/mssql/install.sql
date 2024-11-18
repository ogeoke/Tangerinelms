-- Install
-- Insert 'serial_key' if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'serial_key')
BEGIN
    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('serial_key', '', 'string', 65535, '0', 1, (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 1, '');
END;

-- Insert 'license_key' if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'license_key')
BEGIN
    INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('license_key', '', 'textarea', 65535, '0', 1, (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 1, '');
END;

-- Insert '_SERIAL_KEY' into core_lang_text if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_SERIAL_KEY')
BEGIN
    INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_SERIAL_KEY', 'configuration', '', 0, GETDATE(), GETDATE());
END;

-- Insert translation for '_SERIAL_KEY' if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_lang_translation WHERE id_text = (SELECT id_text FROM core_lang_text WHERE text_key = '_SERIAL_KEY'))
BEGIN
    INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES ((SELECT id_text FROM core_lang_text WHERE text_key = '_SERIAL_KEY'), 'english', 'Serial Key', GETDATE(), GETDATE(), GETDATE());
END;

-- Insert '_LICENSE_KEY' into core_lang_text if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LICENSE_KEY')
BEGIN
    INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_LICENSE_KEY', 'configuration', '', 0, GETDATE(), GETDATE());
END;

-- Insert translation for '_LICENSE_KEY' if it does not exist
IF NOT EXISTS (SELECT 1 FROM core_lang_translation WHERE id_text = (SELECT id_text FROM core_lang_text WHERE text_key = '_LICENSE_KEY'))
BEGIN
    INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES ((SELECT id_text FROM core_lang_text WHERE text_key = '_LICENSE_KEY'), 'english', 'License Key', GETDATE(), GETDATE(), GETDATE());
END;
