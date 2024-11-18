-- Install
SET @nextSequence = (SELECT COALESCE(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1);
INSERT IGNORE INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES ('serial_key', '', 'string', 65535, '0', 1, @nextSequence, 1, 1, '');
INSERT IGNORE INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES ('license_key', '', 'textarea', 65535, '0', 1, @nextSequence + 1, 1, 1, '');
INSERT IGNORE INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_SERIAL_KEY', 'configuration', '', 0, NOW(), NOW());
INSERT IGNORE INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_SERIAL_KEY'), 'english', 'Serial Key', NOW(), NOW(), NOW());
INSERT IGNORE INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_LICENSE_KEY', 'configuration', '', 0, NOW(), NOW());
INSERT IGNORE INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_LICENSE_KEY'), 'english', 'License Key', NOW(), NOW(), NOW());