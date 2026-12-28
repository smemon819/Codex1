<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Filter;
use PhoneAdvisor\Scorer;

/** Reads the page address. Anything unexpected is dropped, so a bad link shows the page without that filter. */
final class Request
{
    public const RAM = [4, 6, 8, 12];
    public const STORAGE = [64, 128, 256, 512];
    public const RANGES = [[null, 40000], [40000, 60000], [60000, 100000], [100000, 150000], [150000, 300000], [300000, null]];
    public const NEEDS = ['camera', 'gaming', 'battery', 'long_life', 'parents', 'student_work'];
    private const WORDS = ['q', 'brand', 'min', 'max', 'ram', 'storage', 'f', 'sort', 'budget', 'need', '5g', 'used', 'a', 'b', 'c'];

    /** True when the address holds one of our own words. Tracking words such as fbclid do not count. */
    public static function isUsed(): bool
    {
        return self::own() !== [];
    }

    /** @return array<string, mixed> only our own words from the address */
    public static function own(): array
    {
        return array_intersect_key(wp_unslash($_GET), array_flip(self::WORDS));
    }

    /** Adds words to an address, with lists as f[]=a&f[]=b. */
    public static function address(string $url, array $query): string
    {
        return $query ? $url . '?' . preg_replace('/%5B\d+%5D/', '%5B%5D', http_build_query($query, '', '&', PHP_QUERY_RFC3986)) : $url;
    }

    /**
     * @param array<string, mixed> $in
     * @param list<string> $brands
     * @return array{q: string, brand: list<string>, min: ?int, max: ?int, ram: ?int, storage: ?int, f: list<string>, sort: string}
     */
    public static function list(array $in, array $brands): array
    {
        return [
            'q' => is_string($in['q'] ?? null) ? trim(mb_substr(sanitize_text_field($in['q']), 0, 80)) : '',
            'brand' => self::known($in['brand'] ?? null, $brands),
            'min' => self::rupees($in['min'] ?? null),
            'max' => self::rupees($in['max'] ?? null),
            'ram' => self::size($in['ram'] ?? null, self::RAM),
            'storage' => self::size($in['storage'] ?? null, self::STORAGE),
            'f' => self::known($in['f'] ?? null, array_keys(Filter::FEATURES)),
            'sort' => self::known([$in['sort'] ?? null], ['price', ...Scorer::NAMES])[0] ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $in
     * @param list<string> $brands
     * @return array{budget: ?int, need: ?string, 5g: bool, storage: ?int, brand: ?string, used: bool, asked: bool}
     */
    public static function finder(array $in, array $brands): array
    {
        return [
            'budget' => self::rupees($in['budget'] ?? null),
            'need' => self::known([$in['need'] ?? null], self::NEEDS)[0] ?? null,
            '5g' => ($in['5g'] ?? '') === '1',
            'storage' => self::size($in['storage'] ?? null, self::STORAGE),
            'brand' => self::known([$in['brand'] ?? null], $brands)[0] ?? null,
            'used' => ($in['used'] ?? '') === '1',
            'asked' => isset($in['budget']) || isset($in['need']),
        ];
    }

    /**
     * @param array<string, mixed> $in
     * @param array<string, mixed> $rows
     * @return array{ids: list<string>, ignored: bool}
     */
    public static function compare(array $in, array $rows): array
    {
        $asked = array_filter([$in['a'] ?? '', $in['b'] ?? '', $in['c'] ?? ''], fn (mixed $id) => $id !== '');
        $ids = array_values(array_unique(array_filter($asked, fn (mixed $id) => is_string($id) && isset($rows[$id]))));
        return ['ids' => $ids, 'ignored' => count($ids) < count($asked)];
    }

    /** @return list<string> */
    private static function known(mixed $values, array $allowed): array
    {
        return is_array($values) ? array_values(array_intersect($allowed, array_filter($values, is_string(...)))) : [];
    }

    /** Accepts 80000 and 80,000. */
    private static function rupees(mixed $value): ?int
    {
        $value = is_string($value) ? preg_replace('/[\s,]/', '', $value) : '';
        return preg_match('/^[1-9]\d{2,6}$/', $value) ? (int) $value : null;
    }

    private static function size(mixed $value, array $allowed): ?int
    {
        return is_string($value) && in_array($value, array_map(strval(...), $allowed), true) ? (int) $value : null;
    }
}
