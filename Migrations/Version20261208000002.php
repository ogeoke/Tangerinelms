<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gov PMS course assignments carry the plan they come from: the date the learner is expected to complete the course (used
 * for the SLA of GET /api/courses/enrolments before the LMS due date), the PMS form (PIP, IDPF) and what it recommends the
 * course for.
 * On a 1Gov instance (the only one Gov PMS calls) the enrolment email becomes a mail template (PMS_COURSE_ASSIGNMENT) of the
 * platform, which its administrators reword in Mail Templates once for every ministry: the ministries get no copy. Other
 * instances get no template. It is added here and not at runtime: the database layer rewrites
 * square brackets in the statements it runs, which would spoil the [placeholders].
 *
 * Every statement is guarded, so it can run again.
 */
final class Version20261208000002 extends AbstractMigration
{
    private const COLUMNS = ['due_date' => 'DATE', 'source' => 'VARCHAR(20)', 'competency' => 'VARCHAR(255)'];

    public function getDescription(): string
    {
        return 'learning_pms_assignment: due_date, source, competency; PMS_COURSE_ASSIGNMENT mail template';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $where = $mssql ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';
        foreach (self::COLUMNS as $column => $type) {
            if ((int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = 'learning_pms_assignment' AND column_name = '$column'") > 0) {
                continue;
            }
            $this->addSql($mssql ? "ALTER TABLE learning_pms_assignment ADD $column " . ($type === 'DATE' ? $type : 'N' . $type) . ' NULL'
                : "ALTER TABLE learning_pms_assignment ADD COLUMN $column $type NULL");
        }

        // the CLI may not have loaded is1Gov(): the same two .env keys are read
        $oneGov = function_exists('is1Gov') ? is1Gov()
            : in_array('1gov', [strtolower((string) \EnvUtil::getEnv('CLIENT_NAME')), strtolower((string) \EnvUtil::getEnv('APP_INSTANCE'))], true);
        if (!$oneGov) {
            return;
        }
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        defined('_lms_') || define('_lms_', dirname(__DIR__) . '/appLms');
        require_once dirname(__DIR__) . '/appLms/lib/lib.pms_assignment.php';
        $esc = static function (string $text): string {
            return str_replace("'", "''", $text);
        };
        $template = \PmsAssignment::template();
        $code = \PmsAssignment::TEMPLATE_CODE;
        $this->addSql("INSERT INTO core_mail_templates (title, emailCode, subject, body, status) SELECT '" . $esc($template['title']) . "', '$code', '"
            . $esc($template['subject']) . "', '" . $esc($template['body']) . "', 1" . ($mssql ? '' : ' FROM DUAL')
            . " WHERE NOT EXISTS (SELECT 1 FROM core_mail_templates WHERE emailCode = '$code' AND tenant_id IS NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = 'PMS_COURSE_ASSIGNMENT'");
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql("ALTER TABLE learning_pms_assignment DROP COLUMN $column");
        }
    }
}
