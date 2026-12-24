<?php
// Try the finder: php bin/find.php <budget> <need> [5g] [date]
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PhoneAdvisor\Finder;
use PhoneAdvisor\Phone;
use PhoneAdvisor\Scorer;

if ($argc < 3) {
    fwrite(STDERR, "Use: php bin/find.php <budget> <need> [5g] [date]\n");
    exit(1);
}
$rows = json_decode(file_get_contents(__DIR__ . '/../data/phones.json'), true, flags: JSON_THROW_ON_ERROR);
$today = new DateTimeImmutable($argv[4] ?? 'today');
$phones = array_merge(...array_map(fn (array $row) => Phone::fromModel($row, $today), $rows));
$byId = array_combine(array_column($phones, 'id'), $phones);
$scores = Scorer::scoreAll($phones, (int) $today->format('Y'));
$wants = ['budget' => (int) $argv[1], 'need' => $argv[2], 'needs_5g' => ($argv[3] ?? '') === '5g'];
foreach (Finder::find($phones, $wants, $today) as $group => $ids) {
    echo strtoupper($group), $ids ? '' : ': none', "\n";
    foreach ($ids as $id) {
        printf("  %-24s %-13s Rs %s at %s  match %.2f  confidence %s\n", $byId[$id]->name, $byId[$id]->variant, number_format($byId[$id]->get('shop_price')), preg_replace('/^www\./', '', parse_url($byId[$id]->facts['shop_price']['source'], PHP_URL_HOST)), Finder::match($scores[$id], $wants['need']), $scores[$id]['confidence']);
    }
}
