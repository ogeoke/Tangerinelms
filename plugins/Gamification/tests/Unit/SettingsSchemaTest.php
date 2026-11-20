<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Tests\Support\SqlFile;

final class SettingsSchemaTest extends TestCase
{
    public function testTheSixLegacySettingsKeepTheirPreviousDefaults(): void
    {
        // Plugin::install() registered these in core_setting before M3.
        $previous = ['Enable_Gamification' => 'on', 'gamification_xp_singular' => 'XP', 'gamification_xp_plural' => 'XP',
            'gamification_xp_symbol' => '', 'gamification_notification_position' => 'top-right', 'gamification_celebration_level' => 'standard'];
        $stored = SettingsSchema::storedDefaults();
        foreach ($previous as $legacy => $value) {
            $this->assertSame($value, $stored[SettingsSchema::LEGACY_CORE_KEYS[$legacy]], $legacy);
        }
    }

    /** The db/*.sql Enterprise seed must agree with the one authoritative list. */
    public function testSqlSeedMatchesTheSchemaDefaults(): void
    {
        foreach (['mysqli', 'mssql'] as $driver) {
            $seeded = [];
            foreach (SqlFile::statements($driver, 'schema') as $sql) {
                if (preg_match("/INSERT INTO learning_gamification_settings .*SELECT NULL, '([a-z_]+)', '([^']*)'/s", $sql, $m)) {
                    $seeded[$m[1]] = $m[2];
                }
            }
            $this->assertCount(6, $seeded, $driver);
            foreach ($seeded as $key => $value) {
                $this->assertSame(SettingsSchema::storedDefaults()[$key], $value, "$driver seed for $key");
            }
        }
    }

    public function testDefaultsCoverEverySettingOnThePage(): void
    {
        $this->assertCount(29, SettingsSchema::keys());
        $this->assertSame(SettingsSchema::keys(), array_keys(SettingsSchema::defaults()));
        $this->assertFalse(SettingsSchema::defaults()['badge_sharing'], 'badge sharing is off until a tenant turns it on');
        $this->assertFalse(SettingsSchema::defaults()['open_badges'], 'Open Badges are off until a tenant turns them on');
    }

    public function testTypedValidation(): void
    {
        $this->assertTrue(SettingsSchema::validate('enabled', true));
        $this->assertSame('Points', SettingsSchema::validate('xp_plural', '  Points '));
        $this->assertSame('', SettingsSchema::validate('xp_symbol', ''));
        $this->assertSame('month', SettingsSchema::validate('leaderboard_default_period', 'month'));
        $cases = [
            ['enabled', 'on'], ['enabled', 1],
            ['xp_plural', ''], ['xp_plural', '   '], ['xp_plural', str_repeat('p', 41)], ['xp_plural', "Po\nints"], ['xp_plural', ['x']],
            ['xp_symbol', str_repeat('s', 11)], ['xp_singular', str_repeat('🎉', 21)],
            ['notification_position', 'middle'], ['celebration_level', 'STANDARD'], ['leaderboard_visibility', ''],
        ];
        foreach ($cases as [$key, $value]) {
            try {
                SettingsSchema::validate($key, $value);
                $this->fail("$key accepted " . json_encode($value));
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testStoredFormRoundTripsAndBadStoredValuesFallBackToDefaults(): void
    {
        $this->assertSame('on', SettingsSchema::toStored('enabled', true));
        $this->assertSame('off', SettingsSchema::toStored('enabled', false));
        $this->assertFalse(SettingsSchema::fromStored('enabled', 'off'));
        $this->assertTrue(SettingsSchema::fromStored('enabled', '1'));
        $this->assertSame('Coins', SettingsSchema::fromStored('xp_plural', 'Coins'));
        $this->assertSame('top-right', SettingsSchema::fromStored('notification_position', 'sideways'), 'invalid stored enum → default');
        $this->assertSame('XP', SettingsSchema::fromStored('xp_plural', ''), 'empty required text → default');
        $this->assertTrue(SettingsSchema::fromStored('enabled', null));
    }

    public function testUnknownKeysAreRejected(): void
    {
        $this->assertFalse(SettingsSchema::has('tenant_id'));
        $this->assertTrue(SettingsSchema::isInternal(SettingsSchema::LEGACY_MIGRATED));
        $this->expectException(\InvalidArgumentException::class);
        SettingsSchema::validate('bogus', 'x');
    }

    public function testEveryBookkeepingRowIsInternalAndNeverASetting(): void
    {
        $internal = [SettingsSchema::LEGACY_MIGRATED, \Plugin\Gamification\Install\SchemaInstaller::MARKER,
            \Plugin\Gamification\Repositories\StreakSummaryStateRepository::KEY, \Plugin\Gamification\Repositories\DefaultsMarkerRepository::KEY];
        $this->assertContains('_defaults_seed', $internal);
        foreach ($internal as $key) {
            $this->assertTrue(SettingsSchema::isInternal($key), $key);
            $this->assertFalse(SettingsSchema::has($key), "$key is not a public setting");
            $this->assertNotContains($key, SettingsSchema::keys());
        }
        foreach (SettingsSchema::keys() as $key) {
            $this->assertFalse(SettingsSchema::isInternal($key), "$key is a public setting");
        }
        $this->assertCount(29, SettingsSchema::keys());
    }
}
