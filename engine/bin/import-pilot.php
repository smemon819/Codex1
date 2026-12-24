<?php
// Turns the checked pilot data into engine records: php bin/import-pilot.php <pilot/phones.json> <output.json>
declare(strict_types=1);

$stock = ['in stock' => 'in_stock', 'out of stock' => 'out_of_stock', 'discontinued' => 'discontinued'];
$brands = ['redmi-14c' => 'Xiaomi', 'spark-40' => 'Tecno', 'itel-city-300i' => 'itel', 'redmi-note-15-pro' => 'Xiaomi', 'vivo-v80-lite' => 'vivo', 'infinix-note-60-pro' => 'Infinix'];

// Facts read from the saved pages, grouped by the site that states them. A fact nobody found is left out.
// Sensor size is in inches: 1/2.76" is 0.362. "Six years of updates" is counted from the launch year.
$extra = [
    'redmi-14c' => ['whatmobile' => ['storage_speed' => 'emmc5.1', 'ultrawide' => false, 'video_lines' => 1080, 'charge_watts' => 18], 'notebookcheck' => ['updates_until' => 2028, 'camera_review' => 5.5, 'wifi_hours' => 16.3, 'max_temp_c' => 42.6]],
    'galaxy-a07' => [
        'whatmobile' => ['storage_speed' => 'emmc5.1', 'sensor_size' => 0.362, 'ois' => false, 'ultrawide' => false, 'charge_watts' => 25, 'water_rating' => 54],
        'samsung.com' => ['video_lines' => 1080, 'updates_until' => 2031],
    ],
    'spark-40' => ['whatmobile' => ['ultrawide' => false, 'video_lines' => 1440, 'charge_watts' => 45, 'water_rating' => 64]],
    'itel-city-300i' => ['mobilepricepakistan' => ['charge_watts' => 18, 'water_rating' => 65]],
    'galaxy-a18' => [
        'whatmobile' => ['sensor_size' => 0.362, 'ois' => true, 'ultrawide' => true, 'video_lines' => 1080, 'charge_watts' => 25],
        'notebookcheck' => ['storage_speed' => 'ufs3.0', 'updates_until' => 2032, 'water_rating' => 64, 'glass' => 'gorilla3', 'camera_review' => 5.2, 'wifi_hours' => 13.4, 'max_temp_c' => 43.8],
    ],
    'galaxy-a26' => [
        'whatmobile' => ['sensor_size' => 0.362, 'ois' => true, 'ultrawide' => true, 'charge_watts' => 25, 'water_rating' => 67],
        'samsung.com' => ['video_lines' => 2160, 'updates_until' => 2031, 'glass' => 'victus_plus', 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
    ],
    'redmi-note-15-pro' => [
        'mi.com' => ['storage_speed' => 'ufs2.2', 'sensor_size' => 0.714, 'ois' => true, 'ultrawide' => true, 'video_lines' => 1080, 'charge_watts' => 45, 'water_rating' => 65],
        'notebookcheck' => ['updates_until' => 2032, 'glass' => 'victus2', 'camera_review' => 6.4, 'wifi_hours' => 20.3, 'max_temp_c' => 38.1],
    ],
    'vivo-v80-lite' => [
        'whatmobile' => ['sensor_size' => 0.341, 'ois' => false, 'ultrawide' => false, 'video_lines' => 2160],
        'vivo.com' => ['storage_speed' => 'ufs3.1', 'charge_watts' => 44, 'water_rating' => 68, 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
        'gsmarena' => ['updates_until' => 2031],
    ],
    'infinix-note-60-pro' => [
        'whatmobile' => ['storage_speed' => 'ufs2.2', 'ois' => true, 'ultrawide' => true, 'video_lines' => 2160, 'charge_watts' => 90, 'water_rating' => 64, 'glass' => 'gorilla7i'],
        'gsmarena' => ['updates_until' => 2031],
    ],
    'galaxy-a57' => [
        'whatmobile' => ['sensor_size' => 0.641, 'ois' => true, 'ultrawide' => true, 'charge_watts' => 45, 'water_rating' => 68],
        'samsung.com' => ['video_lines' => 2160, 'updates_until' => 2032, 'glass' => 'victus_plus', 'bands_5g' => ['n28', 'n40', 'n41', 'n78']],
        'notebookcheck' => ['storage_speed' => 'ufs3.1', 'camera_review' => 7.5, 'wifi_hours' => 14.9, 'max_temp_c' => 47.8],
    ],
];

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
    foreach ($extra[$p['id']] as $site => $values) {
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
    $records[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $brands[$p['id']] ?? 'Samsung', 'facts' => $facts, 'issues' => $issues, 'variants' => $variants];
}
file_put_contents($argv[2], json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($records), " phones written\n";
