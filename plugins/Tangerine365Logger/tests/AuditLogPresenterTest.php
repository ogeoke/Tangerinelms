<?php

use Tangerine365\lib\Audit\AuditLog;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/lib/Audit/AuditLog.php';
require_once dirname(__DIR__) . '/Features/lib/AuditLogPresenter.php';

final class AuditLogPresenterTest extends TestCase
{
    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => '91', 'created_at' => '2026-10-01 09:00:00', 'logtype' => 'activity', 'severity' => 'success',
            'userid' => 'admin', 'ip' => '10.0.0.1', 'osplatform' => 'Mac OS X', 'browser' => 'Chrome',
            'action' => 'Course Info Edit', 'event_type' => 'course.updated', 'url' => 'http://lms/index.php?r=alms/course/modcourse',
            'originatingfile' => '/var/www/html/appCore/index.php', 'debuginfo' => 'Date: x', 'detail' => '', 'metadata' => null,
        ], $overrides);
    }

    private function structuredRow(): array
    {
        $payload = AuditLog::buildPayload('Course Info Edit', [
            'summary' => 'Course information updated',
            'resource' => AuditLog::course(7622, ['code' => 'EXCEL-ADV', 'name' => 'Advanced Excel Training']),
            'changes' => AuditLog::diff(
                ['description' => 'Old description', 'prize' => '5000', 'sso_token' => 'a'],
                ['description' => 'Updated description', 'prize' => '7500', 'sso_token' => 'b']
            ),
            'context' => ['Course Type' => 'elearning'],
        ]);

        return $this->row(['detail' => $payload['details'], 'metadata' => $payload['metadata']]);
    }

    public function testStructuredRecordExposesResourceAndChanges(): void
    {
        $view = AuditLogPresenter::present($this->structuredRow());

        $this->assertTrue($view['structured']);
        $this->assertSame('Course', $view['resource_type']);
        $this->assertSame('Advanced Excel Training', $view['resource_title']);
        $this->assertSame([
            ['label' => 'Course', 'value' => 'Advanced Excel Training'],
            ['label' => 'Course Code', 'value' => 'EXCEL-ADV'],
            ['label' => 'Course ID', 'value' => '7622'],
        ], $view['resource_fields']);
        $this->assertSame('Description', $view['changes'][0]['label']);
        $this->assertSame('Old description', $view['changes'][0]['old']);
        $this->assertSame('Updated description', $view['changes'][0]['new']);
        $this->assertTrue($view['changes'][2]['redacted']);
        $this->assertSame([['label' => 'Course Type', 'value' => 'elearning']], $view['context']);
        $this->assertSame('success', $view['result']);
        $this->assertSame('Course information updated', $view['description']);
    }

    /**
     * @dataProvider legacyMetadata
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('legacyMetadata')]
    public function testLegacyRecordsStillRender($metadata): void
    {
        $row = $this->row([
            'metadata' => $metadata,
            'detail' => 'Course Info Edited: <br>Course ID:  <br>Fields Edited: description, prize',
        ]);
        $view = AuditLogPresenter::present($row);

        $this->assertFalse($view['structured']);
        $this->assertSame('', $view['resource_type']);
        $this->assertSame([], $view['resource_fields']);
        $this->assertSame([], $view['changes']);
        $this->assertSame('', $view['result_label']);
        $this->assertSame("Course Info Edited:\nCourse ID:\nFields Edited: description, prize", $view['description']);
        $this->assertSame('', AuditLogPresenter::resourceSummary($row));
        $this->assertStringContainsString('Fields Edited: description, prize', AuditLogPresenter::toText($row));
    }

    public static function legacyMetadata(): array
    {
        return ['null' => [null], 'empty string' => [''], 'empty json array' => ['[]'], 'invalid json' => ['{not json'], 'scalar json' => ['"x"']];
    }

    public function testMissingResourceNameFallsBackToId(): void
    {
        $payload = AuditLog::buildPayload('Course Deletion', ['resource' => AuditLog::course(15, [])]);
        $view = AuditLogPresenter::present($this->row(['metadata' => $payload['metadata']]));

        $this->assertSame('Course #15', $view['resource_title']);
        $this->assertSame([['label' => 'Course ID', 'value' => '15']], $view['resource_fields']);
    }

    public function testLegacySettingSecretsAreRedactedOnDisplay(): void
    {
        $detail = 'Parameter: sso_secret, Old Value: s3cr3t-old, New Value: s3cr3t-new <br>'
            . 'Parameter: page_title, Old Value: Old LMS, New Value: New LMS <br>'
            . 'Parameter: ldap_bind_password, Old Value: hunter2, New Value: hunter3 <br>'
            . 'Parameter: pass_min_char, Old Value: 8, New Value: 10 <br>';
        $row = $this->row(['action' => 'Core App Setting Update', 'detail' => $detail]);

        $description = AuditLogPresenter::present($row)['description'];
        $text = AuditLogPresenter::toText($row);

        foreach ([$description, $text] as $output) {
            $this->assertStringNotContainsString('s3cr3t', $output);
            $this->assertStringNotContainsString('hunter', $output);
            $this->assertStringContainsString('Parameter: sso_secret, Old Value: [redacted], New Value: [redacted]', $output);
            $this->assertStringContainsString('Old Value: Old LMS, New Value: New LMS', $output);
            $this->assertStringContainsString('Parameter: pass_min_char, Old Value: 8, New Value: 10', $output);
        }
    }

    public function testLegacySecretAfterEmptyValueIsStillRedacted(): void
    {
        // an empty New Value on the previous line used to swallow the next parameter's line
        $detail = 'Parameter: tangerinelive_zoom_account_id, Old Value: , New Value: <br>'
            . 'Parameter: tangerinelive_zoom_client_secret, Old Value: zoomSecretOld, New Value: zoomSecretNew<br>'
            . 'Parameter: page_title, Old Value: A, New Value: B<br>';
        $row = $this->row(['action' => 'Core App Setting Update', 'detail' => $detail]);

        foreach ([AuditLogPresenter::present($row)['description'], AuditLogPresenter::toText($row), AuditLogPresenter::redactLegacyDetail($detail)] as $output) {
            $this->assertStringNotContainsString('zoomSecret', $output);
            $this->assertStringContainsString('Parameter: tangerinelive_zoom_client_secret, Old Value: [redacted], New Value: [redacted]', $output);
            $this->assertStringContainsString('Old Value: A, New Value: B', $output);
        }
    }

    public function testTextExportIncludesEnhancedDetails(): void
    {
        $text = AuditLogPresenter::toText($this->structuredRow());

        $this->assertStringContainsString("Affected Resource:\n  Course: Advanced Excel Training\n  Course Code: EXCEL-ADV\n  Course ID: 7622", $text);
        $this->assertStringContainsString('Description: "Old description" → "Updated description"', $text);
        $this->assertStringContainsString('Price: "5000" → "7500"', $text);
        $this->assertStringContainsString('Sso Token: [redacted] → [redacted]', $text);
        $this->assertStringContainsString('Result: Success', $text);
        $this->assertStringContainsString('Action: Course Info Edit', $text);
    }

    public function testResourceSummaryForListView(): void
    {
        $this->assertSame('Course: Advanced Excel Training (EXCEL-ADV) #7622', AuditLogPresenter::resourceSummary($this->structuredRow()));
    }

    public function testRelatedUsersAreListed(): void
    {
        $payload = AuditLog::buildPayload('User Subscribe to course', [
            'resource' => AuditLog::course(3, ['code' => 'C3', 'name' => 'Safety']),
            'related' => AuditLog::users([11, 12], ['ann', 'bob']),
            'related_total' => 2,
            'related_label' => 'Users',
        ]);
        $view = AuditLogPresenter::present($this->row(['metadata' => $payload['metadata']]));

        $this->assertSame('Users', $view['related_label']);
        $this->assertSame(['User: ann #11', 'User: bob #12'], $view['related']);
        $this->assertSame(2, $view['related_total']);
    }

    public function testDescriptionStripsMarkupFromStoredDetail(): void
    {
        $view = AuditLogPresenter::present($this->row(['detail' => 'Line 1<br/>Line <b>2</b> &amp; more']));

        $this->assertSame("Line 1\nLine 2 & more", $view['description']);
    }
}
