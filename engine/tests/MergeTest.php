<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Merge;
use PHPUnit\Framework\TestCase;

final class MergeTest extends TestCase
{
    /** @param array<string, int> $prices */
    private static function row(array $prices, string $text = 'a', string $date = '2026-12-24', string $size = '8GB + 256GB'): array
    {
        $offers = [];
        foreach ($prices as $shop => $price) {
            $offers[] = ['shop' => $shop, 'price' => $price, 'stock' => 'in_stock', 'pta' => true, 'url' => "https://$shop/x", 'checked' => $date];
        }
        return ['id' => 'x', 'variants' => [['variant' => $size, 'offers' => $offers]], 'text' => $text];
    }

    public function testOnlyADateIsNoChange(): void
    {
        self::assertTrue(Merge::same(self::row(['mega' => 1]), self::row(['mega' => 1], date: '2026-12-25')));
        self::assertFalse(Merge::same(self::row(['mega' => 1]), self::row(['mega' => 2])));
        self::assertFalse(Merge::same(self::row(['mega' => 1]), self::row(['mega' => 1], 'b')));
    }

    public function testATextChangeKeepsNewerPrices(): void
    {
        $merged = Merge::apply(self::row(['mega' => 2], date: '2026-12-26'), self::row(['mega' => 1]), self::row(['mega' => 1], 'b'));
        self::assertSame(self::row(['mega' => 2], 'b', '2026-12-26'), $merged);
    }

    public function testAPriceChangeKeepsNewerTextAndOtherShops(): void
    {
        $merged = Merge::apply(self::row(['mega' => 1, 'techroid' => 9], 'b'), self::row(['mega' => 1, 'techroid' => 5]), self::row(['mega' => 3, 'techroid' => 5]));
        self::assertSame(self::row(['mega' => 3, 'techroid' => 9], 'b'), $merged);
    }

    public function testTheSameThingChangedTwiceDoesNotFit(): void
    {
        self::assertNull(Merge::apply(self::row(['mega' => 2]), self::row(['mega' => 1]), self::row(['mega' => 3])));
        self::assertNull(Merge::apply(self::row(['mega' => 1], 'c'), self::row(['mega' => 1], 'a'), self::row(['mega' => 1], 'b')));
    }

    public function testShopsAddedLaterStay(): void
    {
        self::assertSame(self::row(['mega' => 2, 'techroid' => 5]), Merge::apply(self::row(['mega' => 1, 'techroid' => 5]), self::row(['mega' => 1]), self::row(['mega' => 2])));
    }

    public function testANewOrRemovedPhoneFitsOnlyWithoutLaterChanges(): void
    {
        self::assertSame(self::row(['mega' => 1]), Merge::apply(null, null, self::row(['mega' => 1])));
        self::assertNull(Merge::apply(self::row(['mega' => 1]), null, self::row(['mega' => 1])));
        self::assertNull(Merge::apply(null, self::row(['mega' => 1]), self::row(['mega' => 2])));
    }

    public function testAnOldFileCannotBringBackAnOldPrice(): void
    {
        $live = self::row(['mega' => 2], date: '2026-12-26');
        self::assertSame(self::row(['mega' => 2], 'b', '2026-12-26'), Merge::keepNewer($live, self::row(['mega' => 1], 'b')));
        self::assertSame(self::row(['mega' => 1], date: '2026-12-27'), Merge::keepNewer($live, self::row(['mega' => 1], date: '2026-12-27')));
    }

    public function testARemovedSizeStaysRemoved(): void
    {
        $two = self::row(['mega' => 1]);
        $two['variants'][] = self::row(['mega' => 7], size: '12GB + 512GB')['variants'][0];
        $live = $two;
        $live['variants'][1]['offers'][0]['price'] = 8;
        self::assertSame(self::row(['mega' => 1]), Merge::apply($live, $two, self::row(['mega' => 1])));
    }
}
