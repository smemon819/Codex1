<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Finder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FinderTest extends TestCase
{
    private static function find(array $phones, array $wants = []): array
    {
        return Finder::find($phones, $wants + ['budget' => 200000, 'need' => 'battery'], new \DateTimeImmutable('2026-12-24'));
    }

    public function testNothingFits(): void
    {
        self::assertSame(['best' => [], 'cheaper' => [], 'longest' => []], self::find([Make::phone('a')], ['budget' => 1000]));
    }

    public function testOnePhoneFillsOnlyBestMatch(): void
    {
        self::assertSame(['best' => ['a'], 'cheaper' => [], 'longest' => []], self::find([Make::phone('a')]));
    }

    public function testThreePerGroupAndNoRepeats(): void
    {
        $phones = [];
        for ($i = 0; $i < 12; $i++) {
            $phones[] = Make::phone("p$i", ['updates_until' => 2031, 'wifi_hours' => 22 - $i, 'charge_watts' => 90 - $i * 7, 'shop_price' => 150000 - $i * 10000]);
        }
        $result = self::find($phones);
        self::assertSame([3, 3, 3], array_map(count(...), array_values($result)));
        self::assertCount(9, array_unique(array_merge(...array_values($result))));
    }

    public function testCheaperMeansFifteenPercentLess(): void
    {
        $strong = fn (string $id, int $price, int $hours) => Make::phone($id, ['shop_price' => $price, 'list_price' => $price, 'wifi_hours' => $hours, 'updates_until' => 2031]);
        $result = self::find([$strong('top', 100000, 22), $strong('b', 100000, 20), $strong('c', 100000, 18), $strong('at', 85000, 8), $strong('over', 85001, 8)]);
        self::assertSame(['top', 'b', 'c'], $result['best']);
        self::assertSame(['at'], $result['cheaper']);
        self::assertSame(['over'], $result['longest']);
    }

    public function testALittleKnownPhoneNeverBeatsAWellKnownOne(): void
    {
        $known = ['sensor_size' => 0.3, 'ois' => false, 'ultrawide' => false, 'video_lines' => 1080, 'camera_review' => 4, 'ram_gb' => 8, 'storage_speed' => 'ufs2.2',
            'battery_mah' => 5000, 'charge_watts' => 25, 'wifi_hours' => 13, 'max_temp_c' => 45, 'glass' => 'gorilla3', 'water_rating' => 54, 'updates_until' => 2031];
        $result = self::find([Make::phone('unknown', ['shop_price' => 50000]), Make::phone('known', $known)], ['need' => 'camera']);
        self::assertSame(['known', 'unknown'], $result['best']);
    }

    #[DataProvider('hidden')]
    public function testHiddenPhones(array $facts, string $checked, array $wants): void
    {
        self::assertSame([], self::find([Make::phone('a', $facts, checked: $checked)], $wants)['best']);
    }

    public static function hidden(): array
    {
        return [
            'discontinued' => [['stock' => 'discontinued'], '2026-12-24', []],
            'out of stock' => [['stock' => 'out_of_stock'], '2026-12-24', []],
            'old price' => [[], '2026-12-09', []],
            '4G when 5G is needed' => [[], '2026-12-24', ['needs_5g' => true]],
            'too little storage' => [['storage_gb' => 64], '2026-12-24', ['min_storage' => 128]],
            'other brand' => [[], '2026-12-24', ['brand' => 'vivo']],
        ];
    }

    public function testShowsOneVariantPerModelAndPicksTheBestThatFits(): void
    {
        $variant = fn (string $id, int $price, int $ram, string $stock = 'in_stock') => Make::phone($id, ['shop_price' => $price, 'ram_gb' => $ram, 'updates_until' => 2031, 'stock' => $stock], model: 'a57');
        $all = [$variant('small', 155000, 8), $variant('big', 158000, 12), Make::phone('other', ['ram_gb' => 4])];

        $rich = self::find($all, ['need' => 'gaming']);
        self::assertContains('big', $rich['best']);
        self::assertNotContains('small', array_merge(...array_values($rich)));

        $tight = self::find($all, ['need' => 'gaming', 'budget' => 156000]);
        self::assertContains('small', $tight['best']);

        $soldOut = self::find([$variant('small', 155000, 8), $variant('big', 158000, 12, 'out_of_stock')], ['need' => 'gaming']);
        self::assertSame(['small'], $soldOut['best']);
    }

    public function testPhoneWithIssueNeverLeads(): void
    {
        $bad = Make::phone('bad', ['battery_mah' => 9000], [Make::issue()]);
        self::assertSame(['good', 'bad'], self::find([$bad, Make::phone('good', ['battery_mah' => 5000])])['best']);
        self::assertSame([], self::find([$bad])['best']);
    }

    public function testLongestLastingNeedsConfirmedUpdates(): void
    {
        $phones = array_map(fn ($i) => Make::phone("top$i", ['battery_mah' => 7000]), range(1, 3));
        $phones[] = Make::phone('unknown', ['water_rating' => 68]);
        $phones[] = Make::phone('known', ['updates_until' => 2029]);
        self::assertSame(['known'], self::find($phones)['longest']);
    }

    public function testNeedWeights(): void
    {
        $scores = ['camera' => 10.0, 'performance' => 0.0, 'battery' => 10.0, 'heat' => 7.0, 'durability' => 0.0, 'longevity' => 10.0, 'fiveg' => 8.0, 'value' => 0.0];
        self::assertSame(7.5, Finder::match($scores, 'camera'));
        self::assertSame(7.08, Finder::match($scores, 'parents'));
        self::assertSame(3.21, Finder::match($scores, 'student_work'));
    }

    public function testUnknownNeed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::find([], ['need' => 'flying']);
    }
}
