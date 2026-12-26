<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Finds and removes everything a tenant owns, for MultitenancyAdm::deleteTenant().
 *
 * collect() reads what belongs to the tenant while the data is still complete: rows with its tenant_id, rows of its users,
 * groups, courses and learning objects, and the rows that hang on those (CHILDREN). delete() then removes the rows, and
 * deleteFiles() the uploads. Tables with a tenant_id or a user/course column are found in the database itself, so a new
 * one is covered without a change here; only a new child table without such a column has to be added to CHILDREN.
 * Plain SQL only: it runs on MySQL and SQL Server.
 */
final class TenantCleanup
{
    private const CHUNK = 500;

    /** columns that hold a user or group idst, in any table */
    private const USER_COLUMNS = ['idst', 'idstmember', 'idstadmin', 'idstuser', 'idst_user', 'idst_group', 'idst_member', 'idmember', 'user_idst', 'useridst',
        'iduser', 'id_user', 'user_id', 'id_friend', 'id_owner', 'id_viewer', 'id_sender', 'id_receiver', 'id_creator', 'id_entity',
        'impersonator_id', 'impersonated_user_id', '_owner'];
    private const COURSE_COLUMNS = ['idcourse', 'id_course', 'course_id'];

    /** content and codes other people use: here the user column only says who made or last used it */
    private const NOT_BY_USER = ['learning_organization', 'learning_homerepo', 'learning_repo', 'learning_scorm_package', 'core_code'];

