<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Reads price, stock and PTA status from one saved shop page. It never guesses: a page it cannot read is an error. */
final class ShopPage
{
    public const SHOPS = ['priceoye', 'mega', 'techroid', 'shophive', 'advance'];

    /**
     * @param ?string $onlySize the size we already know for this address, for a shop that does not name it
     * A sold-out size may have price 0 when the page shows none.
     *
     * @return array<string, array{price: int, stock: string, pta: ?bool}> offers by size, such as "8GB + 256GB"
     */
    public static function read(string $shop, string $html, ?string $onlySize = null): array
    {
        $offers = match ($shop) {
            'priceoye' => self::priceoye($html),
            'techroid', 'advance' => self::woocommerce($html, $onlySize),
            'mega' => self::mega($html),
            'shophive' => self::shophive($html),
            default => throw new \InvalidArgumentException("No reader for $shop"),
        };
        if (!$offers) {
            throw new \UnexpectedValueException("$shop: no size found on the page");
        }
        return $offers;
    }

    private static function priceoye(string $html): array
    {
        // Some colours say "In Stock" with no units left, so the count decides too.
        // The public product tag says "InStock" even for sold-out phones, so only the page's own data is used.
        $start = strpos($html, 'window.product_data = ');
        $end = $start === false ? false : strpos($html, '</script>', $start);
        if ($end === false) {
            throw new \UnexpectedValueException('priceoye: product data is missing');
        }
        $json = rtrim(trim(substr($html, $start + 22, $end - $start - 22)), ';');
        // Other statements may follow the data in the same script.
        $data = json_decode($json, true) ?? json_decode(strstr($json, "};\n", true) . '}', true);
        $found = [];
        foreach ($data['product_config']['dataPrices'] ?? [] as $sizes) {
            foreach ($sizes as $size => $sellers) {
                foreach ($sellers as $seller) {
                    // "128gb - 4gb ram"
                    if (!preg_match('/^(\d+)(gb|tb) - (\d+)gb ram$/i', trim((string) $size), $m)) {
                        throw new \UnexpectedValueException("priceoye: unknown size $size");
                    }
                    $found[self::size((int) $m[3], (int) $m[1] * (strtolower($m[2]) === 'tb' ? 1024 : 1))][] = self::colour($seller['product_price'] ?? null, ($seller['product_availability'] ?? null) === 'In Stock' && ($seller['stock_qty'] ?? 0) > 0);
                }
            }
        }
        return self::join('priceoye', $found, str_contains($html, 'PTA Approved') ? true : null);
    }

    private static function woocommerce(string $html, ?string $onlySize): array
    {
        if (!preg_match('/data-product_variations="([^"]*)"/', $html, $m)) {
            throw new \UnexpectedValueException('product data is missing');
        }
        $found = [];
        foreach (json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true) ?: [] as $v) {
            $size = $onlySize;
            if (!is_array($v['attributes'] ?? null) || !is_bool($v['is_in_stock'] ?? null)) {
                throw new \UnexpectedValueException('product data has a new form');
            }
            foreach ($v['attributes'] as $value) {
                // "8gb-256gb" at Techroid, "128gb6gb-12gb-extended-ram" at Advance. Storage is always the larger one.
                if (preg_match('/^(\d+)\s*(gb|tb)\D*(\d+)\s*(gb|tb)/i', $value, $s)) {
                    $parts = [(int) $s[1] * (strtolower($s[2]) === 'tb' ? 1024 : 1), (int) $s[3] * (strtolower($s[4]) === 'tb' ? 1024 : 1)];
                    $size = self::size(min($parts), max($parts));
                }
            }
            if ($size !== null) {
                $found[$size][] = self::colour($v['display_price'] ?? null, $v['is_in_stock']);
            }
        }
        return self::join('shop', $found, stripos($html, 'PTA approved') !== false ? true : null);
    }

    private static function mega(string $html): array
    {
        if (!preg_match('#"url": ?"https://www\.mega\.pk/mobiles_products/\d+/([^"]+)"#', $html, $u)
            || !preg_match('/(\d+)GB-RAM-(\d+)(GB|TB)/i', $u[1], $s) || !preg_match('/"price": ?"(\d+)"/', $html, $p)) {
            throw new \UnexpectedValueException('mega: product data is missing');
        }
        $size = self::size((int) $s[1], (int) $s[2] * (strtoupper($s[3]) === 'TB' ? 1024 : 1));
        return self::join('mega', [$size => [self::colour($p[1], str_contains($html, 'schema.org/InStock'))]], stripos($u[1], 'non-pta') !== false ? false : (stripos($u[1], 'pta-approved') !== false ? true : null));
    }

    private static function shophive(string $html): array
    {
        if (!preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $h) || !preg_match('/data-price-amount="([\d.]+)"[^>]*data-price-type="finalPrice"/s', $html, $p)
            || preg_match_all('/(\d+) ?(GB|TB)/i', strip_tags($h[1]), $s) !== 2) {
            throw new \UnexpectedValueException('shophive: product data is missing');
        }
        $size = self::size((int) $s[1][0], (int) $s[1][1] * (strtoupper($s[2][1]) === 'TB' ? 1024 : 1));
        return self::join('shophive', [$size => [self::colour($p[1], str_contains($html, 'class="stock available"'))]], null);
    }

    /** Colours of one size become one offer. It is in stock when any colour is, at the lowest price of those. */
    private static function join(string $shop, array $found, ?bool $pta): array
    {
        $offers = [];
        foreach ($found as $size => $colours) {
            $inStock = array_filter($colours, fn (array $c) => $c[1]);
            $offers[$size] = ['price' => min(array_column($inStock ?: $colours, 0)), 'stock' => $inStock ? 'in_stock' : 'out_of_stock', 'pta' => $pta];
        }
        return $offers;
    }

    private static function size(int $ram, int $storage): string
    {
        return "{$ram}GB + {$storage}GB";
    }

    /** @return array{int, bool} price and stock */
    private static function colour(mixed $price, bool $inStock): array
    {
        $value = is_scalar($price) ? (int) round((float) str_replace(',', '', (string) $price)) : 0;
        if ($value >= 5000 && $value <= 2000000) {
            return [$value, $inStock];
        }
        if ($inStock) {
            throw new \UnexpectedValueException('the price is not a believable phone price');
        }
        return [0, false];
    }
}
