<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Persist a permanent certificate number per (id_certificate, id_course, id_user)
 * assignment, so it no longer changes between generate/render/download calls.
 */
final class Version20260919000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create learning_certificate_number to persist a permanent certificate number per assignment';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='learning_certificate_number' AND xtype='U')
                CREATE TABLE learning_certificate_number (
                    id_certificate INT NOT NULL,
                    id_course INT NOT NULL,
                    id_user INT NOT NULL,
                    cert_number NVARCHAR(64) NOT NULL,
                    created_at DATETIME NULL,
                    CONSTRAINT PK_learning_certificate_number PRIMARY KEY (id_certificate, id_course, id_user)
                )
            ");
        } else {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS learning_certificate_number (
                    id_certificate INT NOT NULL,
                    id_course INT NOT NULL,
                    id_user INT NOT NULL,
                    cert_number VARCHAR(64) NOT NULL,
                    created_at DATETIME NULL,
                    PRIMARY KEY (id_certificate, id_course, id_user)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8
            ");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
