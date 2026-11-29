<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250526000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'multi-tenancy ';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_domain_configs ADD orgCode VARCHAR(255) NULL");
            $this->addSql("ALTER TABLE core_domain_configs ADD is_verified SMALLINT NULL");
            $this->addSql("ALTER TABLE core_user ADD email_verified SMALLINT NULL");
            $this->addSql("ALTER TABLE learning_course ADD is_default_course SMALLINT NULL");

            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_user_verification_tokens')
                BEGIN
                    CREATE TABLE core_user_verification_tokens (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        userid INT NOT NULL,
                        email VARCHAR(255) NOT NULL,
                        token VARCHAR(255) NOT NULL UNIQUE,
                        expires_at DATETIME2 NOT NULL,
                        created_at DATETIME2 NOT NULL DEFAULT GETDATE(),
                        updated_at DATETIME2 NOT NULL DEFAULT GETDATE()
                    )
                END"
            );
            $this->addSql("CREATE INDEX idx_userid ON core_user_verification_tokens(userid)");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN orgCode VARCHAR(255) NULL");
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN is_verified TINYINT(1) NULL");
            $this->addSql("ALTER TABLE core_user ADD COLUMN email_verified TINYINT(1) NULL");
            $this->addSql("ALTER TABLE learning_course ADD COLUMN is_default_course TINYINT(1) NULL");

            $this->addSql("CREATE TABLE IF NOT EXISTS core_user_verification_tokens(
                id INT PRIMARY KEY AUTO_INCREMENT,
                userid INT(11) NOT NULL,
                email VARCHAR(255) NOT NULL,
                token VARCHAR(255) NOT NULL,
                expires_at TIMESTAMP NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY (token),
                INDEX (userid)
                )"
            );
        }

        $tenantIdColumnQuery = getTenantIdColumnQuery();
        if(!empty($tenantIdColumnQuery)){
            foreach($tenantIdColumnQuery as $query){
                $this->addSql($query);
            }
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
