<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/**
 * Puts one change into a phone that may have changed since.
 * Each shop's offer is its own part, and everything else together is one part, so new prices and new text never undo each other.
 */
final class Merge
{
    private const OFFER = ['shop', 'price', 'stock', 'pta', 'url'];

    /** True when only the dates of the shop checks differ. */
    public static function same(array $a, array $b): bool
    {
        if (self::content($a) !== self::content($b)) {
            return false;
        }
        foreach ($a['variants'] as $i => $size) {
            [$x, $y] = [self::byShop($size), self::byShop($b['variants'][$i])];
            foreach ($x + $y as $shop => $offer) {
                if (!self::sameOffer($x[$shop] ?? null, $y[$shop] ?? null)) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function sameOffer(?array $a, ?array $b): bool
    {
        $parts = fn (?array $o): ?array => $o === null ? null : array_map(fn (string $key) => $o[$key] ?? null, self::OFFER);
        return $parts($a) === $parts($b);
    }

    /** @return ?array the live phone with the change from $old to $new in it, or null when the same part has changed since */
    public static function apply(?array $live, ?array $old, array $new): ?array
    {
        if ($live === null || $old === null) {
            return $live === $old ? $new : null;
        }
        $row = $live;
        if (self::content($old) !== self::content($new)) {
            if (self::content($live) !== self::content($old)) {
                return null;
            }
            $row = $new;
        }
        [$liveSizes, $oldSizes, $newSizes] = array_map(fn (array $r) => array_column($r['variants'], null, 'variant'), [$live, $old, $new]);
        foreach ($row['variants'] as $i => $size) {
            $name = $size['variant'];
            [$is, $was, $wanted] = [self::byShop($liveSizes[$name] ?? []), self::byShop($oldSizes[$name] ?? []), self::byShop($newSizes[$name] ?? [])];
            $offers = [];
            foreach ($is + $wanted + $was as $shop => $ignored) {
                [$a, $b, $c] = [$is[$shop] ?? null, $was[$shop] ?? null, $wanted[$shop] ?? null];
                if (self::sameOffer($b, $c)) {
                    $offers[] = $a;
                } elseif (self::sameOffer($a, $b)) {
                    $offers[] = $c;
                } else {
                    return null;
                }
            }
            $offers = array_values(array_filter($offers));
            if ($offers || isset($size['offers'])) {
                $row['variants'][$i]['offers'] = $offers;
            }
        }
        return $row;
    }

    /** Keeps a live offer that was checked later than the one in $row, so an old file cannot bring back old prices. */
    public static function keepNewer(array $live, array $row): array
    {
        $sizes = array_column($live['variants'], null, 'variant');
        foreach ($row['variants'] as $i => $size) {
            $is = self::byShop($sizes[$size['variant']] ?? []);
            foreach ($size['offers'] ?? [] as $j => $offer) {
                if (($is[$offer['shop']]['checked'] ?? '') > $offer['checked']) {
                    $row['variants'][$i]['offers'][$j] = $is[$offer['shop']];
                }
            }
        }
        return $row;
    }

    /** @return array<string, array<string, mixed>> */
    private static function byShop(array $size): array
    {
        return array_column($size['offers'] ?? [], null, 'shop');
    }

    private static function content(array $row): array
    {
        foreach ($row['variants'] as $i => $size) {
            unset($row['variants'][$i]['offers']);
        }
        return $row;
    }
}
