<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Storing the issued certificates as files (PDF and/or PNG) on the server, in Google Drive or through an external API.
 *
 * - learning_certificate_file: one row per stored file of an issued certificate (and format).
 * - the settings of the "Certificate storage" section (Configuration > LMS), for the main site and for every tenant that has its own settings.
 * - the English texts of those settings.
 * Every statement is guarded, so it can run again.
 */
final class Version20261106000004 extends AbstractMigration
{
    /** param_name, default value, value_type, max_size, sequence, extra_info */
    private const SETTINGS = [
        ['cert_storage_enabled', 'off', 'enum', 3, 1, ''],
        ['cert_storage_target', 'local', 'select', 20, 2, 'local=Local server|google_drive=Google Drive|api=External API (e.g. Gov Drive)'],
        ['cert_storage_format', 'pdf', 'select', 10, 3, 'pdf=PDF|png=PNG|both=PDF and PNG'],
        ['cert_storage_gdrive_folder', '', 'string', 255, 4, ''],
        ['cert_storage_gdrive_key', '', 'secret', 10000, 5, ''],
        ['cert_storage_api_url', '', 'string', 500, 6, ''],
        ['cert_storage_api_header', 'Authorization', 'string', 100, 7, ''],
        ['cert_storage_api_token', '', 'secret', 2000, 8, ''],
        ['cert_storage_api_folder', 'certificates', 'string', 255, 9, ''],
    ];

    private const PACK = 'cert_storage';
    private const REGROUP = 4;

    /** module, key, English text */
    private const TEXTS = [
        ['configuration', '_CERT_STORAGE', 'Certificate storage'],
        ['configuration', '_CERT_STORAGE_ENABLED', 'Store a copy of every issued certificate as a file'],
        ['configuration', '_CERT_STORAGE_TARGET', 'Where to store the files'],
        ['configuration', '_CERT_STORAGE_FORMAT', 'File format'],
        ['configuration', '_CERT_STORAGE_GDRIVE_FOLDER', 'Google Drive folder ID (a folder in a shared drive, shared with the service account)'],
        ['configuration', '_CERT_STORAGE_GDRIVE_KEY', 'Google service account key (JSON)'],
        ['configuration', '_CERT_STORAGE_API_URL', 'External API upload URL'],
        ['configuration', '_CERT_STORAGE_API_HEADER', 'External API authentication header name'],
        ['configuration', '_CERT_STORAGE_API_TOKEN', 'External API authentication header value (e.g. Bearer token)'],
        ['configuration', '_CERT_STORAGE_API_FOLDER', 'External API folder'],
        ['configuration', '_SECRET_SAVED', 'Saved. Leave empty to keep it, or type a new value to replace it.'],
    ];

    public function getDescription(): string
    {
        return 'Certificate storage: learning_certificate_file table, the Certificate storage settings and their texts';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $this->createTable($mssql);
        $this->addSettings($mssql);
        $this->addTexts($mssql);
    }

    private function createTable(bool $mssql): void
    {
        if ($mssql) {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_certificate_file' AND xtype = 'U')
                CREATE TABLE learning_certificate_file (
                    id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    id_certificate INT NOT NULL,
                    id_course INT NOT NULL DEFAULT 0,
                    id_user INT NOT NULL,
                    id_association INT NOT NULL DEFAULT 0,
                    format NVARCHAR(10) NOT NULL,
                    storage NVARCHAR(20) NOT NULL,
                    location NVARCHAR(1000) NOT NULL,
                    size INT NOT NULL DEFAULT 0,
                    created_at DATETIME NULL,
                    CONSTRAINT UQ_learning_certificate_file UNIQUE (id_certificate, id_course, id_user, id_association, format)
                )
            ");
        } else {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS learning_certificate_file (
                    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    id_certificate INT NOT NULL,
                    id_course INT NOT NULL DEFAULT 0,
                    id_user INT NOT NULL,
                    id_association INT NOT NULL DEFAULT 0,
                    format VARCHAR(10) NOT NULL,
                    storage VARCHAR(20) NOT NULL,
                    location VARCHAR(1000) NOT NULL,
                    size INT NOT NULL DEFAULT 0,
                    created_at DATETIME NULL,
                    UNIQUE KEY uq_certificate_file (id_certificate, id_course, id_user, id_association, format)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }
    }

    /** the main site's row (tenant_id NULL), then one row for each tenant that already has its own settings (new tenants copy the main rows) */
    private function addSettings(bool $mssql): void
    {
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        foreach (self::SETTINGS as [$name, $value, $type, $size, $sequence, $extra]) {
            $values = "'$name', '$value', '$type', $size, '" . self::PACK . "', " . self::REGROUP . ", $sequence, 1, 0, '$extra'";
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id, created_at, updated_at)
                SELECT $values, NULL, $now, $now" . ($mssql ? '' : ' FROM DUAL') . "
                WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = '$name' AND tenant_id IS NULL)");
            $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id, created_at, updated_at)
                SELECT $values, t.tenant_id, $now, $now
                FROM (SELECT DISTINCT tenant_id FROM core_setting WHERE tenant_id IS NOT NULL AND tenant_id <> 0) t
                WHERE NOT EXISTS (SELECT 1 FROM core_setting s WHERE s.param_name = '$name' AND s.tenant_id = t.tenant_id)");
        }
    }

    private function addTexts(bool $mssql): void
    {
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $dual = $mssql ? '' : ' FROM DUAL';
        foreach (self::TEXTS as [$module, $key, $english]) {
            $text = str_replace("'", "''", $english);
            $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                SELECT '$key', '$module', '', 0, $now, $now$dual
                WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$text', $now, $now, $now FROM core_lang_text
                WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0
                AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')");
        }
    }

    public function down(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $this->addSql($mssql
            ? "IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_certificate_file' AND xtype = 'U') DROP TABLE learning_certificate_file"
            : 'DROP TABLE IF EXISTS learning_certificate_file');
        $this->addSql("DELETE FROM core_setting WHERE pack = '" . self::PACK . "'");
        foreach (self::TEXTS as [$module, $key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0");
        }
    }
}
