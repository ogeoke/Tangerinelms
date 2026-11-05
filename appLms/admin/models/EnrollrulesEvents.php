<?php

/**
 * The notifications of the enrollment rules, as events of the Event Manager (Admin > Settings > Event manager): each is listed there, can be switched off there,
 * and has a mail template (Admin > E-mail templates) that an administrator may reword. The words in square brackets are replaced when the message is sent.
 * The events are put into the Event Manager by the migration (the database layer rewrites square brackets in the statements it runs, so the templates must not
 * be written by it).
 */
final class EnrollRulesEvents
{
    public const APPROVAL = 'EnrollRuleApproval';

    /** @return array[] class => the description of the notification (see PluginEventNotifier::registrationSql) */
    public static function all(): array
    {
        return [self::APPROVAL => self::approval()];
    }

    /** the notification sent to the approver chosen on the rule: the people and courses of a request wait for the approver's decision */
    public static function approval(): array
    {
        return [
            'class' => self::APPROVAL,
            'name' => 'Enrollment rules: people wait for your approval to be enrolled (to the approver chosen on the rule)',
            'platform' => 'lms-a', 'module' => 'enrollrules', 'section' => 'notify',
            'recipients' => '_EVENT_RECIPIENTS_ENROLL_APPROVER',
            'recipients_label' => ['_EVENT_RECIPIENTS_ENROLL_APPROVER', 'The approver chosen on the enrollment rule'],
            'show_level' => 'godadmin,admin',
            'code' => '_ENROLL_RULE_APPROVAL_TEXT',
            'title' => 'Enrollment rules: approval needed',
            'subject' => 'Action required: approve the enrolments of the rule [rule]',
            'body' => '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">Enrolments are waiting for your approval</h2>'
                . '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">The enrollment rule <strong>[rule]</strong> would enrol people in courses, and it asks for approval first. Nobody is enrolled until you accept.</p>'
                . '<table role="presentation" style="width:100%;border-collapse:collapse;margin:6px 0 16px;font-size:14px;">'
                . '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;font-weight:600;width:35%;">People</td><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;">[people]</td></tr>'
                . '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;font-weight:600;">Courses</td><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;">[courses]</td></tr>'
                . '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;font-weight:600;">Because</td><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;">[trigger]</td></tr></table>'
                . '<p style="margin:16px 0 4px;"><a href="[link]" style="display:inline-block;padding:11px 20px;border-radius:8px;background-color:#43662e;color:#ffffff;font-weight:600;text-decoration:none;">Review the request</a></p>',
        ];
    }
}
