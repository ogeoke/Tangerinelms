UPDATE core_menu
SET sequence = CASE
    WHEN name = '_DASHBOARD' THEN 1
    WHEN name = '_MYCOURSES' THEN 2
    WHEN name = '_CATALOGUE' THEN 3
    WHEN name = '_PUBLIC_FORUM' THEN 4
    WHEN name = '_HELPDESK' THEN 5
END,
image = CASE
    WHEN name = '_MYCOURSES' THEN '<i class="icon-Layout-grid"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CATALOGUE' THEN '<i class="icon-Library"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_PUBLIC_FORUM' THEN '<i class="icon-Group-chat"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_HELPDESK' THEN '<i class="icon-Question-circle"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_DASHBOARD' THEN '<i class="icon-Layout-4-blocks"><span class="path1"></span><span class="path2"></span></i>'
END
WHERE of_platform = 'lms';

UPDATE core_menu
SET image = CASE
    WHEN name = '_USER_MANAGMENT' THEN '<i class="icon-Group"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_FIRST_LINE_lms' THEN '<i class="icon-Library"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CONTENTS' THEN '<i class="icon-Write"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_REPORT' THEN '<i class="icon-Chart-line"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CONFIGURATION' THEN '<i class="icon-Settings-2"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_SUPPORT_DESK' THEN '<i class="icon-Question-circle"><span class="path1"></span><span class="path2"></span></i>'
END
WHERE of_platform IN ('framework','alms') and image !='';


UPDATE core_setting SET pack='homepage_settings' WHERE pack='background_sett';

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
SELECT 'welcome_layout', 'split', 'welcome_layout', 65535, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;


INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_WELCOME_LAYOUT', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_WELCOME_LAYOUT'),'english', 'Welcome Layout', NOW(), NOW(), NOW());

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) SELECT 'show_headline', 'on', 'enum', 3, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;

INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_SHOW_HEADLINE', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_show_headline'),'english', 'Show Headline', NOW(), NOW(), NOW());

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
SELECT 'welcome_headline', 'Unlock Potential. Drive Growth.', 'textarea', 65535, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;

INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_WELCOME_HEADLINE', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_WELCOME_HEADLINE'),'english', 'Welcome Headline', NOW(), NOW(), NOW());

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
SELECT 'show_text', 'on', 'enum', 3, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;

INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_SHOW_TEXT', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_SHOW_TEXT'),'english', 'Show Welcome Text', NOW(), NOW(), NOW());

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
SELECT 'welcome_text', 'Empower your team with Tangerine365 — your all-in-one platform for smarter onboarding, continuous learning, and workplace excellence.', 'textarea', 65535, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;

INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_WELCOME_TEXT', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_WELCOME_TEXT'),'english', 'Welcome Text', NOW(), NOW(), NOW());

INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
SELECT 'login_form_position', 'right', 'login_form_position', 65535, 'homepage_settings', 1, IFNULL(MAX(sequence), 0) + 1, 1, 0, '' FROM (SELECT * FROM core_setting WHERE regroup = 1) AS cs;

INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_LOGIN_FORM_POSITION', 'configuration', '', 0, NOW(), NOW());

INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((SELECT MAX(id_text) FROM core_lang_text WHERE text_key = '_LOGIN_FORM_POSITION'),'english', 'Login Form Position', NOW(), NOW(), NOW());
