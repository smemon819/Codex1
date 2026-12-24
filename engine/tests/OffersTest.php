<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OffersTest extends TestCase
{
    private static function offer(string $shop, int $price, array $change = []): array
    {
        return $change + ['shop' => $shop, 'price' => $price, 'stock' => 'in_stock', 'pta' => true, 'url' => 'https://www.' . Offers::SHOPS[$shop]['site'] . '/x', 'checked' => '2026-12-24'];
    }

    private static function shops(array $offers): array
    {
        return array_column(Offers::visible($offers, new \DateTimeImmutable('2026-12-24')), 'shop');
    }

    public function testOnlyShopsWithStockAreShownCheapestFirst(): void
    {
        self::assertSame(['mega', 'priceoye'], self::shops([
            self::offer('samsung', 80000, ['stock' => 'out_of_stock']), self::offer('priceoye', 95000), self::offer('mega', 93000),
        ]));
    }

    public function testOldAndNonPtaOffersAreHidden(): void
    {
        self::assertSame(['mega'], self::shops([
            self::offer('priceoye', 90000, ['checked' => '2026-12-09']), self::offer('samsung', 70000, ['pta' => false]), self::offer('mega', 93000),
        ]));
    }

    public function testAShopThatDoesNotStatePtaIsShownButNeverSetsThePrice(): void
    {
        $offers = [self::offer('shophive', 80000, ['pta' => null]), self::offer('priceoye', 90000)];
        self::assertSame([], Offers::errors($offers[0]));
        self::assertSame(['shophive', 'priceoye'], self::shops($offers));
        self::assertSame('priceoye', Offers::best($offers, new \DateTimeImmutable('2026-12-24'))['shop']);
        self::assertNull(Offers::best([$offers[0]], new \DateTimeImmutable('2026-12-24')));
    }

    #[DataProvider('broken')]
    public function testBrokenOfferIsReported(array $change): void
    {
        self::assertNotSame([], Offers::errors($change + self::offer('mega', 93000)));
    }

    public static function broken(): array
    {
        return [
            'unknown shop' => [['shop' => 'olx']],
            'link to another site' => [['url' => 'https://evil.example/mega.pk']],
            'not https' => [['url' => 'http://www.mega.pk/x']],
            'price as text' => [['price' => '93000']],
            'PTA status as text' => [['pta' => 'yes']],
            'impossible date' => [['checked' => '2026-02-30']],
        ];
    }

    public function testHoldsABigMoveInOneShop(): void
    {
        self::assertSame(['Mega.pk price changed by 10% or more'], Offers::holds([self::offer('mega', 100000)], [self::offer('mega', 90000)]));
        self::assertSame([], Offers::holds([self::offer('mega', 100000)], [self::offer('mega', 90001)]));
    }

    public function testHoldsAPriceThatLooksTooGood(): void
    {
        self::assertSame(['Samsung Store is more than 25% cheaper than every other shop'], Offers::holds([], [self::offer('samsung', 74999), self::offer('mega', 100000)]));
        self::assertSame([], Offers::holds([], [self::offer('samsung', 75000), self::offer('mega', 100000)]));
    }

    public function testAKnownLowPriceIsNotHeldAgainUntilItGetsLower(): void
    {
        $low = fn (int $price) => [self::offer('samsung', $price), self::offer('mega', 100000)];
        self::assertSame([], Offers::holds($low(70000), $low(70000)));
        self::assertSame([], Offers::holds($low(70000), $low(65001)));
        self::assertSame(['Samsung Store is more than 25% cheaper than every other shop'], Offers::holds($low(70000), $low(65000)));
    }

    public function testBestShopSetsThePriceTheFinderUses(): void
    {
        $row = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true)[0];
        $row['variants'][0]['offers'] = [self::offer('priceoye', 29999), self::offer('mega', 27000)];
        $phone = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        self::assertSame(27000, $phone->get('shop_price'));
        self::assertSame('in_stock', $phone->get('stock'));
    }

    public function testAnotherShopBecomingCheapestIsNotHeld(): void
    {
        $row = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true)[0];
        $row['variants'][0]['offers'] = [self::offer('priceoye', 27500), self::offer('mega', 27000)];
        $old = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        $row['variants'][0]['offers'][0]['price'] = 26500;
        $new = Phone::fromModel($row, new \DateTimeImmutable('2026-12-24'))[0];
        self::assertSame(26500, $new->get('shop_price'));
        self::assertSame(['decision' => 'publish', 'reasons' => []], Checker::check($old, $new));
    }
}
