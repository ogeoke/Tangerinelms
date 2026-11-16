<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gov ECMS integration.
 *
 * - learning_ecms_delivery: the webhook deliveries already handled.
 * - learning_ecms_task.recommendation_reason: why a course was recommended through PMS, shown to the learner.
 * - learning_ecms_learner: department, grade level and job title read from ECMS until the SSO carries them.
 * - the texts of the recommended courses on the My Courses page.
 * Every statement is guarded, so it can run again.
 */
final class Version20261110000001 extends AbstractMigration
{
    /** key, English text (module course) */
    private const TEXTS = [
        ['_ECMS_RECOMMENDED_COURSES', 'Recommended for you'],
        ['_ECMS_RECOMMENDED_BY', 'Recommended by'],
        ['_ECMS_START_COURSE', 'Start course'],
    ];

    public function getDescription(): string
    {
        return 'Gov ECMS integration: delivery log, recommendation reason, learner details and texts';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        if ($mssql) {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_delivery' AND xtype = 'U')
                CREATE TABLE learning_ecms_delivery (
                    delivery_id NVARCHAR(128) NOT NULL PRIMARY KEY,
                    received_at DATETIME NOT NULL
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_ecms_learner' AND xtype = 'U')
                CREATE TABLE learning_ecms_learner (
                    id_user INT NOT NULL PRIMARY KEY,
                    department NVARCHAR(255) NULL,
                    grade_level NVARCHAR(255) NULL,
                    job_title NVARCHAR(255) NULL,
                    updated_at DATETIME NOT NULL
                )
            ");
            $this->addSql("
                IF COL_LENGTH('learning_ecms_task', 'recommendation_reason') IS NULL
                ALTER TABLE learning_ecms_task ADD recommendation_reason NVARCHAR(2000) NULL
            ");
        } else {
            $this->addSql('
                CREATE TABLE IF NOT EXISTS learning_ecms_delivery (
                    delivery_id VARCHAR(128) NOT NULL PRIMARY KEY,
                    received_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
            $this->addSql('
                CREATE TABLE IF NOT EXISTS learning_ecms_learner (
                    id_user INT NOT NULL PRIMARY KEY,
                    department VARCHAR(255) NULL,
                    grade_level VARCHAR(255) NULL,
                    job_title VARCHAR(255) NULL,
                    updated_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
            if (!sql_column_exists('learning_ecms_task', 'recommendation_reason')) {
                $this->addSql('ALTER TABLE learning_ecms_task ADD COLUMN recommendation_reason VARCHAR(2000) NULL');
            }
        }

        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
        foreach (self::TEXTS as [$key, $english]) {
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', 'course', '', 0, $now, $now$dual
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0)");
            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$english', $now, $now, $now FROM core_lang_text
                WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0
                AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')");
        }
    }

    public function down(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        foreach (['learning_ecms_delivery', 'learning_ecms_learner'] as $table) {
            $this->addSql($mssql
                ? "IF EXISTS (SELECT * FROM sysobjects WHERE name = '$table' AND xtype = 'U') DROP TABLE $table"
                : "DROP TABLE IF EXISTS $table");
        }
        $this->addSql($mssql
            ? "IF COL_LENGTH('learning_ecms_task', 'recommendation_reason') IS NOT NULL ALTER TABLE learning_ecms_task DROP COLUMN recommendation_reason"
            : 'ALTER TABLE learning_ecms_task DROP COLUMN recommendation_reason');
        foreach (self::TEXTS as [$key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = 'course' AND plugin_id = 0");
        }
    }
}
