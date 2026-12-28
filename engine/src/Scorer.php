<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Works out 0 to 10 scores on fixed scales, so adding one phone does not move the others. Only value compares phones. */
final class Scorer
{
    public const NAMES = ['camera', 'performance', 'battery', 'heat', 'durability', 'longevity', 'fiveg', 'value'];

    /** Input => [worth 0 points, worth 10 points]. */
    private const SCALES = [
        'camera' => ['sensor_size' => [0.30, 0.77], 'ois' => [0, 1], 'ultrawide' => [0, 1], 'video_lines' => [720, 2160], 'camera_review' => [0, 10]],
        'performance' => ['benchmark' => [200000, 1500000], 'ram_gb' => [2, 12], 'storage_speed' => [0, 4]],
        'battery' => ['battery_mah' => [4000, 7500], 'charge_watts' => [10, 90], 'wifi_hours' => [8, 22]],
        'heat' => ['max_temp_c' => [48, 36]],
        'durability' => ['glass' => [0, 6], 'water_rating' => [50, 68]],
        'longevity' => ['update_years_left' => [0, 6]],
    ];
    public const STORAGE = ['emmc5.1' => 0, 'ufs2.2' => 1, 'ufs3.0' => 2, 'ufs3.1' => 3, 'ufs4.0' => 4, 'ufs4.1' => 4, 'nvme' => 4];
    public const GLASS = ['gorilla3' => 1, 'gorilla5' => 2, 'gorilla7i' => 3, 'victus' => 4, 'victus_plus' => 5, 'victus2' => 6];
    private const BANDS = ['n78' => 4, 'n41' => 4, 'n40' => 1, 'n28' => 1];
    private const NEUTRAL = 5.0;
    private const ISSUE_PENALTY = 3.0;

    /**
     * @param list<Phone> $phones
     * @return array<string, array<string, float|string>> scores by phone id, plus 'confidence'
     */
    public static function scoreAll(array $phones, int $year): array
    {
        $scores = [];
        $worth = $range = [];
        foreach ($phones as $phone) {
            $row = [];
            $seen = $total = 0;
            foreach (self::SCALES as $score => $scales) {
                $sum = 0.0;
                $counted = count($scales);
                // A lab camera result counts as much as all the camera specs together.
                $labWeight = $score === 'camera' && $phone->get('camera_review') !== null ? count($scales) - 1 : 1;
                $counted += $labWeight - 1;
                foreach ($scales as $input => [$zero, $ten]) {
                    $total++;
                    $value = self::number($phone, $input, $year);
                    $seen += $value === null ? 0 : 1;
                    // A lab time already shows what the battery size gives in real use.
                    if ($input === 'battery_mah' && $phone->get('wifi_hours') !== null) {
                        $counted--;
                        continue;
                    }
                    // An unknown input counts as average, so a gap can neither win nor lose.
                    $weight = $input === 'camera_review' ? $labWeight : 1;
                    $sum += $weight * ($value === null ? self::NEUTRAL : max(0.0, min(10.0, ($value - $zero) / ($ten - $zero) * 10)));
                }
                $row[$score] = $sum / $counted;
            }
            if ($phone->hasActiveIssue()) {
                $row['longevity'] = max(0.0, $row['longevity'] - self::ISSUE_PENALTY);
            }

            $total++;
            $seen += $phone->get('network') === '4G' || $phone->get('bands_5g') !== null ? 1 : 0;
            $row['fiveg'] = self::fiveG($phone);

            $price = $phone->get('shop_price');
            $worth[$phone->id] = $price ? array_sum($row) / $price : null;
            if ($price && $phone->get('stock') === 'in_stock') {
                $range[] = $worth[$phone->id];
            }
            $share = $seen / $total;
            $row['confidence'] = $share >= 0.8 ? 'high' : ($share >= 0.5 ? 'medium' : 'low');
            $scores[$phone->id] = $row;
        }

        // Only phones people can buy set the value scale.
        foreach ($scores as $id => &$row) {
            $flat = $worth[$id] === null || !$range || max($range) <= min($range);
            $row['value'] = $flat ? self::NEUTRAL : max(0.0, min(10.0, ($worth[$id] - min($range)) / (max($range) - min($range)) * 10));
            foreach (self::NAMES as $name) {
                $row[$name] = round($row[$name], 1);
            }
        }
        return $scores;
    }

    private static function number(Phone $phone, string $input, int $year): ?float
    {
        if ($input === 'update_years_left') {
            $until = $phone->get('updates_until');
            return $until === null ? null : (float) ($until - $year);
        }
        $value = $phone->get($input);
        if ($value === null) {
            return null;
        }
        if ($input === 'storage_speed') {
            return isset(self::STORAGE[$value]) ? (float) self::STORAGE[$value] : null;
        }
        if ($input === 'glass') {
            return isset(self::GLASS[$value]) ? (float) self::GLASS[$value] : null;
        }
        return (float) $value;
    }

    private static function fiveG(Phone $phone): float
    {
        if ($phone->get('network') === '4G') {
            return 0.0;
        }
        $bands = $phone->get('bands_5g');
        if ($bands === null) {
            return self::NEUTRAL;
        }
        return (float) array_sum(array_intersect_key(self::BANDS, array_flip($bands)));
    }
}
