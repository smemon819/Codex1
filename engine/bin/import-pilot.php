<?php
// Turns the checked pilot data into engine records: php bin/import-pilot.php <pilot/phones.json> <pilot/offers.json> <output.json>
declare(strict_types=1);

$stock = ['in stock' => 'in_stock', 'out of stock' => 'out_of_stock', 'discontinued' => 'discontinued'];
$pilot = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$shops = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);
$records = [];
foreach ($pilot['phones'] as $p) {
    // Phones added later carry their own date.
    $date = $p['checked'] ?? $pilot['checked'];
    $from = function (string $site) use ($p): string {
        foreach ($p['sources'] as $url) {
            if (str_contains($url, $site)) {
                return $url;
            }
        }
        throw new RuntimeException("{$p['id']} has no source on $site");
    };
    $fact = fn (mixed $value, string $site): array => ['value' => $value, 'source' => $from($site), 'checked' => $date];
    // The site that gave the network and battery. A phone with no WhatMobile page takes them from its lab review.
    $specs = $p['specs_from'] ?? (str_contains(implode(' ', $p['sources']), 'whatmobile') ? 'whatmobile' : 'notebookcheck');
    $variants = [];
    foreach ($p['variants'] as $v) {
        sscanf($v['size'], '%dGB + %dGB', $ram, $storage);
        $offers = [];
        if (isset($v['shop_price'])) {
            // PriceOye states "PTA Approved" on its product pages.
            $offers[] = ['shop' => 'priceoye', 'price' => $v['shop_price'], 'stock' => $stock[$v['stock']], 'pta' => true, 'url' => $from('priceoye'), 'checked' => $v['shop_checked'] ?? $date];
        }
        foreach ($shops['offers'][$p['id']][$v['size']] ?? [] as $offer) {
            $offers[] = $offer + ['checked' => $shops['checked']];
        }
        $main = $offers[0] ?? throw new RuntimeException("{$p['id']} {$v['size']} has no offer");
        if (!isset($v['shop_price'])) {
            // No PriceOye page was read for this size. Another shop sets the price: in stock first, then PTA approved, then cheapest.
            $rank = fn (array $o): array => [$o['stock'] !== 'in_stock', $o['pta'] !== true, $o['price']];
            foreach ($offers as $offer) {
                $main = $rank($offer) < $rank($main) ? $offer : $main;
            }
        }
        $shopFact = fn (mixed $value): array => ['value' => $value, 'source' => $main['url'], 'checked' => $main['checked']];
        $variants[] = ['variant' => $v['size'], 'facts' => [
            'list_price' => ['value' => $v['list_price'], 'source' => $v['list_source'], 'checked' => $date],
            'shop_price' => $shopFact($main['price']),
            'stock' => $shopFact($main['stock']),
            // iPhone shop pages give only the storage.
            'ram_gb' => $p['brand'] === 'Apple' ? $fact($ram, $specs) : $shopFact($ram),
            'storage_gb' => $shopFact($storage),
        ], 'offers' => $offers];
    }
    $facts = [
        'network' => $fact($p['net'], $specs),
        'battery_mah' => $fact((int) $p['battery'], $specs),
    ];
    foreach ($p['facts'] as $site => $values) {
        foreach ($values as $name => $value) {
            $facts[$name] = $fact($value, $site);
        }
    }
    if (isset($p['covers'])) {
        $facts['covers'] = $p['covers'];
    }
    // Common issues the owner approved on 2026-12-24.
    $issues = match ($p['id']) {
        'galaxy-a07' => [['key' => 'touch-freeze', 'status' => 'active', 'owners' => 33, 'sources' => [$from('www.samsung.com'), $from('whatmobile')]]],
        'galaxy-a26' => [['key' => 'battery-drain', 'status' => 'active', 'owners' => 6, 'sources' => [$from('www.samsung.com'), $from('community.samsung.com')]]],
        default => [],
    };
    $records[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $p['brand'], 'facts' => $facts, 'issues' => $issues, 'variants' => $variants];
}
file_put_contents($argv[3], json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($records), " phones written\n";
