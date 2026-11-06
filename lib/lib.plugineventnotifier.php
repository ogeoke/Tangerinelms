<?php

/*
 * Notifications of plugins through the Event Manager of the LMS.
 *
 * Every message a plugin sends to people is an EVENT of the Event Manager (Admin > Settings > Event manager): it is listed there with a name, who receives it
 * and whether it is used, and an administrator switches it off there. Its wording is a mail template (Admin > E-mail templates), which an administrator
 * changes; the text written in the plugin is only the one used until the template exists. The people who receive it are users (their e-mail, their language and
 * the channel of the event are used), not addresses written in the plugin.
 *
 * A plugin describes each notification in an array (see PluginEventNotifier::register) and sends it with PluginEventNotifier::fire.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

final class PluginEventNotifier
{
    public const SENT = 'sent';
    public const DISABLED = 'disabled';
    public const NOBODY = 'nobody';
    public const FAILED = 'failed';

    /** @var callable|null fn(array $def, array $recipients, string $subject, string $body, array $attachments): string, for tests: replaces the Event Manager */
    public static $dispatcher = null;

    /** @var callable|null fn(array $addresses, string $subject, string $body, array $attachments): void sends to extra addresses, for tests; the default is the LMS mailer */
    public static $extraMailer = null;

    /** @var callable|null fn(?int $tenant): int[] the administrators of a client, for tests */
    public static $adminIdsHook = null;

    /** @var callable|null fn(): int[] the super administrators of the platform, for tests */
    public static $godIdsHook = null;

    private static $registered = [];

    private static function esc(string $text): string
    {
        return str_replace("'", "''", $text);
    }

    private static function mssql(): bool
    {
        return function_exists('getDatabaseDriver') && getDatabaseDriver() !== 'mysqli';
    }

    /**
     * The statements that put a notification into the Event Manager (nothing is changed when it is already there): the name shown in the Event Manager,
     * the label of who receives it, the event class, its line (used, channel, recipients), the consumer that sends it (the user notifier) and its mail template.
     *
     * @param array $def class (max 50 characters), name (shown in the Event Manager), platform ('lms-a' for the administrators' side), recipients (a label key
     *                   like _EVENT_RECIPIENTS_USER), recipients_label [key, text] when the key is new, show_level, code (the code of the mail template), title,
     *                   subject, body (the text used until the template is changed)
     *
     * @return string[]
     */
    public static function registrationSql(array $def, bool $mssql): array
    {
        $now = $mssql ? 'GETDATE()' : 'NOW()';
        $class = self::esc($def['class']);
        $out = [];
        $lang = static function (string $key, string $module, string $text) use ($mssql, $now): array {
            $key = self::esc($key);
            $module = self::esc($module);
            $text = self::esc($text);

            return [
                "INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) SELECT '$key', '$module', '', 0, $now, $now"
                . ($mssql ? '' : ' FROM DUAL') . " WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0)",
                "INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) SELECT id_text, 'english', '$text', $now, $now, $now"
                . " FROM core_lang_text WHERE text_key = '$key' AND text_module = '$module' AND plugin_id = 0"
                . " AND NOT EXISTS (SELECT 1 FROM core_lang_translation t WHERE t.id_text = core_lang_text.id_text AND t.lang_code = 'english')",
            ];
        };
        $out = array_merge($out, $lang('_EVENT_CLASS_' . $def['class'], 'event_manager', $def['name']));
        if (!empty($def['recipients_label'])) {
            $out = array_merge($out, $lang($def['recipients_label'][0], 'event_manager', $def['recipients_label'][1]));
        }
        $out[] = "INSERT INTO core_event_class (class, platform, description) SELECT '$class', '" . self::esc($def['platform']) . "', ''" . ($mssql ? '' : ' FROM DUAL')
            . " WHERE NOT EXISTS (SELECT 1 FROM core_event_class WHERE class = '$class')";
        $out[] = "INSERT INTO core_event_manager (idClass, permission, channel, recipients, show_level) SELECT (SELECT idClass FROM core_event_class WHERE class = '$class'), 'mandatory', 'email', '"
            . self::esc($def['recipients']) . "', '" . self::esc($def['show_level']) . "'" . ($mssql ? '' : ' FROM DUAL')
            . " WHERE NOT EXISTS (SELECT 1 FROM core_event_manager WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = '$class'))";
        $out[] = "INSERT INTO core_event_consumer_class (idConsumer, idClass) SELECT (SELECT idConsumer FROM core_event_consumer WHERE consumer_class = 'Tangerine365UserNotifier'), (SELECT idClass FROM core_event_class WHERE class = '$class')"
            . ($mssql ? '' : ' FROM DUAL') . " WHERE NOT EXISTS (SELECT 1 FROM core_event_consumer_class WHERE idClass = (SELECT idClass FROM core_event_class WHERE class = '$class'))";
        $code = self::esc($def['code']);
        $out[] = "INSERT INTO core_mail_templates (title, emailCode, subject, body, status) SELECT '" . self::esc($def['title']) . "', '$code', '" . self::esc($def['subject']) . "', '" . self::esc($def['body']) . "', 1"
            . ($mssql ? '' : ' FROM DUAL') . " WHERE NOT EXISTS (SELECT 1 FROM core_mail_templates WHERE emailCode = '$code')";

        // every client (tenant) has its own copies of the mail templates, made when the client was created: the clients that exist get a copy of this one too, so that
        // their administrators see it in Manage Templates and can reword it (a client made later gets it with the others)
        $out[] = 'INSERT INTO core_mail_templates (title, emailCode, subject, body, status, tenant_id) SELECT m.title, m.emailCode, m.subject, m.body, m.status, t.tenant_id FROM core_mail_templates m'
            . ' CROSS JOIN (SELECT DISTINCT tenant_id FROM core_mail_templates WHERE tenant_id IS NOT NULL) t'
            . " WHERE m.emailCode = '$code' AND m.tenant_id IS NULL AND NOT EXISTS (SELECT 1 FROM core_mail_templates e WHERE e.emailCode = '$code' AND e.tenant_id = t.tenant_id)";

        return $out;
    }

    /** puts a notification into the Event Manager now (for the install and the activation of a plugin, and for a site that has not run the migration yet) */
    public static function register(array $def): void
    {
        foreach (self::registrationSql($def, self::mssql()) as $sql) {
            sql_query($sql);
        }
        self::$registered[$def['class']] = true;
    }

    private static function isRegistered(array $def): bool
    {
        $result = sql_query("SELECT COUNT(*) AS n FROM core_event_manager em JOIN core_event_class ec ON ec.idClass = em.idClass WHERE ec.class = '" . self::esc($def['class']) . "'");
        $row = $result ? sql_fetch_assoc($result) : false;

        return is_array($row) && (int) $row['n'] > 0;
    }

    /** @return array|null the mail template of the site (its own, else the one of the platform), null when there is none */
    public static function template(string $code): ?array
    {
        $tenant = function_exists('getCurrentTenantId') && function_exists('isCloudInstance') && isCloudInstance() ? getCurrentTenantId() : null;
        try {
            $result = sql_query("SELECT subject, body, tenant_id FROM core_mail_templates WHERE emailCode = '" . self::esc($code) . "' AND status = 1"
            . ($tenant !== null ? ' AND (tenant_id = ' . (int) $tenant . ' OR tenant_id IS NULL)' : ' AND tenant_id IS NULL') . ' ORDER BY tenant_id DESC');
            $row = $result ? sql_fetch_assoc($result) : false;
        } catch (\Throwable $e) {
            return null;   // no template table: the wording written in the plugin is used
        }

        return is_array($row) ? ['subject' => html_entity_decode((string) $row['subject']), 'body' => html_entity_decode((string) $row['body'])] : null;
    }

    /** the words in square brackets of a text are replaced (what goes in must already be safe to put in the page) */
    public static function render(string $text, array $substitutions): string
    {
        $pairs = [];
        foreach ($substitutions as $key => $value) {
            $pairs['[' . trim((string) $key, '[]') . ']'] = (string) $value;
        }

        return strtr($text, $pairs);
    }

    /**
     * Sends a notification through the Event Manager.
     *
     * @param int[]    $recipients the users (idst) who receive it
     * @param string[] $extra      addresses (not users) that get the same message when the event is used: an administrator may have set addresses in a screen of the plugin;
     *                             they are sent only if the event is not switched off in the Event Manager
     *
     * @return string SENT (handed to the Event Manager), DISABLED (the administrator set the event to "not used": nothing is sent), NOBODY (no recipient), FAILED
     */
    public static function fire(array $def, array $recipients, array $substitutions, array $attachments = [], array $extra = []): string
    {
        $recipients = array_values(array_unique(array_filter(array_map('intval', $recipients), static function ($id) { return $id > 0; })));
        $extra = array_values(array_unique(array_filter($extra, static function ($a) { return is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL) !== false; })));
        if (!$recipients && !$extra) {
            return self::NOBODY;
        }
        $template = self::template($def['code']);
        $subject = self::render($template['subject'] ?? $def['subject'], $substitutions);
        $body = self::render($template['body'] ?? $def['body'], $substitutions);
        if (self::$dispatcher !== null) {
            try {
                $result = $recipients ? (string) (self::$dispatcher)($def, $recipients, $subject, $body, $attachments) : self::SENT;
            } catch (\Throwable $e) {
                return self::FAILED;
            }
            if ($result === self::SENT && $extra) {
                self::sendExtra($extra, $subject, $body, $attachments);
            }

            return $result;
        }
        try {
            require_once _base_ . '/lib/lib.eventmanager.php';
            if (empty(self::$registered[$def['class']]) && !self::isRegistered($def)) {
                self::register($def);   // the site has not run the migration yet
            }
            self::$registered[$def['class']] = true;
            if (!getEnabledEvent($def['class'])) {
                return self::DISABLED;
            }
            if ($extra) {
                self::sendExtra($extra, $subject, $body, $attachments);
            }
            if (!$recipients) {
                return self::SENT;
            }
            $composer = new EventMessageComposer('email', false);
            $composer->setSubject([['lang_text' => $subject, 'lang_substtution' => [], 'simple_text' => true]], 'email');
            $composer->setBody([['lang_text' => $body, 'lang_substtution' => [], 'simple_text' => true]], 'email');
            $composer->setAttachments($attachments);
            createNewAlert($def['class'], $def['module'] ?? 'plugin', $def['section'] ?? 'notify', 1, $def['name'], $recipients, $composer);

            return self::SENT;
        } catch (\Throwable $e) {
            return self::FAILED;
        }
    }

    private static function sendExtra(array $addresses, string $subject, string $body, array $attachments): void
    {
        try {
            if (self::$extraMailer !== null) {
                (self::$extraMailer)($addresses, $subject, $body, $attachments);
            } else {
                \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail($addresses, $subject, $body, null, $attachments);
            }
        } catch (\Throwable $e) {
            // a message that cannot be sent never stops the work that caused it
        }
    }

    // ---- who receives

    /**
     * @return int[] the administrators and super administrators of a client (null: of the platform, or of an installation of one client)
     */
    public static function adminIds(?int $tenant): array
    {
        if (self::$adminIdsHook !== null) {
            return array_values((self::$adminIdsHook)($tenant));
        }

        return self::groupMembers([ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], $tenant);
    }

    /** @return int[] the super administrators of the platform */
    public static function godIds(): array
    {
        if (self::$godIdsHook !== null) {
            return array_values((self::$godIdsHook)());
        }

        return self::groupMembers([ADMIN_GROUP_GODADMIN], null);
    }

    private static function groupMembers(array $groups, ?int $tenant): array
    {
        $ids = [];
        try {
            $acl = \Tangerine365\lib\Tangerine365::getAclManager();
            foreach ($groups as $group) {
                $id = (int) $acl->getGroupST($group);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        if (!$ids) {
            return [];
        }
        $out = [];
        $result = sql_query('SELECT DISTINCT u.idst FROM core_user u JOIN core_group_members m ON m.idstMember = u.idst WHERE ' . ($tenant === null ? 'u.tenant_id IS NULL' : 'u.tenant_id = ' . (int) $tenant)
            . ' AND u.valid = 1 AND m.idst IN (' . implode(',', $ids) . ')');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $out[] = (int) $row['idst'];
        }

        return $out;
    }
}
