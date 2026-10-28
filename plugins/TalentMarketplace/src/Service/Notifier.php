<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Support\Text;

/**
 * E-mails the employee when the status of their application changes. A notice that cannot be sent never stops the change.
 * The employee also sees the status and its history in "My applications".
 */
class Notifier
{
    /** @var callable|null fn(string $email, string $subject, string $html): void, for tests; the default is the LMS mailer */
    public static $mailer = null;

    private const LABELS = [
        'submitted' => 'received',
        'in_review' => 'being reviewed',
        'shortlisted' => 'shortlisted',
        'selected' => 'selected',
        'declined' => 'not taken forward',
        'withdrawn' => 'withdrawn',
    ];

    /** the wording of a status in a sentence */
    public static function label(string $status): string
    {
        return Text::t(self::LABELS[$status] ?? $status);
    }

    public function statusChanged(array $person, string $title, string $status, string $note = ''): void
    {
        if (empty($person['email']) || !filter_var($person['email'], FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $subject = Text::t('Your application for "{title}": {status}', ['{title}' => $title, '{status}' => self::label($status)]);
        $body = '<p>' . Text::h(Text::t('Hello {name},', ['{name}' => $person['name']])) . '</p>'
            . '<p>' . Text::h(Text::t('The status of your application for "{title}" is now: {status}.', ['{title}' => $title, '{status}' => self::label($status)])) . '</p>'
            . ($note !== '' ? '<p>' . Text::h(Text::t('Note from the reviewer: {note}', ['{note}' => $note])) . '</p>' : '')
            . '<p>' . Text::h(Text::t('You can follow your applications in the Talent Marketplace.')) . '</p>';
        try {
            if (self::$mailer !== null) {
                (self::$mailer)($person['email'], $subject, $body);

                return;
            }
            \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail([$person['email']], $subject, $body);
        } catch (\Throwable $e) {
            // the status change stands even when the e-mail could not be sent
        }
    }

    /** HR invites an employee to apply for a vacancy the match recommended them for */
    public function invited(array $person, string $title): bool
    {
        if (empty($person['email']) || !filter_var($person['email'], FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $subject = Text::t('You are invited to apply for "{title}"', ['{title}' => $title]);
        $body = '<p>' . Text::h(Text::t('Hello {name},', ['{name}' => $person['name']])) . '</p>'
            . '<p>' . Text::h(Text::t('Based on your skills, HR thinks you could be a good fit for the vacancy "{title}". You are welcome to look at it and apply in the Talent Marketplace.', ['{title}' => $title])) . '</p>';
        try {
            if (self::$mailer !== null) {
                (self::$mailer)($person['email'], $subject, $body);

                return true;
            }
            \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail([$person['email']], $subject, $body);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
