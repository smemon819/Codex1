<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Phone;
use PHPUnit\Framework\TestCase;

final class PhoneTest extends TestCase
{
    public function testReadsFactsAndReturnsNullWhenMissing(): void
    {
        $phone = Make::phone('a', ['ram_gb' => 8]);
        self::assertSame(8, $phone->get('ram_gb'));
        self::assertNull($phone->get('benchmark'));
    }

    public function testRejectsRecordWithoutName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('name');
        Phone::fromArray(['id' => 'a', 'brand' => 'b', 'variant' => 'c', 'facts' => ['x' => []]]);
    }

    public function testPriceIsFreshForFourteenDays(): void
    {
        $phone = Make::phone('a', checked: '2026-12-01');
        self::assertTrue($phone->hasFreshPrice(new \DateTimeImmutable('2026-12-15')));
        self::assertFalse($phone->hasFreshPrice(new \DateTimeImmutable('2026-12-16')));
        self::assertFalse($phone->hasFreshPrice(new \DateTimeImmutable('2026-11-30')));
    }

    public function testFixedIssueIsNotActive(): void
    {
        self::assertTrue(Make::phone('a', issues: [Make::issue()])->hasActiveIssue());
        self::assertFalse(Make::phone('a', issues: [Make::issue('fixed')])->hasActiveIssue());
    }
}
