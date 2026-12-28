<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Filter;
use PhoneAdvisor\Finder;
use PhoneAdvisor\Labels;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;
use PhoneAdvisor\Search;

/** Prepares the data of a page and draws its template. */
final class View
{
    /** From this many covers in stock at one shop, a phone counts as easy to find covers for. */
    private const MANY_COVERS = 5;

    /** Today in the site's time zone. Test sites can fix the date in wp-config.php. */
    public static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(defined('PHONE_ADVISOR_TODAY') ? PHONE_ADVISOR_TODAY : current_datetime()->format('Y-m-d'));
    }

    /**
     * @param array<string, array<string, mixed>> $rows live rows by id
     * @param bool $inside true for a shortcode, where the theme already shows a main heading
     */
    public static function render(string $page, string $lang, array $rows, string $id = '', bool $inside = false): string
    {
        $today = self::today();
        $phones = array_map(fn (array $row): array => Phone::fromModel($row, $today), $rows);
        $scores = Scorer::scoreAll(array_merge(...array_values($phones ?: [[]])), (int) $today->format('Y'));
        $t = fn (string $key, array $fill = []): string => Words::get($key, $lang, $fill);
        $query = $inside ? [] : wp_unslash($_GET);
        $data = match ($page) {
            'phone' => self::phone($rows[$id], $phones[$id], $scores, $lang),
            'list' => self::list($rows, $phones, $scores, Request::list($query, self::brands($rows))),
            'finder' => self::finder($rows, $phones, $scores, Request::finder($query, self::brands($rows))),
            'compare' => self::compare($rows, $phones, $scores, Request::compare($query, $rows), $lang),
            'used' => [],
        };
        return self::template($page, $data + ['t' => $t, 'lang' => $lang, 'page' => $page, 'id' => $id, 'inside' => $inside]);
    }

    /** @param ?array<string, mixed> $row */
    public static function title(string $page, string $lang, ?array $row): string
    {
        $title = $row ? Words::get('phone_title', $lang, ['name' => $row['name']]) : Words::get("{$page}_title", $lang);
        return $title . ' - ' . get_bloginfo('name');
    }

    /** @param ?array<string, mixed> $row */
    public static function description(string $page, string $lang, ?array $row): string
    {
        if (!$row) {
            return Words::get("{$page}_description", $lang);
        }
        $offers = [];
        foreach ($row['variants'] as $variant) {
            array_push($offers, ...Offers::visible($variant['offers'] ?? [], self::today()));
        }
        $shops = count(array_unique(array_column($offers, 'shop')));
        $fill = ['name' => $row['name']] + ($offers ? ['shops' => $shops, 'price' => number_format(min(array_column($offers, 'price')))] : []);
        return Words::get(['phone_description_none', 'phone_description_one'][$shops] ?? 'phone_description', $lang, $fill);
    }

    /**
     * Where to look for a used phone. These only open a search. Nothing is read from either site.
     *
     * @return array{used_olx: string, used_facebook: string}
     */
    public static function usedLinks(string $name): array
    {
        $name = trim((string) preg_replace('/\s*\(Nothing\)|[()]/', '', $name));
        return [
            'used_olx' => 'https://www.olx.com.pk/items/q-' . sanitize_title(str_replace('+', ' plus', $name)),
            'used_facebook' => 'https://www.facebook.com/marketplace/search/?query=' . rawurlencode($name),
        ];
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
            'known' => self::known(...),
            'accessories' => fn (Phone $phone): string => self::accessories($phone, $lang),
            'scores' => $scores[$main->id],
            'labels' => Labels::pick($main, $scores[$main->id]),
            'five' => self::fiveG($main),
            'schema' => self::schema($row, $blocks, $lang),
        ];
    }

    /** @return list<string> */
    private static function brands(array $rows): array
    {
        $brands = array_values(array_unique(array_column($rows, 'brand')));
        natcasesort($brands);
        return array_values($brands);
    }

    private static function fiveG(Phone $phone): string
    {
        return $phone->get('network') === '4G' ? 'five_no' : (array_intersect(['n78', 'n41'], $phone->get('bands_5g') ?? []) ? 'five_yes' : 'five_unknown');
    }

    /** The word for a yes or no fact. */
    private static function known(Phone $phone, string $fact): string
    {
        return match ($phone->get($fact)) {
            true => 'yes',
            false => 'no',
            default => 'unknown',
        };
    }

    /**
     * How easy it is to find a cover for this model: how many one shop had in stock, with the shop and the date. Escaped.
     */
    private static function accessories(Phone $phone, string $lang): string
    {
        $fact = $phone->facts['covers'] ?? null;
        if ($fact === null) {
            return esc_html(Words::get('covers_unknown', $lang));
        }
        $word = $fact['value'] >= self::MANY_COVERS ? 'covers_easy' : ($fact['value'] > 1 ? 'covers_few' : 'covers_one');
        $shop = '<a href="' . esc_url($fact['source']) . '" rel="nofollow noopener" target="_blank"><bdi dir="ltr">' . esc_html(preg_replace('/^www\./', '', (string) wp_parse_url($fact['source'], PHP_URL_HOST))) . '</bdi></a>';
        return esc_html(Words::get($word, $lang, ['n' => $fact['value']])) . ' <small>' . $shop . ' · ' . esc_html(Words::get('checked', $lang, ['date' => Words::date($fact['checked'], $lang)])) . '</small>';
    }

    /**
     * The phone list after search and filters. A phone is listed in its cheapest matching size.
     *
     * @param array<string, mixed> $wants from Request::list()
     * @return array<string, mixed>
     */
    private static function list(array $rows, array $phones, array $scores, array $wants): array
    {
        $today = self::today();
        // Only sizes that a shop has now. Their price is from today's best offer.
        $sizes = array_values(array_filter(array_merge(...array_values($phones ?: [[]])), fn (Phone $p) => Offers::best($p->offers, $today) !== null));
        $search = Search::read($wants['q']);
        $run = function (array $wants) use ($sizes, $search, $today): array {
            $named = array_values(array_filter($sizes, fn (Phone $p) => Search::matches($p, $wants['q'] === '' ? [] : $search['words'])));
            $filters = array_filter(['brand' => $wants['brand'], 'min' => $wants['min'], 'max' => $wants['max'], 'ram' => $wants['ram'], 'storage' => $wants['storage'], 'features' => $wants['f']]);
            if ($wants['q'] !== '') {
                $filters['features'] = array_unique([...$filters['features'] ?? [], ...$search['features']]);
                $filters['max'] = min($filters['max'] ?? PHP_INT_MAX, $search['max'] ?? PHP_INT_MAX);
                if ($filters['max'] === PHP_INT_MAX) {
                    unset($filters['max']);
                }
            }
            return Filter::apply($named, $filters, $today);
        };
        $result = $run($wants);
        $cards = [];
        foreach ($result['sizes'] as $id => $matching) {
            $main = self::cheapest($matching, $today);
            $cards[] = ['id' => $id, 'main' => $main, 'name' => $rows[$id]['name'], 'size' => $main->variant, 'price' => $main->get('shop_price'), 'labels' => Labels::pick($main, $scores[$main->id]), 'scores' => $scores[$main->id]];
        }
        $sort = $wants['sort'] ?: $search['sort'] ?? 'price';
        usort($cards, function (array $a, array $b) use ($sort): int {
            // Phones with no facts for this score come last. A phone we know little about comes after the others, as in the finder.
            $rank = fn (array $c): array => $sort === 'price' ? [] : [Labels::basis($c['main'], $sort) === 'none', $c['scores']['confidence'] === 'low', -$c['scores'][$sort]];
            return [...$rank($a), $a['price'], $a['id']] <=> [...$rank($b), $b['price'], $b['id']];
        });
        // Nothing found: say how many phones each filter alone keeps away.
        $loosen = [];
        if (!$cards) {
            foreach (['q' => '', 'brand' => [], 'min' => null, 'max' => null, 'ram' => null, 'storage' => null, 'f' => []] as $name => $none) {
                $count = $wants[$name] === $none ? 0 : count($run([$name => $none] + $wants)['sizes']);
                if ($count) {
                    $loosen[$name] = $count;
                }
            }
        }
        $active = count(array_filter([$wants['brand'], $wants['min'], $wants['max'], $wants['ram'], $wants['storage'], ...$wants['f']]));
        return ['cards' => $cards, 'unknown' => $result['unknown'], 'wants' => $wants, 'sort' => $sort, 'loosen' => $loosen, 'active' => $active, 'brands' => self::brands($rows), 'any' => (bool) $sizes];
    }

    /**
     * @param array<string, mixed> $wants from Request::finder()
     * @return array<string, mixed>
     */
    private static function finder(array $rows, array $phones, array $scores, array $wants): array
    {
        $groups = [];
        if ($wants['budget'] && $wants['need']) {
            $byId = array_column(array_merge(...array_values($phones ?: [[]])), null, 'id');
            $ask = array_filter(['budget' => $wants['budget'], 'need' => $wants['need'], 'needs_5g' => $wants['5g'], 'min_storage' => $wants['storage'], 'brand' => $wants['brand']]);
            $found = Finder::find(array_values($byId), $ask, self::today());
            foreach ($found as $group => $ids) {
                $groups[$group] = array_map(function (string $id) use ($byId, $rows, $scores): array {
                    $phone = $byId[$id];
                    return [
                        'id' => $phone->model, 'name' => $phone->name, 'size' => $phone->variant, 'price' => $phone->get('shop_price'), 'shop' => Offers::best($phone->offers, self::today())['shop'],
                        'labels' => Labels::pick($phone, $scores[$id]), 'confidence' => $scores[$id]['confidence'], 'issue' => $phone->hasActiveIssue(), 'text' => $rows[$phone->model]['text'],
                    ];
                }, $ids);
            }
        }
        // The longest lasting phone may already stand in another group. Then name it, so the visitor does not miss it.
        $above = null;
        if ($groups && !$groups['longest']) {
            $lasting = array_filter(array_map(fn (string $id) => $byId[$id], [...$found['best'], ...$found['cheaper']]), fn (Phone $p) => $p->get('updates_until') !== null && !$p->hasActiveIssue());
            $long = fn (Phone $p): array => [$scores[$p->id]['confidence'] !== 'low', $scores[$p->id]['longevity'] + $scores[$p->id]['durability']];
            usort($lasting, fn (Phone $a, Phone $b) => $long($b) <=> $long($a));
            $above = $lasting ? ['id' => $lasting[0]->model, 'name' => $lasting[0]->name] : null;
        }
        return ['wants' => $wants, 'groups' => $groups, 'above' => $above, 'brands' => self::brands($rows)];
    }

    /**
     * @param array{ids: list<string>, ignored: bool} $asked from Request::compare()
     * @return array<string, mixed>
     */
    private static function compare(array $rows, array $phones, array $scores, array $asked, string $lang): array
    {
        $columns = [];
        foreach ($asked['ids'] as $id) {
            $size = self::cheapest($phones[$id], self::today());
            $main = $size ?? $phones[$id][0];
            $columns[] = ['row' => $rows[$id], 'main' => $main, 'price' => $size?->get('shop_price'), 'shop' => $size ? Offers::best($size->offers, self::today())['shop'] : null, 'scores' => $scores[$main->id], 'five' => self::fiveG($main)];
        }
        $names = array_column($rows, 'name', 'id');
        natcasesort($names);
        return ['columns' => $columns, 'ignored' => $asked['ignored'], 'names' => $names, 'known' => self::known(...), 'accessories' => fn (Phone $phone): string => self::accessories($phone, $lang)];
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
