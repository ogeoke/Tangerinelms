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
WHERE of_platform IN ('framework','alms');

UPDATE core_setting SET pack='homepage_settings' WHERE pack='background_sett';


MERGE core_setting AS target
USING (SELECT 'welcome_layout' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('welcome_layout', 'split', 'welcome_layout', 65535, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');

MERGE core_setting AS target
USING (SELECT 'show_headline' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('show_headline', 'on', 'enum', 3, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');

MERGE core_setting AS target
USING (SELECT 'welcome_headline' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('welcome_headline', 'Unlock Potential. Drive Growth.', 'textarea', 65535, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');

MERGE core_setting AS target
USING (SELECT 'show_text' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('show_text', 'on', 'enum', 3, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');

MERGE core_setting AS target
USING (SELECT 'welcome_text' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('welcome_text', 'Empower your team with Tangerine365 — your all-in-one platform for smarter onboarding, continuous learning, and workplace excellence.',
            'textarea', 65535, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');

MERGE core_setting AS target
USING (SELECT 'login_form_position' AS param_name) AS source
    ON target.param_name = source.param_name
WHEN NOT MATCHED THEN
    INSERT (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
    VALUES ('login_form_position', 'right', 'login_form_position', 65535, 'homepage_settings', 1,
            (SELECT ISNULL(MAX(sequence), 0) + 1 FROM core_setting WHERE regroup = 1), 1, 0, '');


MERGE core_lang_text AS target
USING (SELECT '_WELCOME_LAYOUT' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_WELCOME_LAYOUT', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Welcome Layout' AS translation_text
    FROM core_lang_text WHERE text_key = '_WELCOME_LAYOUT'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());


MERGE core_lang_text AS target
USING (SELECT '_SHOW_HEADLINE' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_SHOW_HEADLINE', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Show Headline' AS translation_text
    FROM core_lang_text WHERE text_key = '_SHOW_HEADLINE'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());


MERGE core_lang_text AS target
USING (SELECT '_WELCOME_HEADLINE' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_WELCOME_HEADLINE', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Welcome Headline' AS translation_text
    FROM core_lang_text WHERE text_key = '_WELCOME_HEADLINE'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());


MERGE core_lang_text AS target
USING (SELECT '_SHOW_TEXT' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_SHOW_TEXT', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Show Welcome Text' AS translation_text
    FROM core_lang_text WHERE text_key = '_SHOW_TEXT'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());


MERGE core_lang_text AS target
USING (SELECT '_WELCOME_TEXT' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_WELCOME_TEXT', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Welcome Text' AS translation_text
    FROM core_lang_text WHERE text_key = '_WELCOME_TEXT'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());


MERGE core_lang_text AS target
USING (SELECT '_LOGIN_FORM_POSITION' AS text_key) AS source
    ON target.text_key = source.text_key
WHEN NOT MATCHED THEN
    INSERT (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
    VALUES ('_LOGIN_FORM_POSITION', 'configuration', '', 0, GETDATE(), GETDATE());

MERGE core_lang_translation AS target
USING (
    SELECT id_text, 'english' AS lang_code, 'Login Form Position' AS translation_text
    FROM core_lang_text WHERE text_key = '_LOGIN_FORM_POSITION'
) AS source
    ON target.id_text = source.id_text AND target.lang_code = source.lang_code
WHEN NOT MATCHED THEN
    INSERT (id_text, lang_code, translation_text, save_date, created_at, updated_at)
    VALUES (source.id_text, source.lang_code, source.translation_text, GETDATE(), GETDATE(), GETDATE());
