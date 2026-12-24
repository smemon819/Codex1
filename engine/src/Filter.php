<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** The phone list filters. A phone matches only if one single size passes every filter. */
final class Filter
{
    public const FEATURES = [
        '5g' => ['network', '5G'],
        '5g_confirmed' => ['bands_5g', ['n78', 'n41']],
        'amoled' => ['screen_type', 'amoled'],
        'ois' => ['ois', true],
        'ultrawide' => ['ultrawide', true],
        'zoom' => ['zoom', true],
        'memory_card' => ['memory_card', true],
        'nfc' => ['nfc', true],
        'fast_charge' => ['charge_watts', 45],
        'water' => ['water_rating', 67],
        'long_updates' => ['updates_until', null],
    ];

    /**
     * @param list<Phone> $phones
     * @param array{brand?: list<string>, min?: int, max?: int, ram?: int, storage?: int, in_stock?: bool, features?: list<string>} $wants
     * @return array{sizes: array<string, list<Phone>>, unknown: int} matching sizes by model, and how many phones were left out only because a fact is not confirmed
     */
    public static function apply(array $phones, array $wants, \DateTimeImmutable $today): array
    {
        $sizes = $unsure = [];
        foreach ($phones as $phone) {
            $result = self::matches($phone, $wants, $today);
            if ($result === true) {
                $sizes[$phone->model][] = $phone;
            } elseif ($result === null) {
                $unsure[$phone->model] = true;
            }
        }
        return ['sizes' => $sizes, 'unknown' => count(array_diff_key($unsure, $sizes))];
    }

    /** True or false, or null when it fails only because a fact is unknown. */
    private static function matches(Phone $phone, array $wants, \DateTimeImmutable $today): ?bool
    {
        $brands = array_map(strtolower(...), $wants['brand'] ?? []);
        $price = $phone->hasFreshPrice($today) ? $phone->get('shop_price') : null;
        $priced = isset($wants['min']) || isset($wants['max']);
        if (($brands && !in_array(strtolower($phone->brand), $brands, true))
            || ($phone->get('ram_gb') ?? 0) < ($wants['ram'] ?? 0)
            || ($phone->get('storage_gb') ?? 0) < ($wants['storage'] ?? 0)
            || (!empty($wants['in_stock']) && $phone->get('stock') !== 'in_stock')
            || ($priced && ($price === null || $price < ($wants['min'] ?? 0) || $price > ($wants['max'] ?? PHP_INT_MAX)))
        ) {
            return false;
        }
        $sure = true;
        foreach ($wants['features'] ?? [] as $feature) {
            [$fact, $need] = self::FEATURES[$feature] ?? throw new \InvalidArgumentException("Unknown feature: $feature");
            $value = $phone->get($fact);
            if ($value === null) {
                // A 4G phone has no 5G bands to confirm, so it fails instead of being unknown.
                if ($feature === '5g_confirmed' && $phone->get('network') === '4G') {
                    return false;
                }
                $sure = false;
                continue;
            }
            $ok = match (true) {
                $feature === 'long_updates' => $value >= (int) $today->format('Y') + 5,
                is_array($need) => (bool) array_intersect($need, $value),
                is_int($need) => $value >= $need,
                default => $value === $need,
            };
            if (!$ok) {
                return false;
            }
        }
        return $sure ? true : null;
    }
}
