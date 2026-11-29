<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add twofa_verified flag to rest authentication tokens so that a token issued by
 * password login can be hard-gated until the user completes the globally configured
 * 2FA challenge (mobile API flow).
 */
final class Version20260814120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add twofa_verified to core_rest_authentication';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            if (!sql_column_exists('core_rest_authentication', 'twofa_verified')) {
                $this->addSql("IF COL_LENGTH('core_rest_authentication', 'twofa_verified') IS NULL ALTER TABLE core_rest_authentication ADD twofa_verified TINYINT NULL");
            }
        } else {
            if (!sql_column_exists('core_rest_authentication', 'twofa_verified')) {
                $this->addSql('ALTER TABLE core_rest_authentication ADD COLUMN twofa_verified TINYINT(1) NULL DEFAULT NULL');
            }
        }
    }

    public function down(Schema $schema): void
    {
    }
}
