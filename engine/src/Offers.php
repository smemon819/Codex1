<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Prices of one exact size in different shops. */
final class Offers
{
    public const FRESH_DAYS = 14;

    /** Shops we may show. Add a shop only when its terms allow showing its prices. */
    public const SHOPS = [
        'priceoye' => ['name' => 'PriceOye', 'site' => 'priceoye.pk'],
        'mega' => ['name' => 'Mega.pk', 'site' => 'mega.pk'],
        'samsung' => ['name' => 'Samsung Store', 'site' => 'samsung.com'],
        'techroid' => ['name' => 'Techroid', 'site' => 'techroid.com'],
        'shophive' => ['name' => 'Shophive', 'site' => 'shophive.com'],
        'advance' => ['name' => 'Advance Telecom', 'site' => 'advancetelecom.com.pk'],
    ];

    /** Shops we link to without a price: their terms or their site stop us reading prices, or they show none. Empty brands means all. */
    public const LINKS = [
        'daraz' => ['name' => 'Daraz', 'url' => 'https://www.daraz.pk/', 'brands' => []],
        'mistore' => ['name' => 'Mistore', 'url' => 'https://mistore.pk/', 'brands' => ['Xiaomi']],
        'telemart' => ['name' => 'Telemart', 'url' => 'https://telemart.pk/', 'brands' => []],
        'bawany' => ['name' => 'Bawany Mobile', 'url' => 'https://www.bawanymobile.com/shop', 'brands' => ['Infinix', 'Oppo', 'Realme', 'Samsung', 'Tecno', 'Vivo']],
    ];

    /** @return list<string> problems that make an offer unusable */
    public static function errors(array $offer): array
    {
        $shop = self::SHOPS[$offer['shop'] ?? ''] ?? null;
        if ($shop === null) {
            return ['unknown shop'];
        }
        $errors = [];
        $host = preg_replace('/^www\./', '', (string) parse_url((string) ($offer['url'] ?? ''), PHP_URL_HOST));
        if (!str_starts_with((string) ($offer['url'] ?? ''), 'https://') || $host !== $shop['site']) {
            $errors[] = "{$shop['name']} link is not on {$shop['site']}";
        }
        if (!is_int($offer['price'] ?? null) || $offer['price'] <= 0) {
            $errors[] = "{$shop['name']} price is not valid";
        }
        if (!in_array($offer['stock'] ?? null, Phone::STOCK, true)) {
            $errors[] = "{$shop['name']} stock is not a known value";
        }
        // null means the shop does not say. A missing key means nobody looked.
        if (!array_key_exists('pta', $offer) || !in_array($offer['pta'], [true, false, null], true)) {
            $errors[] = "{$shop['name']} PTA status is missing";
        }
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', (string) ($offer['checked'] ?? ''), $d) || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
            $errors[] = "{$shop['name']} date is not valid";
        }
        return $errors;
    }

    /**
     * Offers to show: fresh and not marked non-PTA, in stock first, then cheapest.
     *
     * @param list<array<string, mixed>> $offers
     * @return list<array<string, mixed>>
     */
    public static function visible(array $offers, \DateTimeImmutable $today): array
    {
        $offers = array_filter($offers, function (array $o) use ($today): bool {
            $age = (new \DateTimeImmutable($o['checked']))->diff($today);
            return $o['pta'] !== false && !$age->invert && $age->days <= self::FRESH_DAYS;
        });
        usort($offers, fn (array $a, array $b) => [$a['stock'] !== 'in_stock', $a['price'], $a['shop']] <=> [$b['stock'] !== 'in_stock', $b['price'], $b['shop']]);
        return $offers;
    }

    /**
     * The offer that sets the phone's price. It must come from a shop that says the phone is PTA approved.
     *
     * @param list<array<string, mixed>> $offers
     * @return ?array<string, mixed>
     */
    public static function best(array $offers, \DateTimeImmutable $today): ?array
    {
        return array_values(array_filter(self::visible($offers, $today), fn (array $o) => $o['pta'] === true))[0] ?? null;
    }

    /** @return array<string, array{name: string, url: string, brands: list<string>}> */
    public static function linksFor(string $brand): array
    {
        return array_filter(self::LINKS, fn (array $l) => !$l['brands'] || in_array(strtolower($brand), array_map(strtolower(...), $l['brands']), true));
    }

    /**
     * Reasons for a person to look: a big move in one shop, or one shop far cheaper than the others.
     *
     * @param list<array<string, mixed>> $old
     * @param list<array<string, mixed>> $new
     * @return list<string>
     */
    public static function holds(array $old, array $new): array
    {
        $before = array_column($old, 'price', 'shop');
        $holds = [];
        foreach ($new as $offer) {
            $name = self::SHOPS[$offer['shop']]['name'];
            $was = $before[$offer['shop']] ?? null;
            if ($was !== null && abs($offer['price'] - $was) * 10 >= $was) {
                $holds[] = "$name price changed by 10% or more";
            }
            $others = array_column(array_filter($new, fn (array $o) => $o['shop'] !== $offer['shop'] && $o['stock'] === 'in_stock'), 'price');
            if ($others && $offer['stock'] === 'in_stock' && $offer['price'] * 4 < min($others) * 3) {
                $holds[] = "$name is more than 25% cheaper than every other shop";
            }
        }
        return $holds;
    }
}
