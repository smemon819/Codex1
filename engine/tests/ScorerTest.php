<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Scorer;
use PHPUnit\Framework\TestCase;

final class ScorerTest extends TestCase
{
    private static function score(array ...$phones): array
    {
        $made = [];
        foreach ($phones as $i => $facts) {
            $made[] = Make::phone("p$i", $facts);
        }
        return array_values(Scorer::scoreAll($made, 2026));
    }

    public function testFixedScaleWithLimits(): void
    {
        $full = fn (int $mah, int $watts, int $hours) => ['battery_mah' => $mah, 'charge_watts' => $watts, 'wifi_hours' => $hours];
        $s = self::score($full(4000, 10, 8), $full(5750, 50, 15), $full(9999, 120, 30));
        self::assertSame([0.0, 5.0, 10.0], array_column($s, 'battery'));
    }

    public function testAddingAPhoneDoesNotMoveOtherScores(): void
    {
        $facts = ['battery_mah' => 5000, 'updates_until' => 2031];
        [$alone] = self::score($facts);
        [$together] = self::score($facts, ['battery_mah' => 7500, 'updates_until' => 2032]);
        self::assertSame([$alone['battery'], $alone['longevity']], [$together['battery'], $together['longevity']]);
    }

    public function testUnknownInputCountsAsAverage(): void
    {
        [$unknown, $known] = self::score(['water_rating' => 68], ['water_rating' => 68, 'glass' => 'victus2']);
        self::assertSame([7.5, 10.0], [$unknown['durability'], $known['durability']]);
        self::assertSame('low', $unknown['confidence']);
    }

    public function testCompleteRecordHasHighConfidence(): void
    {
        [$s] = self::score(['sensor_size' => 0.6, 'ois' => true, 'ultrawide' => true, 'video_lines' => 2160, 'camera_review' => 8, 'benchmark' => 900000, 'ram_gb' => 8, 'storage_speed' => 'ufs3.1', 'battery_mah' => 5000, 'charge_watts' => 45, 'wifi_hours' => 15, 'max_temp_c' => 41, 'glass' => 'victus', 'updates_until' => 2032, 'water_rating' => 68]);
        self::assertSame('high', $s['confidence']);
    }

    public function testActiveIssueCostsThreeLongevityPoints(): void
    {
        $facts = ['updates_until' => 2032];
        $s = Scorer::scoreAll([Make::phone('ok', $facts), Make::phone('bad', $facts, [Make::issue()]), Make::phone('fixed', $facts, [Make::issue('fixed')])], 2026);
        self::assertSame([10.0, 7.0, 10.0], array_column($s, 'longevity'));
    }

    public function testFiveGNeedsConfirmedBands(): void
    {
        $s = self::score([], ['network' => '5G'], ['network' => '5G', 'bands_5g' => ['n78', 'n41', 'n1']], ['network' => '5G', 'bands_5g' => ['n78', 'n41', 'n40', 'n28']]);
        self::assertSame([0.0, 5.0, 8.0, 10.0], array_column($s, 'fiveg'));
    }

    public function testSamePhoneAtLowerPriceIsBetterValue(): void
    {
        self::assertSame([10.0, 0.0], array_column(self::score(['shop_price' => 50000], ['shop_price' => 100000]), 'value'));
    }

    public function testDiscontinuedPhoneDoesNotSetTheValueScale(): void
    {
        $s = self::score(['shop_price' => 50000], ['shop_price' => 100000], ['shop_price' => 1000, 'stock' => 'discontinued']);
        self::assertSame([10.0, 0.0, 10.0], array_column($s, 'value'));
    }

    public function testCoolerPhoneAndStrongerGlassScoreHigher(): void
    {
        $s = self::score(['max_temp_c' => 48.0, 'glass' => 'gorilla3', 'water_rating' => 54], ['max_temp_c' => 42.0, 'glass' => 'gorilla7i', 'water_rating' => 54], ['max_temp_c' => 36.0, 'glass' => 'victus2', 'water_rating' => 54]);
        self::assertSame([0.0, 5.0, 10.0], array_column($s, 'heat'));
        self::assertGreaterThan($s[0]['durability'], $s[1]['durability']);
        self::assertGreaterThan($s[1]['durability'], $s[2]['durability']);
    }

    public function testNoPhones(): void
    {
        self::assertSame([], Scorer::scoreAll([], 2026));
    }

    public function testLabTimeReplacesBatterySize(): void
    {
        [$small, $big] = self::score(['battery_mah' => 4000, 'wifi_hours' => 20, 'charge_watts' => 45], ['battery_mah' => 8000, 'wifi_hours' => 20, 'charge_watts' => 45]);
        self::assertSame($big['battery'], $small['battery']);
        self::assertSame(6.5, $small['battery'], 'the average of lab time (8.6) and charging (4.4)');
        [$small, $big] = self::score(['battery_mah' => 4000, 'wifi_hours' => null], ['battery_mah' => 8000, 'wifi_hours' => null]);
        self::assertGreaterThan($small['battery'], $big['battery'], 'without a lab time the size still counts');
    }

    public function testLabResultIsHalfOfTheCameraScore(): void
    {
        $specs = ['sensor_size' => 0.77, 'ois' => true, 'ultrawide' => true, 'video_lines' => 2160];
        [$weak, $good, $bare, $untested] = self::score($specs + ['camera_review' => 6.0], $specs + ['camera_review' => 8.0], ['camera_review' => 8.0], $specs);
        self::assertSame([8.0, 9.0], [$weak['camera'], $good['camera']]);
        self::assertSame(6.5, $bare['camera'], 'half the lab result and half average for the unknown specs');
        self::assertSame(7.5, $untested['camera'], 'a missing lab result counts as average, so an untested phone cannot beat a tested one by its specs alone');
    }

    public function testNewestStorageCountsLikeTheFastestKnownOne(): void
    {
        [$new, $old] = self::score(['storage_speed' => 'ufs4.1'], ['storage_speed' => 'ufs4.0']);
        self::assertSame($old['performance'], $new['performance']);
        [$fast, $slow] = self::score(['storage_speed' => 'ufs4.1'], ['storage_speed' => 'ufs2.2']);
        self::assertGreaterThan($slow['performance'], $fast['performance']);
        [$iphone, $old] = self::score(['storage_speed' => 'nvme'], ['storage_speed' => 'ufs4.0']);
        self::assertSame($old['performance'], $iphone['performance']);
    }
}
