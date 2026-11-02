<?php

use Tangerine365\lib\Audit\AuditLog;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/lib/Audit/AuditLog.php';

if (!class_exists('Events')) {
    /**
     * Minimal stand-in for the application event bus: records dispatched events.
     */
    final class Events
    {
        public static $dispatched = [];
        public static $throw = false;

        public static function trigger($name, $payload = [])
        {
            if (self::$throw) {
                throw new RuntimeException('listener failure');
            }
            self::$dispatched[] = [$name, $payload];

            return $payload;
        }
    }
}

final class AuditLogTest extends TestCase
{
    private const OLD_COURSE = [
        'idCourse' => '7622', 'code' => 'EXCEL-ADV', 'name' => 'Advanced Excel Training',
        'description' => '<p>Old description</p>', 'subscribe_method' => '2', 'prize' => '5000',
        'max_num_subscribe' => '0', 'date_end' => '0000-00-00', 'security_code' => 'OLD-CODE',
        'updated_at' => '2026-01-01 10:00:00', 'used_space' => '100', 'status' => '1',
    ];

    protected function setUp(): void
    {
        Events::$dispatched = [];
        Events::$throw = false;
    }

    private function courseOptions(): array
    {
        return [
            'ignore' => ['idCourse'],
            'html' => ['description'],
            'values' => ['subscribe_method' => ['0' => 'Administrators only', '1' => 'Moderated (admin approval)', '2' => 'Free']],
        ];
    }

    private function editedCourse(): array
    {
        return array_merge(self::OLD_COURSE, [
            'description' => '<p>Updated description</p>', 'subscribe_method' => '1', 'prize' => '7500',
            'max_num_subscribe' => '0.00', 'date_end' => '', 'security_code' => 'NEW-CODE',
            'updated_at' => '2026-02-01 10:00:00', 'used_space' => '250',
        ]);
    }

    public function testCourseInfoEditRecordsCourseIdentity(): void
    {
        $new = $this->editedCourse();
        $payload = AuditLog::buildPayload('Course Info Edit', [
            'summary' => 'Course information updated',
            'event_type' => 'course.updated',
            'resource' => AuditLog::course(7622, $new),
            'changes' => AuditLog::diff(self::OLD_COURSE, $new, $this->courseOptions()),
        ]);
        $meta = json_decode($payload['metadata'], true);

        $this->assertSame('7622', $meta['resource']['id']);
        $this->assertSame('EXCEL-ADV', $meta['resource']['code']);
        $this->assertSame('Advanced Excel Training', $meta['resource']['name']);
        $this->assertSame('course', $payload['category']);
        $this->assertStringContainsString('Course: Advanced Excel Training', $payload['details']);
        $this->assertStringContainsString('Course Code: EXCEL-ADV', $payload['details']);
        $this->assertStringContainsString('Course ID: 7622', $payload['details']);
    }

    public function testDiffReportsOnlyRealChangesWithOldAndNewValues(): void
    {
        $changes = AuditLog::diff(self::OLD_COURSE, $this->editedCourse(), $this->courseOptions());

        $this->assertSame(['description', 'subscribe_method', 'prize', 'security_code'], array_keys($changes));
        $this->assertSame(['label' => 'Description', 'old' => 'Old description', 'new' => 'Updated description'], $changes['description']);
        $this->assertSame('Free', $changes['subscribe_method']['old']);
        $this->assertSame('Moderated (admin approval)', $changes['subscribe_method']['new']);
        $this->assertSame(['label' => 'Price', 'old' => '5000', 'new' => '7500'], $changes['prize']);
    }

    public function testUnchangedEquivalentValuesAreNotReported(): void
    {
        $changes = AuditLog::diff(
            ['a' => '0', 'b' => null, 'c' => '0000-00-00', 'd' => ' text ', 'lastenter' => '1'],
            ['a' => '0.00', 'b' => '', 'c' => '', 'd' => 'text', 'lastenter' => '2']
        );

        $this->assertSame([], $changes);
    }

    public function testFieldsMissingOnOneSideAreNotReported(): void
    {
        $this->assertSame([], AuditLog::diff(['name' => 'A'], ['other' => 'B']));
    }

