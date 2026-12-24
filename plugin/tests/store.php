<?php
// Tests saving, approving and undoing on a throwaway site: wp eval-file plugin/tests/store.php <site.json>
// It empties the plugin's tables, so never run it on a real site.
use PhoneAdvisor\Wp\Store;

if (!defined('PHONE_ADVISOR_TODAY')) {
    WP_CLI::error('This is not a test site. PHONE_ADVISOR_TODAY is not set.');
}
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->prefix}pa_phones");
$wpdb->query("DELETE FROM {$wpdb->prefix}pa_changes");
$today = new DateTimeImmutable(PHONE_ADVISOR_TODAY);
$rows = array_column(json_decode(file_get_contents($args[0]), true), null, 'id');
$failed = 0;
$ok = function (string $name, bool $pass) use (&$failed): void {
    $failed += $pass ? 0 : 1;
    WP_CLI::log(($pass ? 'ok    ' : 'FAIL  ') . $name);
};
$offer = fn (array $row, int $price, int $index = 0): array => array_replace_recursive($row, ['variants' => [0 => ['offers' => [$index => ['price' => $price]]]]]);
$price = fn (string $id): int => Store::all()[$id]['variants'][0]['offers'][0]['price'];

$decisions = array_map(fn (array $row) => Store::propose($row, $today)['decision'], $rows);
$ok('30 new phones wait for a person', array_unique(array_values($decisions)) === ['hold'] && count($decisions) === 30 && Store::all() === []);
foreach (Store::changes('held') as $change) {
    Store::approve((int) $change->id);
}
$ok('approving publishes them', count(Store::all()) === 30 && Store::changes('held') === []);
$row = $rows['redmi-note-15'];
$ok('Urdu text survives saving', Store::all()['redmi-note-15']['text']['ur'] === $row['text']['ur']);
Store::propose($row, $today);
$ok('the same data again makes no change', count(Store::changes('published', 100)) === 30);

$ok('a small price change publishes itself', Store::propose($offer($row, 69500), $today)['decision'] === 'publish' && $price('redmi-note-15') === 69500);
$id = (int) Store::changes('published', 1)[0]->id;
$ok('undo brings the old price back', Store::undo($id) && $price('redmi-note-15') === 69995);
$ok('undo works only once', !Store::undo($id));

$ok('a big price change waits', Store::propose($offer($row, 60000), $today)['decision'] === 'hold' && $price('redmi-note-15') === 69995);
$held = (int) Store::changes('held')[0]->id;
$ok('a newer change replaces the waiting one', Store::propose($offer($row, 69000), $today)['decision'] === 'publish' && !Store::approve($held) && $price('redmi-note-15') === 69000);

Store::propose($offer($row, 60000), $today);
$held = (int) Store::changes('held')[0]->id;
$ok('refusing keeps the live price', Store::refuse($held) && $price('redmi-note-15') === 69000 && !Store::approve($held));

$bad = $row;
$bad['text']['ur']['buy'] = '';
$ok('missing Urdu text is rejected', Store::propose($bad, $today)['decision'] === 'reject');
$bad = $row;
$bad['variants'][0]['offers'][0]['url'] = 'https://example.com/phone';
$ok('a shop link to another site is rejected', Store::propose($bad, $today)['decision'] === 'reject');
$ok('a broken row is rejected without an error', Store::propose(['id' => 'x'], $today)['decision'] === 'reject');
$small = $rows['oppo-a6'];
array_pop($small['variants']);
$ok('removing a size waits for a person', str_contains(implode(' ', Store::propose($small, $today)['reasons']), 'size removed'));

$typed = ['shop' => 'mega', 'price' => 70500, 'stock' => 'in_stock', 'pta' => true, 'url' => 'https://www.mega.pk/test'];
$size = $row['variants'][0]['variant'];
$ok('a typed price waits while another change is waiting', Store::setOffer('oppo-a6', $small['variants'][0]['variant'], $typed, $today)['decision'] === 'reject');
$ok('a typed price is saved', Store::setOffer('redmi-note-15', $size, $typed, $today)['decision'] === 'publish');
$saved = array_column(Store::all()['redmi-note-15']['variants'][0]['offers'], null, 'shop')['mega'] ?? [];
$ok('with the date it was checked', $saved === $typed + ['checked' => PHONE_ADVISOR_TODAY]);
$ok('a typed link to another site is refused', Store::setOffer('redmi-note-15', $size, ['url' => 'https://example.com/'] + $typed, $today)['decision'] === 'reject');
$ok('a typed price for an unknown size is refused', Store::setOffer('redmi-note-15', '1GB', $typed, $today)['decision'] === 'reject');
$ok('an unknown shop is refused', Store::setOffer('redmi-note-15', $size, ['shop' => 'daraz'] + $typed, $today)['decision'] === 'reject');

$failed ? WP_CLI::error("$failed tests failed") : WP_CLI::success('All store tests passed');
