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

    public function testModelBecomesOnePhonePerVariant(): void
    {
        $fact = fn (mixed $v) => ['value' => $v, 'source' => 'https://priceoye.pk/a', 'checked' => '2026-12-24'];
        $phones = Phone::fromModel([
            'id' => 'a57', 'name' => 'A57', 'brand' => 'Samsung', 'issues' => [Make::issue()],
            'facts' => ['battery_mah' => $fact(5000)],
            'variants' => [
                ['variant' => '8GB + 256GB', 'facts' => ['shop_price' => $fact(155995)]],
                ['variant' => '12GB + 256GB', 'facts' => ['shop_price' => $fact(158995)]],
            ],
        ]);
        self::assertSame(['a57-8-256', 'a57-12-256'], array_column($phones, 'id'));
        self::assertSame(['a57', 'a57'], array_column($phones, 'model'));
        self::assertSame([155995, 158995], array_map(fn (Phone $p) => $p->get('shop_price'), $phones));
        self::assertSame(5000, $phones[1]->get('battery_mah'));
        self::assertTrue($phones[1]->hasActiveIssue());
    }

    public function testModelWithBadVariantIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Phone::fromModel(['id' => 'a', 'name' => 'a', 'brand' => 'b', 'facts' => [], 'variants' => [['variant' => 'big', 'facts' => []]]]);
    }

    public function testModelWithoutVariantsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Phone::fromModel(['id' => 'a', 'name' => 'a', 'brand' => 'b', 'facts' => [], 'variants' => []]);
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
