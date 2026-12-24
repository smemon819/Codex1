<?php
// Joins engine records with the checked texts for the plugin: php bin/export-site.php <data/phones.json> <pilot folder> <output.json>
declare(strict_types=1);

$read = fn (string $file): array => json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$urdu = $read("$argv[2]/urdu.json");
$pilot = array_column($read("$argv[2]/phones.json")['phones'], null, 'id');
$rows = [];
foreach ($read($argv[1]) as $row) {
    $p = $pilot[$row['id']];
    foreach (['en', 'ur'] as $lang) {
        foreach (['pros', 'cons', 'issues', 'reports', 'buy', 'avoid'] as $key) {
            $row['text'][$lang][$key] = $p["{$key}_$lang"];
        }
        foreach (['camera', 'battery_time', 'heat', 'budget'] as $key) {
            $row['text'][$lang][$key] = $p['quick']["{$key}_$lang"];
        }
        foreach (['screen' => $p['quick']['screen'], 'glass' => $p['quick']['glass'], 'ip' => $p['quick']['ip'], 'battery' => $p['battery'], 'updates' => $p['updates']] as $key => $value) {
            // Product names such as "Gorilla Glass 5" stay in English on Urdu pages.
            $row['text'][$lang][$key] = $lang === 'ur' ? $urdu[$value] ?? $value : $value;
        }
    }
    $row['sources'] = $p['sources'];
    $rows[] = $row;
}
file_put_contents($argv[3], json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
echo count($rows), " phones written\n";
