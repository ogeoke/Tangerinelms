<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240228000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE core_system_variables (
            id INT AUTO_INCREMENT PRIMARY KEY,
            parent_id INT DEFAULT 0,
            code VARCHAR(50),
            description VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Table for System Variables'");

        $this->addSql("CREATE TABLE core_user_profiledetail (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_idst INT,
            department VARCHAR(255),
            education_level VARCHAR(255),
            discipline VARCHAR(255),
            professional_cert TEXT,
            learning_interest TEXT,
            hobby VARCHAR(255),
            organization_grade VARCHAR(255),
            years_in_org VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY user_idst (user_idst)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Table for user profile details'");

        $this->addSql("INSERT INTO core_menu ( name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform) VALUES('_SYSTEM_VARIABLES', '', '9', TRUE, TRUE, 52, NULL, 'framework')");

        $this->addSql("INSERT INTO core_menu_under (idUnder,idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path ) VALUES((select max(idMenu) FROM core_menu where name= '_SYSTEM_VARIABLES'), (select max(idMenu) FROM core_menu where name= '_SYSTEM_VARIABLES') ,'setting','_SYSTEM_VARIABLES',NULL,'view','framework',2,NULL,NULL,'adm/setting/sysvariables')");

        $this->addSql("
            INSERT INTO core_lang_text (id_text, text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES
            (3073, '_OPERATION_SUCCESSFULAVATAR', 'profile', '', 0, '2024-02-28 10:04:43', '2024-02-28 10:04:43'),
            (3074, '_DEPARTMENT', 'profile', '', 0, '2024-02-28 12:37:10', '2024-02-28 12:42:44'),
            (3075, '_HIGHEST_LEVEL_OF_EDUCATION', 'profile', '', 0, '2024-02-28 12:38:03', '2024-02-28 12:38:03'),
            (3076, '_DISCIPLINE', 'profile', '', 0, '2024-02-28 12:39:37', '2024-02-28 12:39:37'),
            (3077, '_PROFESSIONAL_CERTIFICATION', 'profile', '', 0, '2024-02-28 12:40:02', '2024-02-28 12:40:02'),
            (3078, '_LEARNING_INTEREST', 'profile', '', 0, '2024-02-28 12:40:17', '2024-02-28 12:40:17'),
            (3079, '_HOBBY', 'profile', '', 0, '2024-02-28 12:40:28', '2024-02-28 12:40:28'),
            (3080, '_ORGANIZATION_GRADE', 'profile', '', 0, '2024-02-28 12:40:52', '2024-02-28 12:40:52'),
            (3081, '_YEARS_IN_ORGANIZATION', 'profile', '', 0, '2024-02-28 12:41:14', '2024-02-28 12:41:14'),
            (3082, '_SYSTEM_VARIABLES', 'menu', '', 0, '2024-02-28 14:04:33', '2024-02-28 14:04:33'),
            (3083, '_OPERATION_SUCCESSFULPROFILE', 'profile', '', 0, '2024-03-01 14:04:33', '2024-03-01 14:04:33');
        ");

        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, id, created_at, updated_at) VALUES
            (3073, 'english', 'Avatar uploaded successfully', '2024-02-28 10:04:43', 3073, '2024-02-28 10:04:43', '2024-02-28 10:04:43'),
            (3074, 'english', 'Department', '2024-02-28 12:37:10', 3074, '2024-02-28 12:37:10', '2024-02-28 12:37:10'),
            (3075, 'english', 'Highest Level of Education', '2024-02-28 12:38:03', 3075, '2024-02-28 12:38:03', '2024-02-28 12:38:03'),
            (3076, 'english', 'Discipline', '2024-02-28 12:39:37', 3076, '2024-02-28 12:39:37', '2024-02-28 12:39:37'),
            (3077, 'english', 'Professional Certification', '2024-02-28 12:40:03', 3077, '2024-02-28 12:40:03', '2024-02-28 12:40:03'),
            (3078, 'english', 'Learning Interest', '2024-02-28 12:40:17', 3078, '2024-02-28 12:40:17', '2024-02-28 12:40:17'),
            (3079, 'english', 'Hobby', '2024-02-28 12:40:28', 3079, '2024-02-28 12:40:28', '2024-02-28 12:40:28'),
            (3080, 'english', 'Organization Grade', '2024-02-28 12:40:52', 3080, '2024-02-28 12:40:52', '2024-02-28 12:40:52'),
            (3081, 'english', 'Years in Organization', '2024-02-28 12:41:14', 3081, '2024-02-28 12:41:14', '2024-02-28 12:41:14'),
            (3082, 'english', 'System Variables', '2024-02-28 14:04:33', 3082, '2024-02-28 14:04:33', '2024-02-28 14:04:33'),
            (3083, 'english', 'Profile Updated Successfully', '2024-03-01 14:04:33', 3083, '2024-03-01 14:04:33', '2024-03-01 14:04:33');
        ");

        $this->addSql("
            INSERT INTO core_system_variables (id, parent_id, code, description, created_at, updated_at) VALUES
            (1, 0, 'DEPT', 'Department', '2024-02-28 13:30:52', '2024-02-28 13:30:52'),
            (2, 0, 'EDU_LVL', 'Educational Level', '2024-02-28 13:30:52', '2024-02-28 13:30:52'),
            (3, 0, 'DISC', 'Discipline', '2024-02-28 13:30:52', '2024-02-28 13:30:52'),
            (4, 0, 'PROF_CERT', 'Professional Certification', '2024-02-28 13:30:52', '2024-02-28 13:30:52'),
            (5, 0, 'ORG_GRADE', 'Organizational Grade', '2024-02-28 13:30:52', '2024-02-28 13:30:52'),
            (11, 1, 'BANK_OPS', 'Banking', '2024-02-29 22:56:34', '2024-03-01 08:19:33'),
            (12, 1, 'CRM', 'Customer Relationship Management', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (13, 1, 'ACCT', 'Accounting Department', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (14, 2, 'BSC', 'Bachelor\'s Degree', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (15, 2, 'MSC', 'Master\'s Degree', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (16, 2, 'PHD', 'Doctorate Degree', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (17, 3, 'FIN', 'Finance', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (18, 3, 'ECO', 'Economics', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (19, 3, 'MKT', 'Marketing', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (20, 4, 'CFA', 'Chartered Financial Analyst', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (21, 4, 'CPA', 'Certified Public Accountant', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (22, 4, 'FRM', 'Financial Risk Manager', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (23, 5, 'JR', 'Junior', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (24, 5, 'INT', 'Intermediate', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (25, 5, 'SR', 'Senior', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (26, 5, 'EX', 'Executive', '2024-02-29 22:56:34', '2024-02-29 22:56:34'),
            (27, 1, 'FIN', 'Finance', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (28, 1, 'HR', 'Human Resources', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (29, 1, 'BANK_CURR', 'Banking and currency', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (30, 1, 'IT', 'Information Technology', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (32, 1, 'TREASURY', 'Treasury', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (33, 1, 'COMMS', 'Communications Department', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (34, 1, 'DEPOSITS', 'Deposits', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (35, 1, 'ECO', 'Economics', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (36, 1, 'FIN_MARKETS', 'Financial markets', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (37, 1, 'INTERNAL_AUDIT', 'Internal audit', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (39, 1, 'RISK_COMPLIANCE', 'Risk and compliance', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (40, 1, 'RISK_MGMT', 'Risk Management Department', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (42, 1, 'CASH_MGMT', 'Cash management', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (49, 1, 'CORP_STRATEGY_POLICY', 'Corporate strategy and policy', '2024-02-29 23:00:15', '2024-02-29 23:00:15'),
            (51, 2, 'OND', 'Ordinary National Diploma', '2024-02-29 23:07:00', '2024-02-29 23:07:00'),
            (52, 2, 'HND', 'Higher National Diploma', '2024-02-29 23:07:00', '2024-02-29 23:07:00');
        ");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
