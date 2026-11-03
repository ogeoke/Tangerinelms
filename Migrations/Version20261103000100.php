<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Speed: the database indexes that Forma LMS 4.1 added for the long lists (courses, enrolments, learning objects, users, categories, sessions).
 *
 * Only indexes are added (the Forma migrations that carry them also change columns and drop tables, which is not wanted here). An index is created
 * only when its table and columns exist and no index with that name, or on the same leading columns, exists yet, so the migration can run again and
 * never doubles an index. SQL Server is left alone (the syntax differs).
 */
final class Version20261103000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Speed: add the Forma 4.1 database indexes for course, enrolment, learning object and user lists';
    }

    /** name => [table, columns (a length in brackets is a prefix length)] */
    private function indexes(): array
    {
        return [
            'status_course_type_idx' => ['learning_course', ['status', 'course_type']],
            'status_id_course_idx' => ['learning_course_editions', ['status', 'id_course']],
            'course_stats_idx' => ['learning_courseuser', ['idUser', 'idCourse', 'status', 'level']],
            'idx_courseuser_waiting' => ['learning_courseuser', ['waiting']],
            'idx_courseuser_date_inscr' => ['learning_courseuser', ['date_inscr']],
            'idx_courseuser_date_first_access' => ['learning_courseuser', ['date_first_access']],
            'idx_courseuser_date_complete' => ['learning_courseuser', ['date_complete']],
            'idx_cu_req_uns_idx' => ['learning_courseuser', ['requesting_unsubscribe']],
            'idx_course_category' => ['learning_course', ['idCategory']],
            'idx_course_name' => ['learning_course', ['name']],
            'idx_course_code' => ['learning_course', ['code']],
            'idx_course_dates' => ['learning_course', ['date_begin', 'date_end']],
            'idx_course_sub_dates' => ['learning_course', ['sub_start_date', 'sub_end_date']],
            'idx_course_create_date' => ['learning_course', ['create_date']],
            'idx_course_date_unsubscribe' => ['learning_course_date', ['unsubscribe_date_limit']],
            'idx_category_id' => ['learning_category', ['idCategory']],
            'idx_category_path' => ['learning_category', ['path(255)']],
            'idx_lo_main' => ['learning_organization', ['idCourse', 'idResource', 'visible', 'dateInsert']],
            'idx_lo_join' => ['learning_organization', ['idOrg']],
            'idx_lo_composite' => ['learning_organization', ['idCourse', 'idResource', 'visible', 'dateInsert', 'idOrg']],
            'idx_lo_path' => ['learning_organization', ['path(255)']],
            'idx_loa_main' => ['learning_organization_access', ['idOrgAccess', 'kind', 'value']],
            'associated_template_idst_oc_idx' => ['core_org_chart_tree', ['associated_template', 'idst_oc']],
            'idx_lang_code_stats' => ['core_lang_language', ['lang_code', 'lang_description']],
            'core_user_name_idx' => ['core_user', ['firstname', 'lastname']],
            'core_user_email_idx' => ['core_user', ['email']],
            'core_user_valid_idx' => ['core_user', ['valid']],
            'idTest_idUser_idx' => ['learning_testtrack', ['idTest', 'idUser']],
            'idUser_active_idx' => ['learning_tracksession', ['idUser', 'active']],
            'idUser_act_last_idx' => ['learning_tracksession', ['idUser', 'active', 'lastTime']],
            'id_member_cat_idx' => ['learning_catalogue_member', ['idCatalogue', 'idst_member']],
            'learning_kb_res_' => ['learning_kb_res', ['r_item_id', 'r_type', 'r_env']],
            'active_idx' => ['core_plugin', ['active']],
            'app_name_idx' => ['core_requests', ['app', 'name']],
            'confirmed_idx' => ['core_user_temp', ['confirmed']],
        ];
    }

    /** @return array index name => list of columns, for one table */
    private function existing(string $table): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT index_name AS i, column_name AS c FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? ORDER BY index_name, seq_in_index',
            [$table]
        );
        $indexes = [];
        foreach ($rows as $row) {
            $indexes[(string) $row['i']][] = strtolower((string) $row['c']);
        }

        return $indexes;
    }

    private function columnsOf(string $table): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );

        return array_map(static function (array $r): string {
            return strtolower((string) $r['c']);
        }, $rows);
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->write('  SQL Server: the speed indexes are not added, skipped.');

            return;
        }
        $cache = [];
        foreach ($this->indexes() as $name => [$table, $columns]) {
            if (!isset($cache[$table])) {
                $have = $this->columnsOf($table);
                $cache[$table] = $have ? [$have, $this->existing($table)] : null;
            }
            if ($cache[$table] === null) {
                $this->write(sprintf('  %s: table %s not found, skipped.', $name, $table));
                continue;
            }
            [$have, $existing] = $cache[$table];
            $plain = array_map(static function (string $c): string {
                return strtolower(preg_replace('/\(\d+\)$/', '', $c));
            }, $columns);
            if (array_diff($plain, $have)) {
                $this->write(sprintf('  %s: a column of %s is missing, skipped.', $name, $table));
                continue;
            }
            $found = false;
            foreach ($existing as $existingName => $existingColumns) {
                if (strcasecmp((string) $existingName, $name) === 0 || array_slice($existingColumns, 0, count($plain)) === $plain) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                continue;
            }
            $this->addSql(sprintf('CREATE INDEX %s ON %s (%s)', $name, $table, implode(', ', $columns)));
        }
    }

    public function down(Schema $schema): void
    {
        // the indexes are harmless; they are not removed (some of them may have existed before this migration)
    }
}
