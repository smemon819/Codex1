<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** "Best for" and "Not good for" labels. They come only from the scores, by fixed rules. */
final class Labels
{
    private const ENOUGH = 0.75;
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
     * How much stands behind a score: 'enough' to call it a win, only 'part', or 'none' when the score is just the average.
     */
    public static function basis(Phone $phone, string $score): string
    {
        $share = match (true) {
            $score === 'value' => 1,
            $score === 'fiveg' => $phone->get('network') === '4G' || $phone->get('bands_5g') !== null ? 1 : 0,
            default => self::share($phone, self::FACTS[$score]),
        };
        return $share >= self::ENOUGH ? 'enough' : ($share > 0 ? 'part' : 'none');
    }

    /** @param list<string> $facts */
    private static function share(Phone $phone, array $facts): float
    {
        return count(array_filter($facts, fn (string $f) => $phone->get($f) !== null)) / count($facts);
    }

    /**
     * @param array<string, float|string> $scores one row of Scorer::scoreAll()
     * @return array{best: list<string>, strongest: ?string, weak: ?string} strongest is set only when no score earns "best"
     */
    public static function pick(Phone $phone, array $scores): array
    {
        $known = [];
        foreach (self::FACTS as $name => $facts) {
            if (self::share($phone, $facts) >= self::ENOUGH) {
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
