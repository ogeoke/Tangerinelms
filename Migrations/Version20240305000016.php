<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Privacy: a person can withdraw the consent they gave to a privacy policy (taken from Forma LMS 4.1).
 *
 * core_privacypolicy_user gets "reject_date": the day the consent was withdrawn (empty = the consent stands). Nothing is done where the column exists.
 */
final class Version20240305000016 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Privacy policy: core_privacypolicy_user.reject_date (withdrawn consent)';
    }

    private function hasColumn(): bool
    {
        $where = isMssql() ? 'table_catalog = DB_NAME()' : 'table_schema = DATABASE()';

        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.columns WHERE $where AND table_name = 'core_privacypolicy_user' AND column_name = 'reject_date'"
        ) > 0;
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn()) {
            $this->addSql(isMssql()
                ? 'ALTER TABLE core_privacypolicy_user ADD reject_date DATETIME NULL'
                : 'ALTER TABLE core_privacypolicy_user ADD COLUMN reject_date DATETIME NULL DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->hasColumn()) {
            $this->addSql('ALTER TABLE core_privacypolicy_user DROP COLUMN reject_date');
        }
    }
}