    /** parent table, its key, child table, the child's column. A parent comes before its own children. */
    private const CHILDREN = [
        ['core_mail_configs', 'id', 'core_mail_configs_fields', 'mailConfigId'],
        ['core_tenant_subscriptions', 'id', 'core_subscription_payments', 'subscription_id'],
        ['core_tickets', 'ticket_id', 'core_ticket_attachments', 'ticket_id'],
        ['core_tickets', 'ticket_id', 'core_ticket_audit_logs', 'ticket_id'],
        ['core_tickets', 'ticket_id', 'core_ticket_responses', 'ticket_id'],
        ['core_message', 'idMessage', 'core_message_user', 'idMessage'],
        ['core_newsletter', 'id_send', 'core_newsletter_sendto', 'id_send'],
        ['core_privacypolicy', 'id_policy', 'core_privacypolicy_lang', 'id_policy'],
        ['core_privacypolicy', 'id_policy', 'core_privacypolicy_user', 'id_policy'],
        ['core_rules', 'id_rule', 'core_rules_entity', 'id_rule'],
        ['core_rules', 'id_rule', 'core_rules_approval', 'id_rule'],
        ['core_rules_approval', 'id', 'core_rules_approval_item', 'id_approval'],
        ['core_code_groups', 'idCodeGroup', 'core_code', 'idCodeGroup'],
        ['core_code_groups', 'idCodeGroup', 'core_code_course', 'idCodeGroup'],
        ['core_code_groups', 'idCodeGroup', 'core_code_org', 'idCodeGroup'],
        ['core_code', 'code', 'core_code_association', 'code'],
        ['core_field', 'idField', 'core_field_son', 'idField'],
        ['core_field', 'id_common', 'core_field_userentry', 'id_common'],
        ['core_customfield', 'id_field', 'core_customfield_entry', 'id_field'],
        ['core_customfield', 'id_field', 'core_customfield_lang', 'id_field'],
        ['core_customfield', 'id_field', 'core_customfield_son', 'id_field'],
        ['core_customfield_son', 'id_field_son', 'core_customfield_son_lang', 'id_field_son'],
        ['core_transaction', 'id_trans', 'core_transaction_info', 'id_trans'],
        ['dashboard_layouts', 'id', 'dashboard_block_config', 'dashboard_id'],
        ['dashboard_layouts', 'id', 'dashboard_permission', 'id_dashboard'],
        ['knowledge_items', 'id', 'knowledge_contents', 'knowledge_item_id'],
        ['knowledge_items', 'id', 'knowledge_attachments', 'knowledge_item_id'],
        ['knowledge_items', 'id', 'knowledge_chat_chunks', 'knowledge_item_id'],
        ['knowledge_items', 'id', 'knowledge_item_relations', 'knowledge_item_id'],
        ['knowledge_items', 'id', 'knowledge_item_relations', 'related_item_id'],
        ['knowledge_items', 'id', 'knowledge_item_tag', 'knowledge_item_id'],
        ['knowledge_items', 'id', 'knowledge_views', 'knowledge_item_id'],
        ['knowledge_contents', 'id', 'knowledge_faq_items', 'content_id'],
        ['knowledge_tags', 'id', 'knowledge_item_tag', 'tag_id'],
        ['knowledge_chat_conversations', 'id', 'knowledge_chat_messages', 'conversation_id'],
        ['knowledge_chat_conversations', 'id', 'knowledge_chat_events', 'conversation_id'],
        ['knowledge_chat_messages', 'id', 'knowledge_chat_feedback', 'message_id'],
        ['learning_catalogue', 'idCatalogue', 'learning_catalogue_entry', 'idCatalogue'],
        ['learning_catalogue', 'idCatalogue', 'learning_catalogue_member', 'idCatalogue'],
        ['learning_certificate', 'id_certificate', 'learning_certificate_assign', 'id_certificate'],
        ['learning_certificate', 'id_certificate', 'learning_certificate_course', 'id_certificate'],
        ['learning_certificate', 'id_certificate', 'learning_certificate_file', 'id_certificate'],
        ['learning_certificate', 'id_certificate', 'learning_certificate_number', 'id_certificate'],
        ['learning_certificate', 'id_certificate', 'learning_aggregated_cert_metadata', 'idCertificate'],
        ['learning_aggregated_cert_metadata', 'idAssociation', 'learning_aggregated_cert_assign', 'idAssociation'],
        ['learning_aggregated_cert_metadata', 'idAssociation', 'learning_aggregated_cert_course', 'idAssociation'],
        ['learning_aggregated_cert_metadata', 'idAssociation', 'learning_aggregated_cert_coursepath', 'idAssociation'],
        ['learning_classroom', 'idClassroom', 'learning_classroom_calendar', 'classroom_id'],
        ['learning_communication', 'id_comm', 'learning_communication_access', 'id_comm'],
        ['learning_communication', 'id_comm', 'learning_communication_lang', 'id_comm'],
        ['learning_communication_category', 'id_category', 'learning_communication_category_lang', 'id_category'],
        ['learning_competence', 'id_competence', 'learning_competence_course', 'id_competence'],
        ['learning_competence', 'id_competence', 'learning_competence_lang', 'id_competence'],
        ['learning_competence', 'id_competence', 'learning_competence_required', 'id_competence'],
        ['learning_competence', 'id_competence', 'learning_competence_track', 'id_competence'],
        ['learning_competence', 'id_competence', 'learning_competence_user', 'id_competence'],
        ['learning_competence', 'id_competence', 'core_fncrole_competence', 'id_competence'],
        ['learning_competence_category', 'id_category', 'learning_competence_category_lang', 'id_category'],
        ['learning_coursepath', 'id_path', 'learning_coursepath_courses', 'id_path'],
        ['learning_coursepath', 'id_path', 'learning_coursepath_slot', 'id_path'],
        ['learning_coursepath', 'id_path', 'learning_coursepath_user', 'id_path'],
        ['learning_course_date', 'id_date', 'learning_course_date_day', 'id_date'],
        ['learning_course_date', 'id_date', 'learning_course_date_presence', 'id_date'],
        ['learning_course_date', 'id_date', 'learning_course_date_user', 'id_date'],
        ['learning_course_editions', 'id_edition', 'learning_course_editions_user', 'id_edition'],
        ['learning_calendar', 'id', 'core_calendar', 'id'],
        ['learning_coursereport', 'id_report', 'learning_coursereport_score', 'id_report'],
        ['learning_advice', 'idAdvice', 'learning_adviceuser', 'idAdvice'],
        ['learning_forum', 'idForum', 'learning_forum_access', 'idForum'],
        ['learning_forum', 'idForum', 'learning_forumthread', 'idForum'],
        ['learning_forumthread', 'idThread', 'learning_forummessage', 'idThread'],
        ['learning_games', 'id_game', 'learning_games_access', 'id_game'],
        ['learning_glossary', 'idGlossary', 'learning_glossaryterm', 'idGlossary'],
        ['learning_htmlpage', 'idPage', 'learning_htmlpage_attachment', 'idpage'],
        ['learning_faq_cat', 'idCategory', 'learning_faq', 'idCategory'],
        ['learning_link_cat', 'idCategory', 'learning_link', 'idCategory'],
        ['learning_jitsimeet', 'id', 'learning_jitsimeet_participants', 'meeting_id'],
        ['learning_jitsimeet', 'id', 'learning_jitsimeet_users', 'meeting_id'],
        ['learning_kb_res', 'res_id', 'learning_kb_rel', 'res_id'],
        ['learning_light_repo', 'id_repository', 'learning_light_repo_files', 'id_repository'],
        ['learning_light_repo', 'id_repository', 'learning_light_repo_user', 'id_repo'],
        ['learning_menucustom', 'idCustom', 'learning_menucustom_main', 'idCustom'],
        ['learning_menucustom', 'idCustom', 'learning_menucustom_under', 'idCustom'],
        ['learning_poll', 'id_poll', 'learning_pollquest', 'id_poll'],
        ['learning_poll', 'id_poll', 'learning_polltrack', 'id_poll'],
        ['learning_pollquest', 'id_quest', 'learning_pollquestanswer', 'id_quest'],
        ['learning_pollquest', 'id_quest', 'learning_pollquest_extra', 'id_quest'],
        ['learning_polltrack', 'id_track', 'learning_polltrack_answer', 'id_track'],
        ['learning_prj', 'id', 'learning_prj_files', 'pid'],
        ['learning_prj', 'id', 'learning_prj_news', 'pid'],
        ['learning_prj', 'id', 'learning_prj_tasks', 'pid'],
        ['learning_prj', 'id', 'learning_prj_todo', 'pid'],
        ['learning_prj', 'id', 'learning_prj_users', 'pid'],
        ['learning_report_filter', 'id_filter', 'learning_report_queue', 'report_id'],
        ['learning_report_filter', 'id_filter', 'learning_report_schedule', 'id_report_filter'],
        ['learning_report_schedule', 'id_report_schedule', 'learning_report_schedule_recipient', 'id_report_schedule'],
        ['learning_reservation_events', 'idEvent', 'learning_reservation_perm', 'event_id'],
        ['learning_reservation_events', 'idEvent', 'learning_reservation_subscribed', 'idEvent'],
        ['learning_scorm_tracking', 'idscorm_tracking', 'learning_scorm_tracking_history', 'idscorm_tracking'],
        ['learning_test', 'idTest', 'learning_testquest', 'idTest'],
        ['learning_test', 'idTest', 'learning_testtrack', 'idTest'],
        ['learning_test', 'idTest', 'learning_assessment_rule', 'test_id'],
        ['learning_test', 'idTest', 'proctorpro_test', 'id_test'],
        ['learning_testquest', 'idQuest', 'learning_testquestanswer', 'idQuest'],
        ['learning_testquest', 'idQuest', 'learning_testquestanswer_associate', 'idQuest'],
        ['learning_testquest', 'idQuest', 'learning_testquest_extra', 'idQuest'],
        ['learning_testtrack', 'idTrack', 'learning_testtrack_answer', 'idTrack'],
        ['learning_testtrack', 'idTrack', 'learning_testtrack_page', 'idTrack'],
        ['learning_testtrack', 'idTrack', 'learning_testtrack_quest', 'idTrack'],
        ['learning_testtrack', 'idTrack', 'learning_testtrack_times', 'idTrack'],
        ['learning_testtrack', 'idTrack', 'proctorpro_session', 'id_track'],
        ['proctorpro_session', 'id', 'proctorpro_appeal', 'session_id'],
        ['proctorpro_session', 'id', 'proctorpro_decision', 'session_id'],
        ['proctorpro_session', 'id', 'proctorpro_notification', 'session_id'],
        ['proctorpro_session', 'id', 'proctorpro_violation', 'session_id'],
        ['learning_transaction', 'id_transaction', 'learning_transaction_info', 'id_transaction'],
    ];

