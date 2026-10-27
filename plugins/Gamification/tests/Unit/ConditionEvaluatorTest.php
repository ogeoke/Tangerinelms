<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Rules\ConditionEvaluator;

final class ConditionEvaluatorTest extends TestCase
{
    private static function quiz(array $fields = []): NormalizedEvent
    {
        return NormalizedEvent::create('quiz.passed', 42, new \DateTimeImmutable('2026-09-29 10:00:00'), $fields + ['quiz_id' => 5, 'score' => 80.5, 'attempt' => 2, 'perfect' => false], 'attempt:1');
    }

    private static function holdsFor(string $event, array $conditions, NormalizedEvent $e): bool
    {
        return ConditionEvaluator::evaluate(ConditionEvaluator::parse($event, $conditions), $e)[0];
    }

    public static function comparisons(): array
    {
        return [
            // decimal
            ['score', 'gte', '80', true], ['score', 'gte', '80.5', true], ['score', 'gt', '80.5', false], ['score', 'lt', '81', true],
            ['score', 'lte', '80.49', false], ['score', 'equals', '80.5', true], ['score', 'equals', '80.50', true], ['score', 'not_equals', '80.5', false],
            // integer
            ['attempt', 'equals', '2', true], ['attempt', 'lt', '2', false], ['attempt', 'lte', '2', true], ['attempt', 'gt', '1', true], ['attempt', 'not_equals', '3', true],
            // identifier
            ['quiz_id', 'equals', '5', true], ['quiz_id', 'equals', '6', false], ['quiz_id', 'not_equals', '6', true],
            // boolean
            ['perfect', 'equals', 'false', true], ['perfect', 'equals', 'true', false],
        ];
    }

    #[DataProvider('comparisons')]
    public function testTypedComparisons(string $field, string $op, string $value, bool $expected): void
    {
        $this->assertSame($expected, self::holdsFor('quiz.passed', [['field' => $field, 'operator' => $op, 'value' => $value]], self::quiz()));
    }

    public function testEnumsAndAndSemantics(): void
    {
        $lo = NormalizedEvent::create('lo.completed', 42, new \DateTimeImmutable(), ['lo_id' => 9, 'course_id' => 55, 'lo_type' => 'video']);
        $this->assertTrue(self::holdsFor('lo.completed', [['field' => 'lo_type', 'operator' => 'equals', 'value' => 'video']], $lo));
        $this->assertFalse(self::holdsFor('lo.completed', [['field' => 'lo_type', 'operator' => 'equals', 'value' => 'scormorg']], $lo));
        $this->assertTrue(self::holdsFor('lo.completed', [['field' => 'lo_type', 'operator' => 'not_equals', 'value' => 'scormorg']], $lo));
        $all = [['field' => 'lo_type', 'operator' => 'equals', 'value' => 'video'], ['field' => 'course_id', 'operator' => 'equals', 'value' => '55']];
        $this->assertTrue(self::holdsFor('lo.completed', $all, $lo), 'both hold');
        $all[1]['value'] = '56';
        $this->assertFalse(self::holdsFor('lo.completed', $all, $lo), 'AND: one fails');
        $this->assertTrue(self::holdsFor('lo.completed', [], $lo), 'no conditions: always');
    }

    public function testMissingOptionalFieldIsFalse(): void
    {
        $test = NormalizedEvent::create('test.passed', 42, new \DateTimeImmutable(), ['test_id' => 4, 'score' => 90], 'attempt:1');
        [$ok, $why] = ConditionEvaluator::evaluate(ConditionEvaluator::parse('test.passed', [['field' => 'course_id', 'operator' => 'not_equals', 'value' => '1']]), $test);
        $this->assertFalse($ok, 'not_equals on a missing value is not "true by absence"');
        $this->assertStringContainsString('course_id', $why);
    }

