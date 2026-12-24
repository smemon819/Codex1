<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Filter;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase
{
    private static function apply(array $phones, array $wants): array
    {
        $result = Filter::apply($phones, $wants, new \DateTimeImmutable('2026-12-24'));
        return [array_map(fn (array $sizes) => array_column($sizes, 'id'), $result['sizes']), $result['unknown']];
    }

    public function testOneSizeMustPassEveryFilter(): void
    {
        $small = Make::phone('a-8-128', ['ram_gb' => 8, 'storage_gb' => 128, 'shop_price' => 60000], model: 'a');
        $big = Make::phone('a-12-256', ['ram_gb' => 12, 'storage_gb' => 256, 'shop_price' => 90000], model: 'a');
        self::assertSame([[], 0], self::apply([$small, $big], ['ram' => 12, 'max' => 70000]));
        self::assertSame([['a' => ['a-12-256']], 0], self::apply([$small, $big], ['ram' => 12, 'max' => 90000]));
    }

    public function testAnUnknownFeatureIsLeftOutAndCounted(): void
    {
        $phones = [Make::phone('yes', ['nfc' => true]), Make::phone('no', ['nfc' => false]), Make::phone('unknown')];
        self::assertSame([['yes' => ['yes']], 1], self::apply($phones, ['features' => ['nfc']]));
    }

    public function testAPhoneThatFailsAnotherFilterIsNotCountedAsUnknown(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a', ['ois' => false])], ['features' => ['nfc', 'ois']]));
    }

    public function testA4gPhoneHasNoUnknownBands(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a')], ['features' => ['5g_confirmed']]));
        self::assertSame([[], 1], self::apply([Make::phone('a', ['network' => '5G'])], ['features' => ['5g_confirmed']]));
    }

    public function testBudgetIgnoresOldPrices(): void
    {
        self::assertSame([[], 0], self::apply([Make::phone('a', checked: '2026-12-09')], ['max' => 200000]));
    }

    public function testBrandIgnoresCapitals(): void
    {
        self::assertSame([['a' => ['a']], 0], self::apply([Make::phone('a'), Make::phone('b', brand: 'Oppo')], ['brand' => ['samsung']]));
    }
}
