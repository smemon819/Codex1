<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** "Best for" and "Not good for" labels. They come only from the scores, by fixed rules. */
final class Labels
{
    private const FACTS = [
        'camera' => ['sensor_size', 'ois', 'ultrawide', 'video_lines', 'camera_review'],
        'performance' => ['benchmark', 'ram_gb', 'storage_speed'],
        'battery' => ['battery_mah', 'charge_watts', 'wifi_hours'],
        'heat' => ['max_temp_c'],
        'durability' => ['glass', 'water_rating'],
        'longevity' => ['updates_until'],
        'fiveg' => ['network', 'bands_5g'],
    ];

    /**
     * @param array<string, float|string> $scores one row of Scorer::scoreAll()
     * @return array{best: list<string>, strongest: ?string, weak: ?string} strongest is set only when no score earns "best"
     */
    public static function pick(Phone $phone, array $scores): array
    {
        $known = [];
        foreach (self::FACTS as $name => $facts) {
            $have = count(array_filter($facts, fn (string $f) => $phone->get($f) !== null));
            if ($have / count($facts) >= 0.75) {
                $known[$name] = $scores[$name];
            }
        }
        arsort($known);
        $best = array_slice(array_keys(array_filter($known, fn (float $s) => $s >= 7)), 0, 3);
        $weak = array_key_last($known);
        $strongest = $best ? null : array_key_first(array_filter($known, fn (float $s) => $s >= 4));
        return ['best' => $best, 'strongest' => $strongest, 'weak' => $weak !== null && $known[$weak] <= 3 ? $weak : null];
    }
}
