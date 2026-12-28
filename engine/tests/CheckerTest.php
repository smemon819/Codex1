<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Checker;
use PhoneAdvisor\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckerTest extends TestCase
{
    public function testUnchangedPhoneIsPublished(): void
    {
        self::assertSame(['decision' => 'publish', 'reasons' => []], Checker::check(Make::phone('a'), Make::phone('a')));
    }

    public function testNewPhoneIsHeld(): void
    {
        self::assertSame(['decision' => 'hold', 'reasons' => ['new phone']], Checker::check(null, Make::phone('a')));
    }

    #[DataProvider('priceMoves')]
    public function testPriceMoves(int $before, int $after, string $decision): void
    {
        $result = Checker::check(Make::phone('a', ['shop_price' => $before]), Make::phone('a', ['shop_price' => $after]));
        self::assertSame($decision, $result['decision']);
    }

    public static function priceMoves(): array
    {
        return ['9.9% up' => [90000, 98910, 'publish'], '10% up' => [90000, 99000, 'hold'], '10% down' => [100000, 90000, 'hold']];
    }

    public function testGapIsHeldOnlyAboveTwentyFivePercent(): void
    {
        $at = Make::phone('a', ['shop_price' => 75000]);
        $over = Make::phone('a', ['shop_price' => 74999]);
        self::assertSame('publish', Checker::check($at, $at)['decision']);
        self::assertSame(['list and shop price differ by more than 25%'], Checker::check($at, $over)['reasons']);
        self::assertContains('list and shop price differ by more than 25%', Checker::check(null, $over)['reasons']);
    }

    public function testAKnownGapIsNotHeldAgainUntilItGrows(): void
    {
        $gap = fn (int $price) => Make::phone('a', ['shop_price' => $price]);
        self::assertSame('publish', Checker::check($gap(74000), $gap(74000))['decision']);
        self::assertSame('publish', Checker::check($gap(74000), $gap(69001))['decision']);
        self::assertSame(['list and shop price differ by more than 25%'], Checker::check($gap(74000), $gap(69000))['reasons']);
    }

    public function testVariantChangeIsHeld(): void
    {
        self::assertSame(['variant changed'], Checker::check(Make::phone('a'), Make::phone('a', variant: '4GB + 64GB'))['reasons']);
    }

    public function testPriceFromAnotherShopIsHeld(): void
    {
        $facts = Make::phone('a')->facts;
        $facts['shop_price']['source'] = 'https://priceoye.pk/a';
        $new = new Phone('a', 'a', 'Samsung', '8GB + 256GB', $facts);
        self::assertSame(['shop_price comes from a different source'], Checker::check(Make::phone('a'), $new)['reasons']);
    }

    public function testEveryIssueChangeIsHeld(): void
    {
        $none = Make::phone('a');
        $active = Make::phone('a', issues: [Make::issue()]);
        $fixed = Make::phone('a', issues: [Make::issue('fixed')]);
        self::assertSame(['new common issue: touch-freeze'], Checker::check($none, $active)['reasons']);
        self::assertSame(['issue status changed: touch-freeze'], Checker::check($active, $fixed)['reasons']);
        self::assertSame(['common issue removed: touch-freeze'], Checker::check($active, $none)['reasons']);
        self::assertSame('publish', Checker::check($active, $active)['decision']);
    }

    public function testWeakIssueIsRejected(): void
    {
        $few = Make::phone('a', issues: [Make::issue(owners: 4)]);
        $oneSite = Make::phone('a', issues: [Make::issue(sources: ['https://www.samsung.com/1', 'https://www.samsung.com/2'])]);
        self::assertSame('reject', Checker::check($few, $few)['decision']);
        self::assertSame('reject', Checker::check($oneSite, $oneSite)['decision']);
    }

    public function testMissingSourceDateOrPriceIsRejected(): void
    {
        $facts = Make::phone('a')->facts;
        $facts['stock']['source'] = '';
        $facts['network']['checked'] = '2026-02-30';
        $facts['list_price']['value'] = 0;
        $result = Checker::check(null, new Phone('a', 'a', 'b', 'c', $facts));
        self::assertSame('reject', $result['decision']);
        self::assertEqualsCanonicalizing(['stock has no source link', 'network has no valid date', 'list_price is not a valid price'], $result['reasons']);
    }

    public function testChangedOrRemovedSpecIsHeldButStockIsNot(): void
    {
        $old = Make::phone('a', ['network' => '4G', 'ram_gb' => 8]);
        self::assertSame(['network changed'], Checker::check($old, Make::phone('a', ['network' => '5G', 'ram_gb' => 8]))['reasons']);
        self::assertSame(['ram_gb was removed'], Checker::check($old, Make::phone('a'))['reasons']);
        self::assertSame('publish', Checker::check($old, Make::phone('a', ['ram_gb' => 8, 'stock' => 'discontinued']))['decision']);
        self::assertSame('publish', Checker::check(Make::phone('a'), $old)['decision']);
    }

    public function testUnknownIssueStatusIsRejected(): void
    {
        $odd = Make::phone('a', issues: [Make::issue('solved')]);
        self::assertSame(['issue touch-freeze has an unknown status'], Checker::check($odd, $odd)['reasons']);
    }

    #[DataProvider('badFacts')]
    public function testBadFactValueIsRejected(string $name, mixed $value): void
    {
        $phone = Make::phone('a', [$name => $value]);
        self::assertSame(['decision' => 'reject', 'reasons' => ["$name is not a valid value"]], Checker::check($phone, $phone));
    }

    public static function badFacts(): array
    {
        return [
            'bands as text' => ['bands_5g', 'n78, n41'],
            'bands with a bad name' => ['bands_5g', ['78']],
            'number as text' => ['ram_gb', '8GB'],
            'number as list' => ['ram_gb', [8]],
            'impossible battery' => ['battery_mah', 5],
            'glass as marketing text' => ['glass', 'Gorilla Glass Victus+'],
            'glass as list' => ['glass', ['victus']],
            'yes instead of true' => ['ois', 'yes'],
        ];
    }

    public function testUnknownFactNameIsRejected(): void
    {
        $phone = Make::phone('a', ['batery' => 5000]);
        self::assertSame(['batery is not a known fact'], Checker::check($phone, $phone)['reasons']);
    }

    public function testIncompleteIssueIsRejected(): void
    {
        foreach (['key', 'status', 'owners', 'sources'] as $missing) {
            $phone = Make::phone('a', issues: [array_diff_key(Make::issue(), [$missing => 1])]);
            self::assertSame(['a common issue is incomplete'], Checker::check($phone, $phone)['reasons'], $missing);
        }
    }

    public function testSameSiteWithAndWithoutWwwIsOneSource(): void
    {
        $phone = Make::phone('a', issues: [Make::issue(sources: ['https://samsung.com/1', 'https://www.samsung.com/2'])]);
        self::assertSame('reject', Checker::check($phone, $phone)['decision']);
    }

    public function testLabResultsMustComeFromOneTester(): void
    {
        $facts = Make::phone('a', ['wifi_hours' => 14.9])->facts;
        $other = new Phone('a', 'a', 'b', 'c', $facts);
        self::assertSame(['wifi_hours must come from notebookcheck.net'], Checker::check($other, $other)['reasons']);
        $facts['wifi_hours']['source'] = 'https://www.notebookcheck.net/a';
        $lab = new Phone('a', 'a', 'b', 'c', $facts);
        self::assertSame('publish', Checker::check($lab, $lab)['decision']);
    }

    public function testBandsMustComeFromBrandSite(): void
    {
        $good = Make::phone('a', ['network' => '5G', 'bands_5g' => ['n78']]);
        self::assertSame('publish', Checker::check($good, $good)['decision']);
        foreach (['https://priceoye.pk/a', 'https://fakesamsung.com/a'] as $url) {
            $facts = $good->facts;
            $facts['bands_5g']['source'] = $url;
            $bad = new Phone('a', 'a', 'b', 'c', $facts);
            self::assertSame(['5G bands must come from the brand site'], Checker::check($bad, $bad)['reasons']);
        }
    }

    public function testCoverCountMustBeARealNumber(): void
    {
        $with = fn (mixed $value) => Checker::check(Make::phone('a'), Make::phone('a', ['covers' => $value]))['decision'];
        self::assertSame('reject', $with(0));
        self::assertSame('reject', $with('many'));
        self::assertNotSame('reject', $with(3));
    }
}
