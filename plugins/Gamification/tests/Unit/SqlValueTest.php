<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\SqlValue;

final class SqlValueTest extends TestCase
{
    public function testIntegersAcceptIntsAndStrictIntegerStringsOnly(): void
    {
        $this->assertSame(42, SqlValue::int(42)->value);
        $this->assertSame(-7, SqlValue::int('-7')->value);
        $this->assertSame(0, SqlValue::int('0')->value);
        $this->assertSame(2147483647, SqlValue::int('2147483647')->value);
    }

    public static function badIntegers(): array
    {
        return [['1 OR 1=1'], ['1;DROP'], ['01'], ['1.5'], [' 1'], ['1e3'], [''], ['2147483648'], [1.0], [true], [null], [[1]], ['0x1A']];
    }

    #[DataProvider('badIntegers')]
    public function testIntegersRejectEverythingElse($value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SqlValue::int($value);
    }

    public function testNullableVariants(): void
    {
        $this->assertSame(SqlValue::NULL, SqlValue::nullableInt(null)->type);
        $this->assertSame(SqlValue::INT, SqlValue::nullableInt('5')->type);
        $this->assertSame(SqlValue::NULL, SqlValue::nullableString(null)->type);
        $this->assertSame('x', SqlValue::nullableString('x')->value);
        $this->assertSame(SqlValue::NULL, SqlValue::nullableDate(null)->type);
        $this->assertSame(SqlValue::NULL, SqlValue::nullableDateTime(null)->type);
    }

    public function testStringsValidateEncodingAndLength(): void
    {
        $this->assertSame("O'Reilly", SqlValue::string("O'Reilly", 8)->value);
        $this->assertSame('🎉🎉', SqlValue::string('🎉🎉', 4)->value, 'two emoji = 4 UTF-16 units');
        try {
            SqlValue::string('🎉🎉🎉', 4);
            $this->fail('emoji counted in UTF-16 units (SQL Server NVARCHAR)');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('longer than 4', $e->getMessage());
        }
        $this->expectException(\InvalidArgumentException::class);
        SqlValue::string("\xC3\x28");
    }

    public function testBooleansMustBeRealBooleans(): void
    {
        $this->assertTrue(SqlValue::bool(true)->value);
        $this->expectException(\InvalidArgumentException::class);
        SqlValue::bool('1');
    }

    public function testDatesAreStrictlyValidated(): void
    {
        $this->assertSame('2026-02-28', SqlValue::date('2026-02-28')->value);
        $this->assertSame('2026-09-29 10:15:00', SqlValue::dateTime(new \DateTimeImmutable('2026-09-29 10:15:00'))->value);
        foreach (['2026-02-30', '2026-9-29', '29/09/2026', "2026-09-29'; DROP", '1600-01-01'] as $bad) {
            try {
                SqlValue::date($bad);
                $this->fail('accepted ' . $bad);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        SqlValue::dateTime('2026-09-29 25:00:00');
    }

    public function testListsAreTypedAndNeverEmpty(): void
    {
        $this->assertSame([1, 2, 3], SqlValue::intList(['1', 2, '3'])->value);
        $this->assertSame(['a', "b'"], SqlValue::stringList(['a', "b'"])->value);
        $this->expectException(\InvalidArgumentException::class);
        SqlValue::intList([]);
    }

    public function testRawValuesAreInferredButFloatsAndArraysRefused(): void
    {
        $this->assertSame(SqlValue::INT, SqlValue::from(3)->type);
        $this->assertSame(SqlValue::STRING, SqlValue::from('3')->type);
        $this->assertSame(SqlValue::BOOL, SqlValue::from(false)->type);
        $this->assertSame(SqlValue::NULL, SqlValue::from(null)->type);
        $this->assertSame(SqlValue::DATETIME, SqlValue::from(new \DateTime('2026-01-02 03:04:05'))->type);
        foreach ([1.5, [1], new \stdClass()] as $bad) {
            try {
                SqlValue::from($bad);
                $this->fail('accepted ' . get_debug_type($bad));
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
