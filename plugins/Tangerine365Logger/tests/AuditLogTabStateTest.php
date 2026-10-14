<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Features/lib/AuditLogTabState.php';

final class AuditLogTabStateTest extends TestCase
{
    /** @dataProvider tabProvider */
    #[\PHPUnit\Framework\Attributes\DataProvider('tabProvider')]
    public function testTabResolution($requested, $expectedTab, $expectedType, $expectedTypeId)
    {
        $state = AuditLogTabState::resolve($requested, true);

        $this->assertSame($expectedTab, $state['active_tab']);
        $this->assertSame($expectedType, $state['log_type']);
        $this->assertSame($expectedTypeId, $state['log_type_id']);
    }

    public static function tabProvider()
    {
        return [
            'activity' => ['activitylogs', 'activitylogs', 'activity', 1],
            'system' => ['systemlogs', 'systemlogs', 'system', 2],
            'invalid fallback' => ['foobar', 'activitylogs', 'activity', 1],
        ];
    }

    public function testSystemTabRequiresPermission()
    {
        $state = AuditLogTabState::resolve('systemlogs', false);
        $this->assertSame('activitylogs', $state['active_tab']);
        $this->assertSame(1, $state['log_type_id']);
    }

    public function testQueryBuilderDoesNotUseHtmlEntitySeparators()
    {
        $previous = ini_get('arg_separator.output');
        ini_set('arg_separator.output', '&amp;');

        $query = AuditLogTabState::buildQuery([
            'r' => 'alms/lmslogger/show',
            'active_tab' => 'systemlogs',
            'limit' => 25,
            'sort' => 'created_at',
            'direction' => 'desc',
        ]);

        ini_set('arg_separator.output', $previous);
        $this->assertSame('r=alms%2Flmslogger%2Fshow&active_tab=systemlogs&limit=25&sort=created_at&direction=desc', $query);
        parse_str($query, $parsed);
        $this->assertSame('systemlogs', $parsed['active_tab']);
        $this->assertSame('25', $parsed['limit']);
    }
}
