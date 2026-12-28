<?php
// Tests saving, approving and undoing on a throwaway site: wp eval-file plugin/tests/store.php <site.json>
use PhoneAdvisor\Wp\Store;

if (!defined('PHONE_ADVISOR_TODAY')) {
    WP_CLI::error('This is not a test site. PHONE_ADVISOR_TODAY is not set.');
}
if (Store::all() || Store::changes('held')) {
    WP_CLI::error('Use a fresh test site. This one already has phones.');
}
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
$ok('110 new phones wait for a person', array_unique(array_values($decisions)) === ['hold'] && count($decisions) === 110 && Store::all() === []);
foreach (Store::changes('held', 500) as $change) {
    Store::approve((int) $change->id);
}
$ok('approving publishes them', count(Store::all()) === 110 && Store::changes('held') === []);
$row = $rows['redmi-note-15'];
$ok('Urdu text survives saving', Store::all()['redmi-note-15']['text']['ur'] === $row['text']['ur']);
Store::propose($row, $today);
$ok('the same data again makes no change', count(Store::changes('published', 500)) === 110);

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
$ok('a typed price is saved while a text or size change waits', Store::setOffer('oppo-a6', $small['variants'][0]['variant'], ['price' => $rows['oppo-a6']['variants'][0]['offers'][0]['price']] + $typed, $today)['decision'] === 'publish');
$ok('a typed price is saved', Store::setOffer('redmi-note-15', $size, $typed, $today)['decision'] === 'publish');
$saved = array_column(Store::all()['redmi-note-15']['variants'][0]['offers'], null, 'shop')['mega'] ?? [];
$ok('with the date it was checked', $saved === $typed + ['checked' => PHONE_ADVISOR_TODAY]);
$ok('a typed link to another site is refused', Store::setOffer('redmi-note-15', $size, ['url' => 'https://example.com/'] + $typed, $today)['decision'] === 'reject');
$ok('a typed price for an unknown size is refused', Store::setOffer('redmi-note-15', '1GB', $typed, $today)['decision'] === 'reject');
$ok('an unknown shop is refused', Store::setOffer('redmi-note-15', $size, ['shop' => 'daraz'] + $typed, $today)['decision'] === 'reject');

// The nightly job: prices by part.
$shop = fn (string $id, string $shop, int $i = 0): array => array_column(Store::all()[$id]['variants'][$i]['offers'], null, 'shop')[$shop] ?? [];
$night = function (string $id, array $prices, string $date, array $change = []) use ($rows): array {
    $size = $rows[$id]['variants'][0];
    $list = [];
    foreach ($prices as $name => $price) {
        $list[] = $change + ['price' => $price, 'checked' => $date] + array_column(Store::all()[$id]['variants'][0]['offers'], null, 'shop')[$name];
    }
    return Store::proposePrices($id, [$size['variant'] => $list], new DateTimeImmutable($date));
};
$heldPrices = fn (string $id): array => array_values(array_filter(Store::changes('held'), fn (object $c) => $c->phone_id === $id && $c->kind === 'prices'));
$id = current(array_keys(array_filter($rows, fn (array $r) => count(array_filter($r['variants'][0]['offers'], fn (array $o) => $o['stock'] === 'in_stock')) >= 3)));
$three = array_slice(array_column(array_filter($rows[$id]['variants'][0]['offers'], fn (array $o) => $o['stock'] === 'in_stock'), 'price', 'shop'), 0, 3);
[$a, $b, $c] = array_keys($three);
$history = count(Store::changes('published', 500));
$result = $night($id, $three, '2026-12-25');
$ok("$id: a new date alone writes no history", !$result['changed'] && !$result['held'] && $shop($id, $a)['checked'] === '2026-12-25' && count(Store::changes('published', 500)) === $history);
$low = (int) ($three[$a] * 0.88);
$new = (int) ($three[$b] * 0.99);
$result = $night($id, [$a => $low, $b => $new], '2026-12-26');
$ok('an odd price waits and the safe one goes live', $result['changed'] && count($result['held']) >= 1 && $shop($id, $a)['price'] === $three[$a] && $shop($id, $b)['price'] === $new && count($heldPrices($id)) === 1);
$first = (int) $heldPrices($id)[0]->id;
$night($id, [$a => $low, $b => $new], '2026-12-27');
$ok('the same odd price keeps its place in the list', array_map(fn (object $c) => (int) $c->id, $heldPrices($id)) === [$first]);
$text = Store::all()[$id];
$text['text']['en']['buy'] = 'New text';
$text['text']['ur']['buy'] = 'نیا متن';
$ok('a text change waits beside it', Store::propose($text, $today)['decision'] === 'hold' && count($heldPrices($id)) === 1);
$night($id, [$a => $low - 100, $c => $three[$c] - 100], '2026-12-28');
$ok('another odd price is another change, so an open page cannot approve it unseen', count($heldPrices($id)) === 1 && (int) $heldPrices($id)[0]->id !== $first && !Store::approve($first));
$ok('the text change is still there and can be approved', Store::approveLatest($id) && Store::all()[$id]['text']['ur']['buy'] === 'نیا متن');
$ok('approving text keeps the newest prices', $shop($id, $c)['price'] === $three[$c] - 100 && $shop($id, $c)['checked'] === '2026-12-28');
$priceChange = array_values(array_filter(Store::changes('published', 500), fn (object $x) => $x->phone_id === $id && $x->kind === 'prices'))[0];
$ok('undo of a price keeps the newer text', Store::undo((int) $priceChange->id) && $shop($id, $c)['price'] === $three[$c] && Store::all()[$id]['text']['en']['buy'] === 'New text');
$ok('the odd price can be approved', Store::approve((int) $heldPrices($id)[0]->id) && $shop($id, $a)['price'] === $low - 100 && !$heldPrices($id));
$night($id, [$a => (int) ($low * 0.8)], '2026-12-29');
Store::refuse((int) $heldPrices($id)[0]->id);
$night($id, [$a => (int) ($low * 0.8)], '2026-12-30');
$ok('a refused price is not asked again', !$heldPrices($id) && $shop($id, $a)['price'] === $low - 100);
$night($id, [$a => (int) ($low * 0.79)], '2026-12-31');
$ok('but a different odd price is', count($heldPrices($id)) === 1);
$night($id, [$a => 0], '2027-01-01', ['stock' => 'out_of_stock']);
$ok('sold out goes live at once and clears the waiting price', $shop($id, $a)['stock'] === 'out_of_stock' && !$heldPrices($id));
Store::propose($rows[$id], $today);
$ok('an old file does not bring back old prices', $shop($id, $a)['stock'] === 'out_of_stock');
$ok('an unknown phone is refused', Store::proposePrices('nothing', ['8GB + 256GB' => [$typed + ['checked' => '2026-12-24']]], $today)['rejected'] !== []);
// Another process saves between our read and our write.
global $wpdb;
$write = new ReflectionMethod(Store::class, 'write');
$stale = Store::all()[$id];
$fresh = $stale;
$fresh['name'] .= ' X';
$write->invoke(null, $id, $stale, $fresh);
try {
    $write->invoke(null, $id, $stale, ['brand' => 'lost'] + $stale);
    $ok('two saves at one moment', false);
} catch (RuntimeException) {
    $ok('two saves at one moment cannot erase each other', Store::all()[$id]['name'] === $fresh['name']);
}

$failed ? WP_CLI::error("$failed tests failed") : WP_CLI::success('All store tests passed');