    /** Gamification is the only part with foreign keys: these go last, each after the tables that point to it */
    private const REFERENCED = ['learning_gamification_user_badges', 'learning_gamification_ob_keys', 'learning_gamification_poll_responses',
        'learning_gamification_poll_options', 'learning_gamification_polls', 'learning_gamification_quiz_attempts', 'learning_gamification_quiz_options',
        'learning_gamification_quiz_questions', 'learning_gamification_quizzes', 'learning_gamification_challenges',
        'learning_gamification_reward_redemptions', 'learning_gamification_rewards', 'learning_gamification_badges',
        'learning_gamification_achievements', 'learning_gamification_levels'];

    /** what the course deletion still reads (files, tests and their recordings), so it goes after it */
    private const AFTER_COURSES = '/^(learning_(?!gamification)|proctorpro_|core_user$|core_group|core_role)/';

    private int $tenant;
    /** @var array<string, array<string, string>> table => lower case column => column */
    private array $columns = [];
    /** @var array<string, string[]> table => conditions; a row goes when one of them matches */
    private array $rules = [];
    /** @var string[] full paths of single uploads */
    private array $files = [];
    /** @var string[] full paths of folders that hold only this tenant's uploads */
    private array $folders = [];
    /** @var int[] */
    public array $users = [];
    /** @var int[] */
    public array $courses = [];

