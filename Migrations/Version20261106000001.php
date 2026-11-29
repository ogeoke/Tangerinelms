<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Certificates: one certificate of a kind per user and course (taken from Forma LMS 4.1, "unique key for certificates").
 *
 * A person could get the same certificate for the same course twice (two clicks, a retried request), and the second copy then showed twice in lists
 * and reports. This removes such copies (the oldest row of each group is kept) and adds a unique key on (id_certificate, id_course, id_user), so it
 * cannot happen again. Where there is nothing to do (the key exists already, or SQL Server) it does nothing, so it can run again.
 */
final class Version20261106000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Certificates: remove duplicate assignments and add a unique key (id_certificate, id_course, id_user)';
    }

    public function up(Schema $schema): void
    {
        // the key is only added on MySQL (see lib.certificate.php, where the insert is made safe the same way)
        if (isMssql()) {
            $this->write('  SQL Server: the unique key on certificates is not added, skipped.');

            return;
        }
        $exists = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_certificate_assign' AND index_name = 'uniqueCertKey'"
        );
        if ($exists > 0) {
            $this->write('  uniqueCertKey exists already.');

            return;
        }
        $this->addSql('DELETE t1 FROM learning_certificate_assign t1
                JOIN learning_certificate_assign t2
                  ON t1.id_certificate = t2.id_certificate AND t1.id_course = t2.id_course AND t1.id_user = t2.id_user AND t1.id > t2.id');
        $this->addSql('CREATE UNIQUE INDEX uniqueCertKey ON learning_certificate_assign (id_certificate, id_course, id_user)');
    }

    public function down(Schema $schema): void
    {
        if (isMssql()) {
            return;
        }
        $exists = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_certificate_assign' AND index_name = 'uniqueCertKey'"
        );
        if ($exists > 0) {
            $this->addSql('DROP INDEX uniqueCertKey ON learning_certificate_assign');
        }
    }
}