    public function testSensitiveValuesAreRedactedInDiff(): void
    {
        $changes = AuditLog::diff(
            ['pass' => 'hash1', 'sso_secret' => 'abc', 'security_code' => 'X', 'firstname' => 'Ann'],
            ['pass' => 'hash2', 'sso_secret' => 'def', 'security_code' => 'Y', 'firstname' => 'Anna']
        );

        foreach (['pass', 'sso_secret', 'security_code'] as $field) {
            $this->assertTrue($changes[$field]['redacted']);
            $this->assertSame(AuditLog::REDACTED, $changes[$field]['old']);
            $this->assertSame(AuditLog::REDACTED, $changes[$field]['new']);
        }
        $this->assertSame('Anna', $changes['firstname']['new']);
        $this->assertStringNotContainsString('hash', json_encode($changes));
    }

    public function testExplicitSensitiveFieldIsRedacted(): void
    {
        $changes = AuditLog::diff(['opaque' => 'a'], ['opaque' => 'b'], ['sensitive' => ['opaque']]);

        $this->assertSame(AuditLog::REDACTED, $changes['opaque']['new']);
    }

    /**
     * @dataProvider sensitiveKeys
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('sensitiveKeys')]
    public function testSensitiveKeyDetection(string $key, bool $expected): void
    {
        $this->assertSame($expected, AuditLog::isSensitiveKey($key), $key);
    }

    public static function sensitiveKeys(): array
    {
        return [
            ['password', true], ['pass', true], ['password_confirm', true], ['ldap_bind_password', true],
            ['ConferenceBBB_password_moderator', true], ['sso_secret', true], ['sso_token', true],
            ['access_token', true], ['refreshToken', true], ['aichatbot_api_key', true], ['apiKey', true],
            ['tangerinelive_zoom_client_secret', true], ['totp_secret', true], ['otp', true],
            ['rest_auth_code', true], ['Authorization', true], ['PHPSESSID', true], ['cookie', true],
            ['autoregistration_code', true], ['security_code', true], ['db_pass', true],
            // non-sensitive look-alikes
            ['pass_min_char', false], ['pass_max_time_valid', false], ['pass_algorithm', false],
            ['knowledgeassistant_max_tokens', false], ['course_code', false], ['code', false],
            ['description', false], ['client_id', false], ['subscribe_method', false], ['passed', false],
        ];
    }

    public function testSanitizeRedactsNestedKeys(): void
    {
        $clean = AuditLog::sanitize(['name' => 'x', 'nested' => ['api_key' => 'k', 'ok' => 1], 'token' => 't']);

        $this->assertSame(['name' => 'x', 'nested' => ['api_key' => AuditLog::REDACTED, 'ok' => 1], 'token' => AuditLog::REDACTED], $clean);
    }

    public function testSensitiveContextAndResourceValuesAreRedacted(): void
    {
        $payload = AuditLog::buildPayload('X', [
            'resource' => AuditLog::resource('integration', 1, 'Zoom', ['client_secret' => 'shh']),
            'context' => ['api_key' => 'abc', 'Region' => 'EU'],
        ]);

        $this->assertStringNotContainsString('shh', $payload['metadata'] . $payload['details']);
        $this->assertStringNotContainsString('abc', $payload['metadata'] . $payload['details']);
        $this->assertStringContainsString('Region: EU', $payload['details']);
    }

    public function testResultMapsToSeverity(): void
    {
        $failed = AuditLog::buildPayload('X', ['result' => AuditLog::RESULT_FAILED]);
        $denied = AuditLog::buildPayload('X', ['result' => AuditLog::RESULT_DENIED]);
        $success = AuditLog::buildPayload('X');
        $override = AuditLog::buildPayload('X', ['result' => AuditLog::RESULT_FAILED, 'severity' => 'warning']);

        $this->assertSame('error', $failed['severity']);
        $this->assertSame('failed', json_decode($failed['metadata'], true)['result']);
        $this->assertStringContainsString('Result: Failed', $failed['details']);
        $this->assertSame('warning', $denied['severity']);
        $this->assertSame('success', $success['severity']);
        $this->assertSame('warning', $override['severity']);
        $this->assertSame('success', json_decode(AuditLog::buildPayload('X', ['result' => 'bogus'])['metadata'], true)['result']);
    }

    public function testRecordDispatchesExactlyOneActivityEvent(): void
    {
        $this->assertTrue(AuditLog::record('Course Deletion', ['resource' => AuditLog::course(5, ['code' => 'C5', 'name' => 'Five'])]));

        $this->assertCount(1, Events::$dispatched);
        [$name, $payload] = Events::$dispatched[0];
        $this->assertSame('core.logger.activitylog', $name);
        $this->assertSame('Course Deletion', $payload['action']);
        $this->assertArrayHasKey('debuginfo', $payload);
    }

    public function testRecordNeverThrowsIntoTheBusinessOperation(): void
    {
        Events::$throw = true;

        $this->assertFalse(AuditLog::record('Course Info Edit', ['resource' => AuditLog::course(1)]));
    }

    public function testRelatedListIsCappedButTotalIsKept(): void
    {
        $ids = range(1, 120);
        $payload = AuditLog::buildPayload('Users Suspension', [
            'related' => AuditLog::users($ids, array_map(static function ($i) {
                return 'user' . $i;
            }, $ids)),
            'related_total' => 120,
            'related_label' => 'Users',
        ]);
        $meta = json_decode($payload['metadata'], true);

        $this->assertCount(AuditLog::MAX_RELATED, $meta['related']);
        $this->assertSame(120, $meta['related_total']);
        $this->assertStringContainsString('Users (120):', $payload['details']);
        $this->assertStringContainsString('and 70 more', $payload['details']);
    }

    public function testRelatedTotalDefaultsToFullInputCountWhenNotGiven(): void
    {
        $payload = AuditLog::buildPayload('Users Suspension', ['related' => AuditLog::users(range(1, 120)), 'related_label' => 'Users']);
        $meta = json_decode($payload['metadata'], true);

        $this->assertCount(AuditLog::MAX_RELATED, $meta['related']);
        $this->assertSame(120, $meta['related_total']);
        $this->assertStringContainsString('Users (120):', $payload['details']);
        $this->assertStringContainsString('- User: #1<br>', $payload['details']);
    }

    public function testTruncationCountsCharactersNotDisplayWidth(): void
    {
        $changes = AuditLog::diff(['title' => 'a'], ['title' => str_repeat('漢', 1000)]);

        $this->assertSame(AuditLog::MAX_VALUE_LENGTH, mb_strlen($changes['title']['new'], 'UTF-8'));
        $this->assertStringEndsWith('…', $changes['title']['new']);
    }

    public function testSanitizeCapsNestingDepth(): void
    {
        $deep = json_decode(str_repeat('{"a":', 20) . '"leaf"' . str_repeat('}', 20), true);
        $clean = AuditLog::sanitize($deep);
        $depth = 0;
        while (is_array($clean) && $clean !== []) {
            $clean = $clean['a'];
            $depth++;
        }

        $this->assertSame(7, $depth);
        $this->assertSame([], $clean);
    }

    public function testContextHeavyMetadataStillFitsTheCap(): void
    {
        $context = [];
        for ($i = 0; $i < 40; $i++) {
            $context['Item ' . $i] = str_repeat('x', 5000);
        }
        $json = AuditLog::buildPayload('X', ['context' => $context, 'resource' => AuditLog::course(1, ['name' => 'Kept'])])['metadata'];

        $this->assertLessThanOrEqual(AuditLog::MAX_METADATA_LENGTH, strlen($json));
        $this->assertSame('Kept', json_decode($json, true)['resource']['name']);
    }

    public function testNormalSummaryIsKeptVerbatim(): void
    {
        $payload = AuditLog::buildPayload('Course Info Edit', ['summary' => 'Course information updated']);

        $this->assertSame('Course information updated', json_decode($payload['metadata'], true)['summary']);
        $this->assertStringStartsWith('Course information updated<br>', $payload['details'] . '<br>');
    }

    public function testSummaryExactlyAtLimitIsNotTruncated(): void
    {
        $summary = str_repeat('a', AuditLog::MAX_SUMMARY_LENGTH);
        $meta = json_decode(AuditLog::buildPayload('X', ['summary' => $summary])['metadata'], true);

        $this->assertSame($summary, $meta['summary']);
    }

    public function testOversizedSummaryIsTruncated(): void
    {
        $payload = AuditLog::buildPayload('X', ['summary' => str_repeat('a', 50000)]);
        $summary = json_decode($payload['metadata'], true)['summary'];

        $this->assertSame(AuditLog::MAX_SUMMARY_LENGTH, mb_strlen($summary, 'UTF-8'));
        $this->assertStringEndsWith('…', $summary);
        $this->assertStringStartsWith($summary, $payload['details']);
        $this->assertLessThanOrEqual(AuditLog::MAX_METADATA_LENGTH, strlen($payload['metadata']));
    }

    public function testMultibyteSummaryIsTruncatedByCharacters(): void
    {
        $payload = AuditLog::buildPayload('X', ['summary' => str_repeat('漢', 20000)]);
        $meta = json_decode($payload['metadata'], true);

        $this->assertNotNull($meta, json_last_error_msg());
        $this->assertTrue(mb_check_encoding($meta['summary'], 'UTF-8'));
        $this->assertSame(AuditLog::MAX_SUMMARY_LENGTH, mb_strlen($meta['summary'], 'UTF-8'));
        $this->assertStringStartsWith(str_repeat('漢', AuditLog::MAX_SUMMARY_LENGTH - 1) . '…', $meta['summary']);
    }

    public function testOversizedSummaryWithLargeContextAndChangesFitsTheCap(): void
    {
        $context = [];
        $changes = [];
        for ($i = 0; $i < 60; $i++) {
            $context['Item ' . $i] = str_repeat('漢', 5000);
            $changes['field' . $i] = ['old' => str_repeat('a', 400), 'new' => str_repeat('b', 400)];
        }
        $payload = AuditLog::buildPayload('X', [
            'summary' => str_repeat('長', 100000),
            'resource' => AuditLog::course(7, ['code' => 'C7', 'name' => 'Kept']),
            'related' => AuditLog::users(range(1, 120)),
            'context' => $context,
            'changes' => $changes,
        ]);
        $meta = json_decode($payload['metadata'], true);

        $this->assertNotNull($meta, json_last_error_msg());
        $this->assertLessThanOrEqual(AuditLog::MAX_METADATA_LENGTH, strlen($payload['metadata']));
        $this->assertSame(AuditLog::MAX_SUMMARY_LENGTH, mb_strlen($meta['summary'], 'UTF-8'));
        $this->assertSame('Kept', $meta['resource']['name']);
        $this->assertLessThanOrEqual(AuditLog::MAX_DETAILS_LENGTH, mb_strlen($payload['details'], 'UTF-8'));
    }

    public function testOversizedMetadataDegradesGracefully(): void
    {
        $changes = [];
        for ($i = 0; $i < 60; $i++) {
            $changes['field' . $i] = ['old' => str_repeat('a', 300), 'new' => str_repeat('b', 300)];
        }
        $json = AuditLog::encodeMetadata(['schema' => 1, 'changes' => $changes]);
        $decoded = json_decode($json, true);

        $this->assertLessThanOrEqual(AuditLog::MAX_METADATA_LENGTH, strlen($json));
        $this->assertCount(60, $decoded['changes']);
        $this->assertTrue($decoded['changes']['field0']['truncated']);
    }

    public function testLongValuesAreTruncated(): void
    {
        $changes = AuditLog::diff(['description' => 'a'], ['description' => str_repeat('é', 1000)]);

        $this->assertSame(AuditLog::MAX_VALUE_LENGTH, mb_strlen($changes['description']['new'], 'UTF-8'));
    }

    public function testUserDescriptorFromSuppliedRowNeedsNoLookup(): void
    {
        $user = AuditLog::user(42, ['userid' => '/jdoe', 'firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com', 'pass' => 'hash']);

        $this->assertSame(['type' => 'user', 'label' => 'User', 'id' => '42', 'name' => 'Jane Doe', 'username' => 'jdoe', 'email' => 'jane@example.com'], $user);
    }

    public function testOutcomeItemsKeepIdstAndUnknownUsersHaveNoId(): void
    {
        $payload = AuditLog::buildPayload('Import Course Subscriptions', ['outcomes' => [
            ['key' => 'failed', 'label' => 'Failed Users', 'items' => [
                AuditLog::resource('user', 12030, null, ['username' => 'peter', 'reason' => 'subscription_failed']),
                AuditLog::resource('user', null, null, ['username' => 'unknownuser', 'reason' => 'user_not_found']),
            ]],
            ['key' => 'success', 'label' => 'Successful Users', 'items' => []],
        ]]);
        $outcomes = json_decode($payload['metadata'], true)['outcomes'];

        $this->assertSame('12030', $outcomes[0]['items'][0]['id']);
        $this->assertArrayNotHasKey('id', $outcomes[0]['items'][1]);
        $this->assertSame('unknownuser', $outcomes[0]['items'][1]['username']);
        $this->assertSame(['total' => 0, 'truncated' => false, 'items' => []], array_intersect_key($outcomes[1], ['total' => 1, 'truncated' => 1, 'items' => 1]));
        $this->assertSame('unknownuser (no LMS user) — User not found', AuditLog::outcomeItemInline($outcomes[0]['items'][1]));
        $this->assertSame('peter (#12030) — Subscription failed', AuditLog::outcomeItemInline($outcomes[0]['items'][0]));
        $this->assertStringContainsString('Successful Users (0): None', $payload['details']);
    }

    public function testOutcomeGroupsAreCappedWithTotalAndTruncationFlag(): void
    {
        $items = [];
        for ($i = 1; $i <= 2500; $i++) {
            $items[] = AuditLog::resource('user', $i, 'User ' . $i, ['username' => 'user' . $i]);
        }
        $payload = AuditLog::buildPayload('X', ['outcomes' => [['key' => 'success', 'label' => 'Successful Users', 'items' => $items, 'total' => 2500]]]);
        $group = json_decode($payload['metadata'], true)['outcomes'][0];

        $this->assertCount(AuditLog::MAX_RELATED, $group['items']);
        $this->assertSame(2500, $group['total']);
        $this->assertTrue($group['truncated']);
    }

    public function testOversizedOutcomesDegradeButKeepTotals(): void
    {
        $outcomes = [];
        foreach (['success', 'skipped', 'failed'] as $key) {
            $items = [];
            for ($i = 0; $i < 50; $i++) {
                $items[] = ['type' => 'user', 'label' => 'User', 'id' => (string)$i, 'name' => str_repeat('n', 300), 'username' => str_repeat('u', 300), 'reason' => 'subscription_failed'];
            }
            $outcomes[] = ['key' => $key, 'label' => ucfirst($key), 'total' => 900, 'truncated' => true, 'items' => $items];
        }
        $json = AuditLog::encodeMetadata(['schema' => 1, 'summary' => 'x', 'context' => ['Requested' => 2700], 'outcomes' => $outcomes]);
        $decoded = json_decode($json, true);

        $this->assertLessThanOrEqual(AuditLog::MAX_METADATA_LENGTH, strlen($json));
        $this->assertCount(3, $decoded['outcomes']);
        foreach ($decoded['outcomes'] as $group) {
            $this->assertSame(900, $group['total']);
            $this->assertTrue($group['truncated']);
            $this->assertLessThanOrEqual(10, count($group['items']));
        }
        $this->assertSame(2700, $decoded['context']['Requested']);
    }

    public function testPartialResultIsAWarning(): void
    {
        $partial = AuditLog::buildPayload('X', ['result' => AuditLog::RESULT_PARTIAL]);

        $this->assertSame('warning', $partial['severity']);
        $this->assertSame('partial', json_decode($partial['metadata'], true)['result']);
        $this->assertStringContainsString('Result: Partial', $partial['details']);
    }
}