    public function __construct(int $tenant)
    {
        if ($tenant <= 0) { // 0 or less would match the general data
            throw new InvalidArgumentException('Invalid tenant ID');
        }
        $this->tenant = $tenant;
    }

    public function collect(): void
    {
        $this->readColumns();
        $own = 'tenant_id = ' . $this->tenant;
        $this->users = array_map('intval', $this->ids('core_user', 'idst', [$own]));
        $this->courses = array_map('intval', $this->ids('learning_course', 'idCourse', [$own]));

        // the organisation nodes of the tenant, and its groups and roles
        $nodes = [$this->tenant];
        $limits = $this->rows('SELECT iLeft, iRight FROM core_org_chart_tree WHERE idOrg = ' . $this->tenant)[0] ?? null;
        if ($limits && (int) $limits['iRight'] > (int) $limits['iLeft']) {
            $nodes = array_merge($nodes, $this->ids('core_org_chart_tree', 'idOrg', ['iLeft >= ' . (int) $limits['iLeft'] . ' AND iRight <= ' . (int) $limits['iRight']]));
        }
        $groupNames = [];
        $groupPaths = [];
        foreach (array_unique($nodes) as $node) {
            array_push($groupNames, '/oc_' . (int) $node, '/ocd_' . (int) $node);
        }
        foreach ($this->ids('learning_menucustom', 'idCustom', [$own]) as $menu) {
            $groupPaths[] = '/lms/custom/' . (int) $menu . '/';
        }
        $rolePaths = [];
        foreach ($this->courses as $course) {
            $groupPaths[] = '/lms/course/' . $course . '/';
            $rolePaths[] = '/lms/course/private/' . $course . '/';
        }
        $like = static fn (string $column, array $paths): array => array_map(static fn ($p) => $column . " LIKE '" . $p . "%'", $paths);
        $groups = array_merge(
            $this->ids('core_group', 'idst', array_merge($this->in('groupid', $groupNames), $like('groupid', $groupPaths))),
            $this->ids('core_role', 'idst', $like('roleid', $rolePaths)),
            $this->ids('core_adminrules_tenant', 'idst', [$own]),
            // a job role is the tenant's when nobody else has a text for it
            array_diff($this->ids('core_fncrole_lang', 'id_fncrole', [$own]), $this->ids('core_fncrole_lang', 'id_fncrole', ['tenant_id IS NULL', 'tenant_id <> ' . $this->tenant]))
        );
        $groups = array_values(array_unique($groups));

        foreach ($this->columns as $table => $columns) {
            if (isset($columns['tenant_id'])) {
                $this->rules[$table][] = $own;
            }
            if (!in_array($table, self::NOT_BY_USER, true)) {
                foreach (array_intersect(self::USER_COLUMNS, array_keys($columns)) as $c) {
                    $this->rule($table, $columns[$c], $this->users);
                    if (strpos($c, 'idst') !== false || in_array($c, ['idmember', 'id_entity'], true)) {
                        $this->rule($table, $columns[$c], $groups);
                    }
                }
            }
            foreach (array_intersect(self::COURSE_COLUMNS, array_keys($columns)) as $c) {
                $this->rule($table, $columns[$c], $this->courses);
            }
        }
        // user columns that mean something else in other tables
        foreach (['core_content_approvals' => 'userid', 'core_user_verification_tokens' => 'userid', 'learning_prj_users' => 'userid', 'core_user_myfiles' => 'owner',
            'learning_forumthread' => 'author', 'learning_forummessage' => 'author', 'learning_sysforum' => 'author', 'learning_comment_ajax' => 'id_author'] as $table => $column) {
            $this->rule($table, $column, $this->users);
        }
        $this->rule('core_fncrole', 'id_fncrole', $groups);
        $this->rule('core_fncrole_competence', 'id_fncrole', $groups);
        $this->rule('learning_prj', 'cid', $this->courses);
        $this->rule('learning_catalogue_entry', 'idEntry', $this->courses, "type_of_entry = 'course'");
        $this->rule('learning_catalogue_entry', 'idEntry', $this->ids('learning_coursepath', 'id_path', [$own]), "type_of_entry = 'coursepath'");
        $this->rule('learning_coursepath_courses', 'id_item', $this->courses);
        $this->rule('core_admin_course', 'id_entry', $this->courses, "type_of_entry = 'course'");
        $this->rule('learning_kb_res', 'r_env_parent_id', $this->courses, "r_env = 'course_lo'");
        $this->rule('core_domain_configs', 'orgId', [$this->tenant]);
        $this->rule('core_code_org', 'idOrg', $nodes);
        $this->rule('core_customfield_entry', 'id_obj', $nodes, "id_field IN (SELECT id_field FROM core_customfield WHERE area_code = 'ORG_CHART')");

        // wikis made in its courses (a wiki another course only shows is not the course's own)
        $wikis = $this->ids('learning_wiki_course', 'wiki_id', array_map(static fn ($in) => 'is_owner = 1 AND ' . $in, $this->in('course_id', $this->courses)));
        foreach (['core_wiki', 'core_wiki_page', 'core_wiki_page_info', 'core_wiki_revision', 'learning_wiki_course'] as $table) {
            $this->rule($table, 'wiki_id', $wikis);
        }

        // the learning objects of its courses
        $courseRows = $this->in('idCourse', $this->courses);
        $objects = $this->ids('learning_organization', 'idOrg', $courseRows);
        foreach (['learning_commontrack' => 'idReference', 'learning_materials_track' => 'idReference', 'learning_scorm_tracking' => 'idReference',
            'learning_scorm_items_track' => 'idReference', 'learning_testtrack' => 'idReference', 'learning_testtrack_times' => 'idReference',
            'learning_polltrack' => 'id_reference', 'learning_pdf_track' => 'id_reference', 'learning_organization_access' => 'idOrgAccess'] as $table => $column) {
            $this->rule($table, $column, $objects);
        }
        $this->rule('learning_lo_param', 'idParam', array_filter($this->ids('learning_organization', 'idParam', $courseRows)));

        foreach (self::CHILDREN as [$parent, $key, $child, $column]) {
            if (!empty($this->rules[$parent])) {
                $this->rule($child, $column, $this->ids($parent, $key, $this->rules[$parent]));
            }
        }
        $this->collectFiles();
    }

