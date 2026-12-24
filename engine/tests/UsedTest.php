<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Used;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsedTest extends TestCase
{
    private const GOOD = ['low' => 50000, 'high' => 58000, 'ads' => 5, 'checked' => '2026-12-24'];

    public function testGoodRange(): void
    {
        self::assertSame([], Used::errors(self::GOOD, 69995));
    }

    #[DataProvider('bad')]
    public function testBadRange(array $change): void
    {
        self::assertCount(1, Used::errors($change + self::GOOD, 69995));
    }

    public static function bad(): array
    {
        return [[['low' => 60000]], [['high' => 69995]], [['ads' => 4]], [['checked' => '2026-13-01']], [['low' => '50000']]];
    }

    public function testExpiresAfterThirtyDays(): void
    {
        self::assertTrue(Used::isFresh(self::GOOD, new \DateTimeImmutable('2027-01-23')));
        self::assertFalse(Used::isFresh(self::GOOD, new \DateTimeImmutable('2027-01-24')));
    }
}
