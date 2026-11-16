<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The English texts of sharing a certificate on LinkedIn and of the certificate verification page, as keys of the Language management, so that they can
 * be translated there. Nothing is changed when a key already exists.
 */
final class Version20261106000002 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['certificate', '_CERT_ADD_TO_LINKEDIN', 'Add to LinkedIn'],
        ['certificate', '_CERT_LINKEDIN_PROFILE_HINT', 'Opens LinkedIn with this certificate filled in, to add it to your profile'],
        ['certificate', '_CERT_SHARE_POST', 'Share a post'],
        ['certificate', '_CERT_LINKEDIN_POST_HINT', 'Opens LinkedIn to post about this certificate'],
        ['certificate', '_CERT_COPY_LINK', 'Copy link'],
        ['certificate', '_CERT_COPY_LINK_HINT', 'Copies the link where anyone can check that this certificate is genuine'],
        ['certificate', '_CERT_VERIFY_TITLE', 'Certificate Verification'],
        ['certificate', '_CERT_VERIFY_SUBTITLE', 'Verify the authenticity of a certificate issued through our learning platform.'],
        ['certificate', '_CERT_VERIFY_VALID', 'Certificate Verified'],
        ['certificate', '_CERT_VERIFY_VALID_HINT', 'This certificate number matches a genuinely issued certificate.'],
        ['certificate', '_CERT_VERIFY_NOT_FOUND', 'Certificate Not Verified'],
        ['certificate', '_CERT_VERIFY_NOT_FOUND_HINT', 'We could not verify a certificate with the supplied certificate number. Check the number and try again.'],
        ['certificate', '_CERT_VERIFY_ENTER', 'Verify a Certificate'],
        ['certificate', '_CERT_VERIFY_CODE', 'Certificate Number'],
        ['certificate', '_CERT_VERIFY_AWARDED_TO', 'Recipient'],
        ['certificate', '_CERT_VERIFY_CERT', 'Certificate'],
        ['certificate', '_CERT_VERIFY_COURSE', 'Course'],
        ['certificate', '_CERT_VERIFY_DATE', 'Date Issued'],
        ['certificate', '_CERT_VERIFY_COMPLETED', 'Completion Date'],
        ['certificate', '_CERT_VERIFY_STATUS', 'Status'],
        ['certificate', '_CERT_VERIFY_STATUS_VALID', 'Valid'],
        ['certificate', '_CERT_VERIFY_BUTTON', 'Verify Certificate'],
        ['certificate', '_CERT_VERIFY_ANOTHER', 'Verify Another Certificate'],
        ['certificate', '_CERT_VERIFY_HOME', 'Go to Homepage'],
        ['certificate', '_CERT_VERIFY_SUPPORT', 'Contact Support'],
        ['certificate', '_CERT_VERIFY_REVOKED', 'Certificate Revoked'],
        ['certificate', '_CERT_VERIFY_REVOKED_HINT', 'This certificate was issued but has since been revoked and is no longer valid.'],
        ['certificate', '_CERT_VERIFY_STATUS_REVOKED', 'Revoked'],
        ['certificate', '_CERT_VERIFY_REQUIRED', 'Enter a certificate number.'],
        ['certificate', '_CERT_VERIFY_FORMAT', 'Use letters, numbers and hyphens only, for example TNG-XXXX-XXXX-XXXX.'],
        ['certificate', '_CERT_VERIFY_LOADING', 'Verifying...'],
        ['certificate', '_CERT_VERIFY_COPY', 'Copy certificate number'],
        ['certificate', '_CERT_VERIFY_COPIED', 'Copied'],
    ];

    public function getDescription(): string
    {
        return 'Add the English texts of the LinkedIn sharing and the certificate verification page to the Language management';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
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
        foreach (self::TEXTS as [$module, $key]) {
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0");
        }
    }
}