    /** Removes the rows collect() found: first (true) all but what the course deletion still needs, then (false) all of it, with what the course deletion wrote. */
    public function delete(bool $beforeCourses): void
    {
        if ($beforeCourses && isset($this->columns['learning_gamification_xp_ledger']['reversal_of_id'])) { // points to its own table
            $this->run('UPDATE learning_gamification_xp_ledger SET reversal_of_id = NULL WHERE tenant_id = ' . $this->tenant);
        }
        $tables = array_merge(array_diff(array_keys($this->rules), self::REFERENCED), array_intersect(self::REFERENCED, array_keys($this->rules)));
        foreach ($tables as $table) {
            if (!$beforeCourses || !preg_match(self::AFTER_COURSES, $table)) {
                foreach ($this->rules[$table] as $where) {
                    $this->run('DELETE FROM ' . $table . ' WHERE ' . $where);
                }
            }
        }
    }

    /** @return string[] tables that still hold a row of the tenant (must be empty before the commit) */
    public function leftovers(): array
    {
        $left = [];
        foreach ($this->rules as $table => $conditions) {
            foreach ($conditions as $where) {
                if ((int) $this->rows('SELECT COUNT(*) AS n FROM ' . $table . ' WHERE ' . $where)[0]['n'] > 0) {
                    $left[] = $table;
                    break;
                }
            }
        }

        return $left;
    }

