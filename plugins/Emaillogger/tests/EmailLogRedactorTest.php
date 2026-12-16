<?php

use PHPUnit\Framework\TestCase;
use Plugin\Emaillogger\EmailLogRedactor;

require_once dirname(__DIR__, 3) . '/lib/Audit/AuditLog.php';
require_once dirname(__DIR__) . '/lib/EmailLogRedactor.php';

final class EmailLogRedactorTest extends TestCase
{
    private function assertRedacted(string $output, string ...$secrets): void
    {
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $output);
        }
        $this->assertStringContainsString(EmailLogRedactor::MASK, $output);
    }

    public function testOtpInPlainText(): void
    {
        $out = EmailLogRedactor::redact("Your verification code is 839241.\nIt expires in 10 minutes.");
        $this->assertSame("Your verification code is [REDACTED]\nIt expires in 10 minutes.", $out);
    }

    public function testOtpInHtmlSeparateElement(): void
    {
        $html = "<p>Please find your OTP below:</p>\n<p style='font-size: 24px;color:#333333'><strong>839241</strong></p><p>Valid for 10 minutes.</p>";
        $out = EmailLogRedactor::redact($html, true);
        $this->assertRedacted($out, '839241');
        $this->assertStringContainsString("color:#333333", $out, 'attributes are not touched by label matching');
        $this->assertStringContainsString('Valid for 10 minutes.', $out);
    }

    public function testServiceAccountOperatorEmails(): void
    {
        $out = EmailLogRedactor::redact("<p>Your operator code is:</p><p style='font-size: 24px'><strong>A1B2C3D4</strong></p><p>Sign in, then enter this code.</p>", true);
        $this->assertRedacted($out, 'A1B2C3D4');
        $this->assertStringContainsString('Sign in, then enter this code.', $out);
        $this->assertRedacted(EmailLogRedactor::redact('<p>Use this sign-in code for the service account:</p><p><strong>839241</strong></p>', true), '839241');
    }

    public function testTemporaryPassword(): void
    {
        $this->assertSame('Temporary Password: [REDACTED]', EmailLogRedactor::redact('Temporary Password: MySecret123!'));
        $out = EmailLogRedactor::redact('<li><b>Password:</b> tester123</li>', true);
        $this->assertRedacted($out, 'tester123');
        $this->assertSame('and your password has been changed to: [REDACTED]', EmailLogRedactor::redact('and your password has been changed to: Xy9#q'));
    }

    public function testPasswordResetTokenAndCode(): void
    {
        $out = EmailLogRedactor::redact('https://lms.example.com/index.php?modname=login&op=lostpwd&pwd=retrpwd&code=9f8e7d6c5b4a');
        $this->assertSame('https://lms.example.com/index.php?modname=login&op=lostpwd&pwd=[REDACTED]&code=[REDACTED]', $out);
    }

    public function testResetUrlQueryTokenKeepsOtherParameters(): void
    {
        $this->assertSame(
            'https://lms.example.com/reset?userid=50&token=[REDACTED]',
            EmailLogRedactor::redact('https://lms.example.com/reset?userid=50&token=abc123xyz')
        );
    }

    public function testEmailVerificationLinkInHrefAndText(): void
    {
        $token = 'eyJlbWFpbCI6InNhZGlhdEBsbXMuY29tIiwidG9rZW4iOiJmNjViM2M0OGU4ZmFmYmRiMTg4ZjYwNmU2MjJlY2NhOSJ9%3D';
        $html = '<a href="http://localhost/index.php?r=adm/homepage/verify_instance&amp;token=' . $token . '">http://localhost/index.php?r=adm/homepage/verify_instance&token=' . $token . '</a>';
        $out = EmailLogRedactor::redact($html, true);
        $this->assertRedacted($out, 'eyJlbWFpbCI6', 'f65b3c48');
        $this->assertStringContainsString('r=adm/homepage/verify_instance', $out);
    }

    public function testMagicLoginPathToken(): void
    {
        $out = EmailLogRedactor::redact('Sign in: https://lms.example.com/magic-login/8c1d2e3f4a5b6c7d8e9f0a1b2c3d4e5f');
        $this->assertSame('Sign in: https://lms.example.com/magic-login/[REDACTED]', $out);
    }

    public function testBearerToken(): void
    {
        $out = EmailLogRedactor::redact('curl -H "X: 1" sent Bearer abc.def-ghi_jkl=');
        $this->assertRedacted($out, 'abc.def-ghi_jkl');
    }

    public function testSensitiveHeaders(): void
    {
        $headers = "Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig\nCookie: PHPSESSID=s3ss10n\nSet-Cookie: sid=abc; HttpOnly\nX-API-Key: k-123456\nX-Auth-Token: t-98765\nContent-Type: text/html";
        $out = EmailLogRedactor::redact($headers);
        $this->assertSame("Authorization: [REDACTED]\nCookie: [REDACTED]\nSet-Cookie: [REDACTED]\nX-API-Key: [REDACTED]\nX-Auth-Token: [REDACTED]\nContent-Type: text/html", $out);
    }

    public function testApiKeyLabel(): void
    {
        $this->assertSame('Your API key: [REDACTED]', EmailLogRedactor::redact('Your API key: sk_live_51Habc'));
    }

    public function testJsonMetadata(): void
    {
        $out = EmailLogRedactor::redact('{"user_id":42,"access_token":"abc123","status":"sent","nested":{"Client_Secret":"zzz"}}');
        $this->assertSame(['user_id' => 42, 'access_token' => '[REDACTED]', 'status' => 'sent', 'nested' => ['Client_Secret' => '[REDACTED]']], json_decode($out, true));
    }

    public function testArrayMetadataRedactsKeysAndValues(): void
    {
        $out = EmailLogRedactor::redactValue(['params' => ['is_html' => true, 'replyto' => 'a@b.c', 'Password' => 'p'], 'note' => 'Your OTP is 1234']);
        $this->assertSame(['params' => ['is_html' => true, 'replyto' => 'a@b.c', 'Password' => '[REDACTED]'], 'note' => 'Your OTP is [REDACTED]'], $out);
    }

    public function testMultipleSecretsAndMixedCase(): void
    {
        $out = EmailLogRedactor::redact("USERNAME: sam\nPASSWORD: hunter2\nOTP: 4242\nlink: https://x.test/?Access_Token=AAA&ReFrEsH_ToKeN=BBB&lang=en");
        $this->assertRedacted($out, 'hunter2', '4242', 'AAA', 'BBB');
        $this->assertStringContainsString('USERNAME: sam', $out);
        $this->assertStringContainsString('lang=en', $out);
    }

    public function testUrlEncodedNestedRedirect(): void
    {
        $out = EmailLogRedactor::redact('https://x.test/sso?redirect=https%3A%2F%2Fy.test%2Freset%3Ftoken%3Dsecret%2Bvalue%26lang%3Den&state=1');
        $this->assertRedacted($out, 'secret%2Bvalue');
        $this->assertStringContainsString('%26lang%3Den', $out);
    }

    public function testFailedResponseContainingCredentials(): void
    {
        $out = EmailLogRedactor::redact('SMTP Error: Could not authenticate. password=Sup3r&user=mailer; Authorization: Basic dXNlcjpTdXAzcg==');
        $this->assertRedacted($out, 'Sup3r', 'dXNlcjpTdXAzcg');
        $this->assertStringContainsString('SMTP Error: Could not authenticate.', $out);

        $out = EmailLogRedactor::redact('550 rejected {"api_key":"Sup3rKey","status":"rejected"}');
        $this->assertSame('550 rejected {"api_key":[REDACTED],"status":"rejected"}', $out);
    }

    public function testPrivateKey(): void
    {
        $out = EmailLogRedactor::redact("key:\n-----BEGIN RSA PRIVATE KEY-----\nMIIEow\n-----END RSA PRIVATE KEY-----");
        $this->assertRedacted($out, 'MIIEow');
    }

    public function testNormalEmailStaysReadable(): void
    {
        $html = '<p>Dear ZZ,</p><p>A new login to your LMS account was detected from IP address: <b>192.168.65.1</b>.</p>'
            . '<p>Meeting ID: <strong>1</strong> Course code: CS101 Date: 25 May 2026</p><a href="https://lms.test/index.php?r=lms/course&amp;id_course=5">Open</a>'
            . '<p>If this wasn\'t you, please secure your account immediately.</p><p style="color:#999999">Best regards</p>';
        $this->assertSame($html, EmailLogRedactor::redact($html, true));
        $this->assertSame('New Device Login Detected', EmailLogRedactor::redact('New Device Login Detected'));
    }
}