    /** PHP loose comparison must never decide a reward. */
    public function testLooseComparisonTrapsAreImpossible(): void
    {
        $this->assertFalse(ConditionEvaluator::holds('integer', 'equals', 10, '10abc'), '"10abc" is not 10');
        $this->assertFalse(ConditionEvaluator::holds('boolean', 'equals', false, '0'), '"0" is not false');
        $this->assertFalse(ConditionEvaluator::holds('boolean', 'equals', false, 0), '0 is not false');
        $this->assertFalse(ConditionEvaluator::holds('boolean', 'equals', false, null), 'null is not false');
        $this->assertFalse(ConditionEvaluator::holds('enum', 'equals', 'video', 0), '0 == "video" was true in PHP 7');
        $this->assertFalse(ConditionEvaluator::holds('string', 'equals', '1e3', '1000'), 'numeric strings are not compared as numbers');
        $this->assertFalse(ConditionEvaluator::holds('identifier', 'equals', 5, '5'), 'no string/int mixing at runtime');
        $this->assertFalse(ConditionEvaluator::holds('decimal', 'gte', null, 0.0));
        $this->assertFalse(ConditionEvaluator::holds('integer', 'bogus', 1, 1), 'unknown operator never holds');
        foreach (['10abc', ' 80', '80 ', '1e2', '0x50', '', '8O', '--1', '80%'] as $value) {
            try {
                ConditionEvaluator::parse('quiz.passed', [['field' => 'score', 'operator' => 'gte', 'value' => $value]]);
                $this->fail('accepted score value ' . json_encode($value));
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public static function invalidConditions(): array
    {
        return [
            'unknown field' => ['course.completed', ['field' => 'department', 'operator' => 'equals', 'value' => 'Sales']],
            'other event field' => ['course.completed', ['field' => 'score', 'operator' => 'gte', 'value' => '80']],
            'metadata key' => ['course.completed', ['field' => 'payload.secret', 'operator' => 'equals', 'value' => '1']],
            'operator not for type' => ['course.completed', ['field' => 'course_id', 'operator' => 'gt', 'value' => '5']],
            'unknown operator' => ['quiz.passed', ['field' => 'score', 'operator' => 'contains', 'value' => '8']],
            'boolean not true/false' => ['quiz.passed', ['field' => 'perfect', 'operator' => 'equals', 'value' => '1']],
            'enum not listed' => ['lo.completed', ['field' => 'lo_type', 'operator' => 'equals', 'value' => 'exe']],
            'identifier 0' => ['course.completed', ['field' => 'course_id', 'operator' => 'equals', 'value' => '0']],
            'out of range' => ['quiz.passed', ['field' => 'score', 'operator' => 'gte', 'value' => '101']],
            'null value' => ['quiz.passed', ['field' => 'score', 'operator' => 'gte', 'value' => null]],
            'array value' => ['quiz.passed', ['field' => 'score', 'operator' => 'gte', 'value' => ['80']]],
            'no fields on login' => ['user.login', ['field' => 'course_id', 'operator' => 'equals', 'value' => '1']],
        ];
    }

    #[DataProvider('invalidConditions')]
    public function testInvalidConditionsAreRefusedWhenSaved(string $event, array $condition): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ConditionEvaluator::parse($event, [$condition]);
    }

    public function testStoredConditionsRoundTripWithTypes(): void
    {
        $parsed = ConditionEvaluator::parse('quiz.passed', [['field' => 'score', 'operator' => 'gte', 'value' => '80'], ['field' => 'perfect', 'operator' => 'equals', 'value' => 'true'], ['field' => 'attempt', 'operator' => 'lte', 'value' => '3']]);
        $json = json_encode(array_map(static fn($c) => $c->toArray(), $parsed), JSON_PRESERVE_ZERO_FRACTION);
        $this->assertSame('[{"field":"score","operator":"gte","value":80.0},{"field":"perfect","operator":"equals","value":true},{"field":"attempt","operator":"lte","value":3}]', $json);
        $back = ConditionEvaluator::fromStored('quiz.passed', json_decode($json, true));
        $this->assertEquals($parsed, $back);
    }
}
