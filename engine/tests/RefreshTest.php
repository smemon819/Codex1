<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Refresh;
use PHPUnit\Framework\TestCase;

final class RefreshTest extends TestCase
{
    private const SIZE = '4GB + 128GB';

    /** @param array<string, array<string, mixed>> $shops */
    private static function row(array $shops): array
    {
        $row = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true)[0];
        $row['variants'] = [$row['variants'][0]];
        $row['variants'][0]['offers'] = array_map(fn (string $shop, array $o) => self::offer($shop, ...$o), array_keys($shops), $shops);
        return $row;
    }

    private static function offer(string $shop, int $price, string $stock = 'in_stock', string $checked = '2026-12-24'): array
    {
        return ['shop' => $shop, 'price' => $price, 'stock' => $stock, 'pta' => true, 'url' => 'https://www.' . \PhoneAdvisor\Offers::SHOPS[$shop]['site'] . '/x', 'checked' => $checked];
    }

    private static function refresh(array $row, array $offer): array
    {
        return Refresh::offer($row, self::SIZE, $offer, new \DateTimeImmutable('2026-12-25'));
    }

    public function testTheSamePriceGetsANewDate(): void
    {
        $result = self::refresh(self::row(['priceoye' => [29999]]), self::offer('priceoye', 29999, checked: '2026-12-25'));
        self::assertSame([], $result['reasons']);
        self::assertSame('2026-12-25', $result['row']['variants'][0]['offers'][0]['checked']);
    }

    public function testABigMoveIsNotTaken(): void
    {
        $row = self::row(['priceoye' => [29999]]);
        self::assertSame(['row' => $row, 'reasons' => ['PriceOye price changed by 10% or more']], self::refresh($row, self::offer('priceoye', 26000)));
    }

    public function testSoldOutIsAlwaysTakenAndKeepsTheLastRealPrice(): void
    {
        // Without Mega.pk, Techroid is more than 25% below PriceOye. That must not keep a sold-out phone on the site.
        $row = self::row(['techroid' => [24000], 'mega' => [28000], 'priceoye' => [33000]]);
        $result = self::refresh($row, self::offer('mega', 5000, 'out_of_stock'));
        self::assertSame([], $result['reasons']);
        self::assertSame([28000, 'out_of_stock'], [$result['row']['variants'][0]['offers'][1]['price'], $result['row']['variants'][0]['offers'][1]['stock']]);
        self::assertSame(['Mega.pk price changed by 10% or more'], self::refresh($result['row'], self::offer('mega', 24000))['reasons']);
    }

    public function testDiscontinuedStaysUntilThePhoneIsBack(): void
    {
        $row = self::row(['priceoye' => [29999, 'discontinued']]);
        self::assertSame('discontinued', self::refresh($row, self::offer('priceoye', 29999, 'out_of_stock'))['row']['variants'][0]['offers'][0]['stock']);
        self::assertSame('in_stock', self::refresh($row, self::offer('priceoye', 29999))['row']['variants'][0]['offers'][0]['stock']);
    }

    public function testANewShopIsAdded(): void
    {
        self::assertCount(2, self::refresh(self::row(['priceoye' => [29999]]), self::offer('mega', 28500))['row']['variants'][0]['offers']);
    }

    public function testABadOfferIsAReason(): void
    {
        $row = self::row(['priceoye' => [29999]]);
        self::assertSame(['Mega.pk price is not valid'], self::refresh($row, self::offer('mega', 0))['reasons']);
    }

    public function testAnUnknownSizeIsAnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Refresh::offer(self::row(['priceoye' => [29999]]), '1GB + 8GB', self::offer('priceoye', 29999), new \DateTimeImmutable('2026-12-25'));
    }

    public function testAnUnchangedNightHoldsNothing(): void
    {
        foreach (json_decode(file_get_contents(__DIR__ . '/../data/site.json'), true) as $row) {
            foreach ($row['variants'] as $size) {
                foreach ($size['offers'] as $offer) {
                    self::assertSame([], Refresh::offer($row, $size['variant'], ['checked' => '2026-12-25'] + $offer, new \DateTimeImmutable('2026-12-25'))['reasons'], $row['id']);
                }
            }
        }
    }
}
