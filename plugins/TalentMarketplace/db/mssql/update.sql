-- 1.1.0: invitations to apply, key roles and succession readiness (safe to run again)

IF OBJECT_ID('tm_invitation', 'U') IS NULL
BEGIN
    CREATE TABLE tm_invitation (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_opportunity BIGINT NOT NULL,
        id_user INT NOT NULL,
        invited_by INT NOT NULL DEFAULT 0,
        invited_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_invitation_once ON tm_invitation (id_opportunity, id_user)
END;

IF OBJECT_ID('tm_key_role', 'U') IS NULL
BEGIN
    CREATE TABLE tm_key_role (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_fncrole BIGINT NOT NULL,
        marked_by INT NOT NULL DEFAULT 0,
        marked_at DATETIME DEFAULT GETDATE(),
        no_successor_told TINYINT NOT NULL DEFAULT 0
    )
    CREATE UNIQUE INDEX tm_key_role_once ON tm_key_role (tenant_id, id_fncrole)
END;

IF OBJECT_ID('tm_readiness', 'U') IS NULL
BEGIN
    CREATE TABLE tm_readiness (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_fncrole BIGINT NOT NULL,
        id_user INT NOT NULL,
        level VARCHAR(20) NOT NULL,
        confirmed INT NULL,
        computed_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_readiness_once ON tm_readiness (tenant_id, id_fncrole, id_user)
END;

-- the report type "Talent Marketplace" of the LMS Reports (safe to run again)
INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) SELECT 'talent_marketplace_report', 'report', '', 0, GETDATE(), GETDATE() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = 'talent_marketplace_report' AND text_module = 'report' AND plugin_id = 0);
INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) SELECT id_text, 'english', 'Talent Marketplace', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text WHERE text_key = 'talent_marketplace_report' AND text_module = 'report' AND plugin_id = 0 AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english');
INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) SELECT '_TALENT_RPT_FILL', 'report', '', 0, GETDATE(), GETDATE() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_TALENT_RPT_FILL' AND text_module = 'report' AND plugin_id = 0);
INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) SELECT id_text, 'english', 'Time to fill vacancies', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text WHERE text_key = '_TALENT_RPT_FILL' AND text_module = 'report' AND plugin_id = 0 AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english');
INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) SELECT '_TALENT_RPT_OUTCOMES', 'report', '', 0, GETDATE(), GETDATE() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_TALENT_RPT_OUTCOMES' AND text_module = 'report' AND plugin_id = 0);
INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) SELECT id_text, 'english', 'Applications by outcome', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text WHERE text_key = '_TALENT_RPT_OUTCOMES' AND text_module = 'report' AND plugin_id = 0 AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english');
INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) SELECT '_TALENT_RPT_MOVES', 'report', '', 0, GETDATE(), GETDATE() WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_TALENT_RPT_MOVES' AND text_module = 'report' AND plugin_id = 0);
INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) SELECT id_text, 'english', 'Internal moves', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text WHERE text_key = '_TALENT_RPT_MOVES' AND text_module = 'report' AND plugin_id = 0 AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english');
INSERT INTO learning_report (report_name, class_name, use_user_selection, enabled) SELECT 'talent_marketplace_report', 'TalentMarketplace', 'false', 1 WHERE NOT EXISTS (SELECT 1 FROM learning_report WHERE class_name = 'TalentMarketplace');
