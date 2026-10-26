<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\GuardedInput;

final class GuardedInputTest extends TestCase
{
    private function fieldError(callable $call): string
    {
        try {
            $call();
        } catch (GuardException $e) {
            $this->assertSame(422, $e->status());
            return (string)array_key_first($e->errors());
        }
        $this->fail('expected a validation error');
    }

    public function testIntegers(): void
    {
        $in = new GuardedInput(['xp' => ' 250 ', 'bad' => '1 OR 1=1', 'neg' => '-5', 'blank' => '']);
        $this->assertSame(250, $in->int('xp', 0, 1000));
        $this->assertSame('bad', $this->fieldError(fn() => $in->int('bad')));
        $this->assertSame('neg', $this->fieldError(fn() => $in->int('neg', 0)));
        $this->assertSame('missing', $this->fieldError(fn() => $in->int('missing')));
        $this->assertNull($in->optionalInt('blank'));
        $this->assertNull($in->optionalInt('missing'));
    }

    public function testStrings(): void
    {
        $in = new GuardedInput(['name' => "  O'Reilly  ", 'empty' => '   ', 'arr' => ['x'], 'long' => str_repeat('é', 11)]);
        $this->assertSame("O'Reilly", $in->string('name', 20));
        $this->assertSame('empty', $this->fieldError(fn() => $in->string('empty', 20)));
        $this->assertSame('', $in->string('empty', 20, true));
        $this->assertSame('arr', $this->fieldError(fn() => $in->string('arr', 20)));
        $this->assertSame('long', $this->fieldError(fn() => $in->string('long', 10)));
        $this->assertNull($in->optionalString('empty', 10));
    }

    public function testBooleansEnumsDatesAndLists(): void
    {
        $in = new GuardedInput(['on' => 'on', 'off' => '0', 'weird' => 'maybe', 'status' => 'active', 'd' => '2026-09-29', 'bad_d' => '2026-13-01', 'ids' => ['3', 3, '4'], 'bad_ids' => ['1', 'x']]);
        $this->assertTrue($in->bool('on'));
        $this->assertFalse($in->bool('off'));
        $this->assertFalse($in->bool('missing'));
        $this->assertSame('weird', $this->fieldError(fn() => $in->bool('weird')));
        $this->assertSame('active', $in->enum('status', ['active', 'draft']));
        $this->assertSame('status', $this->fieldError(fn() => $in->enum('status', ['draft'])));
        $this->assertSame('2026-09-29', $in->date('d'));
        $this->assertSame('bad_d', $this->fieldError(fn() => $in->date('bad_d')));
        $this->assertSame([3, 4], $in->intList('ids'));
        $this->assertSame('bad_ids', $this->fieldError(fn() => $in->intList('bad_ids')));
        $this->assertSame([], $in->intList('missing'));
    }

    public function testServerOwnedFieldsCannotBeReadFromInput(): void
    {
        $in = new GuardedInput(['tenant_id' => '202', 'created_by' => '1']);
        foreach (['tenant_id', 'TENANT_ID', 'tenant', 'created_by'] as $key) {
            try {
                $in->int($key);
                $this->fail('read server-owned field ' . $key);
            } catch (\LogicException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
