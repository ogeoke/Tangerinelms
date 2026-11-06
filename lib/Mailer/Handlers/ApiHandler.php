<?php

namespace Tangerine365\lib\Mailer\Handlers;

/**
 * Transport for the 1Gov Email API (endpoint/sender come from $cfg mail_api_url / mail_api_sender).
 * The API contract used here is the one Tangerine365Mailer already shipped with: multipart form with
 * sender, recipient, subject, body, attachment[n]. No authentication is documented, none is sent.
 */
class ApiHandler
{
    /** Used when mail_api_url / mail_api_sender are missing or empty in config.php, so 1Gov mail never depends on them. */
    public const DEFAULT_URL = 'https://email-sender-api.1gov.ng/send/withAttachment';
    public const DEFAULT_SENDER = '1govng';

    private $url;
    private $sender;
    /** @var callable fn(string $url, array $fields): array{0:int,1:string} => [http status, transport error] */
    private $transport;

    public function __construct(?string $url, ?string $sender, ?callable $transport = null)
    {
        $this->url = trim((string) $url) ?: self::DEFAULT_URL;
        $this->sender = $sender ?: self::DEFAULT_SENDER;
        $this->transport = $transport ?: [self::class, 'curlPost'];
    }

    /**
     * The provider follows the instance (1Gov => API), never the request: no proxy headers involved,
     * so web, AJAX, cron and queue processing all agree. Other instances keep their configured driver.
     */
    public static function resolveDriver(bool $is1Gov, ?string $configured): string
    {
        return $is1Gov ? 'api' : ($configured ?: 'smtp');
    }

    /**
     * @return string|null null on success, otherwise an error message (never contains the body)
     */
    public function send(string $recipient, string $subject, string $body, array $attachments = []): ?string
    {
        if ($this->url === '') {
            return 'Mail API url (mail_api_url) is not configured';
        }
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return 'Invalid recipient address';
        }

        $fields = ['sender' => $this->sender, 'recipient' => $recipient, 'subject' => $subject, 'body' => $body];
        foreach (array_values($attachments) as $i => $file) {
            if (is_file($file)) {
                $fields["attachment[$i]"] = new \CURLFile($file);
            }
        }

        // Single attempt on purpose: a retry after a timeout can duplicate an already-accepted email.
        [$code, $error] = ($this->transport)($this->url, $fields);

        if ($error !== '') {
            return 'Mail API request failed: ' . $error;
        }
        if ($code >= 200 && $code < 300) {
            return null;
        }
        if ($code === 401 || $code === 403) {
            return "Mail API rejected the request (authentication/authorization, HTTP $code)";
        }

        return "Mail API returned HTTP $code";
    }

    public static function curlPost(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        curl_exec($ch);
        $result = [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_error($ch)];
        curl_close($ch);

        return $result;
    }
}
