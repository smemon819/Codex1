<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Decides whether a proposed record is published, held for a person, or rejected. */
final class Checker
{
    public const BRAND_SITES = ['samsung.com', 'vivo.com', 'mi.com', 'infinixmobility.com', 'tecno-mobile.com', 'tecno.com'];

    /** Lab results are only comparable when one tester made them all. */
    public const LAB_SITE = 'notebookcheck.net';
    public const LAB_FACTS = ['wifi_hours', 'max_temp_c', 'camera_review'];

    /** Lowest and highest believable value. Anything outside is a reading mistake. */
    private const RANGES = [
        'ram_gb' => [1, 32], 'storage_gb' => [8, 2048], 'battery_mah' => [2000, 15000], 'charge_watts' => [5, 300],
        'sensor_size' => [0.1, 1.2], 'video_lines' => [480, 4320], 'benchmark' => [50000, 10000000], 'camera_review' => [0, 10],
        'wifi_hours' => [1, 80], 'max_temp_c' => [20, 70], 'updates_until' => [2020, 2050], 'water_rating' => [50, 69], 'covers' => [1, 500],
    ];

    /** @return array{decision: 'publish'|'hold'|'reject', reasons: list<string>} */
    public static function check(?Phone $old, Phone $new): array
    {
        $errors = self::errors($new);
        if ($errors) {
            return ['decision' => 'reject', 'reasons' => $errors];
        }
        $holds = self::holds($old, $new);
        return ['decision' => $holds ? 'hold' : 'publish', 'reasons' => $holds];
    }

    /** @return list<string> */
    private static function errors(Phone $phone): array
    {
        $errors = [];
        foreach ($phone->facts as $name => $fact) {
            if (!preg_match('#^https://#', $fact['source'] ?? '')) {
                $errors[] = "$name has no source link";
            }
            $date = $fact['checked'] ?? '';
            if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $date, $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
                $errors[] = "$name has no valid date";
            }
            $error = self::valueError($name, $fact['value'] ?? null);
            if ($error !== null) {
                $errors[] = "$name $error";
            }
        }
        foreach (['list_price', 'shop_price'] as $name) {
            $price = $phone->get($name);
            if (!is_int($price) || $price <= 0) {
                $errors[] = "$name is not a valid price";
            }
        }
        if (!in_array($phone->get('stock'), Phone::STOCK, true)) {
            $errors[] = 'stock is not a known value';
        }
        if (!in_array($phone->get('network'), ['4G', '5G'], true)) {
            $errors[] = 'network is not a known value';
        }
        if ($phone->get('bands_5g') !== null && !self::isOn($phone->facts['bands_5g']['source'] ?? '', self::BRAND_SITES)) {
            $errors[] = '5G bands must come from the brand site';
        }
        foreach (self::LAB_FACTS as $name) {
            if ($phone->get($name) !== null && !self::isOn($phone->facts[$name]['source'] ?? '', [self::LAB_SITE])) {
                $errors[] = "$name must come from " . self::LAB_SITE;
            }
        }
        foreach ($phone->offers as $offer) {
            array_push($errors, ...Offers::errors($offer));
        }
        foreach ($phone->issues as $issue) {
            if (!isset($issue['key'], $issue['status'], $issue['owners'], $issue['sources']) || !is_int($issue['owners']) || !is_array($issue['sources'])) {
                $errors[] = 'a common issue is incomplete';
                continue;
            }
            if (!in_array($issue['status'], ['active', 'fixed'], true)) {
                $errors[] = "issue {$issue['key']} has an unknown status";
            }
            $hosts = array_unique(array_filter(array_map(fn ($s) => is_string($s) ? self::host($s) : '', $issue['sources'])));
            if ($issue['owners'] < 5 || count($hosts) < 2) {
                $errors[] = "issue {$issue['key']} needs 5 owners and 2 sources";
            }
        }
        return $errors;
    }

    /** @return list<string> */
    private static function holds(?Phone $old, Phone $new): array
    {
        $holds = [];
        if ($old === null) {
            $holds[] = 'new phone';
        } elseif ($old->variant !== $new->variant) {
            $holds[] = 'variant changed';
        } else {
            // With offers, the cheapest shop may change from week to week. Offers::holds() compares each shop with itself.
            foreach ($new->offers ? ['list_price'] : ['list_price', 'shop_price'] as $name) {
                $before = $old->get($name);
                $sameSource = self::host($old->facts[$name]['source']) === self::host($new->facts[$name]['source']);
                if (!$sameSource) {
                    $holds[] = "$name comes from a different source";
                } elseif (abs($new->get($name) - $before) * 10 >= $before) {
                    $holds[] = "$name changed by 10% or more";
                }
            }
            // Hardware does not change after launch, so an edited spec means one of the two values is wrong.
            foreach (array_diff(array_keys($old->facts), ['list_price', 'shop_price', 'stock']) as $name) {
                if ($new->get($name) === null) {
                    $holds[] = "$name was removed";
                } elseif ($new->get($name) !== $old->get($name)) {
                    $holds[] = "$name changed";
                }
            }
        }
        array_push($holds, ...Offers::holds($old->offers ?? [], $new->offers));
        if (Offers::warns(self::gap($new), $old ? self::gap($old) : null)) {
            $holds[] = 'list and shop price differ by more than 25%';
        }
        $before = array_column($old->issues ?? [], 'status', 'key');
        $after = array_column($new->issues, 'status', 'key');
        foreach ($after as $key => $status) {
            if (!isset($before[$key])) {
                $holds[] = "new common issue: $key";
            } elseif ($before[$key] !== $status) {
                $holds[] = "issue status changed: $key";
            }
        }
        foreach (array_diff_key($before, $after) as $key => $status) {
            $holds[] = "common issue removed: $key";
        }
        return $holds;
    }

    /** @return array{int, int} */
    private static function gap(Phone $phone): array
    {
        return [abs($phone->get('list_price') - $phone->get('shop_price')), $phone->get('list_price')];
    }

    /** Prices, stock and network have their own checks in errors(). */
    private static function valueError(string $name, mixed $value): ?string
    {
        if (isset(self::RANGES[$name])) {
            [$low, $high] = self::RANGES[$name];
            $ok = (is_int($value) || is_float($value)) && $value >= $low && $value <= $high;
        } else {
            $ok = match ($name) {
                'list_price', 'shop_price', 'stock', 'network' => true,
                'ois', 'ultrawide', 'zoom', 'memory_card', 'nfc' => is_bool($value),
                'screen_type' => in_array($value, ['amoled', 'lcd'], true),
                'glass' => is_string($value) && isset(Scorer::GLASS[$value]),
                'storage_speed' => is_string($value) && isset(Scorer::STORAGE[$value]),
                'bands_5g' => is_array($value) && $value !== [] && array_filter($value, fn ($b) => !is_string($b) || !preg_match('/^n\d{1,3}$/', $b)) === [],
                default => null,
            };
        }
        return $ok === null ? 'is not a known fact' : ($ok ? null : 'is not a valid value');
    }

    private static function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    /** @param list<string> $sites */
    private static function isOn(string $url, array $sites): bool
    {
        foreach ($sites as $site) {
            if (self::host($url) === $site || str_ends_with(self::host($url), ".$site")) {
                return true;
            }
        }
        return false;
    }
}
