<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Picks up to 3 phones for each of the 3 result groups. */
final class Finder
{
    private const SIZE = 3;
    private const MAIN = [
        'camera' => ['camera'],
        'gaming' => ['performance'],
        'battery' => ['battery'],
        'long_life' => ['longevity'],
        'parents' => ['battery', 'longevity'],
        'student_work' => ['value'],
    ];

    /**
     * @param list<Phone> $phones
     * @param array{budget: int, need: string, needs_5g?: bool, min_storage?: int, brand?: string} $wants
     * @return array{best: list<string>, cheaper: list<string>, longest: list<string>} phone ids
     */
    public static function find(array $phones, array $wants, \DateTimeImmutable $today): array
    {
        if (!isset(self::MAIN[$wants['need']])) {
            throw new \InvalidArgumentException("Unknown need: {$wants['need']}");
        }
        $scores = Scorer::scoreAll($phones, (int) $today->format('Y'));
        $match = $long = $fit = [];
        foreach ($phones as $phone) {
            if (self::fits($phone, $wants, $today)) {
                $fit[$phone->id] = $phone;
                // A phone we know little about ranks after the others, whatever its score.
                $known = $scores[$phone->id]['confidence'] !== 'low';
                $match[$phone->id] = [$known, self::match($scores[$phone->id], $wants['need'])];
                $long[$phone->id] = [$known, ($scores[$phone->id]['longevity'] + $scores[$phone->id]['durability']) / 2];
            }
        }

        $fit = self::onePerModel($fit, $match);
        $best = self::pick($fit, $match);
        $left = array_diff_key($fit, array_flip($best));
        $cheaper = [];
        if ($best) {
            $limit = $fit[$best[0]]->get('shop_price') * 0.85;
            $cheaper = self::pick(array_filter($left, fn (Phone $p) => $p->get('shop_price') <= $limit), $match);
        }
        $left = array_diff_key($left, array_flip($cheaper));
        // Never call a phone long lasting when nobody has confirmed its updates.
        $left = array_filter($left, fn (Phone $p) => $p->get('updates_until') !== null);
        return ['best' => $best, 'cheaper' => $cheaper, 'longest' => self::pick($left, $long)];
    }

    /**
     * Keeps the variant that suits the need best, so one phone never fills several places.
     *
     * @param array<string, Phone> $phones
     * @param array<string, array{bool, float}> $rank
     * @return array<string, Phone>
     */
    private static function onePerModel(array $phones, array $rank): array
    {
        $kept = [];
        foreach ($phones as $phone) {
            $other = $kept[$phone->model] ?? null;
            if ($other === null || [$rank[$phone->id], $other->get('shop_price')] > [$rank[$other->id], $phone->get('shop_price')]) {
                $kept[$phone->model] = $phone;
            }
        }
        return array_combine(array_column($kept, 'id'), $kept);
    }

    /** @param array<string, float|string> $scores */
    public static function match(array $scores, string $need): float
    {
        $main = self::MAIN[$need];
        $others = array_diff(Scorer::NAMES, $main);
        $sum = 0.0;
        foreach (Scorer::NAMES as $name) {
            $sum += $scores[$name] * (in_array($name, $main, true) ? 0.5 / count($main) : 0.5 / count($others));
        }
        return round($sum, 2);
    }

    /** @param array<string, mixed> $wants */
    private static function fits(Phone $phone, array $wants, \DateTimeImmutable $today): bool
    {
        return $phone->get('stock') === 'in_stock'
            && $phone->hasFreshPrice($today)
            && $phone->get('shop_price') <= $wants['budget']
            && (empty($wants['needs_5g']) || $phone->get('network') === '5G')
            && ($phone->get('storage_gb') ?? 0) >= ($wants['min_storage'] ?? 0)
            && (empty($wants['brand']) || strcasecmp($phone->brand, $wants['brand']) === 0);
    }

    /**
     * Highest rank first; the cheaper phone wins a tie. A phone with an active issue never leads a group.
     *
     * @param array<string, Phone> $phones
     * @param array<string, array{bool, float}> $rank
     * @return list<string>
     */
    private static function pick(array $phones, array $rank): array
    {
        uasort($phones, fn (Phone $a, Phone $b) => [$rank[$b->id], $a->get('shop_price'), $a->id] <=> [$rank[$a->id], $b->get('shop_price'), $b->id]);
        foreach ($phones as $id => $phone) {
            if (!$phone->hasActiveIssue()) {
                return array_slice(array_values(array_unique([$id, ...array_keys($phones)])), 0, self::SIZE);
            }
        }
        return [];
    }
}
