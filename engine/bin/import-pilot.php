<?php
// Turns the checked pilot data into engine records: php bin/import-pilot.php <pilot/phones.json> <output.json>
declare(strict_types=1);

$stock = ['in stock' => 'in_stock', 'out of stock' => 'out_of_stock', 'discontinued' => 'discontinued'];
$pilot = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$records = [];
foreach ($pilot['phones'] as $p) {
    $from = function (string $site) use ($p): string {
        foreach ($p['sources'] as $url) {
            if (str_contains($url, $site)) {
                return $url;
            }
        }
        throw new RuntimeException("{$p['id']} has no source on $site");
    };
    $fact = fn (mixed $value, string $site): array => ['value' => $value, 'source' => $from($site), 'checked' => $pilot['checked']];
    $variants = [];
    foreach ($p['variants'] as $v) {
        sscanf($v['size'], '%dGB + %dGB', $ram, $storage);
        $variants[] = ['variant' => $v['size'], 'facts' => [
            'list_price' => ['value' => $v['list_price'], 'source' => $v['list_source'], 'checked' => $pilot['checked']],
            'shop_price' => $fact($v['shop_price'], 'priceoye'),
            'stock' => $fact($stock[$v['stock']], 'priceoye'),
            'ram_gb' => $fact($ram, 'priceoye'),
            'storage_gb' => $fact($storage, 'priceoye'),
        ]];
    }
    $facts = [
        'network' => $fact($p['net'], 'whatmobile'),
        'battery_mah' => $fact((int) $p['battery'], 'whatmobile'),
    ];
    foreach ($p['facts'] as $site => $values) {
        foreach ($values as $name => $value) {
            $facts[$name] = $fact($value, $site);
        }
    }
    // Common issues the owner approved on 2026-12-24.
    $issues = match ($p['id']) {
        'galaxy-a07' => [['key' => 'touch-freeze', 'status' => 'active', 'owners' => 33, 'sources' => [$from('www.samsung.com'), $from('whatmobile')]]],
        'galaxy-a26' => [['key' => 'battery-drain', 'status' => 'active', 'owners' => 6, 'sources' => [$from('www.samsung.com'), $from('community.samsung.com')]]],
        default => [],
    };
    $records[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $p['brand'], 'facts' => $facts, 'issues' => $issues, 'variants' => $variants];
}
file_put_contents($argv[2], json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($records), " phones written\n";
