<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The English texts of the new look of My certificates, the meta-certificates and the profile photo page, as keys of the Language management, so that they can
 * be translated there. Nothing is changed when a key already exists.
 */
final class Version20261106000003 extends AbstractMigration
{
    /** module, key, English text */
    public const TEXTS = [
        ['certificate', '_CERT_PAGE_SUBTITLE', 'View your certificates and download a copy.'],
        ['certificate', '_CERT_TAB_CERTS', 'Certificates'],
        ['certificate', '_CERT_TAB_META', 'Meta-certificate'],
        ['certificate', '_CERT_TITLE_CERTS', 'Certificates'],
        ['certificate', '_CERT_TITLE_META', 'Meta-certificates'],
        ['certificate', '_CERT_SEARCH_CERTS', 'Search certificates'],
        ['certificate', '_CERT_SEARCH_CERTS_PLACEHOLDER', 'Search certificates...'],
        ['certificate', '_CERT_SEARCH_META', 'Search meta-certificates'],
        ['certificate', '_CERT_SEARCH_META_PLACEHOLDER', 'Search meta-certificates...'],
        ['certificate', '_CERT_SHOWING_CERTS', 'Showing _START_ - _END_ of _TOTAL_ certificates'],
        ['certificate', '_CERT_SHOWING_META', 'Showing _START_ - _END_ of _TOTAL_ meta-certificates'],
        ['certificate', '_CERT_META_NOTE', 'A meta-certificate groups multiple courses into one certificate.'],
        ['certificate', '_CERT_COL_COURSE_COMPLETED', 'Course completed'],
        ['certificate', '_CERT_COL_DOWNLOAD', 'Download'],
        ['certificate', '_CERT_COL_CURRICULA', 'Curricula'],
        ['profile', '_PHOTO_TITLE', 'Profile photo'],
        ['profile', '_PHOTO_SUBTITLE', 'Update the image shown on your profile.'],
        ['profile', '_PHOTO_BACK', 'Back to profile'],
        ['profile', '_PHOTO_CURRENT', 'Current photo'],
        ['profile', '_PHOTO_UPLOAD', 'Upload avatar'],
        ['profile', '_PHOTO_CHOOSE', 'Choose image'],
        ['profile', '_PHOTO_NO_FILE', 'No file selected'],
        ['profile', '_PHOTO_FORMATS', 'PNG, GIF or JPG.'],
        ['profile', '_PHOTO_HINT', 'Choose an image, then save your changes.'],
        ['profile', '_PHOTO_DELETE', 'Delete photo'],
    ];

    public function getDescription(): string
    {
        return 'Add the English texts of the new My certificates and Profile photo pages to the Language management';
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
