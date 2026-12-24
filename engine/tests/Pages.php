<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

/** Made-up shop pages. They copy only the shape of each shop's data. Also used by plugin/tests/collector.php. */
final class Pages
{
    /** @param array<string, array<string, array{string, string, int}>> $colours */
    public static function priceoye(array $colours, string $more = '<b>PTA Approved</b>'): string
    {
        $data = array_map(fn (array $sizes) => array_map(fn (array $o) => [['product_price' => $o[0], 'product_availability' => $o[1], 'stock_qty' => $o[2]]], $sizes), $colours);
        return '<script type="application/ld+json">{"availability": "http://schema.org/InStock"}</script>' . $more
            . "<script>\nwindow.product_data = " . json_encode(['product_config' => ['dataPrices' => $data]]) . ";\nwindow.other = {\"a\": 1};\n</script>";
    }

    /** @param list<array{array<string, string>, int, bool}> $rows */
    public static function woo(array $rows, string $more = 'PTA approved'): string
    {
        $data = array_map(fn (array $r) => ['attributes' => $r[0], 'display_price' => $r[1], 'is_in_stock' => $r[2]], $rows);
        return $more . '<form data-product_variations="' . htmlspecialchars(json_encode($data)) . '">';
    }

    public static function mega(string $slug, int $price, string $stock = 'InStock'): string
    {
        return '{"@type": "Offer", "price": "' . $price . '", "availability": "https://schema.org/' . $stock . '", "url": "https://www.mega.pk/mobiles_products/1/' . $slug . '.html"}';
    }

    public static function shophive(string $title, string $price, bool $stock = true): string
    {
        return "<h1 class=\"page-title\"><span>$title</span></h1><span data-price-amount=\"$price\" data-price-type=\"finalPrice\"></span>" . ($stock ? '<div class="stock available">' : '<div class="stock unavailable">');
    }
}
