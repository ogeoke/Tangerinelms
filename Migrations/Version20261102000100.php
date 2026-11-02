<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * E-commerce: the Nigerian payment gateways Paystack and Flutterwave. Adds their settings (Configuration > E-commerce, all off until the administrator
 * types the keys) and the texts of the settings and of the "Pay with" link of the cart. Safe to run again: nothing is added twice.
 */
final class Version20261102000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E-commerce: settings and texts of the Paystack and Flutterwave payment gateways';
    }

    /** name => [default, type, size, label] */
    private function settings(): array
    {
        return [
            'paystack_enabled' => ['off', 'enum', 3, 'Paystack payments'],
            'paystack_secret_key' => ['', 'password', 255, 'Paystack secret key'],
            'paystack_currency' => ['NGN', 'string', 3, 'Paystack currency (3 letters, for example NGN)'],
            'flutterwave_enabled' => ['off', 'enum', 3, 'Flutterwave payments'],
            'flutterwave_secret_key' => ['', 'password', 255, 'Flutterwave secret key'],
            'flutterwave_secret_hash' => ['', 'password', 255, 'Flutterwave webhook secret hash'],
            'flutterwave_currency' => ['NGN', 'string', 3, 'Flutterwave currency (3 letters, for example NGN)'],
        ];
    }

    public function up(Schema $schema): void
    {
        $mssql = isMssql();
        $sequence = 30;
        foreach ($this->settings() as $name => [$default, $type, $size, $label]) {
            $this->addSetting($mssql, $name, $default, $type, $size, $sequence++);
            $this->addText($mssql, '_' . strtoupper($name), 'configuration', $label);
        }
        $this->addText($mssql, '_PAY_WITH_GATEWAY', 'cart', 'Pay with');
    }

    public function down(Schema $schema): void
    {
        $keys = [];
        foreach (array_keys($this->settings()) as $name) {
            $this->addSql("DELETE FROM core_setting WHERE param_name = '" . $name . "'");
            $keys[] = "'_" . strtoupper($name) . "'";
        }
        $keys[] = "'_PAY_WITH_GATEWAY'";
        $list = implode(',', $keys);
        $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key IN ($list))");
        $this->addSql("DELETE FROM core_lang_text WHERE text_key IN ($list)");
    }

    private function addSetting(bool $mssql, string $name, string $default, string $type, int $size, int $sequence): void
    {
        $columns = '(param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info)';
        $values = "('$name', '$default', '$type', $size, 'ecommerce', 4, $sequence, 1, 0, '')";
        $this->addSql($mssql
            ? "IF NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = '$name') INSERT INTO core_setting $columns VALUES $values"
            : "INSERT INTO core_setting $columns SELECT '$name', '$default', '$type', $size, 'ecommerce', 4, $sequence, 1, 0, '' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM core_setting WHERE param_name = '$name')");
    }

    private function addText(bool $mssql, string $key, string $module, string $english): void
    {
        $english = str_replace("'", "''", $english);
        if ($mssql) {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module')
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('$key', '$module', '', 0, GETDATE(), GETDATE())");
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM core_lang_translation t JOIN core_lang_text lt ON t.id_text = lt.id_text WHERE lt.text_key = '$key' AND lt.text_module = '$module' AND t.lang_code = 'english')
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', '$english', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module'");

            return;
        }
        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
            SELECT '$key', '$module', '', 0, NOW(), NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module')");
        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
            SELECT id_text, 'english', '$english', NOW(), NOW(), NOW() FROM core_lang_text lt WHERE lt.text_key = '$key' AND lt.text_module = '$module'
            AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = lt.id_text AND t.lang_code = 'english')");
    }
}
