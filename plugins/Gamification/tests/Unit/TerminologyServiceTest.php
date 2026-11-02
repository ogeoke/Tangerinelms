<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Services\TerminologyService;

final class TerminologyServiceTest extends TestCase
{
    public function testDefaultXpDisplay(): void
    {
        $t = new TerminologyService('XP', 'XP');
        $this->assertSame('XP', $t->xp());
        $this->assertSame('XP', $t->xpPlural());
        $this->assertSame('0 XP', $t->formatXp(0));
        $this->assertSame('1 XP', $t->formatXp(1));
        $this->assertSame('10 XP', $t->formatXp(10));
        $this->assertSame('1,000 XP', $t->formatXp(1000));
        $this->assertSame('3,750 XP', $t->formatXp(3750));
        $this->assertSame('2,147,483,647 XP', $t->formatXp(2147483647));
    }

    public function testRenamedTerminologyWithSingularAndPlural(): void
    {
        $t = new TerminologyService('Point', 'Points');
        $this->assertSame('3,750 Points', $t->formatXp(3750));
        $this->assertSame('1 Point', $t->formatXp(1));
        $this->assertSame('0 Points', $t->formatXp(0));
        $this->assertSame('Point', $t->label(-1));
        $this->assertSame('Points', $t->label(2));
    }

    public function testNegativeAndSignedTransactionAmounts(): void
    {
        $t = new TerminologyService('Point', 'Points');
        $this->assertSame('-250 Points', $t->formatXp(-250));
        $this->assertSame('+500 Points', $t->formatSigned(500));
        $this->assertSame("\u{2212}250 Points", $t->formatSigned(-250));
        $this->assertSame("\u{2212}1 Point", $t->formatSigned(-1));
        $this->assertSame('0 Points', $t->formatSigned(0));
        $this->assertSame("\u{2212}1,250,000 Points", $t->formatSigned(-1250000));
    }

    public function testSymbolFormatting(): void
    {
        $this->assertSame('3,750 pt', (new TerminologyService('Point', 'Points', 'pt'))->formatWithSymbol(3750));
        $this->assertSame('$3,750', (new TerminologyService('Coin', 'Coins', '$'))->formatWithSymbol(3750));
        $this->assertSame('3,750 XP', (new TerminologyService('XP', 'XP', ''))->formatWithSymbol(3750), 'no symbol: plain format');
    }

    public function testEmptyValuesFallBackSensibly(): void
    {
        $this->assertSame('5 Stars', (new TerminologyService('', 'Stars'))->formatXp(5));
        $this->assertSame('1 Stars', (new TerminologyService('', 'Stars'))->formatXp(1));
        $this->assertSame('2 XP', (new TerminologyService('', ''))->formatXp(2));
        $this->assertSame(['singular' => 'Coin', 'plural' => 'Coins', 'symbol' => 'c'], (new TerminologyService('Coin', 'Coins', 'c'))->toArray());
    }
}
