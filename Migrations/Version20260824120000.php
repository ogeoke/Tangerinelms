<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Knowledge Repository module.
 *
 * Creates the knowledge_* tables, registers ACL roles, adds the admin
 * (Contents > Knowledge Repository) and LMS menu entries, the module
 * menu translation and the knrepo_enforce_expiry setting.
 *
 * The migration is idempotent: every statement is guarded so it can be
 * re-run safely, and down() removes everything it created.
 */
final class Version20260824120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create Knowledge Repository tables, ACL roles, menus and menu translation';
    }

    public function up(Schema $schema): void
    {
        $this->registerAclRoles();
        $this->createTables();
        $this->ensureContentDescriptionColumn($schema);
        $this->migrateLegacyFaqItems();
        $this->addSetting();
        $this->addMenuEntries();
    }

    public function down(Schema $schema): void
    {
        $this->removeAclRoles();

        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mysqli') {
            foreach (array_reverse($this->knowledgeTables()) as $table) {
                $this->addSql("DROP TABLE IF EXISTS " . $table);
            }
        } else {
            foreach (array_reverse($this->knowledgeTables()) as $table) {
                $this->addSql("
                    IF EXISTS (SELECT * FROM sysobjects WHERE name='" . $table . "' AND xtype='U')
                    DROP TABLE " . $table . "
                ");
            }
        }

        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'adm/knowledgerepo/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_KNOWLEDGE_REPO' AND idParent = 3 AND of_platform = 'framework'");
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'lms/knowledgerepo/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_KNOWLEDGE_REPO' AND idParent IS NULL AND of_platform = 'lms'");

        $this->addSql("DELETE FROM core_setting WHERE param_name = 'knrepo_enforce_expiry'");

        $this->addSql("
            DELETE FROM core_lang_translation WHERE id_text IN (
                SELECT id_text FROM core_lang_text
                WHERE text_key = '_KNOWLEDGE_REPO' AND text_module = 'menu_over'
            )
        ");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key = '_KNOWLEDGE_REPO' AND text_module = 'menu_over'");
    }

    /**
     * @return string[]
     */
    private function knowledgeTables(): array
    {
        return [
            'knowledge_categories',
            'knowledge_items',
            'knowledge_contents',
            'knowledge_faq_items',
            'knowledge_tags',
            'knowledge_item_tag',
            'knowledge_item_relations',
            'knowledge_attachments',
            'knowledge_views',
        ];
    }

    private function registerAclRoles(): void
    {
        $aclManager = \FormaLms\lib\Forma::getAclManager();

        // Framework admin permissions. checkPerm() maps tokens to
        // /framework/admin/knowledgerepo/<token> roles.
        $adminRoles = [
            '/framework/admin/knowledgerepo/view',
            '/framework/admin/knowledgerepo/add',
            '/framework/admin/knowledgerepo/mod',
            '/framework/admin/knowledgerepo/del',
            '/framework/admin/knowledgerepo/publish',
            '/framework/admin/knowledgerepo/manage_categories',
            '/framework/admin/knowledgerepo/manage_tags',
        ];

        $godadmin = $aclManager->getGroupST('/framework/level/godadmin');

        foreach ($adminRoles as $rolePath) {
            $roleInfo = $aclManager->getRole(false, $rolePath);
            if ($roleInfo === false) {
                $roleId = $aclManager->registerRole($rolePath, '');
            } else {
                $roleId = $roleInfo[ACL_INFO_IDST];
            }
            if (!empty($godadmin)) {
                $aclManager->addToRole($roleId, $godadmin);
            }
        }

        // LMS student menu visibility (CoreMenu computes the role as
        // /lms/course/public/<module>/<token>). Grant it to every user level.
        $lmsRolePath = '/lms/course/public/knowledgerepo/view';
        $lmsRoleInfo = $aclManager->getRole(false, $lmsRolePath);
        if ($lmsRoleInfo === false) {
            $lmsRoleId = $aclManager->registerRole($lmsRolePath, '');
        } else {
            $lmsRoleId = $lmsRoleInfo[ACL_INFO_IDST];
        }

        foreach (['/framework/level/godadmin', '/framework/level/admin', '/framework/level/user'] as $levelGroup) {
            $groupSt = $aclManager->getGroupST($levelGroup);
            if (!empty($groupSt)) {
                $aclManager->addToRole($lmsRoleId, $groupSt);
            }
        }
    }

    private function removeAclRoles(): void
    {
        $aclManager = \FormaLms\lib\Forma::getAclManager();

        $rolePaths = [
            '/framework/admin/knowledgerepo/view',
            '/framework/admin/knowledgerepo/add',
            '/framework/admin/knowledgerepo/mod',
            '/framework/admin/knowledgerepo/del',
            '/framework/admin/knowledgerepo/publish',
            '/framework/admin/knowledgerepo/manage_categories',
            '/framework/admin/knowledgerepo/manage_tags',
            '/lms/course/public/knowledgerepo/view',
        ];

        foreach ($rolePaths as $rolePath) {
            $roleInfo = $aclManager->getRole(false, $rolePath);
            if ($roleInfo !== false) {
                $roleId = $roleInfo[ACL_INFO_IDST];
                $members = $aclManager->getRoleMembers($roleId);
                if (!empty($members)) {
                    foreach ($members as $memberId) {
                        $aclManager->removeFromRole($roleId, $memberId);
                    }
                }
            }
        }
    }

    private function createTables(): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mysqli') {
            $this->createTablesMySQL();
        } elseif ($dbDriver === 'mssql') {
            $this->createTablesMSSQL();
        }
    }

    /**
     * When this consolidated migration is deliberately re-run over an older
     * installation, CREATE TABLE IF NOT EXISTS cannot add newer columns.
     */
    private function ensureContentDescriptionColumn(Schema $schema): void
    {
        if (!$schema->hasTable('knowledge_contents') || $schema->getTable('knowledge_contents')->hasColumn('description')) {
            return;
        }

        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql('ALTER TABLE knowledge_contents ADD COLUMN description TEXT NULL AFTER title');
        } else {
            $this->addSql("IF COL_LENGTH('knowledge_contents', 'description') IS NULL ALTER TABLE knowledge_contents ADD description NVARCHAR(MAX) NULL");
        }
    }

    /** Move each legacy one-question FAQ into the normalized child table once. */
    private function migrateLegacyFaqItems(): void
    {
        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql("
                INSERT INTO knowledge_faq_items (content_id, question, answer, sort_order, created_at, updated_at)
                SELECT kc.id, kc.question, COALESCE(kc.answer, ''), 1, COALESCE(kc.created_at, CURRENT_TIMESTAMP), kc.updated_at
                FROM knowledge_contents kc
                WHERE kc.content_type = 'faq' AND kc.question IS NOT NULL AND TRIM(kc.question) <> ''
                  AND NOT EXISTS (SELECT 1 FROM knowledge_faq_items kfi WHERE kfi.content_id = kc.id)
            ");
        } else {
            $this->addSql("
                INSERT INTO knowledge_faq_items (content_id, question, answer, sort_order, created_at, updated_at)
                SELECT kc.id, kc.question, COALESCE(kc.answer, ''), 1, COALESCE(kc.created_at, GETDATE()), kc.updated_at
                FROM knowledge_contents kc
                WHERE kc.content_type = 'faq' AND kc.question IS NOT NULL AND LTRIM(RTRIM(kc.question)) <> ''
                  AND NOT EXISTS (SELECT 1 FROM knowledge_faq_items kfi WHERE kfi.content_id = kc.id)
            ");
        }
    }

    private function createTablesMySQL(): void
    {
        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                parent_id INT DEFAULT NULL,
                name VARCHAR(255) NOT NULL,
                slug VARCHAR(191) NOT NULL,
                description TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                UNIQUE KEY kr_cat_slug (slug),
                KEY kr_cat_parent (parent_id),
                KEY kr_cat_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(191) NOT NULL,
                type VARCHAR(20) NOT NULL DEFAULT 'general',
                summary TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'draft',
                category_id INT DEFAULT NULL,
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                created_by INT DEFAULT NULL,
                updated_by INT DEFAULT NULL,
                published_at DATETIME DEFAULT NULL,
                review_date DATE DEFAULT NULL,
                expiry_date DATE DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                UNIQUE KEY kr_item_slug (slug),
                KEY kr_item_type (type),
                KEY kr_item_status (status),
                KEY kr_item_category (category_id),
                KEY kr_item_published (published_at),
                KEY kr_item_featured (is_featured)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_contents (
                id INT AUTO_INCREMENT PRIMARY KEY,
                knowledge_item_id INT NOT NULL,
                content_type VARCHAR(20) NOT NULL DEFAULT 'html',
                title VARCHAR(255) DEFAULT NULL,
                description TEXT NULL,
                content LONGTEXT NULL,
                question TEXT NULL,
                answer LONGTEXT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                KEY kr_cont_item (knowledge_item_id),
                KEY kr_cont_type (content_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_faq_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                content_id INT NOT NULL,
                question TEXT NOT NULL,
                answer LONGTEXT NOT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                KEY kr_faq_content_id (content_id),
                KEY kr_faq_sort_order (content_id, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_tags (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                slug VARCHAR(100) NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                UNIQUE KEY kr_tag_slug (slug),
                KEY kr_tag_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_item_tag (
                knowledge_item_id INT NOT NULL,
                tag_id INT NOT NULL,
                PRIMARY KEY (knowledge_item_id, tag_id),
                KEY kr_it_tag (tag_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_item_relations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                knowledge_item_id INT NOT NULL,
                related_item_id INT NOT NULL,
                relation_type VARCHAR(20) NOT NULL DEFAULT 'related',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY kr_rel_pair (knowledge_item_id, related_item_id),
                KEY kr_rel_related (related_item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_attachments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                knowledge_item_id INT NOT NULL,
                content_id INT DEFAULT NULL,
                original_filename VARCHAR(255) NOT NULL,
                stored_filename VARCHAR(255) NOT NULL,
                mime_type VARCHAR(127) DEFAULT '',
                file_size BIGINT NOT NULL DEFAULT 0,
                storage_path VARCHAR(255) NOT NULL DEFAULT '',
                download_count INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                KEY kr_att_item (knowledge_item_id),
                KEY kr_att_content (content_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->addSql("
            CREATE TABLE IF NOT EXISTS knowledge_views (
                id INT AUTO_INCREMENT PRIMARY KEY,
                knowledge_item_id INT NOT NULL,
                user_id INT DEFAULT NULL,
                platform VARCHAR(10) NOT NULL DEFAULT 'web',
                action VARCHAR(20) NOT NULL DEFAULT 'view',
                viewed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                KEY kr_view_item (knowledge_item_id),
                KEY kr_view_user (user_id),
                KEY kr_view_action (action)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function createTablesMSSQL(): void
    {
        $tables = [
            ['knowledge_categories', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_categories' AND xtype='U')
                CREATE TABLE knowledge_categories (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    parent_id INT NULL,
                    name NVARCHAR(255) NOT NULL,
                    slug NVARCHAR(191) NOT NULL,
                    description NVARCHAR(MAX) NULL,
                    status NVARCHAR(20) NOT NULL DEFAULT 'active',
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_items', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_items' AND xtype='U')
                CREATE TABLE knowledge_items (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    title NVARCHAR(255) NOT NULL,
                    slug NVARCHAR(191) NOT NULL,
                    type NVARCHAR(20) NOT NULL DEFAULT 'general',
                    summary NVARCHAR(MAX) NULL,
                    status NVARCHAR(20) NOT NULL DEFAULT 'draft',
                    category_id INT NULL,
                    is_featured BIT NOT NULL DEFAULT 0,
                    created_by INT NULL,
                    updated_by INT NULL,
                    published_at DATETIME NULL,
                    review_date DATE NULL,
                    expiry_date DATE NULL,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_contents', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_contents' AND xtype='U')
                CREATE TABLE knowledge_contents (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    knowledge_item_id INT NOT NULL,
                    content_type NVARCHAR(20) NOT NULL DEFAULT 'html',
                    title NVARCHAR(255) NULL,
                    description NVARCHAR(MAX) NULL,
                    content NVARCHAR(MAX) NULL,
                    question NVARCHAR(MAX) NULL,
                    answer NVARCHAR(MAX) NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_faq_items', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_faq_items' AND xtype='U')
                CREATE TABLE knowledge_faq_items (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    content_id INT NOT NULL,
                    question NVARCHAR(MAX) NOT NULL,
                    answer NVARCHAR(MAX) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_tags', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_tags' AND xtype='U')
                CREATE TABLE knowledge_tags (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    name NVARCHAR(100) NOT NULL,
                    slug NVARCHAR(100) NOT NULL,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_item_tag', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_item_tag' AND xtype='U')
                CREATE TABLE knowledge_item_tag (
                    knowledge_item_id INT NOT NULL,
                    tag_id INT NOT NULL,
                    PRIMARY KEY (knowledge_item_id, tag_id)
                )
            "],
            ['knowledge_item_relations', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_item_relations' AND xtype='U')
                CREATE TABLE knowledge_item_relations (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    knowledge_item_id INT NOT NULL,
                    related_item_id INT NOT NULL,
                    relation_type NVARCHAR(20) NOT NULL DEFAULT 'related',
                    created_at DATETIME DEFAULT GETDATE()
                )
            "],
            ['knowledge_attachments', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_attachments' AND xtype='U')
                CREATE TABLE knowledge_attachments (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    knowledge_item_id INT NOT NULL,
                    content_id INT NULL,
                    original_filename NVARCHAR(255) NOT NULL,
                    stored_filename NVARCHAR(255) NOT NULL,
                    mime_type NVARCHAR(127) DEFAULT '',
                    file_size BIGINT NOT NULL DEFAULT 0,
                    storage_path NVARCHAR(255) NOT NULL DEFAULT '',
                    download_count INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            "],
            ['knowledge_views', "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_views' AND xtype='U')
                CREATE TABLE knowledge_views (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    knowledge_item_id INT NOT NULL,
                    user_id INT NULL,
                    platform NVARCHAR(10) NOT NULL DEFAULT 'web',
                    action NVARCHAR(20) NOT NULL DEFAULT 'view',
                    viewed_at DATETIME DEFAULT GETDATE()
                )
            "],
        ];

        foreach ($tables as $definition) {
            $this->addSql($definition[1]);
        }

        $indexes = [
            ['kr_cat_slug', 'knowledge_categories', 'slug', true],
            ['kr_cat_parent', 'knowledge_categories', 'parent_id', false],
            ['kr_cat_status', 'knowledge_categories', 'status', false],
            ['kr_item_slug', 'knowledge_items', 'slug', true],
            ['kr_item_type', 'knowledge_items', 'type', false],
            ['kr_item_status', 'knowledge_items', 'status', false],
            ['kr_item_category', 'knowledge_items', 'category_id', false],
            ['kr_item_published', 'knowledge_items', 'published_at', false],
            ['kr_item_featured', 'knowledge_items', 'is_featured', false],
            ['kr_cont_item', 'knowledge_contents', 'knowledge_item_id', false],
            ['kr_cont_type', 'knowledge_contents', 'content_type', false],
            ['kr_faq_content_id', 'knowledge_faq_items', 'content_id', false],
            ['kr_tag_slug', 'knowledge_tags', 'slug', true],
            ['kr_att_item', 'knowledge_attachments', 'knowledge_item_id', false],
            ['kr_att_content', 'knowledge_attachments', 'content_id', false],
            ['kr_view_item', 'knowledge_views', 'knowledge_item_id', false],
            ['kr_rel_related', 'knowledge_item_relations', 'related_item_id', false],
        ];

        foreach ($indexes as [$name, $table, $column, $unique]) {
            $uniqueSql = $unique ? 'UNIQUE ' : '';
            $filterSql = $unique ? ' WHERE ' . $column . " IS NOT NULL" : '';
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='" . $name . "' AND object_id = OBJECT_ID('" . $table . "'))
                CREATE " . $uniqueSql . "INDEX " . $name . " ON " . $table . " (" . $column . ")" . $filterSql . "
            ");
        }

        $this->addSql("
            IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='kr_faq_sort_order' AND object_id = OBJECT_ID('knowledge_faq_items'))
            CREATE INDEX kr_faq_sort_order ON knowledge_faq_items (content_id, sort_order)
        ");
    }

    private function addSetting(): void
    {
        // When 'on' (default), knowledge items whose expiry_date has passed
        // are hidden from students/API while remaining visible to admins.
        if (!isMssql()) {
            $this->addSql("
                INSERT IGNORE INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                VALUES
                    ('knrepo_enforce_expiry', 'on', 'enum', 3, '0', 4, 30, 1, 0, '')
            ");
        } else {
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = 'knrepo_enforce_expiry')
                INSERT INTO core_setting
                    (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)
                VALUES
                    ('knrepo_enforce_expiry', 'on', 'enum', 3, '0', 4, 30, 1, 0, '')
            ");
        }
    }

    private function addMenuEntries(): void
    {
        // ---- Admin menu item under Contents (idParent=3) ----
        $this->addSql("
            INSERT INTO core_menu
                (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT
                '_KNOWLEDGE_REPO',
                '<i class=\"fa fa-database fa-fw\"></i>',
                6,
                'true',
                'true',
                3,
                NULL,
                'framework'
            WHERE NOT EXISTS (
                SELECT 1
                FROM core_menu
                WHERE name = '_KNOWLEDGE_REPO'
                  AND idParent = 3
                  AND of_platform = 'framework'
            )
        ");

        $this->addSql("
            INSERT INTO core_menu_under
                (idMenu, module_name, default_name, default_op, associated_token,
                 of_platform, sequence, class_file, class_name, mvc_path)
            SELECT
                m.idMenu,
                'knowledgerepo',
                '_KNOWLEDGE_REPO',
                '',
                'view',
                'framework',
                6,
                '',
                '',
                'adm/knowledgerepo/show'
            FROM core_menu m
            WHERE m.name = '_KNOWLEDGE_REPO'
              AND m.idParent = 3
              AND m.of_platform = 'framework'
              AND NOT EXISTS (
                  SELECT 1
                  FROM core_menu_under
                  WHERE mvc_path = 'adm/knowledgerepo/show'
              )
        ");

        // ---- LMS student menu item (sidebar) ----
        $this->addSql("
            INSERT INTO core_menu
                (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT
                '_KNOWLEDGE_REPO',
                '<i class=\"fa fa-database fa-fw\"></i>',
                4,
                'true',
                'true',
                NULL,
                NULL,
                'lms'
            WHERE NOT EXISTS (
                SELECT 1
                FROM core_menu
                WHERE name = '_KNOWLEDGE_REPO'
                  AND idParent IS NULL
                  AND of_platform = 'lms'
            )
        ");

        $this->addSql("
            INSERT INTO core_menu_under
                (idMenu, module_name, default_name, default_op, associated_token,
                 of_platform, sequence, class_file, class_name, mvc_path)
            SELECT
                m.idMenu,
                'knowledgerepo',
                '_KNOWLEDGE_REPO',
                '',
                'view',
                'lms',
                4,
                NULL,
                NULL,
                'lms/knowledgerepo/show'
            FROM core_menu m
            WHERE m.name = '_KNOWLEDGE_REPO'
              AND m.idParent IS NULL
              AND m.of_platform = 'lms'
              AND NOT EXISTS (
                  SELECT 1
                  FROM core_menu_under
                  WHERE mvc_path = 'lms/knowledgerepo/show'
              )
        ");

        // ---- Menu label translation ----
        $now = isMssql() ? 'GETDATE()' : 'NOW()';

        $this->addSql("
            INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
            SELECT '_KNOWLEDGE_REPO', 'menu_over', '', 0
            WHERE NOT EXISTS (
                SELECT 1
                FROM core_lang_text
                WHERE text_key = '_KNOWLEDGE_REPO'
                  AND text_module = 'menu_over'
            )
        ");

        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            SELECT (
                SELECT id_text
                FROM core_lang_text
                WHERE text_key = '_KNOWLEDGE_REPO'
                  AND text_module = 'menu_over'
            ), 'english', 'Knowledge Repository', " . $now . "
            WHERE NOT EXISTS (
                SELECT 1
                FROM core_lang_translation t
                JOIN core_lang_text lt ON t.id_text = lt.id_text
                WHERE lt.text_key = '_KNOWLEDGE_REPO'
                  AND lt.text_module = 'menu_over'
                  AND t.lang_code = 'english'
            )
        ");
    }

}