    /** Removes the tenant's uploads. Call it after the commit: a file cannot be rolled back. */
    public function deleteFiles(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        foreach ($this->folders as $folder) {
            $this->removeFolder($folder);
        }
    }

    private function collectFiles(): void
    {
        $t = $this->tenant;
        $private = rtrim((string) EnvUtil::getEnv('GAMIFICATION_PRIVATE_PATH'), '/') ?: _files_ . '/appLms/gamification/rewards-private';
        $this->folders = [_files_ . "/appLms/certificate/stored/tenant_$t", _files_ . "/appLms/gamification/badges/t$t", $private . "/rewards/t$t"];
        $this->files = glob(_files_ . '/common/brands/*_' . $t . '.*') ?: []; // logos are named after the tenant
        $setting = static fn (string $name): string => trim((string) \Tangerine365\lib\Get::sett($name), '/');
        // table, column, where it is under files/ (and true when the value is a folder). A value that another row still uses (copied from the general data) is kept.
        foreach ([
            ['core_user', 'avatar', '/appCore/' . $setting('pathphoto')],
            ['core_appbanners', 'image_path', '/common/banners'],
            ['core_welcome_content', 'image', ''],
            ['core_message', 'attach', '/appLms/' . $setting('pathmessage')],
            ['learning_forummessage', 'attach', '/appLms/' . $setting('pathforum')],
            ['learning_certificate_assign', 'cert_file', '/appLms/certificate'],
            ['learning_certificate_file', 'location', ''],
            ['core_tickets', 'ticket_id', '/appCore/tickets', true],
            ['knowledge_attachments', 'knowledge_item_id', '/appLms/knowledgerepo', true],
            ['proctorpro_session', 'storage_dir', '/appLms/proctorpro', true],
        ] as $source) {
            [$table, $column, $folder] = $source;
            if (empty($this->rules[$table]) || !isset($this->columns[$table][strtolower($column)])) {
                continue;
            }
            $values = array_filter($this->ids($table, $column, $this->rules[$table]), static fn ($v) => trim((string) $v, "/. \t") !== '');
            $total = $this->uses($table, $column, $values, null);
            $mine = $this->uses($table, $column, $values, $this->rules[$table]);
            foreach ($values as $value) {
                // no "..", no address of another storage (gdrive:, api:, https:)
                if (strpos($value, '..') === false && strpos($value, ':') === false && ($total[$value] ?? 0) <= ($mine[$value] ?? 0)) {
                    $path = _files_ . rtrim($folder, '/') . '/' . ltrim($value, '/');
                    isset($source[3]) ? $this->folders[] = $path : $this->files[] = $path;
                }
            }
        }
    }

