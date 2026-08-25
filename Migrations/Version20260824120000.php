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
 * language keys and the knrepo_enforce_expiry setting.
 *
 * The migration is idempotent: every statement is guarded so it can be
 * re-run safely, and down() removes everything it created.
 */
final class Version20260824120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create Knowledge Repository tables, ACL roles, menus and language keys';
    }

    public function up(Schema $schema): void
    {
        $this->registerAclRoles();
        $this->createTables();
        $this->addSetting();
        $this->addMenuEntries();
        $this->addLanguageKeys();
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

        $now = isMssql() ? 'GETDATE()' : 'NOW()';
        $this->addSql("
            DELETE FROM core_lang_translation WHERE id_text IN (
                SELECT id_text FROM core_lang_text WHERE text_module = 'knowledgerepo'
            )
        ");
        $this->addSql("
            DELETE FROM core_lang_translation WHERE id_text IN (
                SELECT id_text FROM core_lang_text
                WHERE text_key = '_KNOWLEDGE_REPO' AND text_module = 'menu_over'
            )
        ");
        $this->addSql("DELETE FROM core_lang_text WHERE text_module = 'knowledgerepo'");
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
                    content NVARCHAR(MAX) NULL,
                    question NVARCHAR(MAX) NULL,
                    answer NVARCHAR(MAX) NULL,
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

    /**
     * @return array<string,string>
     */
    private function languageKeys(): array
    {
        return [
            '_KNR_ITEMS' => 'Items',
            '_KNR_TYPE' => 'Type',
            '_KNR_TYPES' => 'Types',
            '_KNR_CATEGORY' => 'Category',
            '_KNR_CATEGORIES' => 'Categories',
            '_KNR_STATUS' => 'Status',
            '_KNR_TAG' => 'Tag',
            '_KNR_TAGS' => 'Tags',
            '_KNR_TITLE' => 'Title',
            '_KNR_SLUG' => 'Slug',
            '_KNR_SUMMARY' => 'Summary',
            '_KNR_FEATURED' => 'Featured',
            '_KNR_ALL' => 'All',
            '_KNR_UNCATEGORIZED' => 'Uncategorized',
            '_KNR_PRODUCT' => 'Product',
            '_KNR_PRODUCTS' => 'Products',
            '_KNR_POLICY' => 'Policy',
            '_KNR_POLICIES' => 'Policies',
            '_KNR_SOP' => 'SOP',
            '_KNR_SOPS' => 'SOPs',
            '_KNR_FAQ' => 'FAQ',
            '_KNR_FAQS' => 'FAQs',
            '_KNR_GENERAL' => 'General Knowledge',
            '_KNR_NEW_ITEM' => 'New Knowledge Item',
            '_KNR_EDIT_ITEM' => 'Edit Knowledge Item',
            '_KNR_CREATE' => 'Create Knowledge Item',
            '_KNR_CONTENT' => 'Content',
            '_KNR_PUBLISHED_ON' => 'Published on',
            '_KNR_REVIEW_DATE' => 'Review Date',
            '_KNR_EXPIRY_DATE' => 'Expiry Date',
            '_KNR_CREATED' => 'Created',
            '_KNR_UPDATED' => 'Updated',
            '_KNR_CT_HTML' => 'Rich Text',
            '_KNR_CT_FILE' => 'File',
            '_KNR_CT_LINK' => 'External Link',
            '_KNR_CT_VIDEO' => 'Video',
            '_KNR_ADD_BLOCK' => 'Add Block',
            '_KNR_ADD_HTML' => 'Add HTML',
            '_KNR_ADD_FILE' => 'Add File',
            '_KNR_ADD_FAQ' => 'Add FAQ',
            '_KNR_ADD_LINK' => 'Add Link',
            '_KNR_ADD_VIDEO' => 'Add Video',
            '_KNR_MOVE_UP' => 'Move Up',
            '_KNR_MOVE_DOWN' => 'Move Down',
            '_KNR_DELETE_BLOCK' => 'Delete Block',
            '_KNR_QUESTION' => 'Question',
            '_KNR_ANSWER' => 'Answer',
            '_KNR_URL' => 'URL',
            '_KNR_UPLOAD_FILE' => 'Upload File',
            '_KNR_ATTACHMENTS' => 'Attachments',
            '_KNR_DOWNLOAD' => 'Download',
            '_KNR_DOWNLOADS' => 'Downloads',
            '_KNR_VIEWS' => 'Views',
            '_KNR_TOTAL_ITEMS' => 'Total Items',
            '_KNR_MOST_VIEWED' => 'Most Viewed Knowledge',
            '_KNR_MOST_DOWNLOADED' => 'Most Downloaded Documents',
            '_KNR_SEARCH_PLACEHOLDER' => 'Search products, policies, SOPs and FAQs...',
            '_KNR_SEARCH' => 'Search',
            '_KNR_FILTER' => 'Filter',
            '_KNR_RESET_FILTERS' => 'Reset Filters',
            '_KNR_RESULTS' => 'Results',
            '_KNR_BROWSE_BY_TYPE' => 'Browse by Type',
            '_KNR_FEATURED_KNOWLEDGE' => 'Featured Knowledge',
            '_KNR_RECENTLY_ADDED' => 'Recently Added',
            '_KNR_POPULAR' => 'Popular',
            '_KNR_RELATED' => 'Related Knowledge',
            '_KNR_EMPTY' => 'No knowledge items found.',
            '_KNR_EMPTY_HINT' => 'Try changing your search or filters.',
            '_KNR_EMPTY_ADMIN' => 'No knowledge items have been created yet.',
            '_KNR_READ_MORE' => 'Read more',
            '_KNR_BACK' => 'Back',
            '_KNR_SHOWING' => 'Showing',
            '_KNR_OF' => 'of',
            '_KNR_MANAGE_CATEGORIES' => 'Manage Categories',
            '_KNR_PARENT' => 'Parent Category',
            '_KNR_ORDER' => 'Order',
            '_KNR_NAME' => 'Name',
            '_KNR_DESCRIPTION' => 'Description',
            '_KNR_ACTIVE' => 'Active',
            '_KNR_INACTIVE' => 'Inactive',
            '_KNR_NO_CATEGORY' => 'No category',
            '_KNR_MANAGE_TAGS' => 'Manage Tags',
            '_KNR_USAGE' => 'Usage',
            '_KNR_TAGS_HINT' => 'Separate multiple tags with commas.',
            '_KNR_DRAFT' => 'Draft',
            '_KNR_PUBLISHED' => 'Published',
            '_KNR_ARCHIVED' => 'Archived',
            '_KNR_ARCHIVE' => 'Archive',
            '_KNR_PUBLISH' => 'Publish',
            '_KNR_VIEW' => 'View',
            '_KNR_PREVIEW' => 'Preview',
            '_KNR_ACTIONS' => 'Actions',
            '_KNR_CONFIRM_DELETE' => 'Are you sure you want to delete this knowledge item? This operation cannot be undone.',
            '_KNR_ERR_TITLE_REQUIRED' => 'The title is required',
            '_KNR_ERR_INVALID_TYPE' => 'Invalid knowledge type',
            '_KNR_ERR_INVALID_STATUS' => 'Invalid status',
            '_KNR_ERR_INVALID_CATEGORY' => 'The selected category does not exist',
            '_KNR_ERR_DUPLICATE_SLUG' => 'An item with the same slug already exists',
            '_KNR_ERR_SELF_RELATION' => 'A knowledge item cannot be related to itself',
            '_KNR_ERR_DUPLICATE_RELATION' => 'This relation already exists',
            '_KNR_ERR_INVALID_RELATED' => 'One or more selected related items do not exist',
            '_KNR_ERR_UPLOAD' => 'Upload failed or file type not allowed',
            '_KNR_ERR_NOT_FOUND' => 'Knowledge item not found',
            '_KNR_ERR_NOT_AVAILABLE' => 'This knowledge item is not available',
            '_KNR_ERR_ATTACHMENT_NOT_FOUND' => 'Attachment not found',
            '_KNR_SAVED' => 'Knowledge item saved successfully',
            '_KNR_DELETED' => 'Knowledge item deleted successfully',
            '_KNR_STATUS_UPDATED' => 'Status updated successfully',
            '_KNR_BLOCK_HTML' => 'HTML',
            '_KNR_BLOCK_FILE' => 'File',
            '_KNR_BLOCK_FAQ' => 'FAQ',
            '_KNR_BLOCK_LINK' => 'Link',
            '_KNR_BLOCK_VIDEO' => 'Video',
            '_KNR_ALLOWED_EXT' => 'Allowed file types: PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, ZIP, JPG, JPEG, PNG, GIF, TXT, CSV.',
            '_KNR_OPEN_LINK' => 'Open link',
            '_KNR_VIDEO_URL' => 'Video URL (YouTube or Vimeo)',
            '_KNR_VIDEO_HELP' => 'Paste a YouTube or Vimeo URL.',
            '_KNR_AUTO' => 'Auto-generated',
            '_KNR_CONTENT_BLOCKS' => 'Content Blocks',
            '_KNR_ITEM_ATTACHMENTS_HELP' => 'Upload files as general item attachments.',
            '_KNR_NO_BLOCKS' => 'No content blocks have been added yet.',
            '_KNR_RELATED_ITEMS' => 'Related Items',
            '_KNR_TAGS_HELP' => 'Comma-separated tags.',
            '_KNR_ALL_CATEGORIES' => 'All Categories',
            '_KNR_NO_CATEGORIES' => 'No categories defined.',
            '_KNR_PARENT_CATEGORY' => 'Parent Category',
            '_KNR_HIDDEN' => 'Hidden',
            '_KNR_EXPIRED' => 'Expired',
            '_KNR_NO_DATA' => 'No data available.',
            '_KNR_NO_TAGS' => 'No tags defined.',
            '_KNR_NO_ITEMS' => 'No items available.',
            '_KNR_NO_RESULTS' => 'No results found.',
            '_KNR_NO_ITEMS_HINT' => 'No knowledge items have been created yet.',
            '_KNR_ITEMS_DESCRIPTION' => 'Manage products, policies, SOPs, FAQs and other knowledge content.',
            '_KNR_KNOWLEDGE_ITEMS' => 'Knowledge Items',
            '_KNR_OPEN_ITEM' => 'View',
            '_KNR_SEARCH_RESULTS' => 'Search Results',
            '_KNR_FEATURED_ITEMS' => 'Featured Items',
            '_KNR_RECENT_ITEMS' => 'Recent Items',
            '_KNR_POPULAR_ITEMS' => 'Most Popular',
            '_KNR_STAT_TOTAL' => 'Total Items',
            '_KNR_STAT_VIEWS30' => 'Views (30 days)',
            '_KNR_STAT_EXPIRED' => 'Expired',
            '_KNR_REPOSITORY_SUBTITLE' => 'Manage your organization\'s products, policies, SOPs, FAQs and other knowledge.',
            '_KNR_NO_RESULTS_HINT' => 'Try adjusting your filters or create new knowledge.',
            '_KNR_SHOWING' => 'Showing',
            '_KNR_OF' => 'of',
            '_KNR_NEW_KNOWLEDGE' => 'New Knowledge',
            '_KNR_BASIC_INFO' => 'Basic Information',
            '_KNR_ORG_PUBLISH' => 'Organization & Publishing',
            '_KNR_SAVE_DRAFT' => 'Save Draft',
            '_KNR_PUBLISH_BTN' => 'Publish',
            '_KNR_PREVIEW' => 'Preview',
            '_KNR_TYPE_TAG' => 'Type a tag',
            '_KNR_SEARCH_KNOWLEDGE' => 'Search knowledge',
            '_KNR_ADD_BLOCKS_HINT' => 'Add content blocks below to build your knowledge article.',
            '_KNR_DRAG_DROP_OR' => 'Drag & Drop or',
            '_KNR_BROWSE' => 'Browse Files',
            '_KNR_CATEGORIES_HELP' => 'Organize knowledge items into hierarchical categories.',
            '_KNR_ADD_CATEGORY' => 'Add Category',
            '_KNR_TAGS_HELP_PAGE' => 'Manage tags used to classify knowledge items.',
            '_KNR_ACTIONS' => 'Actions',
            '_KNR_PUBLISHED_AT' => 'Published',
            '_KNR_DOWNLOADS' => 'downloads',
            '_KNR_ARCHIVE' => 'Archive',
            '_KNR_CONFIRM_DELETE' => 'Are you sure you want to delete this?',
        ];
    }

    private function addLanguageKeys(): void
    {
        $module = 'knowledgerepo';
        $now = isMssql() ? 'GETDATE()' : 'NOW()';

        foreach ($this->languageKeys() as $key => $text) {
            $safeKey = addslashes($key);
            $safeText = addslashes($text);

            $this->addSql("
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
                SELECT '" . $safeKey . "', '" . $module . "', '', 0
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_lang_text
                    WHERE text_key = '" . $safeKey . "' AND text_module = '" . $module . "' AND plugin_id = 0
                )
            ");

            $this->addSql("
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
                SELECT (
                    SELECT id_text FROM core_lang_text
                    WHERE text_key = '" . $safeKey . "' AND text_module = '" . $module . "' AND plugin_id = 0
                ), 'english', '" . $safeText . "', " . $now . "
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM core_lang_translation t
                    JOIN core_lang_text lt ON t.id_text = lt.id_text
                    WHERE lt.text_key = '" . $safeKey . "'
                      AND lt.text_module = '" . $module . "'
                      AND lt.plugin_id = 0
                      AND t.lang_code = 'english'
                )
            ");
        }
    }
}
