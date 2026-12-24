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
     * Offers to show: in stock, fresh and not marked non-PTA, cheapest first.
     *
     * @param list<array<string, mixed>> $offers
     * @return list<array<string, mixed>>
     */
    public static function visible(array $offers, \DateTimeImmutable $today): array
    {
        $offers = array_filter($offers, function (array $o) use ($today): bool {
            $age = (new \DateTimeImmutable($o['checked']))->diff($today);
            return $o['stock'] === 'in_stock' && $o['pta'] !== false && !$age->invert && $age->days <= self::FRESH_DAYS;
        });
        usort($offers, fn (array $a, array $b) => [$a['price'], $a['shop']] <=> [$b['price'], $b['shop']]);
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
            $gap = self::below($offer['shop'], $new);
            if ($gap && self::warns($gap, self::below($offer['shop'], $old))) {
                $holds[] = "$name is more than 25% cheaper than every other shop";
            }
        }
        return $holds;
    }

    /**
     * A gap above 25% needs a person once. After that it warns again only when it grows by 5 points or more.
     *
     * @param array{int, int} $gap the difference and the price it is compared with
     * @param ?array{int, int} $before
     */
    public static function warns(array $gap, ?array $before): bool
    {
        [$difference, $base] = $gap;
        if ($difference * 4 <= $base) {
            return false;
        }
        [$oldDifference, $oldBase] = $before ?? [0, 1];
        return $oldDifference * 4 <= $oldBase || ($difference * $oldBase - $oldDifference * $base) * 20 >= $base * $oldBase;
    }

    /** @return ?array{int, int} how far this shop is below the cheapest other shop with stock */
    private static function below(string $shop, array $offers): ?array
    {
        $prices = array_column(array_filter($offers, fn (array $o) => $o['stock'] === 'in_stock'), 'price', 'shop');
        $own = $prices[$shop] ?? null;
        unset($prices[$shop]);
        return $own === null || !$prices ? null : [min($prices) - $own, min($prices)];
    }
}
