<?php
/**
 * Two or three phones side by side.
 *
 * @var array $columns @var bool $ignored @var array $names @var callable $known @var callable $accessories @var string $lang @var bool $inside @var callable $t
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Labels;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Scorer;
use PhoneAdvisor\Wp\Router;
use PhoneAdvisor\Wp\View;

require __DIR__ . '/nav.php';
$text = fn (string $key): array => array_map(fn (array $c): string => View::ltr($c['row']['text'][$lang][$key]), $columns);
$fact = fn (string $key): array => array_map(fn (array $c): string => esc_html($t($known($c['main'], $key))), $columns);
$score = function (string $name) use ($columns, $t): array {
    // Only scores with enough facts behind them can win. If a phone with fewer facts shows a higher number, nobody wins.
    $fair = array_map(fn (array $c) => $c['scores'][$name], array_filter($columns, fn (array $c) => Labels::basis($c['main'], $name) === 'enough'));
    $shown = array_map(fn (array $c) => $c['scores'][$name], array_filter($columns, fn (array $c) => Labels::basis($c['main'], $name) !== 'none'));
    $top = count($fair) > 1 && min($fair) < max($fair) && max($fair) === max($shown) ? max($fair) : null;
    return array_map(fn (array $c, int $i): string => Labels::basis($c['main'], $name) === 'none' ? esc_html($t('no_facts'))
        : (isset($fair[$i]) && $fair[$i] === $top ? '<b class="pa-win">' : '<b>') . number_format($c['scores'][$name], 1) . '</b>', $columns, array_keys($columns));
};
?>
<h1><?= esc_html($t('compare_title')) ?></h1>
<form class="pa-form" action="<?= esc_url(Router::url('compare', $lang)) ?>" method="get">
    <div class="pa-fields pa-wide">
        <?php foreach (['a', 'b', 'c'] as $i => $field): $chosen = $columns[$i]['row']['id'] ?? ''; ?>
        <label><?= esc_html($t($field === 'c' ? 'compare_optional' : 'compare_pick', ['n' => $i + 1])) ?><select name="<?= $field ?>"<?= $field === 'c' ? '' : ' required' ?> dir="ltr"><option value=""><?= esc_html($t('choose')) ?></option>
            <?php foreach ($names as $id => $name): ?><option value="<?= esc_attr($id) ?>"<?php selected($chosen, $id) ?>><?= esc_html($name) ?></option><?php endforeach ?></select></label>
        <?php endforeach ?>
    </div>
    <p><button><?= esc_html($t('compare_go')) ?></button></p>
</form>
<?php if ($ignored): ?><p class="pa-none" role="status"><?= esc_html($t('compare_ignored')) ?></p><?php endif ?>
<?php if (count($columns) < 2): ?>
<p role="status"><?= esc_html($t('compare_more')) ?></p>
<?php else:
    $rows = [
        'price' => array_map(fn (array $c): string => $c['price'] ? '<strong>' . esc_html($t('rs', ['n' => number_format($c['price'])])) . '</strong><br>' . esc_html($t('at_shop', ['shop' => Offers::SHOPS[$c['shop']]['name']])) . '<br><bdi dir="ltr">' . esc_html($c['main']->variant) . '</bdi>' : esc_html($t('sizes_gone')), $columns),
        'budget' => $text('budget'), 'camera' => $text('camera'), 'battery_time' => $text('battery_time'), 'heat' => $text('heat'),
        'five' => array_map(fn (array $c): string => esc_html($t($c['five'])), $columns),
        'screen' => $text('screen'), 'glass' => $text('glass'), 'ip' => $text('ip'), 'battery' => $text('battery'), 'updates' => $text('updates'),
        'memory_card' => $fact('memory_card'), 'nfc' => $fact('nfc'), 'accessories' => array_map(fn (array $c): string => $accessories($c['main']), $columns), 'buy' => $text('buy'), 'avoid' => $text('avoid'),
    ];
?>
<table class="pa-compare">
    <thead><tr><?php foreach ($columns as $c): ?><th scope="col"><a href="<?= esc_url(Router::url('phone', $lang, $c['row']['id'])) ?>"><bdi dir="ltr"><?= esc_html($c['row']['name']) ?></bdi></a></th><?php endforeach ?></tr></thead>
    <?php foreach ($rows as $key => $cells): ?>
    <tbody><tr><th colspan="<?= count($columns) ?>" scope="rowgroup"><?= esc_html($t($key)) ?></th></tr><tr><?php foreach ($cells as $html): ?><td><?= $html // Escaped above. ?></td><?php endforeach ?></tr></tbody>
    <?php endforeach ?>
    <tbody><tr><th colspan="<?= count($columns) ?>" scope="rowgroup" class="pa-head"><?= esc_html($t('scores')) ?></th></tr></tbody>
    <?php foreach (Scorer::NAMES as $name): ?>
    <tbody><tr><th colspan="<?= count($columns) ?>" scope="rowgroup"><?= esc_html($t("score_$name")) ?></th></tr><tr><?php foreach ($score($name) as $html): ?><td><?= $html // A number or an escaped word. ?></td><?php endforeach ?></tr></tbody>
    <?php endforeach ?>
</table>
<p class="pa-note"><?= esc_html($t('compare_note')) ?> <?= esc_html($t('scores_note')) ?></p>
<?php endif ?>
