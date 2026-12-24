<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Labels;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;

/** Prepares the data of a page and draws its template. */
final class View
{
    /** Today in the site's time zone. Test sites can fix the date in wp-config.php. */
    public static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(defined('PHONE_ADVISOR_TODAY') ? PHONE_ADVISOR_TODAY : current_datetime()->format('Y-m-d'));
    }

    /** @param array<string, array<string, mixed>> $rows live rows by id */
    public static function render(string $page, string $lang, array $rows, string $id = ''): string
    {
        $today = self::today();
        $phones = array_map(fn (array $row): array => Phone::fromModel($row, $today), $rows);
        $scores = Scorer::scoreAll(array_merge(...array_values($phones ?: [[]])), (int) $today->format('Y'));
        $t = fn (string $key, array $fill = []): string => Words::get($key, $lang, $fill);
        $data = $page === 'phone' ? self::phone($rows[$id], $phones[$id], $scores, $lang) : ['cards' => self::cards($rows, $phones, $scores)];
        return self::template($page, $data + ['t' => $t, 'lang' => $lang]);
    }

    /** @param ?array<string, mixed> $row */
    public static function title(string $page, string $lang, ?array $row): string
    {
        $title = $row ? Words::get('phone_title', $lang, ['name' => $row['name']]) : Words::get('list_title', $lang);
        return $title . ' - ' . get_bloginfo('name');
    }

    /** @param ?array<string, mixed> $row */
    public static function description(string $page, string $lang, ?array $row): string
    {
        if (!$row) {
            return Words::get('list_description', $lang);
        }
        $offers = [];
        foreach ($row['variants'] as $variant) {
            array_push($offers, ...Offers::visible($variant['offers'] ?? [], self::today()));
        }
        $shops = count(array_unique(array_column($offers, 'shop')));
        $fill = ['name' => $row['name']] + ($offers ? ['shops' => $shops, 'price' => number_format(min(array_column($offers, 'price')))] : []);
        return Words::get(['phone_description_none', 'phone_description_one'][$shops] ?? 'phone_description', $lang, $fill);
    }

    /** Wraps text that has no Urdu letters, so names, sizes and numbers read left to right on Urdu pages. */
    public static function ltr(string $text): string
    {
        return preg_match('/\p{Arabic}/u', $text) ? esc_html($text) : '<bdi dir="ltr">' . esc_html($text) . '</bdi>';
    }

    /**
     * @param array<string, mixed> $row
     * @param list<Phone> $sizes
     * @param array<string, array<string, float|string>> $scores
     * @return array<string, mixed>
     */
    private static function phone(array $row, array $sizes, array $scores, string $lang): array
    {
        $today = self::today();
        $blocks = $gone = [];
        foreach ($sizes as $size) {
            $offers = Offers::visible($size->offers, $today);
            if (!$offers) {
                $gone[] = $size->variant;
                continue;
            }
            // Only a shop that states PTA approval can be called the lowest.
            $first = array_key_first(array_filter($offers, fn (array $o) => $o['pta'] === true));
            $best = $first === null ? null : $offers[$first];
            $blocks[] = [
                'size' => $size->variant,
                'offers' => $offers,
                'best' => count($offers) > 1 ? $best : null,
                // A cheaper shop that does not state PTA approval may stand above it.
                'word' => $first ? 'lowest_pta' : 'lowest',
                'save' => $best && isset($offers[$first + 1]) ? $offers[$first + 1]['price'] - $best['price'] : null,
                'price' => $best['price'] ?? null,
            ];
        }
        // Scores and labels follow the size with the lowest price, or the first size when none is for sale.
        $main = self::cheapest($sizes, $today) ?? $sizes[0];
        return [
            'row' => $row,
            'text' => $row['text'][$lang],
            'blocks' => $blocks,
            'gone' => $gone,
            'deal' => self::deal($blocks),
            'main' => $main,
            'scores' => $scores[$main->id],
            'labels' => Labels::pick($main, $scores[$main->id]),
            'five' => $main->get('network') === '4G' ? 'five_no' : (array_intersect(['n78', 'n41'], $main->get('bands_5g') ?? []) ? 'five_yes' : 'five_unknown'),
            'schema' => self::schema($row, $blocks, $lang),
        ];
    }

    /**
     * Phones that a shop has in stock, cheapest first.
     *
     * @return list<array{id: string, name: string, brand: string, price: int, sizes: int, labels: array<string, mixed>}>
     */
    private static function cards(array $rows, array $phones, array $scores): array
    {
        $cards = [];
        foreach ($rows as $id => $row) {
            $main = self::cheapest($phones[$id], self::today());
            if ($main) {
                $cards[] = ['id' => $id, 'name' => $row['name'], 'size' => $main->variant, 'price' => $main->get('shop_price'), 'labels' => Labels::pick($main, $scores[$main->id])];
            }
        }
        usort($cards, fn (array $a, array $b) => [$a['price'], $a['id']] <=> [$b['price'], $b['id']]);
        return $cards;
    }

    /** @param list<Phone> $sizes */
    private static function cheapest(array $sizes, \DateTimeImmutable $today): ?Phone
    {
        $sizes = array_filter($sizes, fn (Phone $p) => Offers::best($p->offers, $today) !== null);
        usort($sizes, fn (Phone $a, Phone $b) => $a->get('shop_price') <=> $b->get('shop_price'));
        return $sizes[0] ?? null;
    }

    /** A bigger size that costs at most 5% more. */
    private static function deal(array $blocks): ?array
    {
        $blocks = array_values(array_filter($blocks, fn (array $b) => $b['price'] !== null));
        foreach ($blocks as $i => $small) {
            $big = $blocks[$i + 1] ?? null;
            $extra = $big ? $big['price'] - $small['price'] : -1;
            if ($extra >= 0 && $extra <= $small['price'] * 0.05) {
                return ['big' => $big['size'], 'small' => $small['size'], 'n' => number_format($extra)];
            }
        }
        return null;
    }

    /** Facts for Google. No star rating, because we have no ratings of our own. */
    private static function schema(array $row, array $blocks, string $lang): ?string
    {
        if (!$blocks) {
            return null;
        }
        $offers = array_map(function (array $block): array {
            $prices = array_column($block['offers'], 'price');
            return ['@type' => 'AggregateOffer', 'name' => $block['size'], 'priceCurrency' => 'PKR', 'lowPrice' => min($prices), 'highPrice' => max($prices), 'offerCount' => count($prices), 'availability' => 'https://schema.org/InStock'];
        }, $blocks);
        $data = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $row['name'], 'brand' => ['@type' => 'Brand', 'name' => $row['brand']], 'url' => Router::url('phone', $lang, $row['id']), 'offers' => $offers];
        return wp_json_encode($data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $data becomes the template's variables */
    private static function template(string $name, array $data): string
    {
        return (static function () use ($name, $data): string {
            extract($data, EXTR_SKIP);
            ob_start();
            require PHONE_ADVISOR_DIR . "/templates/$name.php";
            return ob_get_clean();
        })();
    }
}