    /** @return array<string, int> value => rows that have it (of all rows, or of the ones that go) */
    private function uses(string $table, string $column, array $values, ?array $conditions): array
    {
        $count = [];
        foreach ($this->in($column, $values) as $in) {
            $where = $in . ($conditions === null ? '' : ' AND ((' . implode(') OR (', $conditions) . '))');
            foreach ($this->rows('SELECT ' . $column . ' AS v, COUNT(*) AS n FROM ' . $table . ' WHERE ' . $where . ' GROUP BY ' . $column) as $row) {
                $count[(string) $row['v']] = (int) $row['n'];
            }
        }

        return $count;
    }

    private function removeFolder(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $entry = $path . '/' . $entry;
            is_dir($entry) && !is_link($entry) ? $this->removeFolder($entry) : @unlink($entry);
        }
        @rmdir($path);
    }

    private function readColumns(): void
    {
        $here = (isMssql() ? 'c.TABLE_CATALOG' : 'c.TABLE_SCHEMA') . " = '" . sql_escape_string((string) \Tangerine365\lib\Get::cfg('db_name')) . "'";
        foreach ($this->rows('SELECT c.TABLE_NAME AS t, c.COLUMN_NAME AS c FROM INFORMATION_SCHEMA.COLUMNS c JOIN INFORMATION_SCHEMA.TABLES b'
            . " ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE' WHERE " . $here) as $row) {
            $this->columns[$row['t']][strtolower($row['c'])] = $row['c'];
        }
        if (!isset($this->columns['core_user']['tenant_id'], $this->columns['learning_course']['tenant_id'])) {
            throw new RuntimeException('The database tables could not be read.');
        }
    }

    private function rule(string $table, string $column, array $ids, string $and = ''): void
    {
        if (isset($this->columns[$table][strtolower($column)])) { // a plugin's tables may not be there
            foreach ($this->in($column, $ids) as $in) {
                $this->rules[$table][] = $and === '' ? $in : $and . ' AND ' . $in;
            }
        }
    }

    /** @return string[] one condition per CHUNK values. Quoted, so they fit number and text columns on both databases. */
    private function in(string $column, array $values): array
    {
        return array_map(static fn (array $part): string => $column . " IN ('" . implode("','", array_map(static fn ($v) => sql_escape_string((string) $v), $part)) . "')",
            array_chunk(array_values(array_unique($values)), self::CHUNK));
    }

    /** @return string[] the distinct values of a column in the rows that match any of the conditions */
    private function ids(string $table, string $column, array $conditions): array
    {
        $ids = [];
        if (isset($this->columns[$table][strtolower($column)])) {
            foreach ($conditions as $where) {
                foreach ($this->rows('SELECT DISTINCT ' . $column . ' AS v FROM ' . $table . ' WHERE ' . $where) as $row) {
                    if ($row['v'] !== null && $row['v'] !== '') {
                        $ids[(string) $row['v']] = (string) $row['v'];
                    }
                }
            }
        }

        return array_values($ids);
    }

    private function rows(string $sql): array
    {
        $res = $this->run($sql);
        $rows = [];
        while ($row = sql_fetch_assoc($res)) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function run(string $sql)
    {
        $res = sql_query($sql);
        if (!$res) { // sql_query() logs the error and answers false: stop, so the caller rolls back
            throw new RuntimeException('The tenant could not be deleted: a database query failed.');
        }

        return $res;
    }
}
